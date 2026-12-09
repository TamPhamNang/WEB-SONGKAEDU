<?php
// Mở / tải tệp bài giảng. Được xem: quản trị viên, giáo viên gửi bài giảng hoặc phụ trách lớp,
// học sinh có đăng ký lớp hiệu lực vào ngày của buổi học (giống danh sách bài giảng của học sinh).
// PDF mở ngay trên trình duyệt (?tai=1 thì tải về); tệp Word / PowerPoint luôn được tải về.
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

$id = get_int('id');
$g = $id ? q_one('SELECT g.*, b.ngay, b.lop_hoc_id, l.giao_vien_id gv_lop FROM bai_giang g JOIN buoi_hoc b ON b.id = g.buoi_hoc_id
                  JOIN lop_hoc l ON l.id = b.lop_hoc_id WHERE g.id = ?', [$id]) : null;

$allowed = $g && match ($u['vai_tro']) {
    'admin'    => true,
    'giaovien' => in_array((int)$u['giao_vien_id'], [(int)$g['giao_vien_id'], (int)$g['gv_lop']], true),
    'hocsinh'  => (bool)q_val('SELECT 1 FROM dang_ky WHERE lop_hoc_id = ? AND hoc_sinh_id = ? AND ngay_hieu_luc <= ?
                               AND (ngay_ket_thuc IS NULL OR ngay_ket_thuc > ?)', [$g['lop_hoc_id'], $u['hoc_sinh_id'], $g['ngay'], $g['ngay']]),
    default    => false,
};
$path = $g && $g['tep_luu'] ? APP_ROOT . '/uploads/' . basename($g['tep_luu']) : '';

if (!$allowed || !$path || !is_file($path)) {
    http_response_code(404);
    exit('Không tìm thấy tài liệu hoặc bạn không có quyền xem.');
}

$name = preg_replace('/[\r\n"]/', '', $g['ten_tep_goc'] ?: basename($path));
$pdf = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf' && !get_int('tai');
header('Content-Type: ' . ($pdf ? 'application/pdf' : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($pdf ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Cache-Control: private, no-store');
readfile($path);
