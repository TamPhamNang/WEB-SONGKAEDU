<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

$hoSo = q_one('SELECT ma, ho_ten FROM hoc_sinh WHERE id = ?', [$hs]);
// Lớp đang học hôm nay (theo ngày hiệu lực: chuyển lớp từ ngày sau thì lớp cũ vẫn hiện tới ngày chuyển) và lớp sắp vào
$lop  = q_all(
    "SELECT l.ten, d.ngay_hieu_luc FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
     WHERE d.hoc_sinh_id = ? AND (d.ngay_hieu_luc <= CURDATE() AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > CURDATE()) OR (d.trang_thai = 'hieu_luc' AND d.ngay_hieu_luc > CURDATE()))
     ORDER BY d.ngay_hieu_luc", [$hs]);
$lopText = array_map(fn($l) => $l['ten'] . ($l['ngay_hieu_luc'] > date('Y-m-d') ? ' (từ ' . fmt_date($l['ngay_hieu_luc']) . ')' : ''), $lop);

// Chuyên cần: chỉ tính buổi đã chốt điểm danh, không tính buổi hủy
$cc = q_one(
    "SELECT COUNT(*) tong, SUM(dd.trang_thai IN ('co_mat','di_muon')) dimat
     FROM diem_danh dd JOIN dang_ky d ON d.id = dd.dang_ky_id JOIN buoi_hoc b ON b.id = dd.buoi_hoc_id
     WHERE d.hoc_sinh_id = ? AND b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy'", [$hs]);
$chuyenCan = $cc['tong'] ? round($cc['dimat'] * 100 / $cc['tong']) . '%' : '—';

$tb = q_val(
    "SELECT AVG(k.trung_binh) FROM ket_qua k JOIN dot_kiem_tra t ON t.id = k.dot_kiem_tra_id JOIN dang_ky d ON d.id = k.dang_ky_id
     WHERE d.hoc_sinh_id = ? AND t.trang_thai = 'cong_bo' AND k.trung_binh IS NOT NULL", [$hs]);

$baiTap = q_all(
    "SELECT bt.id, bt.tieu_de, bt.han_nop, l.ten ten_lop
     FROM bai_tap bt JOIN lop_hoc l ON l.id = bt.lop_hoc_id
     LEFT JOIN bai_nop n ON n.bai_tap_id = bt.id AND n.hoc_sinh_id = ?
     WHERE n.id IS NULL AND bt.han_nop >= NOW()
       AND EXISTS (SELECT 1 FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.hoc_sinh_id = ? AND d.ngay_hieu_luc <= CURDATE() AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > CURDATE()))
     ORDER BY bt.han_nop", [$hs, $hs]);

// Buổi sắp tới theo thời gian hiệu lực của từng đăng ký (gồm cả lớp cũ tới ngày chuyển và lớp mới từ ngày vào)
$sapToi = array_slice(array_values(array_filter(student_sessions($hs, date('Y-m-d'), date('Y-m-d', strtotime('+60 day'))),
    fn($b) => $b['ngay'] . ' ' . fmt_time($b['gio_ket_thuc']) > date('Y-m-d H:i'))), 0, 5);

$parts = preg_split('/\s+/u', $hoSo['ho_ten']);
$goiTen = implode(' ', array_slice($parts, -2));

render_header('Tổng quan', 'hocsinh/index.php');
echo page_head('Xin chào, ' . $goiTen, 'Mã học sinh ' . $hoSo['ma'] . ($lop ? ' · Lớp ' . implode(', ', $lopText) : ' · Chưa có lớp đang học'));
echo stats([[$chuyenCan, 'Chuyên cần'], [$tb !== null ? number_format((float)$tb, 1) : '—', 'Điểm trung bình'], [count($baiTap), 'Bài tập cần nộp']]);
echo '<div class="cols">';
echo panel('Buổi học sắp tới', table(['Ngày', 'Giờ', 'Lớp', 'Phòng'], array_map(fn($b) => [
    e(thu_ngay($b['ngay'])), e(fmt_time($b['gio_bat_dau']) . '–' . fmt_time($b['gio_ket_thuc'])), e($b['ten_lop']), e($b['ten_phong']),
], $sapToi), 'Chưa có buổi học sắp tới.'));
echo panel('Bài tập cần nộp', $baiTap
    ? '<ul class="plain">' . implode('', array_map(fn($b) => '<li><a class="bt-link" href="' . e(url('hocsinh/baitap.php?id=' . $b['id'])) . '"><b>' . e($b['tieu_de']) . '</b></a> <span class="note">· ' . e($b['ten_lop'])
        . ' · hạn ' . e(fmt_date($b['han_nop'], 'H:i d/m')) . '</span></li>', $baiTap)) . '</ul>'
    : '<p class="empty">Bạn đã nộp đủ bài tập.</p>');
echo '</div>';
render_footer();
