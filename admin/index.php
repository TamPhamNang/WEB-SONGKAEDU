<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('admin');

$tongTk   = q_val('SELECT COUNT(*) FROM tai_khoan');
$tongHs   = q_val("SELECT COUNT(*) FROM hoc_sinh WHERE trang_thai = 'dang_hoc'");
$lopHoc   = q_val("SELECT COUNT(*) FROM lop_hoc WHERE trang_thai = 'dang_hoc'");
$deNghi   = q_all("SELECT loai, COUNT(*) n FROM de_nghi WHERE trang_thai = 'cho_xu_ly' GROUP BY loai");
$thieuSiSo = q_all(
    "SELECT l.ma, l.ten, l.si_so_toi_thieu,
            (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.trang_thai = 'hieu_luc') si_so
     FROM lop_hoc l
     WHERE l.trang_thai IN ('cho_lich','dang_hoc')
     HAVING si_so < l.si_so_toi_thieu");
// Lớp chờ khai giảng đã tới ngày khai giảng mà chưa đủ sĩ số: cần dời lịch hoặc hủy lớp
$quaHan = q_all("SELECT ma FROM lop_hoc WHERE trang_thai = 'cho_lich' AND ngay_bat_dau <= CURDATE() ORDER BY ma");
$chuaPhanCong = q_val("SELECT COUNT(*) FROM lop_hoc WHERE giao_vien_id IS NULL AND trang_thai IN ('cho_lich','dang_hoc')");

// Lớp thiếu buổi so với khóa học (buổi đã hủy chưa xếp bù) và buổi quá hạn chốt điểm danh
$thieuBuoi = q_all("SELECT l.ma, k.so_buoi - (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy') n
                    FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id WHERE l.trang_thai = 'dang_hoc' HAVING n > 0 ORDER BY l.ma");
$treChot = q_all("SELECT l.ma, COUNT(*) n FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                  WHERE l.trang_thai = 'dang_hoc' AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0 AND " . deadline_sql() . " < NOW()
                  GROUP BY l.id ORDER BY l.ma");

$soViec = array_sum(array_column($deNghi, 'n')) + count($thieuSiSo) + count($quaHan) + (int)$chuaPhanCong + count($thieuBuoi) + count($treChot);

$viec = [];
foreach ($deNghi as $d) $viec[] = $d['n'] . ' đề nghị ' . mb_strtolower(label('dn_loai', $d['loai'])) . ' chờ xử lý';
if ($thieuSiSo) $viec[] = count($thieuSiSo) . ' lớp chưa đủ sĩ số tối thiểu: '
    . implode(', ', array_map(fn($l) => "{$l['ma']} ({$l['si_so']}/{$l['si_so_toi_thieu']})", $thieuSiSo));
if ($quaHan) $viec[] = count($quaHan) . ' lớp đã tới ngày khai giảng mà chưa đủ sĩ số (' . implode(', ', array_column($quaHan, 'ma')) . '): dời lịch khai giảng hoặc hủy lớp';
if ($chuaPhanCong) $viec[] = "$chuaPhanCong lớp chưa phân công giáo viên";
if ($thieuBuoi) $viec[] = count($thieuBuoi) . ' lớp thiếu buổi cần xếp bù: ' . implode(', ', array_map(fn($l) => "{$l['ma']} (thiếu {$l['n']})", $thieuBuoi));
if ($treChot) $viec[] = 'Buổi quá hạn chốt điểm danh (23:00 ngày học): ' . implode(', ', array_map(fn($l) => "{$l['ma']} ({$l['n']} buổi)", $treChot))
    . ' – xem ở Danh sách lớp để cho phép chốt bù';

$log = q_all('SELECT thoi_gian, ten_dang_nhap, hanh_dong, doi_tuong FROM nhat_ky ORDER BY id DESC LIMIT 6');

render_header('Tổng quan', 'admin/index.php');
echo page_head('Tổng quan', 'Hệ thống, hồ sơ và tổ chức lớp học.');
echo stats([[$tongTk, 'Tài khoản'], [$tongHs, 'Học sinh đang học'], [$lopHoc, 'Lớp đang học'], [$soViec, 'Việc chờ xử lý']]);
echo '<div class="cols">';
echo panel('Việc cần làm', $viec
    ? '<ul class="plain">' . implode('', array_map(fn($v) => '<li>' . e($v) . '</li>', $viec)) . '</ul>'
    : '<p class="empty">Không có việc tồn đọng.</p>');
echo panel('Thao tác gần đây', table(['Thời gian', 'Tài khoản', 'Hành động', 'Đối tượng'], array_map(fn($r) => [
    e(fmt_date($r['thoi_gian'], 'd/m H:i')), e($r['ten_dang_nhap'] ?? '—'), e($r['hanh_dong']), e($r['doi_tuong'] ?? ''),
], $log)));
echo '</div>';
render_footer();
