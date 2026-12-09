<?php
// Đổi mật khẩu của chính mình – dùng chung cho mọi vai trò.
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

$errors = [];
if (is_post()) {
    csrf_check();
    $curPw = (string)($_POST['mat_khau_cu'] ?? '');
    $pw = (string)($_POST['mat_khau'] ?? '');
    $pw2 = (string)($_POST['mat_khau2'] ?? '');
    $hash = q_val('SELECT mat_khau FROM tai_khoan WHERE id = ?', [$u['id']]);

    if (!password_verify($curPw, $hash)) $errors['mat_khau_cu'] = 'Mật khẩu hiện tại không đúng.';
    if (mb_strlen($pw) < 8) $errors['mat_khau'] = 'Mật khẩu mới tối thiểu 8 ký tự.';
    elseif (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) $errors['mat_khau'] = 'Mật khẩu mới cần có cả chữ và số.';
    elseif ($pw === $curPw) $errors['mat_khau'] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
    elseif ($pw !== $pw2) $errors['mat_khau2'] = 'Nhập lại mật khẩu không khớp.';

    if (!$errors) {
        // Tăng phiên bản quyền: các phiên khác (máy khác) bị đăng xuất, phiên này được giữ.
        q('UPDATE tai_khoan SET mat_khau = ?, phai_doi_mk = 0, phien_ban_quyen = phien_ban_quyen + 1 WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        $_SESSION['pv'] = (int)$u['phien_ban_quyen'] + 1;
        session_regenerate_id(true);
        write_log('Đổi mật khẩu', $u['ten_dang_nhap']);
        flash('ok', 'Đã đổi mật khẩu. Các phiên đăng nhập trên thiết bị khác đã bị đăng xuất.');
        redirect(home_path($u['vai_tro']));
    }
}

render_header('Đổi mật khẩu', '');
echo page_head('Đổi mật khẩu', 'Tài khoản ' . $u['ten_dang_nhap']);
if ($u['phai_doi_mk']) echo '<div class="alert info">Đây là lần đăng nhập đầu với mật khẩu tạm trên phiếu do trung tâm cấp. '
    . 'Nhập mật khẩu tạm vào ô "Mật khẩu tạm (trên phiếu)" rồi đặt mật khẩu mới của riêng bạn. Sau khi đổi, mật khẩu tạm hết hiệu lực.</div>';
echo '<div class="cols"><div>' . panel('Mật khẩu mới',
    '<form method="post" class="form" style="border:0;padding:0;grid-template-columns:1fr" novalidate>' . csrf_field()
    . input_field('mat_khau_cu', $u['phai_doi_mk'] ? 'Mật khẩu tạm (trên phiếu)' : 'Mật khẩu hiện tại', '', ['type' => 'password', 'required' => true, 'err' => $errors['mat_khau_cu'] ?? null, 'attrs' => ' autocomplete="current-password"'])
    . input_field('mat_khau', 'Mật khẩu mới', '', ['type' => 'password', 'required' => true, 'err' => $errors['mat_khau'] ?? null, 'attrs' => ' autocomplete="new-password"', 'hint' => 'Tối thiểu 8 ký tự, có chữ và số.'])
    . input_field('mat_khau2', 'Nhập lại mật khẩu mới', '', ['type' => 'password', 'required' => true, 'err' => $errors['mat_khau2'] ?? null, 'attrs' => ' autocomplete="new-password"'])
    . '<div><button class="btn" type="submit">Đổi mật khẩu</button>' . ($u['phai_doi_mk'] ? '' : ' <a class="btn ghost" href="' . e(url('hoso.php')) . '">Về hồ sơ</a>') . '</div></form>') . '</div><div></div></div>';
render_footer();
