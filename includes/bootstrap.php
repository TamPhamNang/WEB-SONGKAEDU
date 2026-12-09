<?php
// Nạp ở đầu mọi trang: cấu hình, CSDL, phiên làm việc, hàm tiện ích, phân quyền.
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/config/config.php';

date_default_timezone_set(APP_TZ);
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/helpers.php';
require APP_ROOT . '/includes/auth.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/form.php';
require APP_ROOT . '/includes/lop.php';
require APP_ROOT . '/includes/upload.php';

// Phiên làm việc: cookie chỉ HTTP, SameSite=Lax, không nhận ID phiên do client tự đặt.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('SONGKASESS');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
