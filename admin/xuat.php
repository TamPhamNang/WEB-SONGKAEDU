<?php
// Xuất Excel: mỗi mục dữ liệu được chọn thành một sheet trong cùng một tệp .xlsx.
// Tệp lưu trong exports/ (chặn truy cập trực tiếp), tải lại qua trang này; mọi lần xuất được ghi nhật ký.
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/xlsx.php';
$u = require_role('admin');

const EXPORT_DIR = APP_ROOT . '/exports';

/* ---------- Tải lại tệp đã xuất ---------- */
if ($id = get_int('tai')) {
    $f = q_one('SELECT ten_tep FROM lich_su_xuat WHERE id = ?', [$id]);
    $path = $f ? EXPORT_DIR . '/' . basename($f['ten_tep']) : '';
    if (!$f || !is_file($path)) { flash('err', 'Tệp không còn trên máy chủ.'); redirect('admin/xuat.php'); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* ---------- Bộ lọc ---------- */
$f = [
    'lop' => is_post() ? post_int('lop') : get_int('lop'),
    'tu'  => is_post() ? post_str('tu', 10) : get_str('tu', 10),
    'den' => is_post() ? post_str('den', 10) : get_str('den', 10),
];
if (!valid_date($f['tu'])) $f['tu'] = '';
if (!valid_date($f['den'])) $f['den'] = '';

$d = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '';
$num = fn($v) => $v === null ? null : (float)$v;

/** Các mục dữ liệu: khóa => [tên sheet, mô tả, hàm trả về [tiêu đề, các dòng]] */
$DATASETS = [
    'hs' => ['Học sinh', 'Mã, họ tên, ngày sinh, liên hệ, trạng thái', function () use ($d) {
        $rows = q_all("SELECT h.*, (SELECT GROUP_CONCAT(l.ma ORDER BY l.ma SEPARATOR ', ') FROM dang_ky dk JOIN lop_hoc l ON l.id = dk.lop_hoc_id
                                     WHERE dk.hoc_sinh_id = h.id AND dk.trang_thai = 'hieu_luc') lop FROM hoc_sinh h ORDER BY h.ma");
        return [['Mã', 'Họ tên', 'Ngày sinh', 'Điện thoại', 'Email', 'Người liên hệ', 'Số liên hệ', 'Trạng thái', 'Lớp đang học'],
            array_map(fn($r) => [$r['ma'], $r['ho_ten'], $d($r['ngay_sinh']), $r['dien_thoai'], $r['email'], $r['nguoi_lien_he'], $r['sdt_lien_he'],
                label('hs', $r['trang_thai']), $r['lop']], $rows), [10, 24, 12, 13, 24, 18, 13, 12, 18]];
    }],
    'gv' => ['Giáo viên', 'Mã, họ tên, chuyên môn, trạng thái', function () {
        $rows = q_all("SELECT g.*, (SELECT COUNT(*) FROM lop_hoc l WHERE l.giao_vien_id = g.id AND l.trang_thai IN ('cho_lich','dang_hoc')) so_lop FROM giao_vien g ORDER BY g.ma");
        return [['Mã', 'Họ tên', 'Điện thoại', 'Email', 'Chuyên môn', 'Trạng thái', 'Lớp đang phụ trách'],
            array_map(fn($r) => [$r['ma'], $r['ho_ten'], $r['dien_thoai'], $r['email'], $r['chuyen_mon'], label('gv', $r['trang_thai']), (int)$r['so_lop']], $rows),
            [10, 24, 13, 26, 20, 12, 18]];
    }],
    'lop' => ['Lớp học', 'Lớp, khóa học, giáo viên, sĩ số, trạng thái', function () use ($f, $d) {
        $rows = q_all("SELECT l.*, k.ten ten_khoa, g.ho_ten ten_gv,
                              (SELECT COUNT(*) FROM dang_ky dk WHERE dk.lop_hoc_id = l.id AND dk.trang_thai = 'hieu_luc') si_so
                       FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id LEFT JOIN giao_vien g ON g.id = l.giao_vien_id
                       WHERE (? IS NULL OR l.id = ?) ORDER BY l.ma", [$f['lop'], $f['lop']]);
        return [['Mã lớp', 'Tên lớp', 'Khóa học', 'Giáo viên', 'Sĩ số', 'Tối thiểu', 'Tối đa', 'Bắt đầu', 'Kết thúc', 'Trạng thái'],
            array_map(fn($r) => [$r['ma'], $r['ten'], $r['ten_khoa'], $r['ten_gv'],
                (int)$r['si_so'], (int)$r['si_so_toi_thieu'], (int)$r['si_so_toi_da'], $d($r['ngay_bat_dau']), $d($r['ngay_ket_thuc']), label('lop', $r['trang_thai'])], $rows),
            [10, 24, 20, 22, 8, 10, 8, 12, 12, 12]];
    }],
    'dk' => ['Danh sách theo lớp', 'Học sinh theo lớp, ngày hiệu lực', function () use ($f, $d) {
        $rows = q_all("SELECT l.ma, l.ten, h.ma ma_hs, h.ho_ten, dk.ngay_hieu_luc, dk.ngay_ket_thuc, dk.trang_thai
                       FROM dang_ky dk JOIN lop_hoc l ON l.id = dk.lop_hoc_id JOIN hoc_sinh h ON h.id = dk.hoc_sinh_id
                       WHERE (? IS NULL OR l.id = ?) AND (? = '' OR dk.ngay_ket_thuc IS NULL OR dk.ngay_ket_thuc >= ?) AND (? = '' OR dk.ngay_hieu_luc <= ?)
                       ORDER BY l.ma, h.ho_ten", [$f['lop'], $f['lop'], $f['tu'], $f['tu'], $f['den'], $f['den']]);
        return [['Mã lớp', 'Tên lớp', 'Mã HS', 'Họ tên', 'Từ ngày', 'Đến ngày', 'Trạng thái'],
            array_map(fn($r) => [$r['ma'], $r['ten'], $r['ma_hs'], $r['ho_ten'], $d($r['ngay_hieu_luc']), $d($r['ngay_ket_thuc']), label('dk', $r['trang_thai'])], $rows),
            [10, 24, 10, 24, 12, 12, 12]];
    }],
    'dd' => ['Điểm danh & chuyên cần', 'Tỷ lệ chuyên cần theo lớp (buổi đã chốt)', function () use ($f) {
        $rows = q_all("SELECT l.ma, l.ten, h.ma ma_hs, h.ho_ten, COUNT(*) tong,
                              SUM(x.trang_thai = 'co_mat') cm, SUM(x.trang_thai = 'di_muon') dm, SUM(x.trang_thai = 'vang_co_phep') vcp, SUM(x.trang_thai = 'vang_khong_phep') vkp
                       FROM diem_danh x JOIN buoi_hoc b ON b.id = x.buoi_hoc_id JOIN dang_ky dk ON dk.id = x.dang_ky_id
                       JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN hoc_sinh h ON h.id = dk.hoc_sinh_id
                       WHERE b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy' AND (? IS NULL OR l.id = ?)
                             AND (? = '' OR b.ngay >= ?) AND (? = '' OR b.ngay <= ?)
                       GROUP BY l.id, h.id ORDER BY l.ma, h.ho_ten", [$f['lop'], $f['lop'], $f['tu'], $f['tu'], $f['den'], $f['den']]);
        return [['Mã lớp', 'Tên lớp', 'Mã HS', 'Họ tên', 'Số buổi', 'Có mặt', 'Đi muộn', 'Vắng có phép', 'Vắng không phép', 'Chuyên cần (%)'],
            array_map(fn($r) => [$r['ma'], $r['ten'], $r['ma_hs'], $r['ho_ten'], (int)$r['tong'], (int)$r['cm'], (int)$r['dm'], (int)$r['vcp'], (int)$r['vkp'],
                round(($r['cm'] + $r['dm']) * 100 / $r['tong'], 1)], $rows),
            [10, 24, 10, 24, 9, 9, 9, 13, 15, 14]];
    }],
    'kq' => ['Kết quả học tập', 'Điểm 4 kỹ năng đã công bố', function () use ($f, $d, $num) {
        $rows = q_all("SELECT l.ma, t.ten dot, t.ngay, h.ma ma_hs, h.ho_ten, k.nghe, k.noi, k.doc, k.viet, k.trung_binh, k.nhan_xet
                       FROM ket_qua k JOIN dot_kiem_tra t ON t.id = k.dot_kiem_tra_id JOIN lop_hoc l ON l.id = t.lop_hoc_id
                       JOIN dang_ky dk ON dk.id = k.dang_ky_id JOIN hoc_sinh h ON h.id = dk.hoc_sinh_id
                       WHERE t.trang_thai = 'cong_bo' AND (? IS NULL OR l.id = ?) AND (? = '' OR t.ngay >= ?) AND (? = '' OR t.ngay <= ?)
                       ORDER BY l.ma, t.ngay, h.ho_ten", [$f['lop'], $f['lop'], $f['tu'], $f['tu'], $f['den'], $f['den']]);
        return [['Mã lớp', 'Đợt kiểm tra', 'Ngày', 'Mã HS', 'Họ tên', 'Nghe', 'Nói', 'Đọc', 'Viết', 'Trung bình', 'Nhận xét'],
            array_map(fn($r) => [$r['ma'], $r['dot'], $d($r['ngay']), $r['ma_hs'], $r['ho_ten'], $num($r['nghe']), $num($r['noi']), $num($r['doc']), $num($r['viet']),
                $r['trung_binh'] === null ? null : round((float)$r['trung_binh'], 2), $r['nhan_xet']], $rows),
            [10, 20, 12, 10, 24, 7, 7, 7, 7, 11, 30]];
    }],
];

/* ---------- Xuất ---------- */
$errors = [];
$picked = is_post() ? array_values(array_intersect(array_keys($DATASETS), (array)($_POST['muc'] ?? []))) : ['hs', 'gv'];
if (is_post()) {
    csrf_check();
    if (!$picked) $errors[] = 'Chọn ít nhất một mục dữ liệu để xuất.';
    if ($f['tu'] && $f['den'] && $f['tu'] > $f['den']) $errors[] = 'Ngày "từ" phải trước ngày "đến".';
    if (!$errors) {
        if (!is_dir(EXPORT_DIR)) mkdir(EXPORT_DIR, 0775, true);
        $xlsx = new SimpleXlsx();
        $names = [];
        foreach ($picked as $k) {
            [$head, $rows, $widths] = $DATASETS[$k][2]();
            $xlsx->addSheet($DATASETS[$k][0], $head, $rows, $widths);
            $names[] = $DATASETS[$k][0];
        }
        $file = 'songka_' . date('Ymd_His') . '.xlsx';
        $xlsx->save(EXPORT_DIR . '/' . $file);
        $filterText = trim(($f['lop'] ? 'lớp ' . q_val('SELECT ma FROM lop_hoc WHERE id = ?', [$f['lop']]) . ' ' : '')
            . ($f['tu'] ? 'từ ' . $d($f['tu']) . ' ' : '') . ($f['den'] ? 'đến ' . $d($f['den']) : ''));
        q('INSERT INTO lich_su_xuat (tai_khoan_id, du_lieu, ten_tep) VALUES (?,?,?)', [$u['id'], implode(', ', $names), $file]);
        $id = db()->lastInsertId();
        write_log('Xuất Excel', $file, implode(', ', $names) . ($filterText ? " · $filterText" : ''));
        redirect('admin/xuat.php?tai=' . $id);
    }
}

/* ---------- Giao diện ---------- */
$counts = [];
foreach ($DATASETS as $k => $ds) $counts[$k] = count($ds[2]()[1]);
$f = ['lop' => $f['lop'], 'tu' => $f['tu'], 'den' => $f['den']];
$classes = array_column(q_all("SELECT id, CONCAT(ma, ' · ', ten) t FROM lop_hoc ORDER BY trang_thai IN ('ket_thuc','da_huy'), ma"), 't', 'id');
$history = q_all('SELECT x.*, t.ten_dang_nhap FROM lich_su_xuat x LEFT JOIN tai_khoan t ON t.id = x.tai_khoan_id ORDER BY x.id DESC LIMIT 15');

render_header('Xuất Excel', 'admin/xuat.php');
echo page_head('Xuất Excel', 'Chọn dữ liệu cần xuất, mỗi mục thành một trang tính (sheet) trong cùng một tệp .xlsx.');
echo errors_html($errors);
echo '<form method="post" novalidate>' . csrf_field() . '<div class="cols">';
echo panel('Dữ liệu cần xuất', table(['', 'Dữ liệu', 'Nội dung', 'Số dòng'], array_map(fn($k) => [
    '<input type="checkbox" name="muc[]" value="' . $k . '" id="m_' . $k . '" style="width:auto"' . (in_array($k, $picked, true) ? ' checked' : '') . '>',
    '<label for="m_' . $k . '" style="margin:0;font-size:14px">' . e($DATASETS[$k][0]) . '</label>', e($DATASETS[$k][1]), e($counts[$k]),
], array_keys($DATASETS))) . '<p class="note">Số dòng là tổng hiện có, chưa áp dụng bộ lọc.</p>');
echo panel('Bộ lọc & xuất', '<div class="form" style="border:0;padding:0;grid-template-columns:1fr">'
    . select_field('lop', 'Lớp', $classes, $f['lop'], ['placeholder' => 'Tất cả lớp'])
    . input_field('tu', 'Từ ngày', $f['tu'], ['type' => 'date'])
    . input_field('den', 'Đến ngày', $f['den'], ['type' => 'date'])
    . '<div class="tools" style="margin:0"><button class="btn" type="submit">Xuất tệp Excel</button></div>'
    . '<p class="note">Thao tác xuất được ghi vào nhật ký hệ thống. Lớp áp dụng cho lớp học, danh sách, điểm danh và kết quả; khoảng ngày áp dụng cho danh sách, điểm danh và kết quả.</p></div>');
echo '</div></form>';

echo panel('Lịch sử xuất', table(['Thời gian', 'Người xuất', 'Dữ liệu', 'Tệp', 'Tải lại'], array_map(fn($h) => [
    e(fmt_date($h['thoi_gian'], 'd/m H:i')), e($h['ten_dang_nhap'] ?? '—'), e($h['du_lieu']), e($h['ten_tep']),
    is_file(EXPORT_DIR . '/' . basename($h['ten_tep'])) ? '<a class="btn sm ghost" href="?tai=' . $h['id'] . '">Tải xuống</a>' : '<span class="note">Đã xóa</span>',
], $history), 'Chưa xuất tệp nào.'));
render_footer();
