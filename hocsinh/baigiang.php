<?php
// Bài giảng của các buổi học sinh đã học (kể cả lớp đã học trước đây). Bài tập ở trang riêng hocsinh/baitap.php.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

// Bài giảng của các buổi học sinh có đăng ký
$lectures = q_all("SELECT g.id, g.tieu_de, g.duong_dan, g.tep_luu, g.ten_tep_goc, g.kich_thuoc, g.mo_ta, b.ngay, b.noi_dung, l.ma ma_lop
                   FROM bai_giang g JOIN buoi_hoc b ON b.id = g.buoi_hoc_id JOIN lop_hoc l ON l.id = b.lop_hoc_id
                   JOIN dang_ky d ON d.lop_hoc_id = b.lop_hoc_id AND d.hoc_sinh_id = ?
                                  AND d.ngay_hieu_luc <= b.ngay AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > b.ngay)
                   ORDER BY b.ngay DESC, g.id DESC LIMIT 40", [$hs]);

render_header('Bài giảng', 'hocsinh/baigiang.php');
echo page_head('Bài giảng', 'Tài liệu các buổi học bạn đã tham gia.');

echo panel('Bài giảng đã học', table(['Buổi', 'Bài giảng'], array_map(fn($g) => [
    e(date('d/m', strtotime($g['ngay']))) . ' <span class="note">' . e($g['ma_lop']) . '</span>',
    '<div class="td-wrap">' . lecture_row($g, implode(' · ', array_map('e', array_filter([$g['mo_ta'],
        $g['tep_luu'] ? strtoupper(pathinfo($g['ten_tep_goc'], PATHINFO_EXTENSION)) . ' ' . file_size_text((int)$g['kich_thuoc']) : 'Liên kết ngoài'])))) . '</div>',
], $lectures), 'Chưa có bài giảng nào.'));
render_footer();
