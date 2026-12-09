<?php
// Khóa học, phòng học & ngày nghỉ lễ – danh mục dùng chung khi mở lớp và xếp lịch.
// Số buổi của khóa học bị khóa khi khóa đã có lớp đang học. Ngày nghỉ lễ: không xếp buổi vào ngày đó;
// thêm ngày nghỉ thì các buổi đã lên lịch trong ngày bị hủy và trở thành buổi thiếu để giáo viên xếp bù.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('admin');

$errors = [];
$form = get_str('form');          // 'kh'
$old = [];

if (is_post()) {
    csrf_check();
    $action = post_str('action');

    /* ---------- Khóa học ---------- */
    if ($action === 'save_kh') {
        $form = 'kh';
        $id = post_int('id');
        $old = [
            'id' => $id,
            'ma' => strtoupper(post_str('ma', 20)),
            'ten' => post_str('ten', 120),
            'trinh_do' => post_str('trinh_do', 50),
            'so_buoi' => post_str('so_buoi', 5),
            'hoc_phi' => post_str('hoc_phi', 15),
            'mo_ta' => post_str('mo_ta', 2000),
            'trang_thai' => post_str('trang_thai', 20) ?: 'dang_mo',
        ];
        $cur = $id ? q_one('SELECT * FROM khoa_hoc WHERE id = ?', [$id]) : null;
        if ($id && !$cur) $errors[] = 'Không tìm thấy khóa học.';
        if ($old['ma'] !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-]{1,19}$/', $old['ma'])) $errors['ma'] = 'Mã chỉ gồm chữ không dấu, số và dấu gạch.';
        if ($old['ten'] === '') $errors['ten'] = 'Tên khóa học không được để trống.';
        if (!preg_match('/^\d{1,4}$/', $old['so_buoi']) || (int)$old['so_buoi'] < 1) $errors['so_buoi'] = 'Số buổi phải là số nguyên dương.';
        $fee = preg_replace('/[.,\s]/', '', $old['hoc_phi']);
        if (!preg_match('/^\d{1,12}$/', $fee)) $errors['hoc_phi'] = 'Học phí là số tiền (đồng), không âm.';
        if (!in_labels('khoa', $old['trang_thai'])) $errors[] = 'Trạng thái không hợp lệ.';
        // Khóa đã có lớp đang học: không đổi số buổi (sẽ làm sai tiến độ, buổi thiếu của các lớp đó)
        if ($cur && !isset($errors['so_buoi']) && (int)$old['so_buoi'] !== (int)$cur['so_buoi']
            && ($n = q_val("SELECT COUNT(*) FROM lop_hoc WHERE khoa_hoc_id = ? AND trang_thai = 'dang_hoc'", [$id]))) {
            $errors['so_buoi'] = "Khóa học đã có $n lớp đang học, không được sửa số buổi.";
        }

        if (!$errors) {
            $ma = $old['ma'] !== '' ? $old['ma'] : ($cur['ma'] ?? next_code('khoa_hoc', 'KH-', 2));
            $vals = [$ma, $old['ten'], $old['trinh_do'] ?: null, (int)$old['so_buoi'], $fee, $old['mo_ta'] ?: null, $old['trang_thai']];
            try {
                if ($cur) {
                    q('UPDATE khoa_hoc SET ma=?, ten=?, trinh_do=?, so_buoi=?, hoc_phi=?, mo_ta=?, trang_thai=? WHERE id=?', [...$vals, $id]);
                    write_log('Sửa khóa học', $ma);
                } else {
                    q('INSERT INTO khoa_hoc (ma, ten, trinh_do, so_buoi, hoc_phi, mo_ta, trang_thai) VALUES (?,?,?,?,?,?,?)', $vals);
                    write_log('Thêm khóa học', $ma, $old['ten']);
                }
                flash('ok', "Đã lưu khóa học $ma – {$old['ten']}.");
                redirect('admin/khoahoc.php');
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                $errors['ma'] = "Mã $ma đã tồn tại.";
            }
        }
    }

    if ($action === 'del_kh' && ($id = post_int('id'))) {
        $kh = q_one('SELECT ma FROM khoa_hoc WHERE id = ?', [$id]);
        try {
            q('DELETE FROM khoa_hoc WHERE id = ?', [$id]);
            write_log('Xóa khóa học', $kh['ma'] ?? (string)$id);
            flash('ok', 'Đã xóa khóa học ' . ($kh['ma'] ?? '') . '.');
        } catch (PDOException $e) {
            if (!is_fk_blocked($e)) throw $e;
            flash('err', 'Khóa học đã có lớp nên không xóa được. Hãy chuyển sang "Tạm ngưng" để không mở lớp mới.');
        }
        redirect('admin/khoahoc.php' . qs(['form' => null, 'id' => null]));
    }

    /* ---------- Ngày nghỉ lễ ---------- */
    if ($action === 'add_nghi') {
        $ngay = post_str('ngay', 10); $ten = post_str('ten', 100);
        if (!valid_date($ngay) || $ngay < date('Y-m-d')) flash('err', 'Ngày nghỉ phải từ hôm nay trở đi.');
        elseif ($ten === '') flash('err', 'Nhập tên ngày nghỉ.');
        elseif (q_val('SELECT 1 FROM ngay_nghi WHERE ngay = ?', [$ngay])) flash('err', 'Ngày ' . fmt_date($ngay) . ' đã là ngày nghỉ.');
        else {
            $n = tx(function () use ($ngay, $ten) {
                q('INSERT INTO ngay_nghi (ngay, ten) VALUES (?, ?)', [$ngay, $ten]);
                // Buổi chưa tới giờ vào ca trong ngày nghỉ -> hủy, trở thành buổi thiếu để xếp bù
                $ids = array_column(q_all("SELECT id FROM buoi_hoc WHERE ngay = ? AND trang_thai = 'da_len_lich' AND diem_danh_chot = 0
                                           AND TIMESTAMP(ngay, gio_bat_dau) > NOW()", [$ngay]), 'id');
                if ($ids) {
                    $in = implode(',', array_map('intval', $ids));
                    q("UPDATE buoi_hoc SET trang_thai = 'da_huy', ly_do_doi = ? WHERE id IN ($in)", [mb_substr("Nghỉ lễ: $ten", 0, 255)]);
                    q("DELETE FROM diem_danh WHERE buoi_hoc_id IN ($in)");
                    close_requests("buoi_hoc_id IN ($in)", [], 'Buổi học trùng ngày nghỉ lễ đã bị hủy.');
                }
                return count($ids);
            });
            write_log('Thêm ngày nghỉ', fmt_date($ngay), $ten . ($n ? " · hủy $n buổi" : ''));
            flash('ok', 'Đã thêm ngày nghỉ ' . fmt_date($ngay) . " ($ten)." . ($n ? " $n buổi đã lên lịch trong ngày bị hủy; giáo viên xếp buổi bù." : ''));
        }
        redirect('admin/khoahoc.php');
    }
    if ($action === 'del_nghi') {
        $ngay = post_str('ngay', 10);
        if (q('DELETE FROM ngay_nghi WHERE ngay = ? AND ngay >= CURDATE()', [$ngay])->rowCount()) {
            write_log('Xóa ngày nghỉ', fmt_date($ngay));
            flash('ok', 'Đã xóa ngày nghỉ ' . fmt_date($ngay) . '. Các buổi đã hủy trước đó không tự khôi phục.');
        } else flash('err', 'Chỉ xóa được ngày nghỉ từ hôm nay trở đi.');
        redirect('admin/khoahoc.php');
    }
}

if (!is_post() && ($id = get_int('id'))) {
    if ($form === 'kh') $old = q_one('SELECT * FROM khoa_hoc WHERE id = ?', [$id]) ?? [];
    if (!$old) { flash('err', 'Không tìm thấy dữ liệu.'); redirect('admin/khoahoc.php'); }
}

/* ---------- Danh sách ---------- */
$where = ['1=1']; $params = [];
if ($q = get_str('q_kh')) { $where[] = '(k.ma LIKE ? OR k.ten LIKE ? OR k.trinh_do LIKE ?)'; array_push($params, like($q), like($q), like($q)); }
if (($tt = get_str('tt_kh')) && in_labels('khoa', $tt)) { $where[] = 'k.trang_thai = ?'; $params[] = $tt; }
$khRows = q_all("SELECT k.*, (SELECT COUNT(*) FROM lop_hoc l WHERE l.khoa_hoc_id = k.id AND l.trang_thai IN ('cho_lich','dang_hoc')) so_lop
                 FROM khoa_hoc k WHERE " . implode(' AND ', $where) . ' ORDER BY k.ma', $params);

$where = ['1=1']; $params = [];
if ($q = get_str('q_ph')) { $where[] = 'p.ten LIKE ?'; $params[] = like($q); }
$phRows = q_all("SELECT p.*, (SELECT COUNT(*) FROM buoi_hoc b WHERE b.phong_hoc_id = p.id AND b.ngay >= CURDATE() AND b.trang_thai = 'da_len_lich') sap_toi
                 FROM phong_hoc p WHERE " . implode(' AND ', $where) . ' ORDER BY p.ten', $params);

$v = fn($k, $d = '') => $old[$k] ?? $d;
$err = fn($k) => $errors[$k] ?? null;
$back = e(url('admin/khoahoc.php') . qs(['form' => null, 'id' => null]));
$generalErrors = errors_html(array_filter($errors, 'is_int', ARRAY_FILTER_USE_KEY));

render_header('Khóa học & phòng học', 'admin/khoahoc.php');
echo page_head('Khóa học & phòng học', 'Danh mục dùng chung khi mở lớp và xếp lịch.');

if ($form === 'kh') {
    $isEdit = !empty($old['id']);
    $locked = $isEdit ? (int)q_val("SELECT COUNT(*) FROM lop_hoc WHERE khoa_hoc_id = ? AND trang_thai = 'dang_hoc'", [$old['id']]) : 0;
    $waiting = $isEdit ? (int)q_val("SELECT COUNT(*) FROM lop_hoc WHERE khoa_hoc_id = ? AND trang_thai = 'cho_lich'", [$old['id']]) : 0;
    echo panel($isEdit ? 'Sửa khóa học ' . $v('ma') : 'Thêm khóa học', $generalErrors
        . '<form method="post" class="form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="save_kh"><input type="hidden" name="id" value="' . e($v('id')) . '">'
        . input_field('ma', 'Mã khóa học', $v('ma'), ['err' => $err('ma'), 'hint' => $isEdit ? '' : 'Để trống để hệ thống tự cấp mã.'])
        . input_field('ten', 'Tên khóa', $v('ten'), ['required' => true, 'err' => $err('ten')])
        . input_field('trinh_do', 'Trình độ', $v('trinh_do'), ['hint' => 'vd: 5.0 – 5.5, A2 – B1'])
        . input_field('so_buoi', 'Số buổi', $v('so_buoi'), ['type' => 'number', 'required' => true, 'err' => $err('so_buoi'),
            'attrs' => ' min="1"' . ($locked ? ' readonly' : ''),
            'hint' => $locked ? "Khóa đã có $locked lớp đang học: không sửa được số buổi."
                     : ($waiting ? "Có $waiting lớp chờ khai giảng: sau khi đổi số buổi, dùng \"Dời khai giảng / đổi lịch\" để lớp tạo lại đủ buổi." : '')])
        . input_field('hoc_phi', 'Học phí (đồng)', $v('hoc_phi'), ['type' => 'number', 'required' => true, 'err' => $err('hoc_phi'), 'attrs' => ' min="0" step="1000"'])
        . select_field('trang_thai', 'Trạng thái', LABELS['khoa'], $v('trang_thai', 'dang_mo'))
        . input_field('mo_ta', 'Mô tả', $v('mo_ta'), ['type' => 'textarea', 'full' => true])
        . '<div class="full"><button class="btn" type="submit">Lưu khóa học</button> <a class="btn ghost" href="' . $back . '">Hủy</a>'
        . ' <span class="note">Khóa "Tạm ngưng" không mở được lớp mới; các lớp đang học không bị ảnh hưởng.</span></div></form>');
}

$actions = fn($f, $r, $label) => '<a class="btn sm ghost" href="' . e(qs(['form' => $f, 'id' => $r['id']])) . '">Sửa</a> '
    . action_button("del_$f", ['id' => $r['id']], 'Xóa', 'btn sm ghost', "Xóa $label? Chỉ xóa được khi chưa được sử dụng.");

echo panel('Khóa học',
    filter_bar('kh', LABELS['khoa'], 'Mã, tên, trình độ...', 'Thêm khóa học', qs(['form' => 'kh', 'id' => null]))
    . table(['Mã', 'Tên khóa', 'Trình độ', 'Số buổi', 'Học phí', 'Lớp đang mở', 'Trạng thái', ''], array_map(fn($r) => [
        e($r['ma']), e($r['ten']), e($r['trinh_do'] ?? '—'), e($r['so_buoi']), e(number_format((float)$r['hoc_phi'], 0, ',', '.')),
        e($r['so_lop']), status_tag('khoa', $r['trang_thai']), $actions('kh', $r, 'khóa học ' . $r['ma']),
    ], $khRows), 'Không có khóa học phù hợp.'));

echo panel('Phòng học (cố định 4 phòng)',
    '<p class="note">Trung tâm có 4 phòng cố định với sức chứa cố định; sĩ số tối đa của lớp bằng sức chứa phòng của lớp.</p>'
    . table(['Phòng', 'Sức chứa', 'Buổi sắp tới'], array_map(fn($r) => [
        e($r['ten']), e($r['suc_chua']), e($r['sap_toi']),
    ], $phRows), 'Không có phòng phù hợp.'));

$holidays = q_all("SELECT n.*, (SELECT COUNT(*) FROM buoi_hoc b WHERE b.ngay = n.ngay AND b.trang_thai = 'da_huy') huy
                   FROM ngay_nghi n WHERE n.ngay >= CURDATE() - INTERVAL 30 DAY ORDER BY n.ngay");
echo panel('Ngày nghỉ lễ',
    '<p class="note">Không xếp buổi học vào ngày nghỉ (mở lớp, đổi lịch, học bù đều bỏ qua ngày này). Thêm ngày nghỉ thì các buổi đã lên lịch trong ngày bị hủy và trở thành buổi thiếu để giáo viên xếp bù.</p>'
    . '<form method="post" class="tools">' . csrf_field() . '<input type="hidden" name="action" value="add_nghi">'
    . '<input type="date" name="ngay" required min="' . date('Y-m-d') . '" aria-label="Ngày nghỉ" style="width:auto">'
    . '<input name="ten" required maxlength="100" placeholder="Tên ngày nghỉ, vd: Giỗ Tổ Hùng Vương" aria-label="Tên ngày nghỉ" style="width:280px">'
    . '<button class="btn" type="submit" onclick="return confirm(\'Các buổi đã lên lịch trong ngày này sẽ bị hủy. Tiếp tục?\')">Thêm ngày nghỉ</button></form>'
    . table(['Ngày', 'Tên', 'Buổi đã hủy trong ngày', ''], array_map(fn($r) => [
        e(thu_ngay($r['ngay']) . '/' . substr($r['ngay'], 0, 4)), e($r['ten']), e($r['huy']),
        $r['ngay'] >= date('Y-m-d') ? action_button('del_nghi', ['ngay' => $r['ngay']], 'Xóa', 'btn sm ghost', 'Xóa ngày nghỉ ' . fmt_date($r['ngay']) . '?') : '',
    ], $holidays), 'Chưa có ngày nghỉ.'));

render_footer();
