<?php
// Đổi lịch & học bù cho lớp mình phụ trách. Lịch cố định do quản trị viên đặt khi mở lớp;
// ở đây giáo viên xếp buổi bù cho buổi đã hủy (tổng số buổi không vượt số buổi của khóa học) và gửi đề nghị đổi buổi
// (quản trị viên duyệt mới áp dụng; chỉ với lớp chưa khai giảng – lớp đã khai giảng không được đổi lịch). Muốn nghỉ một buổi thì gửi báo nghỉ ở trang Lịch dạy. Mọi buổi theo ca cố định,
// được kiểm tra trùng lớp, phòng, giáo viên, học sinh và ngày nghỉ lễ.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

$classes = my_class_options($gv);
$lopId = get_int('lop') ?? post_int('lop') ?? (array_key_first($classes) ?: null);
$lop = my_class($lopId, $gv);
$errors = [];
$old = ['ngay' => date('Y-m-d'), 'lap_den' => '', 'thu' => [], 'ca' => null, 'phong' => null, 'noi_dung' => ''];
$editErr = [];

/** Buổi thuộc lớp mình phụ trách, còn đổi được. */
function editable_session(?int $id, int $gv): array
{
    $b = $id ? q_one("SELECT b.*, l.ma ma_lop FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                      WHERE b.id = ? AND l.giao_vien_id = ? AND l.trang_thai IN ('cho_lich','dang_hoc')", [$id, $gv]) : null;
    if (!$b) throw new DomainException('Không tìm thấy buổi học thuộc lớp bạn phụ trách.');
    if (class_started(q_one('SELECT trang_thai, ngay_bat_dau FROM lop_hoc WHERE id = ?', [$b['lop_hoc_id']]))) {
        throw new DomainException("Lớp {$b['ma_lop']} đã khai giảng, không được đổi lịch. Muốn nghỉ buổi này hãy gửi báo nghỉ ở trang Lịch dạy rồi xếp buổi bù.");
    }
    if ($b['trang_thai'] !== 'da_len_lich' || $b['ngay'] . ' ' . fmt_time($b['gio_bat_dau']) <= date('Y-m-d H:i')) throw new DomainException('Chỉ đổi được buổi chưa tới giờ vào ca.');
    if (q_val("SELECT 1 FROM de_nghi WHERE buoi_hoc_id = ? AND loai IN ('doi_buoi','bao_nghi') AND trang_thai = 'cho_xu_ly'", [$b['id']])) {
        throw new DomainException('Buổi ' . session_text($b) . ' đang có đề nghị chờ quản trị viên xử lý.');
    }
    if (q_val('SELECT 1 FROM diem_danh WHERE buoi_hoc_id = ? LIMIT 1', [$b['id']])) throw new DomainException('Buổi đã có điểm danh, không đổi được.');
    return $b;
}

if (is_post()) {
    csrf_check();
    $action = post_str('action');
    if (!$lop) { flash('err', 'Lớp không thuộc phạm vi bạn phụ trách.'); redirect('giaovien/lichhoc.php'); }
    $back = 'giaovien/lichhoc.php?lop=' . $lop['id'];
    if ($lop['trang_thai'] === 'cho_lich' && $lop['ngay_bat_dau'] && $lop['ngay_bat_dau'] < date('Y-m-d')) {
        flash('err', "Lớp {$lop['ma']} đã quá ngày khai giảng mà chưa khai giảng; quản trị viên cần dời lịch khai giảng trước.");
        redirect($back);
    }

    /* ---------- Thêm buổi (một buổi hoặc lặp theo tuần) ---------- */
    if ($action === 'add') {
        $old = [
            'ngay' => post_str('ngay', 10), 'lap_den' => post_str('lap_den', 10),
            'thu' => array_values(array_intersect(array_map('intval', (array)($_POST['thu'] ?? [])), [1, 2, 3, 4, 5, 6, 7])),
            'ca' => post_int('ca'), 'phong' => post_int('phong'), 'noi_dung' => post_str('noi_dung', 255),
        ];
        [$old['gio_bat_dau'], $old['gio_ket_thuc']] = CA_HOC[$old['ca'] ?? 0] ?? ['', ''];
        if (!isset(CA_HOC[$old['ca'] ?? 0])) $errors[] = 'Chọn ca học.';
        $dates = [];
        if (!valid_date($old['ngay'])) $errors[] = 'Ngày bắt đầu không hợp lệ.';
        elseif ($old['lap_den'] === '') $dates = [$old['ngay']];
        elseif (!valid_date($old['lap_den']) || $old['lap_den'] < $old['ngay']) $errors[] = 'Ngày "lặp đến" phải sau ngày bắt đầu.';
        elseif ((strtotime($old['lap_den']) - strtotime($old['ngay'])) / 86400 > 366) $errors[] = 'Chỉ lập lịch lặp tối đa 1 năm mỗi lần.';
        else {
            $days = $old['thu'] ?: [(int)date('N', strtotime($old['ngay']))];
            for ($t = strtotime($old['ngay']); $t <= strtotime($old['lap_den']); $t += 86400) {
                if (in_array((int)date('N', $t), $days, true)) $dates[] = date('Y-m-d', $t);
            }
            if (!$dates) $errors[] = 'Không có ngày nào khớp các thứ đã chọn.';
        }
        if (!$old['phong']) $errors[] = 'Chọn phòng học.';
        if (count($dates) > 100) $errors[] = 'Tối đa 100 buổi mỗi lần lập lịch.';

        // Chỉ thêm buổi bù cho buổi đã hủy: tổng số buổi không vượt số buổi của khóa học.
        // Buổi bù được xếp cả sau ngày kết thúc dự kiến (ngày kết thúc của lớp lùi theo).
        $soBuoi = (int)q_val('SELECT so_buoi FROM khoa_hoc WHERE id = ?', [$lop['khoa_hoc_id']]);
        $hienCo = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy'", [$lop['id']]);
        if ($dates && $hienCo + count($dates) > $soBuoi) {
            $thieu = max(0, $soBuoi - $hienCo);
            $errors[] = "Lớp đang có $hienCo/$soBuoi buổi của khóa học" . ($thieu ? ", chỉ thêm được tối đa $thieu buổi bù." : ', không cần thêm buổi. Muốn đổi một buổi, dùng nút "Xin đổi".');
        }
        $lopCheck = ['ngay_ket_thuc' => null] + $lop;
        $seats = max(1, class_size((int)$lop['id']));
        if (!$errors) {
            foreach ($dates as $d) {
                $errors = array_merge($errors, check_session($lopCheck, $gv, $old['phong'], $d, $old['gio_bat_dau'], $old['gio_ket_thuc'], null, $seats));
                if (count($errors) >= 8) { $errors[] = 'Còn các buổi khác có thể bị trùng. Hãy điều chỉnh rồi thử lại.'; break; }
            }
        }
        if (!$errors) {
            tx(function () use ($dates, $lop, $gv, $old, $u) {
                foreach ($dates as $d) {
                    q('INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by) VALUES (?,?,?,?,?,?,?,?)',
                        [$lop['id'], $gv, $old['phong'], $d, $old['gio_bat_dau'], $old['gio_ket_thuc'], $old['noi_dung'] ?: null, $u['id']]);
                }
                // Buổi bù sau ngày kết thúc dự kiến thì lùi ngày kết thúc của lớp
                q("UPDATE lop_hoc SET ngay_ket_thuc = GREATEST(COALESCE(ngay_ket_thuc, ?), ?) WHERE id = ?", [end($dates), end($dates), $lop['id']]);
                refresh_class_status((int)$lop['id']);
            });
            write_log('Thêm buổi học', $lop['ma'], count($dates) . ' buổi · ' . fmt_date($dates[0]) . ' → ' . fmt_date(end($dates)) . " · {$old['gio_bat_dau']}–{$old['gio_ket_thuc']}");
            $st = q_val('SELECT trang_thai FROM lop_hoc WHERE id = ?', [$lop['id']]);
            flash('ok', 'Đã thêm ' . count($dates) . " buổi cho lớp {$lop['ma']}."
                . ($lop['trang_thai'] === 'cho_lich' && $st === 'dang_hoc' ? ' Lớp đã chuyển sang "Đang học".' : '')
                . ($st === 'cho_lich' ? ' Lớp vẫn "Chờ khai giảng" vì chưa đủ sĩ số tối thiểu.' : ''));
            redirect($back . '&tuan=' . $dates[0]);
        }
    }

    /* ---------- Xin đổi buổi: gửi đề nghị, quản trị viên duyệt mới áp dụng ---------- */
    if ($action === 'edit') {
        try {
            $b = editable_session(post_int('buoi'), $gv);
            $ngay = post_str('ngay', 10);
            $ca = post_int('ca') ?? 0;
            [$s, $e] = CA_HOC[$ca] ?? ['', ''];
            if ($s === '') $editErr[] = 'Chọn ca học.';
            $phong = post_int('phong') ?? 0; $reason = post_str('ly_do', 255);
            if ($reason === '') $editErr[] = 'Nhập lý do đổi lịch.';
            if ($s !== '' && $ngay === $b['ngay'] && $s === fmt_time($b['gio_bat_dau']) && $phong === (int)$b['phong_hoc_id']) $editErr[] = 'Lịch mới trùng lịch hiện tại.';
            // Kiểm tra ngay khi gửi (quản trị viên kiểm tra lại khi duyệt); phòng cần đủ chỗ cho sĩ số thực tế
            if ($s !== '' && !$editErr) {
                $editErr = check_session(['ngay_ket_thuc' => null] + $lop, (int)$b['giao_vien_id'], $phong, $ngay, $s, $e, (int)$b['id'], max(1, class_size((int)$lop['id'])));
            }
            if (!$editErr) {
                q("INSERT INTO de_nghi (tai_khoan_id, loai, buoi_hoc_id, ngay_moi, ca_moi, phong_moi, noi_dung) VALUES (?, 'doi_buoi', ?, ?, ?, ?, ?)",
                    [$u['id'], $b['id'], $ngay, $ca, $phong, $reason]);
                write_log('Gửi đề nghị đổi buổi', $b['ma_lop'], session_text($b) . ' → ' . thu_ngay($ngay) . " {$s}–{$e} · $reason");
                flash('ok', 'Đã gửi đề nghị đổi buổi ' . session_text($b) . ' sang ' . thu_ngay($ngay) . " {$s}–{$e}. Lịch chỉ thay đổi khi quản trị viên duyệt.");
                redirect($back);
            }
        } catch (DomainException $ex) {
            flash('err', $ex->getMessage());
            redirect($back);
        }
    }
}

/* ---------- Giao diện ---------- */
render_header('Đổi lịch & học bù', 'giaovien/lichhoc.php');
echo page_head('Đổi lịch & học bù', 'Lịch cố định do quản trị viên đặt khi mở lớp. Ở đây bạn xếp buổi bù cho buổi đã hủy và gửi đề nghị đổi buổi (quản trị viên duyệt mới áp dụng). Muốn nghỉ một buổi, gửi báo nghỉ ở trang Lịch dạy.');

if (!$classes) {
    echo panel('Chưa có lớp', '<p class="empty">Bạn chưa được phân công lớp nào đang mở.</p>');
    render_footer();
    exit;
}
if (!$lop) { echo '<div class="alert err">Lớp không thuộc phạm vi bạn phụ trách.</div>'; $lop = my_class(array_key_first($classes), $gv); }

// Chọn lớp
echo '<form class="tools" method="get"><select name="lop" aria-label="Chọn lớp" onchange="this.form.submit()">';
foreach ($classes as $id => $t) echo '<option value="' . e($id) . '"' . ((int)$id === (int)$lop['id'] ? ' selected' : '') . '>' . e($t) . '</option>';
echo '</select><noscript><button class="btn ghost">Xem</button></noscript></form>';

$size = class_size((int)$lop['id']);
$count = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy'", [$lop['id']]);
$rooms = room_options();

// Form sửa buổi
if (($sua = get_int('sua') ?? post_int('buoi')) && ($b = q_one("SELECT * FROM buoi_hoc WHERE id = ? AND lop_hoc_id = ?", [$sua, $lop['id']]))
    && (get_int('sua') || $editErr)) {
    $src = is_post() ? $_POST : $b;
    $val = fn($k) => is_post() ? post_str($k, 255) : (in_array($k, ['gio_bat_dau', 'gio_ket_thuc'], true) ? fmt_time($b[$k]) : ($b[$k] ?? ''));
    echo panel('Xin đổi buổi ' . session_text($b), errors_html($editErr)
        . '<p class="note">Đề nghị được gửi tới quản trị viên; lịch chỉ thay đổi khi được duyệt.</p>'
        . '<form method="post" class="form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="edit"><input type="hidden" name="lop" value="' . e($lop['id']) . '"><input type="hidden" name="buoi" value="' . e($b['id']) . '">'
        . input_field('ngay', 'Ngày học mới', $val('ngay'), ['type' => 'date', 'required' => true, 'attrs' => ' min="' . date('Y-m-d') . '"'])
        . select_field('phong', 'Phòng', $rooms, is_post() ? post_int('phong') : $b['phong_hoc_id'])
        . select_field('ca', 'Ca học', ca_options(), is_post() ? post_int('ca') : ca_of($b['gio_bat_dau']), ['placeholder' => '— Chọn ca —'])
        . input_field('ly_do', 'Lý do đổi', is_post() ? post_str('ly_do') : '', ['required' => true])
        . '<div class="full"><button class="btn" type="submit">Gửi đề nghị đổi</button> <a class="btn ghost" href="?lop=' . e($lop['id']) . '">Hủy</a></div></form>');
}

// Form thêm buổi
$thuLabels = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];
$thuBoxes = '<div class="full"><label>Lặp vào các thứ <span class="note" style="font-weight:400">(chỉ dùng khi có "lặp đến"; bỏ trống = cùng thứ với ngày bắt đầu)</span></label><div class="tools" style="margin:0">';
foreach ($thuLabels as $k => $t) {
    $thuBoxes .= '<label style="font-weight:500;margin:0"><input type="checkbox" name="thu[]" value="' . $k . '" style="width:auto"' . (in_array($k, $old['thu'], true) ? ' checked' : '') . '> ' . $t . '</label>';
}
$thuBoxes .= '</div></div>';

$soBuoi = (int)q_val('SELECT so_buoi FROM khoa_hoc WHERE id = ?', [$lop['khoa_hoc_id']]);
$owed = max(0, $soBuoi - $count);
echo panel("Thêm buổi bù · lớp {$lop['ma']} – {$lop['ten']} · $count/$soBuoi buổi",
    ($owed ? '<div class="alert err">Lớp thiếu <b>' . $owed . '</b> buổi so với khóa học (buổi đã hủy). Hãy xếp buổi bù; buổi bù được xếp cả sau ngày kết thúc dự kiến.</div>'
           : '<p class="note">Lớp đã đủ số buổi của khóa học: chỉ thêm được buổi khi có buổi bị hủy.</p>')
    . ($lop['ca_hoc'] ? '<p class="note">Lịch cố định: <b>' . e(thu_text($lop['thu_hoc']) . ' · ' . ca_label((int)$lop['ca_hoc'])) . '</b></p>' : '')
    . '<p class="note">Sĩ số ' . $size . '/' . (int)$lop['si_so_toi_da'] . ' (tối thiểu ' . (int)$lop['si_so_toi_thieu'] . ') · '
    . status_tag('lop', $lop['trang_thai']) . ($lop['ngay_bat_dau'] ? ' · ' . fmt_date($lop['ngay_bat_dau']) . ' – ' . fmt_date($lop['ngay_ket_thuc']) : '') . '</p>'
    . errors_html($errors)
    . '<form method="post" class="form" novalidate>' . csrf_field()
    . '<input type="hidden" name="action" value="add"><input type="hidden" name="lop" value="' . e($lop['id']) . '">'
    . input_field('ngay', 'Ngày học (bắt đầu)', $old['ngay'], ['type' => 'date', 'required' => true, 'attrs' => ' min="' . date('Y-m-d') . '"'])
    . input_field('lap_den', 'Lặp hằng tuần đến ngày', $old['lap_den'], ['type' => 'date', 'hint' => 'Bỏ trống nếu chỉ thêm một buổi.'])
    . $thuBoxes
    . select_field('phong', 'Phòng', $rooms, $old['phong'], ['placeholder' => '— Chọn phòng —'])
    . input_field('noi_dung', 'Nội dung buổi học', $old['noi_dung'], ['hint' => 'Không bắt buộc, vd: Writing Task 1'])
    . select_field('ca', 'Ca học', ca_options(), $old['ca'] ?? ($lop['ca_hoc'] ?? null), ['placeholder' => '— Chọn ca —'])
    . '<div class="full"><button class="btn" type="submit">Thêm buổi học</button></div></form>');

// Lịch tuần của lớp
$tuan = get_str('tuan');
$mon = week_monday(valid_date($tuan) ? $tuan : null);
$sat = date('Y-m-d', strtotime("$mon +6 day"));
$week = q_all("SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ten ten_lop, p.ten ten_phong FROM buoi_hoc b
               JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id
               WHERE b.lop_hoc_id = ? AND b.ngay BETWEEN ? AND ? AND b.trang_thai <> 'da_huy'", [$lop['id'], $mon, $sat]);
$nav = '<div class="tools">'
    . '<a class="btn sm ghost" href="?lop=' . $lop['id'] . '&tuan=' . date('Y-m-d', strtotime("$mon -7 day")) . '">← Tuần trước</a>'
    . '<a class="btn sm ghost" href="?lop=' . $lop['id'] . '">Tuần này</a>'
    . '<a class="btn sm ghost" href="?lop=' . $lop['id'] . '&tuan=' . date('Y-m-d', strtotime("$mon +7 day")) . '">Tuần sau →</a></div>';
echo panel('Lịch tuần ' . date('d/m', strtotime($mon)) . ' – ' . date('d/m', strtotime($sat)), $nav . week_grid($week, $mon));

// Buổi sắp tới
$upcoming = q_all("SELECT b.*, p.ten ten_phong,
                          (SELECT n.loai FROM de_nghi n WHERE n.buoi_hoc_id = b.id AND n.loai IN ('doi_buoi','bao_nghi') AND n.trang_thai = 'cho_xu_ly' LIMIT 1) dang_xin
                   FROM buoi_hoc b JOIN phong_hoc p ON p.id = b.phong_hoc_id
                   WHERE b.lop_hoc_id = ? AND b.ngay >= CURDATE() ORDER BY b.ngay, b.gio_bat_dau LIMIT 40", [$lop['id']]);
echo panel('Buổi sắp tới', (class_started($lop) ? '<p class="note">Lớp đã khai giảng nên không đổi lịch các buổi được.</p>' : '')
    . '<p class="note">Muốn nghỉ một buổi: gửi báo nghỉ ở trang <a href="' . e(url('giaovien/index.php')) . '">Lịch dạy</a>; quản trị viên duyệt thì buổi bị hủy và bạn xếp buổi bù ở đây.</p>'
    . table(['Ngày', 'Giờ', 'Phòng', 'Nội dung', 'Trạng thái', 'Thao tác'], array_map(function ($b) use ($lop, $gv) {
    $act = '';
    if ($b['dang_xin']) $act = tag(label('dn_loai', $b['dang_xin']) . ' đang chờ duyệt', 'y');
    elseif (!class_started($lop) && $b['trang_thai'] === 'da_len_lich' && $b['ngay'] . ' ' . fmt_time($b['gio_bat_dau']) > date('Y-m-d H:i')) {
        $act = '<a class="btn sm ghost" href="?lop=' . $lop['id'] . '&sua=' . $b['id'] . '">Xin đổi</a>';
    }
    return [e(thu_ngay($b['ngay'])), e(fmt_time($b['gio_bat_dau']) . '–' . fmt_time($b['gio_ket_thuc'])), e($b['ten_phong']),
        e($b['noi_dung'] ?? '—'),
        status_tag('buoi', $b['trang_thai']) . ($b['ly_do_doi'] ? '<br><span class="note">' . e($b['ly_do_doi']) . '</span>' : ''), $act];
}, $upcoming), 'Chưa có buổi học sắp tới.'));

render_footer();
