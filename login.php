<?php
// Trang đầu: đăng nhập. Không có đăng ký công khai – tài khoản do quản trị viên cấp.
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) redirect(home_path($u['vai_tro']));

$error = null;
$username = '';

if (is_post()) {
    csrf_check();
    $username = (string)($_POST['username'] ?? '');
    [$acc, $error] = attempt_login($username, (string)($_POST['password'] ?? ''));
    if ($acc) {
        login_user($acc);
        redirect($acc['phai_doi_mk'] ? 'matkhau.php' : home_path($acc['vai_tro']));
    }
}
$notice = flash_html();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Đăng nhập – <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body>
<div class="loginpage">
  <div class="lg">
    <div class="cover">
      <span class="brand"><i></i><?= e(APP_NAME) ?></span>
      <h1>Quản lý học sinh và giáo viên</h1>
      <p>Trung tâm Ngoại ngữ Song Ka Edu. Đăng nhập bằng tài khoản do quản trị viên cấp.</p>
      <ul>
        <li>Lớp học, lịch học, phòng học</li>
        <li>Điểm danh và kết quả học tập</li>
        <li>Bài giảng và bài tập</li>
      </ul>
    </div>
    <div class="lf">
      <h2>Đăng nhập</h2>
      <p class="note">Nhập tên đăng nhập và mật khẩu.</p>
      <?= $notice ?>
      <?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div>
          <label for="u">Tên đăng nhập</label>
          <input id="u" name="username" autocomplete="username" required maxlength="50" value="<?= e($username) ?>" <?= $username === '' ? 'autofocus' : '' ?>>
        </div>
        <div>
          <label for="pw">Mật khẩu</label>
          <input id="pw" name="password" type="password" autocomplete="current-password" required <?= $username !== '' ? 'autofocus' : '' ?>>
        </div>
        <div><button class="btn" type="submit">Đăng nhập</button></div>
      </form>
      <div class="demo">
        <p class="note" style="margin:0">Quên mật khẩu hoặc chưa có tài khoản? Liên hệ quản trị viên trung tâm để được cấp lại.</p>
      </div>
    </div>
  </div>
</div>
</body>
</html>
