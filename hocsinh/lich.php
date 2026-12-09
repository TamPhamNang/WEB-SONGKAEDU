<?php
// Lịch học của học sinh: lưới tuần + danh sách buổi sắp tới (kể cả buổi bị hủy/đổi để học sinh biết).
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

$tuan = get_str('tuan');
$mon = week_monday(valid_date($tuan) ? $tuan : null);
$sun = date('Y-m-d', strtotime("$mon +6 day"));
$week = student_sessions($hs, $mon, $sun);

$upcoming = student_sessions($hs, date('Y-m-d'), date('Y-m-d', strtotime('+30 day')), true);

$nav = '<div class="tools">'
    . '<a class="btn sm ghost" href="?tuan=' . date('Y-m-d', strtotime("$mon -7 day")) . '">← Tuần trước</a>'
    . '<a class="btn sm ghost" href="?">Tuần này</a>'
    . '<a class="btn sm ghost" href="?tuan=' . date('Y-m-d', strtotime("$mon +7 day")) . '">Tuần sau →</a></div>';

render_header('Lịch học', 'hocsinh/lich.php');
echo page_head('Lịch học', 'Lịch chỉ thay đổi sau khi giáo viên hoặc quản trị viên xác nhận.');
echo panel('Tuần ' . date('d/m', strtotime($mon)) . ' – ' . date('d/m', strtotime($sun)), $nav . week_grid($week, $mon));

echo panel('Buổi học 30 ngày tới', table(['Ngày', 'Giờ', 'Lớp', 'Phòng', 'Giáo viên', 'Nội dung', 'Ghi chú'], array_map(fn($b) => [
    e(thu_ngay($b['ngay'])), e(fmt_time($b['gio_bat_dau']) . '–' . fmt_time($b['gio_ket_thuc'])),
    e($b['ten_lop']), e($b['ten_phong']), e($b['ten_gv']), e($b['noi_dung'] ?? '—'),
    $b['trang_thai'] === 'da_huy' ? tag('Đã hủy', 'r') . ($b['ly_do_doi'] ? ' <span class="note">' . e($b['ly_do_doi']) . '</span>' : '')
        : ($b['ly_do_doi'] ? tag('Đã đổi lịch', 'y') : ''),
], $upcoming), 'Không có buổi học nào trong 30 ngày tới.'));
render_footer();
