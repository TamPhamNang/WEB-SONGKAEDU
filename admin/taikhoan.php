<?php
// Tài khoản & vai trò: mỗi người dùng là một tài khoản kèm đầy đủ thông tin cá nhân.
// Tạo tài khoản = tạo hồ sơ học sinh/giáo viên + thông tin đăng nhập trong cùng một giao dịch.
// Vai trò chọn khi tạo tài khoản và không đổi được. Khóa / đặt lại mật khẩu đều tăng phien_ban_quyen -> phiên đang mở của tài khoản đó bị đăng xuất.
// Không xóa tài khoản hay hồ sơ: chỉ khóa hoặc đổi trạng thái để giữ lịch sử học tập.
// Mật khẩu khi tạo tài khoản / đặt lại do hệ thống sinh ngẫu nhiên (mật khẩu tạm), chỉ hiện một lần trên phiếu bàn giao in được;
// người dùng phải đổi mật khẩu ở lần đăng nhập đầu (tai_khoan.phai_doi_mk).
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('admin');

$errors = [];
$dupes = [];                        // người dùng nghi trùng cần đối chiếu
$form = get_str('form');            // 'new' | 'xem' (xem thông tin) | 'info' (sửa thông tin) | 'pw'
$old = [];

/* ================= HÀM HỖ TRỢ ================= */

/** Mật khẩu tạm 10 ký tự, có chữ và số, bỏ các ký tự dễ nhầm (0/O, 1/l/I). */
function temp_password(): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ'; $num = '23456789'; $all = $abc . $num;
    $p = [$abc[random_int(0, strlen($abc) - 1)], $num[random_int(0, strlen($num) - 1)]];
    for ($i = 0; $i < 8; $i++) $p[] = $all[random_int(0, strlen($all) - 1)];
    for ($i = count($p) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$p[$i], $p[$j]] = [$p[$j], $p[$i]]; }
    return implode('', $p);
}

/** Giữ thông tin phiếu bàn giao trong phiên để hiện đúng một lần sau khi chuyển trang. */
function stash_slip(int $accId, string $pw, string $why): void
{
    $_SESSION['phieu'] = ['id' => $accId, 'pw' => $pw, 'ly_do' => $why, 'luc' => date('Y-m-d H:i:s')];
}

/** Bảng hồ sơ ứng với vai trò. */
function profile_table(string $role): ?string
{
    return ['hocsinh' => 'hoc_sinh', 'giaovien' => 'giao_vien'][$role] ?? null;
}

/** Hồ sơ đang gắn với tài khoản (null với quản trị viên). */
function account_profile(array $acc): ?array
{
    if ($acc['hoc_sinh_id']) return q_one('SELECT * FROM hoc_sinh WHERE id = ?', [$acc['hoc_sinh_id']]);
    if ($acc['giao_vien_id']) return q_one('SELECT * FROM giao_vien WHERE id = ?', [$acc['giao_vien_id']]);
    return null;
}

/**
 * Đọc và kiểm tra thông tin cá nhân theo vai trò từ form.
 * $cur: hồ sơ đang sửa (null khi tạo mới). $withStatus: form có ô trạng thái hồ sơ.
 */
function read_profile(string $role, ?array $cur, bool $withStatus, array &$errors): array
{
    $p = ['ho_ten' => preg_replace('/\s+/u', ' ', post_str('ho_ten', 100))];
    if ($p['ho_ten'] === '') $errors['ho_ten'] = 'Họ tên không được để trống.';
    if (!profile_table($role)) return $p;

    $p += [
        'ma' => strtoupper(post_str('ma', 20)),
        'dien_thoai' => post_str('dien_thoai', 20),
        'email' => post_str('email', 120),
    ];
    if ($p['ma'] !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-]{1,19}$/', $p['ma'])) $errors['ma'] = 'Mã chỉ gồm chữ không dấu, số và dấu gạch.';
    $p['phone'] = normalize_phone($p['dien_thoai']);
    if (!$p['phone']) $errors['dien_thoai'] = 'Số điện thoại phải có 10–11 chữ số, bắt đầu bằng 0.';
    if ($p['email'] !== '' && !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email không hợp lệ.';

    if ($role === 'hocsinh') {
        $p += [
            'ngay_sinh' => post_str('ngay_sinh', 10),
            'nguoi_lien_he' => post_str('nguoi_lien_he', 100),
            'sdt_lien_he' => post_str('sdt_lien_he', 20),
            'ghi_chu' => post_str('ghi_chu', 255),
            'trang_thai' => $withStatus ? post_str('tt_hs', 20) : ($cur['trang_thai'] ?? 'dang_hoc'),
        ];
        if (!valid_date($p['ngay_sinh']) || $p['ngay_sinh'] > date('Y-m-d') || $p['ngay_sinh'] < '1900-01-01') $errors['ngay_sinh'] = 'Ngày sinh không hợp lệ.';
        $p['phone_lh'] = $p['sdt_lien_he'] === '' ? null : normalize_phone($p['sdt_lien_he']);
        if ($p['sdt_lien_he'] !== '' && !$p['phone_lh']) $errors['sdt_lien_he'] = 'Số liên hệ không hợp lệ.';
        if (!in_labels('hs', $p['trang_thai'])) $errors[] = 'Trạng thái học sinh không hợp lệ.';
        elseif ($cur && $p['trang_thai'] !== 'dang_hoc' && $cur['trang_thai'] === 'dang_hoc') {
            // Ngừng học hoặc bảo lưu: học sinh không được còn nằm trong danh sách lớp (điểm danh, sĩ số)
            $n = q_val("SELECT COUNT(*) FROM dang_ky WHERE hoc_sinh_id = ? AND trang_thai = 'hieu_luc'", [$cur['id']]);
            if ($n) $errors[] = "Học sinh còn $n lớp đang hiệu lực. Hãy cho ngừng học ở các lớp đó (trang Lớp học) trước khi chuyển sang "
                . label('hs', $p['trang_thai']) . '.';
        }
    } else {
        $p += [
            'chuyen_mon' => post_str('chuyen_mon', 150),
            'trang_thai' => $withStatus ? post_str('tt_gv', 20) : ($cur['trang_thai'] ?? 'dang_day'),
        ];
        if (!in_labels('gv', $p['trang_thai'])) $errors[] = 'Trạng thái giáo viên không hợp lệ.';
        elseif ($cur && $p['trang_thai'] !== 'dang_day' && $cur['trang_thai'] === 'dang_day') {
            if ($msg = teacher_busy_msg((int)$cur['id'])) $errors[] = $msg;
        }
    }
    return $p;
}

/** Giáo viên còn lớp phụ trách hoặc còn buổi dạy sắp tới: trả về thông báo, null nếu không còn. */
function teacher_busy_msg(int $gvId): ?string
{
    $lop = (int)q_val("SELECT COUNT(*) FROM lop_hoc WHERE giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc')", [$gvId]);
    $buoi = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE giao_vien_id = ? AND ngay >= CURDATE() AND trang_thai = 'da_len_lich'", [$gvId]);
    if (!$lop && !$buoi) return null;
    return 'Giáo viên đang ' . implode(' và ', array_filter([
            $lop ? "phụ trách $lop lớp" : null,
            $buoi ? "có $buoi buổi dạy sắp tới" : null,
        ])) . '. Hãy phân công giáo viên khác cho các lớp ở trang Lớp học trước.';
}

/** Người dùng nghi trùng: cùng số điện thoại, hoặc cùng họ tên (+ ngày sinh với học sinh). */
function find_dupes(string $role, array $p, ?array $cur): array
{
    if (!profile_table($role) || !empty($_POST['xac_nhan_trung'])) return [];
    $changed = !$cur || $cur['ho_ten'] !== $p['ho_ten'] || $cur['dien_thoai'] !== $p['phone']
        || ($role === 'hocsinh' && $cur['ngay_sinh'] !== $p['ngay_sinh']);
    if (!$changed) return [];
    if ($role === 'hocsinh') {
        return q_all('SELECT h.ma, h.ho_ten, h.ngay_sinh, h.dien_thoai, t.ten_dang_nhap FROM hoc_sinh h LEFT JOIN tai_khoan t ON t.hoc_sinh_id = h.id
                      WHERE h.id <> ? AND (h.dien_thoai = ? OR h.sdt_lien_he = ? OR (h.ho_ten = ? AND h.ngay_sinh = ?)) LIMIT 10',
            [$cur['id'] ?? 0, $p['phone'], $p['phone'], $p['ho_ten'], $p['ngay_sinh']]);
    }
    return q_all('SELECT g.ma, g.ho_ten, NULL ngay_sinh, g.dien_thoai, t.ten_dang_nhap FROM giao_vien g LEFT JOIN tai_khoan t ON t.giao_vien_id = g.id
                  WHERE g.id <> ? AND (g.dien_thoai = ? OR g.ho_ten = ?) LIMIT 10',
        [$cur['id'] ?? 0, $p['phone'], $p['ho_ten']]);
}

/** Thêm mới hoặc cập nhật hồ sơ; trả về [id, mã]. */
function save_profile(string $role, array $p, ?array $cur): array
{
    if ($role === 'hocsinh') {
        $ma = $p['ma'] !== '' ? $p['ma'] : ($cur['ma'] ?? next_code('hoc_sinh', 'HS-', 4));
        $vals = [$ma, $p['ho_ten'], $p['ngay_sinh'], $p['phone'], $p['email'] ?: null,
                 $p['nguoi_lien_he'] ?: null, $p['phone_lh'], $p['trang_thai'], $p['ghi_chu'] ?: null];
        if ($cur) {
            q('UPDATE hoc_sinh SET ma=?, ho_ten=?, ngay_sinh=?, dien_thoai=?, email=?, nguoi_lien_he=?, sdt_lien_he=?, trang_thai=?, ghi_chu=? WHERE id=?', [...$vals, $cur['id']]);
            return [(int)$cur['id'], $ma];
        }
        q('INSERT INTO hoc_sinh (ma, ho_ten, ngay_sinh, dien_thoai, email, nguoi_lien_he, sdt_lien_he, trang_thai, ghi_chu) VALUES (?,?,?,?,?,?,?,?,?)', $vals);
        return [(int)db()->lastInsertId(), $ma];
    }
    $ma = $p['ma'] !== '' ? $p['ma'] : ($cur['ma'] ?? next_code('giao_vien', 'GV-', 3));
    $vals = [$ma, $p['ho_ten'], $p['phone'], $p['email'] ?: null, $p['chuyen_mon'] ?: null, $p['trang_thai']];
    if ($cur) {
        q('UPDATE giao_vien SET ma=?, ho_ten=?, dien_thoai=?, email=?, chuyen_mon=?, trang_thai=? WHERE id=?', [...$vals, $cur['id']]);
        return [(int)$cur['id'], $ma];
    }
    q('INSERT INTO giao_vien (ma, ho_ten, dien_thoai, email, chuyen_mon, trang_thai) VALUES (?,?,?,?,?,?)', $vals);
    return [(int)db()->lastInsertId(), $ma];
}

/** Lỗi trùng khóa: tên đăng nhập hay mã người dùng? */
function duplicate_error(PDOException $e, array &$errors, string $ma = ''): void
{
    if (str_contains($e->getMessage(), 'ten_dang_nhap')) $errors['ten_dang_nhap'] = 'Tên đăng nhập đã tồn tại.';
    else $errors['ma'] = 'Mã ' . ($ma ?: 'này') . ' đã được dùng cho người khác.';
}

/* ================= XỬ LÝ ================= */
if (is_post()) {
    csrf_check();
    $action = post_str('action');
    $id = post_int('id');
    $target = $id ? q_one('SELECT * FROM tai_khoan WHERE id = ?', [$id]) : null;
    $self = $target && (int)$target['id'] === (int)$u['id'];

    /* ---------- Tạo tài khoản kèm thông tin ---------- */
    if ($action === 'create') {
        $form = 'new';
        $role = post_str('vai_tro', 10);
        $old = ['vai_tro' => $role, 'ten_dang_nhap' => strtolower(post_str('ten_dang_nhap', 50))];
        if (!array_key_exists($role, LABELS['vai_tro'])) { $errors['vai_tro'] = 'Chọn vai trò.'; $role = 'admin'; }
        if (!preg_match('/^[a-z0-9_.]{3,50}$/', $old['ten_dang_nhap'])) $errors['ten_dang_nhap'] = 'Tên đăng nhập 3–50 ký tự: chữ thường không dấu, số, dấu _ hoặc dấu chấm.';
        $pw = temp_password();
        $p = read_profile($role, null, false, $errors);
        $old += $p;

        if (!$errors) $dupes = find_dupes($role, $p, null);
        if (!$errors && !$dupes) {
            try {
                $ma = tx(function () use ($role, $p, $old, $pw) {
                    $pid = null; $ma = '';
                    if (profile_table($role)) [$pid, $ma] = save_profile($role, $p, null);
                    q('INSERT INTO tai_khoan (ten_dang_nhap, mat_khau, ho_ten, vai_tro, hoc_sinh_id, giao_vien_id, phai_doi_mk) VALUES (?,?,?,?,?,?,1)',
                        [$old['ten_dang_nhap'], password_hash($pw, PASSWORD_DEFAULT), $p['ho_ten'], $role,
                         $role === 'hocsinh' ? $pid : null, $role === 'giaovien' ? $pid : null]);
                    return $ma;
                });
                $newId = (int)q_val('SELECT id FROM tai_khoan WHERE ten_dang_nhap = ?', [$old['ten_dang_nhap']]);
                write_log('Tạo tài khoản', $old['ten_dang_nhap'], label('vai_tro', $role) . ' – ' . $p['ho_ten'] . ($ma ? " ($ma)" : '') . ' · cấp mật khẩu tạm');
                stash_slip($newId, $pw, 'Cấp tài khoản mới');
                flash('ok', "Đã tạo tài khoản {$old['ten_dang_nhap']}" . ($ma ? " – mã $ma" : '') . '. In phiếu bàn giao bên dưới và giao cho người dùng.');
                redirect('admin/taikhoan.php?phieu=1');
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                duplicate_error($e, $errors, $p['ma'] ?? '');
            }
        }
    }

    /* ---------- Sửa thông tin ---------- */
    elseif ($action === 'info' && $target) {
        $form = 'info';
        $role = $target['vai_tro'];
        $cur = account_profile($target);
        $p = read_profile($role, $cur, true, $errors);
        $old = ['id' => $id] + $p;
        if (!$errors) $dupes = find_dupes($role, $p, $cur);
        if (!$errors && !$dupes) {
            try {
                $ma = tx(function () use ($role, $p, $cur, $id) {
                    $ma = '';
                    if ($cur) [, $ma] = save_profile($role, $p, $cur);
                    q('UPDATE tai_khoan SET ho_ten = ? WHERE id = ?', [$p['ho_ten'], $id]);
                    return $ma;
                });
                write_log('Sửa thông tin tài khoản', $target['ten_dang_nhap'], $ma);
                flash('ok', "Đã cập nhật thông tin của {$target['ten_dang_nhap']}.");
                redirect('admin/taikhoan.php?form=xem&id=' . $id);
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                duplicate_error($e, $errors, $p['ma'] ?? '');
            }
        }
    }

    /* ---------- Khóa / mở khóa ---------- */
    elseif ($action === 'lock' && $target) {
        if ($self) flash('err', 'Không thể tự khóa tài khoản đang dùng.');
        elseif ($target['trang_thai'] === 'bi_khoa') flash('info', 'Tài khoản đã ở trạng thái bị khóa.');
        elseif ($target['giao_vien_id'] && ($msg = teacher_busy_msg((int)$target['giao_vien_id']))) {
            flash('err', "Không khóa được {$target['ten_dang_nhap']}: " . lcfirst($msg));
        }
        else {
            q("UPDATE tai_khoan SET trang_thai = 'bi_khoa', phien_ban_quyen = phien_ban_quyen + 1 WHERE id = ?", [$id]);
            write_log('Khóa tài khoản', $target['ten_dang_nhap']);
            flash('ok', "Đã khóa {$target['ten_dang_nhap']}. Dữ liệu và lịch sử vẫn được giữ nguyên.");
        }
        redirect('admin/taikhoan.php' . qs());
    }
    elseif ($action === 'unlock' && $target) {
        q("UPDATE tai_khoan SET trang_thai = 'hoat_dong', so_lan_sai = 0, tam_khoa_den = NULL WHERE id = ?", [$id]);
        write_log('Mở khóa tài khoản', $target['ten_dang_nhap']);
        flash('ok', "Đã mở khóa {$target['ten_dang_nhap']}.");
        redirect('admin/taikhoan.php' . qs());
    }

    /* ---------- Đặt lại mật khẩu ---------- */
    elseif ($action === 'pw' && $target) {
        $form = 'pw';
        $old = ['id' => $id];
        if ($self) {
            flash('err', 'Không tự đặt lại mật khẩu của mình ở đây; hãy bấm vào tên ở góc trên bên phải → Đổi mật khẩu.');
            redirect('admin/taikhoan.php');
        }
        $pw = temp_password();
        q('UPDATE tai_khoan SET mat_khau = ?, phai_doi_mk = 1, so_lan_sai = 0, tam_khoa_den = NULL, phien_ban_quyen = phien_ban_quyen + 1 WHERE id = ?',
            [password_hash($pw, PASSWORD_DEFAULT), $id]);
        write_log('Đặt lại mật khẩu', $target['ten_dang_nhap'], 'Cấp mật khẩu tạm');
        stash_slip($id, $pw, 'Đặt lại mật khẩu');
        flash('ok', "Đã đặt lại mật khẩu cho {$target['ten_dang_nhap']}. In phiếu bàn giao bên dưới và giao cho người dùng.");
        redirect('admin/taikhoan.php?phieu=1');
    }
}

/* ---------- Tài khoản đang thao tác ---------- */
$editId = $old['id'] ?? get_int('id');
$editAcc = in_array($form, ['xem', 'info', 'pw'], true) && $editId ? q_one('SELECT * FROM tai_khoan WHERE id = ?', [$editId]) : null;
if (in_array($form, ['xem', 'info', 'pw'], true) && !$editAcc) { flash('err', 'Không tìm thấy tài khoản.'); redirect('admin/taikhoan.php'); }
$editProfile = $editAcc ? account_profile($editAcc) : null;

// Mở form lần đầu (GET): điền sẵn thông tin hiện có
if (!is_post() && $editAcc) {
    $base = ['id' => $editAcc['id'], 'ho_ten' => $editAcc['ho_ten']];
    if ($form === 'info') $old = $base + ($editProfile ?? []);
}

/* ---------- Danh sách ---------- */
$where = ['1=1']; $params = [];
if ($q = get_str('q_tk')) {
    $digits = preg_replace('/\D/', '', $q) ?: $q;
    $where[] = '(t.ten_dang_nhap LIKE ? OR t.ho_ten LIKE ? OR h.ma LIKE ? OR g.ma LIKE ? OR h.dien_thoai LIKE ? OR g.dien_thoai LIKE ?)';
    array_push($params, like($q), like($q), like($q), like($q), like($digits), like($digits));
}
if (($tt = get_str('tt_tk')) && in_labels('tk', $tt)) { $where[] = 't.trang_thai = ?'; $params[] = $tt; }
$vt = get_str('vt');
if (array_key_exists($vt, LABELS['vai_tro'])) { $where[] = 't.vai_tro = ?'; $params[] = $vt; }
$from = 'FROM tai_khoan t LEFT JOIN hoc_sinh h ON h.id = t.hoc_sinh_id LEFT JOIN giao_vien g ON g.id = t.giao_vien_id WHERE ' . implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) $from", $params);
[$off, $pager] = paginate($total, 'p_tk');
$rows = q_all("SELECT t.*, COALESCE(h.ma, g.ma) ma_ho_so, COALESCE(h.dien_thoai, g.dien_thoai) dt,
                      h.ngay_sinh, h.trang_thai tt_hs, g.trang_thai tt_gv
               $from ORDER BY t.vai_tro, t.ten_dang_nhap LIMIT " . PER_PAGE . " OFFSET $off", $params);

$v = fn($k, $d = '') => $old[$k] ?? $d;
$err = fn($k) => $errors[$k] ?? null;
$back = e(url('admin/taikhoan.php'));
$generalErrors = errors_html(array_filter($errors, 'is_int', ARRAY_FILTER_USE_KEY));

/**
 * Các ô thông tin cá nhân. Mỗi nhóm ô gắn data-role = các vai trò dùng nó;
 * $role: vai trò đang hiển thị. $fixed: vai trò cố định (form sửa) -> chỉ in nhóm của vai trò đó.
 */
function profile_fields(callable $v, callable $err, ?string $role, bool $fixed, bool $withStatus): string
{
    $groups = [
        'admin hocsinh giaovien' => input_field('ho_ten', 'Họ tên', $v('ho_ten'), ['required' => true, 'err' => $err('ho_ten'), 'attrs' => ' maxlength="100"']),
        'hocsinh giaovien' => input_field('ma', 'Mã người dùng', $v('ma'), ['err' => $err('ma'), 'attrs' => ' maxlength="20"', 'hint' => 'Để trống để hệ thống tự cấp (HS-0001, GV-001...).'])
            . input_field('dien_thoai', 'Điện thoại', $v('dien_thoai'), ['type' => 'tel', 'required' => true, 'err' => $err('dien_thoai')])
            . input_field('email', 'Email', $v('email'), ['type' => 'email', 'err' => $err('email')]),
        'hocsinh' => input_field('ngay_sinh', 'Ngày sinh', $v('ngay_sinh'), ['type' => 'date', 'required' => true, 'err' => $err('ngay_sinh'), 'attrs' => ' max="' . date('Y-m-d') . '"'])
            . ($withStatus ? select_field('tt_hs', 'Trạng thái học', LABELS['hs'], $v('trang_thai', 'dang_hoc')) : '')
            . input_field('nguoi_lien_he', 'Người liên hệ', $v('nguoi_lien_he'), ['hint' => 'Không bắt buộc, vd "Mẹ – Nguyễn Thị A".'])
            . input_field('sdt_lien_he', 'Số liên hệ', $v('sdt_lien_he'), ['type' => 'tel', 'err' => $err('sdt_lien_he')])
            . input_field('ghi_chu', 'Ghi chú', $v('ghi_chu'), ['full' => true, 'attrs' => ' maxlength="255"']),
        'giaovien' => input_field('chuyen_mon', 'Chuyên môn', $v('chuyen_mon'), ['hint' => 'vd: IELTS, Giao tiếp'])
            . ($withStatus ? select_field('tt_gv', 'Trạng thái dạy', LABELS['gv'], $v('trang_thai', 'dang_day')) : ''),
    ];
    $h = '';
    foreach ($groups as $roles => $html) {
        $on = $role && in_array($role, explode(' ', $roles), true);
        if ($fixed && !$on) continue;
        $h .= '<div data-role="' . $roles . '" style="display:' . ($on ? 'contents' : 'none') . '">' . $html . '</div>';
    }
    return $h;
}

$dupeBox = function () use ($dupes): string {
    if (!$dupes) return '';
    $rows = array_map(fn($d) => [e($d['ma']), e($d['ho_ten']), e($d['ngay_sinh'] ? fmt_date($d['ngay_sinh']) : '—'),
        e(fmt_phone($d['dien_thoai'])), e($d['ten_dang_nhap'] ?? '—')], $dupes);
    return '<div class="full alert info"><b>Có ' . count($dupes) . ' người dùng nghi trùng.</b> Hãy đối chiếu trước khi lưu – không gộp hai người chỉ vì trùng tên hoặc dùng chung số điện thoại.'
        . table(['Mã', 'Họ tên', 'Ngày sinh', 'Điện thoại', 'Tài khoản'], $rows)
        . '<label style="margin-top:10px;font-weight:500"><input type="checkbox" name="xac_nhan_trung" value="1" style="width:auto"> Tôi đã đối chiếu, đây là người khác – vẫn lưu</label></div>';
};

$pwFields = fn() => '<p class="full note">Mật khẩu: hệ thống tự sinh <b>mật khẩu tạm</b> và hiện trên phiếu bàn giao sau khi lưu (chỉ hiện một lần). '
    . 'Người dùng phải đổi sang mật khẩu của riêng mình ở lần đăng nhập đầu.</p>';

$section = fn(string $t) => '<h3 class="full" style="margin:8px 0 0;font-size:15px">' . e($t) . '</h3>';

// Phiếu bàn giao: lấy ra khỏi phiên ngay -> tải lại trang không hiện lại mật khẩu
$slip = null;
if (get_str('phieu') && ($ph = $_SESSION['phieu'] ?? null)) {
    unset($_SESSION['phieu']);
    $acc = q_one('SELECT * FROM tai_khoan WHERE id = ?', [$ph['id']]);
    if ($acc) $slip = ['acc' => $acc, 'ho_so' => account_profile($acc)] + $ph;
}
if (get_str('phieu')) header('Cache-Control: no-store');

render_header('Tài khoản & vai trò', 'admin/taikhoan.php');
if (get_str('phieu') && !$slip) {
    echo '<div class="alert info">Phiếu bàn giao chỉ hiện một lần. Nếu chưa kịp in, hãy bấm "Đặt lại mật khẩu" để cấp mật khẩu tạm và phiếu mới.</div>';
}
if ($slip) {
    $a = $slip['acc'];
    $loginUrl = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('login.php');
    $line = fn($k, $v) => '<tr><th style="text-align:left;padding:6px 12px 6px 0;font-weight:500;color:var(--muted,#666)">' . e($k) . '</th><td style="padding:6px 0">' . $v . '</td></tr>';
    echo '<style>@media print { body * { visibility: hidden } .phieu, .phieu * { visibility: visible } .phieu { position: absolute; left: 0; top: 0; width: 100%; border: 0 } .no-print { display: none } }</style>'
        . '<div class="panel phieu" style="max-width:640px;border:2px dashed var(--line);padding:24px">'
        . '<h2 style="margin:0 0 4px">' . e(APP_NAME) . ' – Phiếu thông tin đăng nhập</h2>'
        . '<p class="note" style="margin:0 0 14px">' . e($slip['ly_do']) . ' · ' . e(fmt_date($slip['luc'], 'H:i d/m/Y')) . '</p>'
        . '<table style="width:auto">'
        . $line('Họ tên', e($a['ho_ten']))
        . $line('Vai trò', e(label('vai_tro', $a['vai_tro'])))
        . ($slip['ho_so']['ma'] ?? null ? $line('Mã', e($slip['ho_so']['ma'])) : '')
        . $line('Địa chỉ đăng nhập', '<b>' . e($loginUrl) . '</b>')
        . $line('Tên đăng nhập', '<b style="font-size:18px">' . e($a['ten_dang_nhap']) . '</b>')
        . $line('Mật khẩu tạm', '<b style="font-size:18px;font-family:monospace;letter-spacing:1px">' . e($slip['pw']) . '</b>')
        . '</table>'
        . '<ol style="margin:14px 0 0;padding-left:20px;line-height:1.6">'
        . '<li>Đăng nhập bằng tên đăng nhập và mật khẩu tạm ở trên.</li>'
        . '<li>Hệ thống yêu cầu đặt <b>mật khẩu mới</b> (tối thiểu 8 ký tự, có chữ và số) trước khi dùng các chức năng khác.</li>'
        . '<li>Sau khi đổi, mật khẩu tạm hết hiệu lực. Không chia sẻ mật khẩu cho người khác.</li>'
        . '<li>Quên mật khẩu: liên hệ trung tâm để được cấp lại.</li></ol>'
        . '<div class="tools no-print" style="margin-top:18px"><button type="button" class="btn" onclick="window.print()">In phiếu</button>'
        . '<span class="note">Phiếu chỉ hiện một lần: tải lại hoặc rời trang sẽ không xem lại được mật khẩu.</span></div></div>';
}
echo page_head('Tài khoản & vai trò', 'Mỗi người dùng là một tài khoản kèm đầy đủ thông tin cá nhân. Khóa chỉ ngăn đăng nhập, không xóa thông tin hay lịch sử học tập.');

if ($form === 'new') {
    echo panel('Tạo tài khoản', $generalErrors
        . '<form method="post" class="form" novalidate autocomplete="off">' . csrf_field() . '<input type="hidden" name="action" value="create">'
        . $dupeBox()
        . $section('Đăng nhập')
        . select_field('vai_tro', 'Vai trò', LABELS['vai_tro'], $v('vai_tro'), ['placeholder' => '— Chọn vai trò —', 'err' => $err('vai_tro'), 'attrs' => ' data-rolesel'])
        . input_field('ten_dang_nhap', 'Tên đăng nhập', $v('ten_dang_nhap'), ['required' => true, 'err' => $err('ten_dang_nhap'), 'attrs' => ' maxlength="50" autocomplete="off"', 'hint' => 'vd: hs0412, gv_chau'])
        . $pwFields()
        . $section('Thông tin cá nhân')
        . profile_fields($v, $err, $v('vai_tro') ?: null, false, false)
        . '<div class="full"><button class="btn" type="submit">Tạo tài khoản</button> <a class="btn ghost" href="' . $back . '">Hủy</a></div></form>');
}

/* ---------- Xem thông tin tài khoản ---------- */
if ($form === 'xem' && $editAcc) {
    $p = $editProfile ?? [];
    $isSelf = (int)$editAcc['id'] === (int)$u['id'];
    $item = fn(string $k, string $html) => '<div><dt>' . e($k) . '</dt><dd>' . ($html === '' ? '—' : $html) . '</dd></div>';
    $tempLocked = $editAcc['tam_khoa_den'] && strtotime($editAcc['tam_khoa_den']) > time();

    $acc = $item('Tên đăng nhập', e($editAcc['ten_dang_nhap']) . ($isSelf ? ' ' . tag('Bạn') : ''))
        . $item('Vai trò', e(label('vai_tro', $editAcc['vai_tro'])))
        . $item('Trạng thái tài khoản', status_tag('tk', $editAcc['trang_thai']) . ($tempLocked ? ' ' . tag('Tạm khóa đến ' . fmt_date($editAcc['tam_khoa_den'], 'H:i'), 'y') : ''))
        . $item('Đăng nhập cuối', e($editAcc['dang_nhap_cuoi'] ? fmt_date($editAcc['dang_nhap_cuoi'], 'd/m/Y H:i') : 'Chưa đăng nhập'))
        . $item('Ngày tạo', e(fmt_date($editAcc['created_at'], 'd/m/Y H:i')));

    $info = $item('Họ tên', e($p['ho_ten'] ?? $editAcc['ho_ten']));
    if ($p) {
        $info .= $item('Mã người dùng', e($p['ma'])) . $item('Điện thoại', e(fmt_phone($p['dien_thoai']))) . $item('Email', e($p['email'] ?? ''));
    }
    if ($editAcc['vai_tro'] === 'hocsinh') {
        $info .= $item('Ngày sinh', e(fmt_date($p['ngay_sinh'])))
            . $item('Trạng thái học', status_tag('hs', $p['trang_thai']))
            . $item('Người liên hệ', e($p['nguoi_lien_he'] ?? ''))
            . $item('Số liên hệ', e($p['sdt_lien_he'] ? fmt_phone($p['sdt_lien_he']) : ''))
            . $item('Ghi chú', e($p['ghi_chu'] ?? ''));
    } elseif ($editAcc['vai_tro'] === 'giaovien') {
        $info .= $item('Chuyên môn', e($p['chuyen_mon'] ?? '')) . $item('Trạng thái dạy', status_tag('gv', $p['trang_thai']));
    }

    // Quá trình học / lớp phụ trách
    $study = '';
    if ($editAcc['vai_tro'] === 'hocsinh') {
        $dk = q_all("SELECT d.*, l.ma, l.ten, k.ten ten_khoa FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id JOIN khoa_hoc k ON k.id = l.khoa_hoc_id
                     WHERE d.hoc_sinh_id = ? ORDER BY d.trang_thai = 'hieu_luc' DESC, d.ngay_hieu_luc DESC", [$p['id']]);
        $study = '<h3 style="margin:18px 0 10px;font-size:15px">Quá trình học</h3>'
            . table(['Lớp', 'Khóa học', 'Từ ngày', 'Đến ngày', 'Trạng thái'], array_map(fn($r) => [
                e("{$r['ma']} – {$r['ten']}"), e($r['ten_khoa']), e(fmt_date($r['ngay_hieu_luc'])), e(fmt_date($r['ngay_ket_thuc'])), status_tag('dk', $r['trang_thai']),
            ], $dk), 'Chưa học lớp nào.');
    } elseif ($editAcc['vai_tro'] === 'giaovien') {
        $lops = q_all("SELECT l.*, k.ten ten_khoa, (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.trang_thai = 'hieu_luc') si_so
                       FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id WHERE l.giao_vien_id = ?
                       ORDER BY FIELD(l.trang_thai, 'dang_hoc', 'cho_lich', 'ket_thuc', 'da_huy'), l.ma", [$p['id']]);
        $study = '<h3 style="margin:18px 0 10px;font-size:15px">Lớp phụ trách</h3>'
            . table(['Lớp', 'Khóa học', 'Lịch học', 'Sĩ số', 'Trạng thái'], array_map(fn($r) => [
                e("{$r['ma']} – {$r['ten']}"), e($r['ten_khoa']),
                e($r['ca_hoc'] ? thu_text($r['thu_hoc']) . ' · ' . ca_label((int)$r['ca_hoc']) : '—'),
                e($r['si_so'] . '/' . $r['si_so_toi_da']), status_tag('lop', $r['trang_thai']),
            ], $lops), 'Chưa phụ trách lớp nào.');
    }

    $tools = '<div class="tools"><a class="btn" href="' . e(qs(['form' => 'info', 'id' => $editAcc['id']])) . '">Sửa thông tin</a>'
        . '<a class="btn ghost" href="' . e(qs(['form' => 'pw', 'id' => $editAcc['id']])) . '">Đặt lại mật khẩu</a>'
        . '<span style="flex:1"></span><a class="btn ghost" href="' . $back . '">Đóng</a></div>';
    echo panel('Thông tin tài khoản · ' . $editAcc['ten_dang_nhap'], $tools
        . '<h3 style="margin:4px 0 10px;font-size:15px">Đăng nhập</h3><dl class="info">' . $acc . '</dl>'
        . '<h3 style="margin:18px 0 10px;font-size:15px">Thông tin cá nhân</h3><dl class="info">' . $info . '</dl>'
        . $study);
}

if ($form === 'info' && $editAcc) {
    $backView = e(qs(['form' => 'xem', 'id' => $editAcc['id']]));
    echo panel('Sửa thông tin · ' . $editAcc['ten_dang_nhap'], $generalErrors
        . '<p class="note">Vai trò: <b>' . e(label('vai_tro', $editAcc['vai_tro'])) . '</b>'
        . ($editProfile ? ' · Mã: <b>' . e($editProfile['ma']) . '</b>' : '') . '</p>'
        . '<form method="post" class="form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="info"><input type="hidden" name="id" value="' . e($editAcc['id']) . '">'
        . $dupeBox()
        . profile_fields($v, $err, $editAcc['vai_tro'], true, true)
        . '<div class="full"><button class="btn" type="submit">Lưu thông tin</button> <a class="btn ghost" href="' . $backView . '">Hủy</a></div></form>');
}

if ($form === 'pw' && $editAcc) {
    echo panel('Đặt lại mật khẩu · ' . $editAcc['ten_dang_nhap'], $generalErrors
        . '<p class="note">Mật khẩu cũ hết hiệu lực ngay, phiên đang mở của tài khoản này bị đăng xuất; tạm khóa do nhập sai (nếu có) được gỡ.</p>'
        . '<form method="post" class="form" novalidate autocomplete="off">' . csrf_field()
        . '<input type="hidden" name="action" value="pw"><input type="hidden" name="id" value="' . e($editAcc['id']) . '">'
        . $pwFields()
        . '<div class="full"><button class="btn" type="submit">Đặt lại mật khẩu</button> <a class="btn ghost" href="' . $back . '">Hủy</a></div></form>');
}

// Lọc theo vai trò
$roleTabs = '<div class="tools">';
foreach (['' => 'Tất cả'] + LABELS['vai_tro'] as $k => $t) {
    $roleTabs .= '<a class="btn sm ' . ($vt === $k ? '' : 'ghost') . '" href="' . e(qs(['vt' => $k ?: null, 'p_tk' => null])) . '">' . e($t) . '</a>';
}
$roleTabs .= '</div>';

echo panel('Danh sách tài khoản',
    filter_bar('tk', LABELS['tk'], 'Tên đăng nhập, họ tên, mã, điện thoại...', 'Tạo tài khoản', qs(['form' => 'new', 'id' => null]))
    . $roleTabs
    . table(['Tên đăng nhập', 'Họ tên', 'Vai trò', 'Mã', 'Điện thoại', 'Đăng nhập cuối', 'Trạng thái', 'Thao tác'], array_map(function ($r) use ($u) {
        $self = (int)$r['id'] === (int)$u['id'];
        $tempLocked = $r['tam_khoa_den'] && strtotime($r['tam_khoa_den']) > time();
        $status = status_tag('tk', $r['trang_thai'])
            . ($tempLocked ? ' ' . tag('Tạm khóa đến ' . fmt_date($r['tam_khoa_den'], 'H:i'), 'y') : '')
            . ($r['tt_hs'] && $r['tt_hs'] !== 'dang_hoc' ? ' ' . status_tag('hs', $r['tt_hs']) : '')
            . ($r['tt_gv'] && $r['tt_gv'] !== 'dang_day' ? ' ' . status_tag('gv', $r['tt_gv']) : '')
            . ($r['phai_doi_mk'] ? ' ' . tag('Chưa đổi mật khẩu tạm', 'y') : '');
        $act = ['<a class="btn sm ghost" href="' . e(qs(['form' => 'xem', 'id' => $r['id']])) . '">Thông tin</a>'];
        if ($r['trang_thai'] === 'hoat_dong' && !$self) {
            $act[] = action_button('lock', ['id' => $r['id']], 'Khóa', 'btn sm ghost', "Khóa tài khoản {$r['ten_dang_nhap']}? Người dùng sẽ bị đăng xuất ngay.");
        }
        if ($r['trang_thai'] === 'bi_khoa' || $tempLocked) {
            $act[] = action_button('unlock', ['id' => $r['id']], 'Mở khóa', 'btn sm');
        }
        if (!$self) $act[] = '<a class="btn sm ghost" href="' . e(qs(['form' => 'pw', 'id' => $r['id']])) . '">Đặt lại mật khẩu</a>';
        return [
            e($r['ten_dang_nhap']) . ($self ? ' ' . tag('Bạn') : ''), e($r['ho_ten']), e(label('vai_tro', $r['vai_tro'])),
            e($r['ma_ho_so'] ?? '—'), e($r['dt'] ? fmt_phone($r['dt']) : '—'),
            e($r['dang_nhap_cuoi'] ? fmt_date($r['dang_nhap_cuoi'], 'd/m/Y H:i') : 'Chưa'),
            $status, implode(' ', $act),
        ];
    }, $rows), 'Không có tài khoản phù hợp.') . $pager);
?>
<script>
// Hiện các ô thông tin đúng vai trò đang chọn
document.querySelectorAll('[data-rolesel]').forEach(sel => {
  const form = sel.form;
  const sync = () => form.querySelectorAll('[data-role]').forEach(box => {
    const on = box.dataset.role.split(' ').includes(sel.value);
    box.style.display = on ? 'contents' : 'none';
    box.querySelectorAll('select,input').forEach(x => x.disabled = !on);
  });
  sel.addEventListener('change', sync); sync();
});
</script>
<?php
render_footer();
