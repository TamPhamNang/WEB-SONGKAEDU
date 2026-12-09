<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

// Báo nghỉ một buổi sắp tới -> đề nghị gửi quản trị viên (duyệt thì buổi bị hủy, giáo viên xếp buổi bù)
if (is_post() && post_str('action') === 'bao_nghi') {
    csrf_check();
    $b = q_one("SELECT b.*, l.ma ma_lop FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                WHERE b.id = ? AND b.giao_vien_id = ? AND b.trang_thai = 'da_len_lich' AND TIMESTAMP(b.ngay, b.gio_bat_dau) > NOW()
                      AND NOT " . overdue_sql(), [post_int('buoi'), $gv]);
    $reason = post_str('ly_do', 500);
    if (!$b) flash('err', 'Chỉ báo nghỉ được buổi chưa tới giờ vào ca do bạn dạy.');
    elseif ($reason === '') flash('err', 'Nhập lý do báo nghỉ.');
    elseif (q_val("SELECT 1 FROM de_nghi WHERE buoi_hoc_id = ? AND loai IN ('bao_nghi','doi_buoi') AND trang_thai = 'cho_xu_ly'", [$b['id']])) flash('info', 'Buổi này đã có đề nghị đang chờ xử lý.');
    else {
        q("INSERT INTO de_nghi (tai_khoan_id, loai, buoi_hoc_id, noi_dung) VALUES (?, 'bao_nghi', ?, ?)", [$u['id'], $b['id'], $reason]);
        write_log('Gửi báo nghỉ', $b['ma_lop'], session_text($b) . " · $reason");
        flash('ok', 'Đã gửi báo nghỉ buổi ' . session_text($b) . '. Khi quản trị viên duyệt, buổi sẽ bị hủy; hãy xếp buổi bù ở trang Đổi lịch & học bù.');
    }
    redirect('giaovien/index.php');
}

// Chọn tuần: ?tuan=YYYY-MM-DD (bất kỳ ngày nào trong tuần)
$tuan = $_GET['tuan'] ?? '';
$mon = week_monday(preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuan) ? $tuan : null);
$sat = date('Y-m-d', strtotime("$mon +6 day"));

// Buổi dạy trong tuần của các lớp mình phụ trách
$buoi = q_all(
    "SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ten ten_lop, p.ten ten_phong
     FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id
     WHERE b.giao_vien_id = ? AND b.ngay BETWEEN ? AND ? AND b.trang_thai <> 'da_huy' AND NOT " . overdue_sql() . "
     ORDER BY b.ngay, b.gio_bat_dau", [$gv, $mon, $sat]);

$lop = q_all(
    "SELECT l.id, l.ma, l.ten, l.si_so_toi_da, l.trang_thai, l.ngay_bat_dau, k.so_buoi,
            (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy') so_buoi_co,
            (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0
                    AND " . deadline_sql() . " < NOW()) tre_chot,
            (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.trang_thai = 'hieu_luc') si_so
     FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id
     WHERE l.giao_vien_id = ? AND l.trang_thai IN ('cho_lich','dang_hoc')
     ORDER BY l.ma", [$gv]);

$soHs = q_val(
    "SELECT COUNT(DISTINCT d.hoc_sinh_id) FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
     WHERE l.giao_vien_id = ? AND d.trang_thai = 'hieu_luc' AND l.trang_thai IN ('cho_lich','dang_hoc')", [$gv]);

$prev = date('Y-m-d', strtotime("$mon -7 day"));
$next = date('Y-m-d', strtotime("$mon +7 day"));
$nav = '<div class="tools"><a class="btn sm ghost" href="?tuan=' . $prev . '">← Tuần trước</a>'
     . '<a class="btn sm ghost" href="?">Tuần này</a>'
     . '<a class="btn sm ghost" href="?tuan=' . $next . '">Tuần sau →</a></div>';

render_header('Lịch dạy', 'giaovien/index.php');
echo page_head('Lịch dạy', 'Các buổi bạn được phân công.');
echo stats([[count($lop), 'Lớp phụ trách'], [count($buoi), 'Buổi tuần này'], [$soHs, 'Học sinh']]);
echo panel('Tuần ' . date('d/m', strtotime($mon)) . ' – ' . date('d/m', strtotime($sat)), $nav . week_grid($buoi, $mon));
echo panel('Lớp của tôi', table(['Mã', 'Lớp', 'Sĩ số', 'Số buổi', 'Trạng thái'], array_map(fn($l) => [
    e($l['ma']), e($l['ten']),
    e($l['si_so'] . '/' . $l['si_so_toi_da']),
    e($l['so_buoi_co'] . '/' . $l['so_buoi'])
        . ($l['so_buoi_co'] < $l['so_buoi'] ? ' <a href="' . e(url('giaovien/lichhoc.php?lop=' . $l['id'])) . '">' . tag('Thiếu ' . ($l['so_buoi'] - $l['so_buoi_co']) . ' buổi, cần xếp bù', 'r') . '</a>' : '')
        . ($l['tre_chot'] ? ' ' . tag($l['tre_chot'] . ' buổi quá hạn chốt điểm danh', 'r') : ''),
    status_tag('lop', $l['trang_thai'])
        . ($l['trang_thai'] === 'cho_lich' && $l['ngay_bat_dau'] && $l['ngay_bat_dau'] < date('Y-m-d') ? ' ' . tag('Quá ngày khai giảng, chờ dời lịch', 'r') : ''),
], $lop), 'Bạn chưa được phân công lớp nào.'));

// Buổi sắp tới (14 ngày) kèm báo nghỉ
$next = q_all("SELECT b.*, l.ma ma_lop, l.ten ten_lop, p.ten ten_phong,
                      (SELECT trang_thai FROM de_nghi n WHERE n.buoi_hoc_id = b.id AND n.loai = 'bao_nghi' ORDER BY n.id DESC LIMIT 1) bao_nghi
               FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id
               WHERE b.giao_vien_id = ? AND b.trang_thai = 'da_len_lich' AND TIMESTAMP(b.ngay, b.gio_bat_dau) > NOW()
                     AND b.ngay <= CURDATE() + INTERVAL 14 DAY AND NOT " . overdue_sql() . "
               ORDER BY b.ngay, b.gio_bat_dau", [$gv]);
echo panel('Buổi sắp tới (14 ngày)', table(['Ngày', 'Giờ', 'Lớp', 'Phòng', 'Báo nghỉ'], array_map(fn($b) => [
    e(thu_ngay($b['ngay'])), e(fmt_time($b['gio_bat_dau']) . '–' . fmt_time($b['gio_ket_thuc'])), e($b['ten_lop']), e($b['ten_phong']),
    $b['bao_nghi'] === 'cho_xu_ly' ? status_tag('dn', 'cho_xu_ly')
        : '<form method="post" style="display:inline-flex;gap:4px">' . csrf_field() . '<input type="hidden" name="action" value="bao_nghi">'
          . '<input type="hidden" name="buoi" value="' . e($b['id']) . '"><input name="ly_do" placeholder="Lý do" aria-label="Lý do báo nghỉ" required maxlength="500" style="width:150px;padding:.25rem .5rem">'
          . '<button class="btn sm ghost" type="submit">Báo nghỉ</button></form>'
          . ($b['bao_nghi'] === 'tu_choi' ? ' ' . status_tag('dn', 'tu_choi') : ''),
], $next), 'Không có buổi dạy trong 14 ngày tới.'));

$req = q_all("SELECT n.*, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma ma_lop FROM de_nghi n
              LEFT JOIN buoi_hoc b ON b.id = n.buoi_hoc_id LEFT JOIN lop_hoc l ON l.id = b.lop_hoc_id
              WHERE n.tai_khoan_id = ? ORDER BY n.id DESC LIMIT 10", [$u['id']]);
if ($req) {
    echo panel('Đề nghị của tôi', table(['Gửi lúc', 'Loại', 'Buổi', 'Lý do', 'Trạng thái', 'Phản hồi'], array_map(fn($n) => [
        e(fmt_date($n['created_at'], 'd/m H:i')), e(label('dn_loai', $n['loai'])),
        e(($n['ngay'] ? $n['ma_lop'] . ' · ' . session_text($n) : '—') . ($n['loai'] === 'doi_buoi' ? ' → ' . thu_ngay($n['ngay_moi']) . ' ' . (isset(CA_HOC[(int)$n['ca_moi']]) ? ca_label((int)$n['ca_moi']) : '') : '')),
        e($n['noi_dung'] ?? ''),
        status_tag('dn', $n['trang_thai']), e($n['phan_hoi'] ?? '—'),
    ], $req)));
}
render_footer();
