<?php
// Bài giảng (đường dẫn video/tài liệu theo buổi đã học) và bài tập (giao, xem bài nộp, chấm điểm).
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

$classes = my_class_options($gv);
$errors = ['bg' => [], 'bt' => [], 'cham' => []];
$old = ['buoi' => null, 'tieu_de' => '', 'mo_ta' => '', 'lop' => null, 'bt_tieu_de' => '', 'bt_mo_ta' => '', 'han_nop' => date('Y-m-d\T23:59', strtotime('+7 day')), 'bt_buoi' => null];

/** Bài tập thuộc lớp giáo viên phụ trách. */
function my_assignment(?int $id, int $gv): ?array
{
    return $id ? q_one('SELECT bt.*, l.ma ma_lop, l.ten ten_lop FROM bai_tap bt JOIN lop_hoc l ON l.id = bt.lop_hoc_id
                        WHERE bt.id = ? AND l.giao_vien_id = ?', [$id, $gv]) : null;
}

if (is_post()) {
    csrf_check();
    $action = post_str('action');

    if ($action === 'lecture') {
        $old = array_merge($old, ['buoi' => post_int('buoi'), 'tieu_de' => post_str('tieu_de', 200), 'mo_ta' => post_str('mo_ta', 2000)]);
        $b = $old['buoi'] ? q_one("SELECT b.*, l.ma ma_lop FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                                    WHERE b.id = ? AND b.giao_vien_id = ? AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW() AND b.trang_thai <> 'da_huy'", [$old['buoi'], $gv]) : null;
        if (!$b) $errors['bg'][] = 'Chọn buổi học bạn đã dạy.';
        if ($old['tieu_de'] === '') $errors['bg'][] = 'Nhập tiêu đề bài giảng.';
        $f = $_FILES['tep'] ?? null;
        [$upErr, $ext] = check_upload(is_array($f) ? $f : null, LECTURE_TYPES, LECTURE_MAX);
        if ($upErr) $errors['bg'][] = $upErr;
        if (!$errors['bg']) {
            $saved = store_upload($f, $ext);
            if (!$saved) $errors['bg'][] = 'Không lưu được tệp trên máy chủ.';
        }
        if (!$errors['bg']) {
            try {
                q('INSERT INTO bai_giang (buoi_hoc_id, tieu_de, tep_luu, ten_tep_goc, kich_thuoc, mo_ta, giao_vien_id) VALUES (?,?,?,?,?,?,?)',
                    [$b['id'], $old['tieu_de'], $saved[0], $saved[1], $f['size'], $old['mo_ta'] ?: null, $gv]);
            } catch (Throwable $ex) {
                @unlink(APP_ROOT . '/uploads/' . $saved[0]);
                throw $ex;
            }
            write_log('Gửi bài giảng', $b['ma_lop'], $old['tieu_de'] . ' · ' . $saved[1]);
            flash('ok', 'Đã gửi bài giảng "' . $old['tieu_de'] . '". Học sinh của lớp đã xem được.');
            redirect('giaovien/baigiang.php');
        }
    }

    if ($action === 'del_lecture' && ($id = post_int('id'))) {
        $g = q_one('SELECT g.tieu_de, g.tep_luu, l.ma FROM bai_giang g JOIN buoi_hoc b ON b.id = g.buoi_hoc_id JOIN lop_hoc l ON l.id = b.lop_hoc_id
                    WHERE g.id = ? AND g.giao_vien_id = ?', [$id, $gv]);
        $n = q('DELETE FROM bai_giang WHERE id = ? AND giao_vien_id = ?', [$id, $gv])->rowCount();
        if ($n && $g['tep_luu']) @unlink(APP_ROOT . '/uploads/' . basename($g['tep_luu']));
        if ($n) write_log('Xóa bài giảng', $g['ma'], $g['tieu_de']);
        flash($n ? 'ok' : 'err', $n ? 'Đã xóa bài giảng.' : 'Không xóa được bài giảng này.');
        redirect('giaovien/baigiang.php');
    }

    if ($action === 'assign') {
        $old = array_merge($old, ['lop' => post_int('lop'), 'bt_tieu_de' => post_str('bt_tieu_de', 200), 'bt_mo_ta' => post_str('bt_mo_ta', 5000),
                                  'han_nop' => post_str('han_nop', 16), 'bt_buoi' => post_int('bt_buoi')]);
        $lop = my_class($old['lop'], $gv);
        if (!$lop) $errors['bt'][] = 'Chọn lớp bạn phụ trách.';
        if ($old['bt_tieu_de'] === '') $errors['bt'][] = 'Nhập tiêu đề bài tập.';
        $due = DateTime::createFromFormat('Y-m-d\TH:i', $old['han_nop']);
        if (!$due) $errors['bt'][] = 'Hạn nộp không hợp lệ.';
        elseif ($due->getTimestamp() <= time()) $errors['bt'][] = 'Hạn nộp phải ở tương lai.';
        elseif ($lop && $lop['ngay_ket_thuc'] && $due->format('Y-m-d') > $lop['ngay_ket_thuc']) {
            $errors['bt'][] = 'Hạn nộp không được sau ngày kết thúc của lớp (' . fmt_date($lop['ngay_ket_thuc']) . ').';
        }
        if ($lop && $old['bt_buoi'] && !q_val('SELECT 1 FROM buoi_hoc WHERE id = ? AND lop_hoc_id = ?', [$old['bt_buoi'], $lop['id']])) $errors['bt'][] = 'Buổi học không thuộc lớp đã chọn.';
        if (!$errors['bt']) {
            q('INSERT INTO bai_tap (lop_hoc_id, buoi_hoc_id, tieu_de, mo_ta, han_nop, giao_vien_id) VALUES (?,?,?,?,?,?)',
                [$lop['id'], $old['bt_buoi'], $old['bt_tieu_de'], $old['bt_mo_ta'] ?: null, $due->format('Y-m-d H:i:00'), $gv]);
            $id = db()->lastInsertId();
            write_log('Giao bài tập', $lop['ma'], $old['bt_tieu_de']);
            flash('ok', "Đã giao bài tập \"{$old['bt_tieu_de']}\" cho lớp {$lop['ma']}.");
            redirect('giaovien/baigiang.php?bt=' . $id);
        }
    }

    if ($action === 'grade' && ($bt = my_assignment(post_int('bt'), $gv))) {
        $in = (array)($_POST['g'] ?? []);
        $subs = q_all('SELECT id FROM bai_nop WHERE bai_tap_id = ?', [$bt['id']]);
        $updates = [];
        foreach ($subs as $s) {
            $row = (array)($in[$s['id']] ?? []);
            $raw = str_replace(',', '.', trim((string)($row['diem'] ?? '')));
            if ($raw !== '' && (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 10)) { $errors['cham'][] = 'Điểm bài tập từ 0 đến 10.'; break; }
            $updates[] = [$raw === '' ? null : round((float)$raw, 1), mb_substr(trim((string)($row['nhan_xet'] ?? '')), 0, 500) ?: null, $s['id']];
        }
        if (!$errors['cham']) {
            tx(function () use ($updates) {
                foreach ($updates as [$d, $nx, $id]) {
                    q('UPDATE bai_nop SET diem = ?, nhan_xet = ?, cham_luc = IF(? IS NULL, NULL, COALESCE(cham_luc, NOW())) WHERE id = ?', [$d, $nx, $d, $id]);
                }
            });
            write_log('Chấm bài tập', $bt['ma_lop'], $bt['tieu_de'] . ' · ' . count(array_filter($updates, fn($x) => $x[0] !== null)) . '/' . count($updates) . ' bài có điểm');
            flash('ok', 'Đã lưu điểm bài tập.');
            redirect('giaovien/baigiang.php?bt=' . $bt['id']);
        }
    }
}

/* ---------- Dữ liệu ---------- */
// Mọi buổi đã dạy (đã tới giờ vào ca) của các lớp còn phụ trách, nhóm theo lớp → tuần học → buổi (mới nhất lên trước)
$sessionOpts = session_week_options("b.giao_vien_id = ? AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW() AND b.trang_thai <> 'da_huy'
                                     AND b.lop_hoc_id IN (SELECT id FROM lop_hoc WHERE trang_thai IN ('cho_lich','dang_hoc'))", [$gv], true);

$lectures = q_all("SELECT g.*, b.ngay, l.ma ma_lop FROM bai_giang g JOIN buoi_hoc b ON b.id = g.buoi_hoc_id JOIN lop_hoc l ON l.id = b.lop_hoc_id
                   WHERE g.giao_vien_id = ? ORDER BY g.created_at DESC LIMIT 15", [$gv]);

$assignments = q_all("SELECT bt.*, l.ma ma_lop,
                             (SELECT COUNT(*) FROM bai_nop n WHERE n.bai_tap_id = bt.id) da_nop,
                             (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = bt.lop_hoc_id AND d.trang_thai = 'hieu_luc') si_so
                      FROM bai_tap bt JOIN lop_hoc l ON l.id = bt.lop_hoc_id
                      WHERE l.giao_vien_id = ? ORDER BY bt.han_nop DESC LIMIT 30", [$gv]);
$bt = my_assignment(get_int('bt') ?? post_int('bt') ?? ($assignments[0]['id'] ?? null), $gv);

// Buổi sắp tới của lớp phụ trách, để gắn bài tập
$classSessions = session_week_options("b.lop_hoc_id IN (SELECT id FROM lop_hoc WHERE giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc')) AND b.trang_thai <> 'da_huy'", [$gv]);

render_header('Bài giảng & bài tập', 'giaovien/baigiang.php');
echo page_head('Bài giảng & bài tập', 'Gửi bài giảng sau buổi học, giao bài tập và chấm bài học sinh nộp.');

echo '<div class="cols">';
echo panel('Gửi bài giảng online', errors_html($errors['bg'])
    . ($sessionOpts ? '<form method="post" enctype="multipart/form-data" class="form" style="border:0;padding:0;grid-template-columns:1fr" novalidate>' . csrf_field()
    . '<input type="hidden" name="action" value="lecture"><input type="hidden" name="MAX_FILE_SIZE" value="' . LECTURE_MAX . '">'
    . select_field('buoi', 'Buổi học', $sessionOpts, $old['buoi'], ['placeholder' => '— Chọn buổi đã dạy —', 'groups' => true])
    . input_field('tieu_de', 'Tiêu đề', $old['tieu_de'], ['required' => true, 'attrs' => ' maxlength="200"'])
    . '<div><label for="f_tep">Tệp bài giảng <span aria-hidden="true" style="color:var(--red)">*</span></label>'
    . '<input id="f_tep" type="file" name="tep" accept=".pdf,.doc,.docx,.ppt,.pptx" required>'
    . '<small class="note">PDF, Word hoặc PowerPoint, tối đa ' . (LECTURE_MAX / 1048576) . ' MB.</small></div>'
    . input_field('mo_ta', 'Ghi chú', $old['mo_ta'], ['type' => 'textarea'])
    . '<div><button class="btn" type="submit">Gửi bài giảng</button></div></form>'
    : '<p class="empty">Chưa có buổi đã dạy ở lớp đang phụ trách.</p>'));

echo panel('Giao bài tập', errors_html($errors['bt'])
    . ($classes ? '<form method="post" class="form" style="border:0;padding:0;grid-template-columns:1fr" novalidate>' . csrf_field()
    . '<input type="hidden" name="action" value="assign">'
    . select_field('lop', 'Lớp', $classes, $old['lop'], ['placeholder' => '— Chọn lớp —'])
    . select_field('bt_buoi', 'Gắn với buổi (không bắt buộc)', $classSessions, $old['bt_buoi'], ['placeholder' => '— Không gắn buổi —', 'groups' => true])
    . input_field('bt_tieu_de', 'Tiêu đề', $old['bt_tieu_de'], ['required' => true, 'attrs' => ' maxlength="200"'])
    . input_field('bt_mo_ta', 'Yêu cầu', $old['bt_mo_ta'], ['type' => 'textarea'])
    . input_field('han_nop', 'Hạn nộp', $old['han_nop'], ['type' => 'datetime-local', 'required' => true])
    . '<div><button class="btn" type="submit">Giao bài tập</button></div></form>'
    : '<p class="empty">Bạn chưa phụ trách lớp nào đang mở.</p>'));
echo '</div>';

/* ---------- Bài nộp & chấm ---------- */
if ($bt) {
    $sel = '<form class="tools" method="get"><select name="bt" aria-label="Chọn bài tập" onchange="this.form.submit()" style="min-width:320px">';
    foreach ($assignments as $a) $sel .= '<option value="' . e($a['id']) . '"' . ((int)$a['id'] === (int)$bt['id'] ? ' selected' : '') . '>'
        . e("{$a['ma_lop']} · {$a['tieu_de']} · {$a['da_nop']}/{$a['si_so']} đã nộp") . '</option>';
    $sel .= '</select></form>';

    $subs = q_all("SELECT h.ma, h.ho_ten, n.id nop_id, n.nop_luc, n.ten_tep_goc, n.kich_thuoc, n.diem, n.nhan_xet
                   FROM dang_ky d JOIN hoc_sinh h ON h.id = d.hoc_sinh_id
                   LEFT JOIN bai_nop n ON n.bai_tap_id = ? AND n.hoc_sinh_id = h.id
                   WHERE d.lop_hoc_id = ? AND (d.trang_thai = 'hieu_luc' OR n.id IS NOT NULL)
                   ORDER BY n.nop_luc IS NULL, h.ho_ten", [$bt['id'], $bt['lop_hoc_id']]);
    $rows = array_map(function ($s) use ($bt) {
        if (!$s['nop_id']) return [e($s['ho_ten']), tag('Chưa nộp', 'y'), '—', '—', ''];
        $late = strtotime($s['nop_luc']) > strtotime($bt['han_nop']);
        return [
            e($s['ho_ten']),
            e(fmt_date($s['nop_luc'], 'd/m H:i')) . ($late ? ' ' . tag('Nộp muộn', 'r') : ''),
            submission_row((int)$s['nop_id'], $s['ten_tep_goc'], (int)$s['kich_thuoc']),
            '<input type="number" min="0" max="10" step="0.1" name="g[' . e($s['nop_id']) . '][diem]" value="' . e($s['diem'] ?? '') . '" style="width:74px" aria-label="Điểm ' . e($s['ho_ten']) . '">',
            '<input name="g[' . e($s['nop_id']) . '][nhan_xet]" value="' . e($s['nhan_xet'] ?? '') . '" maxlength="500" aria-label="Nhận xét ' . e($s['ho_ten']) . '">',
        ];
    }, $subs);
    $hasSubs = (bool)array_filter($subs, fn($s) => $s['nop_id']);

    echo panel('Bài tập đã nộp', $sel
        . '<p class="note">' . e($bt['tieu_de']) . ' · hạn nộp ' . e(fmt_date($bt['han_nop'], 'H:i d/m/Y')) . ($bt['mo_ta'] ? ' · ' . e($bt['mo_ta']) : '') . '</p>'
        . errors_html($errors['cham'])
        . '<form method="post" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="grade"><input type="hidden" name="bt" value="' . e($bt['id']) . '">'
        . table(['Học sinh', 'Nộp lúc', 'Bài làm', 'Điểm (0–10)', 'Nhận xét'], $rows, 'Lớp chưa có học sinh.')
        . ($hasSubs ? '<div class="tools" style="margin-top:14px"><button class="btn" type="submit">Lưu điểm</button></div>' : '') . '</form>');
}

echo panel('Bài giảng đã gửi', table(['Buổi', 'Lớp', 'Bài giảng', ''], array_map(fn($g) => [
    e(fmt_date($g['ngay'], 'd/m')), e($g['ma_lop']), lecture_row($g),
    action_button('del_lecture', ['id' => $g['id']], 'Xóa', 'btn sm ghost', 'Xóa bài giảng này?'),
], $lectures), 'Chưa gửi bài giảng nào.'));

render_footer();
