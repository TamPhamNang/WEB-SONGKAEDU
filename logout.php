<?php
// Đăng xuất chỉ nhận POST có CSRF, tránh bị đăng xuất bởi liên kết lạ.
require __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    csrf_check();
    logout_user();
    flash('ok', 'Bạn đã đăng xuất.');
}
redirect('login.php');
