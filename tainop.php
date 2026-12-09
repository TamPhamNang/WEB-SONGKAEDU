<?php
// Tải tệp bài nộp. Chỉ học sinh đã nộp và giáo viên phụ trách lớp được tải.
// Mặc định tải về; ?xem=1 với tệp PDF thì mở ngay trên trình duyệt.
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

$id = get_int('id');
$n = $id ? q_one('SELECT n.*, l.giao_vien_id FROM bai_nop n JOIN bai_tap bt ON bt.id = n.bai_tap_id JOIN lop_hoc l ON l.id = bt.lop_hoc_id WHERE n.id = ?', [$id]) : null;

$allowed = $n && (
    ($u['vai_tro'] === 'hocsinh' && (int)$n['hoc_sinh_id'] === (int)$u['hoc_sinh_id']) ||
    ($u['vai_tro'] === 'giaovien' && (int)$n['giao_vien_id'] === (int)$u['giao_vien_id'])
);
$path = $n ? APP_ROOT . '/uploads/' . basename($n['tep_luu']) : '';

if (!$allowed || !is_file($path)) {
    http_response_code(404);
    exit('Không tìm thấy tệp hoặc bạn không có quyền tải.');
}

$name = preg_replace('/[\r\n"]/', '', $n['ten_tep_goc']);
$inline = get_int('xem') && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
header('Content-Type: ' . ($inline ? 'application/pdf' : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . (preg_replace('/[^\x20-\x7E]/', '_', $name)) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Cache-Control: private, no-store');
readfile($path);
