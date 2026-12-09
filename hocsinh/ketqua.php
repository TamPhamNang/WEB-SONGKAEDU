<?php
// Điểm danh & điểm của học sinh. Chỉ hiện điểm danh đã chốt và kết quả đã công bố.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

// Chuyên cần theo lớp: (có mặt + đi muộn) / số buổi đã chốt mà học sinh có nghĩa vụ tham gia
$byClass = q_all("SELECT l.ma, l.ten, COUNT(*) tong, SUM(dd.trang_thai = 'co_mat') co_mat, SUM(dd.trang_thai = 'di_muon') di_muon,
                         SUM(dd.trang_thai = 'vang_co_phep') vang_cp, SUM(dd.trang_thai = 'vang_khong_phep') vang_kp
                  FROM diem_danh dd JOIN dang_ky d ON d.id = dd.dang_ky_id JOIN buoi_hoc b ON b.id = dd.buoi_hoc_id JOIN lop_hoc l ON l.id = d.lop_hoc_id
                  WHERE d.hoc_sinh_id = ? AND b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy'
                  GROUP BY l.id ORDER BY MAX(b.ngay) DESC", [$hs]);

$attendance = q_all("SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, b.noi_dung, l.ma ma_lop, dd.trang_thai, dd.ghi_chu
                     FROM diem_danh dd JOIN dang_ky d ON d.id = dd.dang_ky_id JOIN buoi_hoc b ON b.id = dd.buoi_hoc_id JOIN lop_hoc l ON l.id = d.lop_hoc_id
                     WHERE d.hoc_sinh_id = ? AND b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy'
                     ORDER BY b.ngay DESC, b.gio_bat_dau DESC LIMIT 40", [$hs]);

$scores = q_all("SELECT t.ten, t.ngay, l.ma ma_lop, k.nghe, k.noi, k.doc, k.viet, k.trung_binh, k.nhan_xet
                 FROM ket_qua k JOIN dot_kiem_tra t ON t.id = k.dot_kiem_tra_id JOIN dang_ky d ON d.id = k.dang_ky_id JOIN lop_hoc l ON l.id = t.lop_hoc_id
                 WHERE d.hoc_sinh_id = ? AND t.trang_thai = 'cong_bo'
                 ORDER BY COALESCE(t.ngay, t.cong_bo_luc) DESC", [$hs]);

$homework = q_all("SELECT bt.tieu_de, l.ma ma_lop, n.nop_luc, n.diem, n.nhan_xet FROM bai_nop n
                   JOIN bai_tap bt ON bt.id = n.bai_tap_id JOIN lop_hoc l ON l.id = bt.lop_hoc_id
                   WHERE n.hoc_sinh_id = ? AND n.diem IS NOT NULL ORDER BY n.cham_luc DESC LIMIT 20", [$hs]);

$fmt = fn($v) => $v === null ? '—' : number_format((float)$v, 1);

render_header('Điểm danh & điểm', 'hocsinh/ketqua.php');
echo page_head('Điểm danh & điểm', 'Chuyên cần chỉ tính các buổi đã chốt điểm danh; điểm chỉ hiện khi giáo viên đã công bố.');

if ($byClass) {
    echo stats(array_map(fn($c) => [round(($c['co_mat'] + $c['di_muon']) * 100 / $c['tong']) . '%', "Chuyên cần {$c['ma']} · {$c['tong']} buổi"], $byClass));
}

echo '<div class="cols">';
echo panel('Điểm danh', table(['Buổi', 'Lớp', 'Trạng thái', 'Ghi chú'], array_map(fn($a) => [
    e(thu_ngay($a['ngay'])) . ($a['noi_dung'] ? '<br><span class="note">' . e($a['noi_dung']) . '</span>' : ''),
    e($a['ma_lop']), status_tag('dd', $a['trang_thai']), e($a['ghi_chu'] ?? ''),
], $attendance), 'Chưa có buổi nào được chốt điểm danh.'));

echo panel('Điểm đã công bố', table(['Bài', 'Lớp', 'Nghe', 'Nói', 'Đọc', 'Viết', 'TB'], array_map(fn($s) => [
    e($s['ten']) . ($s['nhan_xet'] ? '<br><span class="note">' . e($s['nhan_xet']) . '</span>' : ''), e($s['ma_lop']),
    $fmt($s['nghe']), $fmt($s['noi']), $fmt($s['doc']), $fmt($s['viet']), '<b>' . $fmt($s['trung_binh']) . '</b>',
], $scores), 'Chưa có kết quả được công bố.'));
echo '</div>';

if ($byClass) {
    echo panel('Chi tiết chuyên cần', table(['Lớp', 'Số buổi', 'Có mặt', 'Đi muộn', 'Vắng có phép', 'Vắng không phép'], array_map(fn($c) => [
        e($c['ma'] . ' · ' . $c['ten']), e($c['tong']), e($c['co_mat']), e($c['di_muon']), e($c['vang_cp']), e($c['vang_kp']),
    ], $byClass)));
}
echo panel('Điểm bài tập', table(['Bài tập', 'Lớp', 'Nộp lúc', 'Điểm', 'Nhận xét'], array_map(fn($h) => [
    e($h['tieu_de']), e($h['ma_lop']), e(fmt_date($h['nop_luc'], 'd/m H:i')), '<b>' . $fmt($h['diem']) . '</b>', e($h['nhan_xet'] ?? '—'),
], $homework), 'Chưa có bài tập được chấm.'));
render_footer();
