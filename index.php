<?php
// Trang gốc: chưa đăng nhập -> trang đăng nhập; đã đăng nhập -> trang theo vai trò.
require __DIR__ . '/includes/bootstrap.php';

$u = current_user();
redirect($u ? home_path($u['vai_tro']) : 'login.php');