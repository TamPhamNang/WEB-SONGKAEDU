<?php
// Hồ sơ của tôi – dùng chung cho mọi vai trò (bấm vào tên ở thanh trên).
// Xem thông tin tài khoản và hồ sơ; tự sửa thông tin liên lạc; đổi mật khẩu ở matkhau.php.
// Thông tin định danh và học vụ (mã, họ tên, ngày sinh, trạng thái) do trung tâm quản lý: chỉ quản trị viên sửa được,
// để không làm sai danh sách lớp, điểm danh, kết quả học tập. Quản trị viên không có hồ sơ riêng, tự sửa được tên hiển thị.
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$role = $u['vai_tro'];

$acc = q_one('SELECT * FROM tai_khoan WHERE id = ?', [$u['id']]);
$prof = $role === 'hocsinh' ? q_one('SELECT * FROM hoc_sinh WHERE id = ?', [$u['hoc_sinh_id']])
      : ($role === 'giaovien' ? q_one('SELECT * FROM giao_vien WHERE id = ?', [$u['giao_vien_id']]) : null);

$editing = get_str('sua') === '1';
$errors = [];
$old = [];

if (is_post() && post_str('action') === 'save') {
    csrf_check();
    $editing = true;
    $changes = [];
    if ($role === 'admin') {
        $old['ho_ten'] = preg_replace('/\s+/u', ' ', post_str('ho_ten', 100));
        if ($old['ho_ten'] === '') $errors['ho_ten'] = 'Họ tên không được để trống.';
        if (!$errors) {
            if ($old['ho_ten'] !== $acc['ho_ten']) $changes[] = 'họ tên';
            q('UPDATE tai_khoan SET ho_ten = ? WHERE id = ?', [$old['ho_ten'], $acc['id']]);
        }
    } else {
        $old = ['dien_thoai' => post_str('dien_thoai', 20), 'email' => post_str('email', 120)];
        $phone = normalize_phone($old['dien_thoai']);
        if (!$phone) $errors['dien_thoai'] = 'Số điện thoại phải có 10–11 chữ số, bắt đầu bằng 0.';
        if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email không hợp lệ.';
        $new = ['dien_thoai' => $phone, 'email' => $old['email'] ?: null];
        if ($role === 'hocsinh') {
            $old += ['nguoi_lien_he' => post_str('nguoi_lien_he', 100), 'sdt_lien_he' => post_str('sdt_lien_he', 20)];
            $lh = $old['sdt_lien_he'] === '' ? null : normalize_phone($old['sdt_lien_he']);
            if ($old['sdt_lien_he'] !== '' && !$lh) $errors['sdt_lien_he'] = 'Số liên hệ không hợp lệ.';
            $new += ['nguoi_lien_he' => $old['nguoi_lien_he'] ?: null, 'sdt_lien_he' => $lh];
        } else {
            $old['chuyen_mon'] = post_str('chuyen_mon', 150);
            $new['chuyen_mon'] = $old['chuyen_mon'] ?: null;
        }
        if (!$errors) {
            $names = ['dien_thoai' => 'điện thoại', 'email' => 'email', 'nguoi_lien_he' => 'người liên hệ', 'sdt_lien_he' => 'SĐT liên hệ', 'chuyen_mon' => 'chuyên môn'];
            foreach ($new as $k => $v) if ((string)$v !== (string)$prof[$k]) $changes[] = $names[$k];
            $table = $role === 'hocsinh' ? 'hoc_sinh' : 'giao_vien';
            $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($new)));   // tên cột cố định ở trên
            q("UPDATE $table SET $set WHERE id = ?", [...array_values($new), $prof['id']]);
        }
    }
    if (!$errors) {
        if ($changes) write_log('Cập nhật hồ sơ cá nhân', $acc['ten_dang_nhap'], 'Sửa ' . implode(', ', $changes));
        flash('ok', $changes ? 'Đã cập nhật hồ sơ (' . implode(', ', $changes) . ').' : 'Không có thông tin nào thay đổi.');
        redirect('hoso.php');
    }
}

$v = fn($k) => array_key_exists($k, $old) ? $old[$k] : ($k === 'ho_ten' && !$prof ? $acc['ho_ten'] : ($prof[$k] ?? ''));
$err = fn($k) => $errors[$k] ?? null;
$row = fn($label, $val, $note = '') => '<tr><th style="width:38%;font-weight:500;color:var(--mute);white-space:normal">' . e($label) . '</th><td style="white-space:normal">' . $val
    . ($note ? ' <span class="note">' . e($note) . '</span>' : '') . '</td></tr>';

render_header('Hồ sơ của tôi', '');
echo page_head('Hồ sơ của tôi', 'Xem và cập nhật thông tin cá nhân, đổi mật khẩu đăng nhập.');

// Thông tin tài khoản
$account = '<table>'
    . $row('Tên đăng nhập', '<b>' . e($acc['ten_dang_nhap']) . '</b>')
    . $row('Vai trò', e(label('vai_tro', $role)))
    . $row('Đăng nhập gần nhất', e($acc['dang_nhap_cuoi'] ? fmt_date($acc['dang_nhap_cuoi'], 'H:i d/m/Y') : '—'))
    . $row('Tạo lúc', e(fmt_date($acc['created_at'], 'd/m/Y')))
    . '</table><div class="tools" style="margin-top:14px"><a class="btn" href="' . e(url('matkhau.php')) . '">Đổi mật khẩu</a></div>';

// Hồ sơ: xem
if (!$editing) {
    $t = '<table>';
    if ($prof) $t .= $row('Mã', e($prof['ma']));
    $t .= $row('Họ tên', e($prof['ho_ten'] ?? $acc['ho_ten']));
    if ($role === 'hocsinh') {
        $t .= $row('Ngày sinh', e(fmt_date($prof['ngay_sinh'])));
    }
    if ($prof) {
        $t .= $row('Điện thoại', e(fmt_phone($prof['dien_thoai'])))
            . $row('Email', e($prof['email'] ?: '—'));
    }
    if ($role === 'hocsinh') {
        $t .= $row('Người liên hệ', e($prof['nguoi_lien_he'] ?: '—'))
            . $row('SĐT liên hệ', e(fmt_phone($prof['sdt_lien_he'])))
            . $row('Trạng thái', status_tag('hs', $prof['trang_thai']));
    } elseif ($role === 'giaovien') {
        $t .= $row('Chuyên môn', e($prof['chuyen_mon'] ?: '—'))
            . $row('Trạng thái', status_tag('gv', $prof['trang_thai']));
    }
    $t .= '</table><div class="tools" style="margin-top:14px"><a class="btn ghost" href="?sua=1">Sửa thông tin</a></div>';
    $profileHtml = $t;
} else {
    // Hồ sơ: sửa (chỉ các trường người dùng tự quản lý)
    $f = errors_html(array_filter($errors, 'is_int', ARRAY_FILTER_USE_KEY))
        . '<form method="post" class="form" style="border:0;padding:0;grid-template-columns:1fr" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="save">';
    if ($role === 'admin') {
        $f .= input_field('ho_ten', 'Họ tên hiển thị', $v('ho_ten'), ['required' => true, 'err' => $err('ho_ten'), 'attrs' => ' maxlength="100"']);
    } else {
        $f .= '<p class="note" style="margin:0">Mã, họ tên' . ($role === 'hocsinh' ? ', ngày sinh' : '') . ' và trạng thái do trung tâm quản lý; '
            . 'cần sửa thì liên hệ quản trị viên.</p>'
            . input_field('dien_thoai', 'Điện thoại', $v('dien_thoai'), ['type' => 'tel', 'required' => true, 'err' => $err('dien_thoai'), 'attrs' => ' maxlength="20"'])
            . input_field('email', 'Email', $v('email'), ['type' => 'email', 'err' => $err('email'), 'attrs' => ' maxlength="120"']);
        if ($role === 'hocsinh') {
            $f .= input_field('nguoi_lien_he', 'Người liên hệ', $v('nguoi_lien_he'), ['attrs' => ' maxlength="100"', 'hint' => 'vd: Mẹ – Nguyễn Thị Hoa'])
                . input_field('sdt_lien_he', 'SĐT liên hệ', $v('sdt_lien_he'), ['type' => 'tel', 'err' => $err('sdt_lien_he'), 'attrs' => ' maxlength="20"']);
        } else {
            $f .= input_field('chuyen_mon', 'Chuyên môn', $v('chuyen_mon'), ['attrs' => ' maxlength="150"', 'hint' => 'vd: IELTS Writing, Speaking']);
        }
    }
    $f .= '<div><button class="btn" type="submit">Lưu thay đổi</button> <a class="btn ghost" href="' . e(url('hoso.php')) . '">Hủy</a></div></form>';
    $profileHtml = $f;
}

echo '<div class="cols">' . panel($prof ? 'Thông tin cá nhân' : 'Thông tin', $profileHtml) . panel('Tài khoản', $account) . '</div>';
render_footer();
