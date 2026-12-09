<?php
// Kết quả học tập (BM06): điểm Nghe, Nói, Đọc, Viết thang 1.0–9.0 (bước 0.5), trung bình cộng từ điểm gốc.
// Lưu nháp được thiếu điểm; công bố cần đủ 4 kỹ năng cho mọi học sinh, và chỉ khi đã tới ngày kiểm tra.
// Sau công bố không sửa được; cần sửa thì quản trị viên mở lại đợt (ghi nhật ký). Lớp đã kết thúc chỉ xem.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

const SKILLS = ['nghe' => 'Nghe', 'noi' => 'Nói', 'doc' => 'Đọc', 'viet' => 'Viết'];

// Lớp đang mở (nhập điểm) và lớp đã kết thúc (chỉ xem)
$classes = array_column(q_all("SELECT id, CONCAT(ma, ' · ', ten, IF(trang_thai = 'ket_thuc', ' (đã kết thúc)', '')) t FROM lop_hoc
                               WHERE giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc','ket_thuc')
                               ORDER BY trang_thai = 'ket_thuc', ma", [$gv]), 't', 'id');
$lopId = get_int('lop') ?? post_int('lop') ?? (array_key_first($classes) ?: null);
$lop = $lopId && isset($classes[$lopId]) ? q_one('SELECT * FROM lop_hoc WHERE id = ?', [$lopId]) : null;
$readonly = $lop && $lop['trang_thai'] === 'ket_thuc';
$errors = [];

/** Đợt kiểm tra thuộc lớp. */
function my_test(?int $id, int $lopId): ?array
{
    return $id ? q_one('SELECT * FROM dot_kiem_tra WHERE id = ? AND lop_hoc_id = ?', [$id, $lopId]) : null;
}

/**
 * Học sinh cần có điểm: có đăng ký hiệu lực vào ngày kiểm tra (học sinh vào lớp sau ngày kiểm tra hoặc đã rời lớp trước đó
 * thì không thi nên không cần điểm), cộng những ai đã có điểm trong đợt.
 */
function test_roster(int $lopId, array $dot): array
{
    $ngay = $dot['ngay'] ?: substr($dot['created_at'], 0, 10);
    return q_all("SELECT d.id dk_id, h.ma, h.ho_ten, d.trang_thai FROM dang_ky d JOIN hoc_sinh h ON h.id = d.hoc_sinh_id
                  WHERE d.lop_hoc_id = ? AND ((d.ngay_hieu_luc <= ? AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > ?))
                                              OR d.id IN (SELECT dang_ky_id FROM ket_qua WHERE dot_kiem_tra_id = ?))
                  ORDER BY h.ho_ten", [$lopId, $ngay, $ngay, $dot['id']]);
}

/** Chuỗi điểm -> float hợp lệ, null nếu trống; false nếu sai. */
function parse_score(mixed $v): float|null|false
{
    if (!is_string($v) || trim($v) === '') return null;
    $v = str_replace(',', '.', trim($v));
    if (!is_numeric($v)) return false;
    $f = (float)$v;
    return ($f >= 1 && $f <= 9 && fmod($f * 2, 1.0) == 0.0) ? $f : false;
}

if (is_post()) {
    csrf_check();
    if (!$lop) { flash('err', 'Lớp không thuộc phạm vi bạn phụ trách.'); redirect('giaovien/diem.php'); }
    $action = post_str('action');
    $back = 'giaovien/diem.php?lop=' . $lop['id'];
    if ($readonly) { flash('err', 'Lớp đã kết thúc, chỉ xem được kết quả.'); redirect($back); }

    if ($action === 'new_test') {
        $ten = post_str('ten', 100);
        $ngay = post_str('ngay', 10);
        // Ngày kiểm tra bắt buộc, nằm trong thời gian học của lớp (xác định danh sách học sinh cần điểm)
        if ($ten === '') flash('err', 'Nhập tên đợt kiểm tra.');
        elseif (!valid_date($ngay)) flash('err', 'Chọn ngày kiểm tra.');
        elseif (($lop['ngay_bat_dau'] && $ngay < $lop['ngay_bat_dau']) || ($lop['ngay_ket_thuc'] && $ngay > $lop['ngay_ket_thuc'])) {
            flash('err', 'Ngày kiểm tra phải trong thời gian học của lớp (' . fmt_date($lop['ngay_bat_dau']) . ' – ' . fmt_date($lop['ngay_ket_thuc']) . ').');
        } else {
            try {
                q('INSERT INTO dot_kiem_tra (lop_hoc_id, ten, ngay, created_by) VALUES (?,?,?,?)', [$lop['id'], $ten, $ngay, $u['id']]);
                $id = db()->lastInsertId();
                write_log('Tạo đợt kiểm tra', $lop['ma'], "$ten · " . fmt_date($ngay));
                flash('ok', "Đã tạo đợt \"$ten\". Nhập điểm rồi lưu nháp hoặc công bố.");
                redirect("$back&dot=$id");
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                flash('err', "Lớp đã có đợt kiểm tra tên \"$ten\".");
            }
        }
        redirect($back);
    }

    $dot = my_test(post_int('dot'), (int)$lop['id']);
    if (!$dot) { flash('err', 'Không tìm thấy đợt kiểm tra.'); redirect($back); }
    if ($dot['trang_thai'] === 'cong_bo') { flash('err', 'Kết quả đã công bố, không sửa được.'); redirect("$back&dot={$dot['id']}"); }

    if ($action === 'delete_test') {
        q('DELETE FROM dot_kiem_tra WHERE id = ?', [$dot['id']]);
        write_log('Xóa đợt kiểm tra (nháp)', $lop['ma'], $dot['ten']);
        flash('ok', "Đã xóa bản nháp \"{$dot['ten']}\".");
        redirect($back);
    }

    if (in_array($action, ['save', 'publish'], true)) {
        $publish = $action === 'publish';
        $roster = test_roster((int)$lop['id'], $dot);
        $in = (array)($_POST['d'] ?? []);
        $data = [];
        $incomplete = 0;
        foreach ($roster as $r) {
            $row = (array)($in[$r['dk_id']] ?? []);
            $vals = [];
            foreach (SKILLS as $k => $label) {
                $p = parse_score($row[$k] ?? '');
                if ($p === false) { $errors[] = "{$r['ho_ten']}: điểm $label phải từ 1.0 đến 9.0, bước 0.5."; $p = null; }
                $vals[$k] = $p;
            }
            $vals['nhan_xet'] = mb_substr(trim((string)($row['nhan_xet'] ?? '')), 0, 500);
            if (in_array(null, array_intersect_key($vals, SKILLS), true)) $incomplete++;
            $data[$r['dk_id']] = $vals;
        }
        if ($publish && $incomplete) $errors[] = "Công bố cần đủ 4 kỹ năng cho mọi học sinh có trong lớp vào ngày kiểm tra (còn $incomplete học sinh thiếu điểm).";
        if ($publish && !$roster) $errors[] = 'Đợt kiểm tra chưa có học sinh.';
        if ($publish && $dot['ngay'] && $dot['ngay'] > date('Y-m-d')) $errors[] = 'Chưa tới ngày kiểm tra (' . fmt_date($dot['ngay']) . '), chưa công bố được.';

        if (!$errors) {
            tx(function () use ($data, $dot, $u, $publish) {
                foreach ($data as $dk => $v) {
                    $empty = !array_filter(array_intersect_key($v, SKILLS), fn($x) => $x !== null) && $v['nhan_xet'] === '';
                    if ($empty) { q('DELETE FROM ket_qua WHERE dot_kiem_tra_id = ? AND dang_ky_id = ?', [$dot['id'], $dk]); continue; }
                    q('INSERT INTO ket_qua (dot_kiem_tra_id, dang_ky_id, nghe, noi, doc, viet, nhan_xet, nguoi_nhap_id) VALUES (?,?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE nghe = VALUES(nghe), noi = VALUES(noi), doc = VALUES(doc), viet = VALUES(viet),
                                               nhan_xet = VALUES(nhan_xet), nguoi_nhap_id = VALUES(nguoi_nhap_id)',
                        [$dot['id'], $dk, $v['nghe'], $v['noi'], $v['doc'], $v['viet'], $v['nhan_xet'] ?: null, $u['id']]);
                }
                if ($publish) q("UPDATE dot_kiem_tra SET trang_thai = 'cong_bo', cong_bo_luc = NOW() WHERE id = ?", [$dot['id']]);
            });
            write_log($publish ? 'Công bố kết quả' : 'Lưu nháp điểm', $lop['ma'], $dot['ten']);
            flash('ok', $publish ? "Đã công bố kết quả \"{$dot['ten']}\". Học sinh đã xem được điểm." : 'Đã lưu nháp.');
            redirect("$back&dot={$dot['id']}");
        }
    }
}

render_header('Kết quả học tập', 'giaovien/diem.php');
echo page_head('Kết quả học tập', 'Thang 1.0–9.0. Lưu nháp được thiếu điểm; công bố cần đủ 4 kỹ năng.');

if (!$lop) {
    echo panel('Chưa có lớp', '<p class="empty">Bạn chưa phụ trách lớp nào đang mở.</p>');
    render_footer();
    exit;
}

$tests = q_all("SELECT t.*, (SELECT COUNT(*) FROM ket_qua k WHERE k.dot_kiem_tra_id = t.id) so_diem FROM dot_kiem_tra t
                WHERE t.lop_hoc_id = ? ORDER BY COALESCE(t.ngay, t.created_at) DESC, t.id DESC", [$lop['id']]);
$dot = my_test(get_int('dot') ?? post_int('dot') ?? ($tests[0]['id'] ?? null), (int)$lop['id']);

// Chọn lớp + đợt
echo '<form class="tools" method="get"><select name="lop" aria-label="Chọn lớp" onchange="this.form.submit()">';
foreach ($classes as $id => $t) echo '<option value="' . e($id) . '"' . ((int)$id === (int)$lop['id'] ? ' selected' : '') . '>' . e($t) . '</option>';
echo '</select>';
if ($tests) {
    echo '<select name="dot" aria-label="Chọn đợt kiểm tra" onchange="this.form.submit()">';
    foreach ($tests as $t) echo '<option value="' . e($t['id']) . '"' . ($dot && (int)$t['id'] === (int)$dot['id'] ? ' selected' : '') . '>'
        . e($t['ten'] . ' · ' . ($t['trang_thai'] === 'cong_bo' ? 'đã công bố' : 'nháp')) . '</option>';
    echo '</select>';
}
echo '</form>';

if ($dot) {
    $roster = test_roster((int)$lop['id'], $dot);
    $saved = [];
    foreach (q_all('SELECT * FROM ket_qua WHERE dot_kiem_tra_id = ?', [$dot['id']]) as $k) $saved[$k['dang_ky_id']] = $k;
    $locked = $dot['trang_thai'] === 'cong_bo';
    $posted = is_post() ? (array)($_POST['d'] ?? []) : null;

    $rows = [];
    foreach ($roster as $r) {
        $src = $posted !== null ? (array)($posted[$r['dk_id']] ?? []) : ($saved[$r['dk_id']] ?? []);
        $cells = [e($r['ho_ten']) . ($r['trang_thai'] !== 'hieu_luc' ? ' ' . tag(label('dk', $r['trang_thai'])) : '')];
        $nums = [];
        foreach (SKILLS as $k => $label) {
            $val = isset($src[$k]) && $src[$k] !== '' && $src[$k] !== null ? (string)$src[$k] : '';
            if ($val !== '' && is_numeric($val)) { $val = number_format((float)$val, 1); $nums[] = (float)$val; }
            $cells[] = $locked ? e($val ?: '—')
                : '<input type="number" min="1" max="9" step="0.5" name="d[' . e($r['dk_id']) . '][' . $k . ']" value="' . e($val) . '" aria-label="' . e("$label – {$r['ho_ten']}") . '" data-score>';
        }
        $cells[] = '<b data-avg>' . (count($nums) === 4 ? number_format(array_sum($nums) / 4, 1) : '—') . '</b>';
        $nx = (string)($src['nhan_xet'] ?? '');
        $cells[] = $locked ? e($nx ?: '—') : '<input name="d[' . e($r['dk_id']) . '][nhan_xet]" value="' . e($nx) . '" maxlength="500" aria-label="Nhận xét ' . e($r['ho_ten']) . '">';
        $rows[] = $cells;
    }

    $head = ['Học sinh', 'Nghe', 'Nói', 'Đọc', 'Viết', 'Trung bình', 'Nhận xét'];
    $title = "{$lop['ten']} · {$dot['ten']}" . ($dot['ngay'] ? ' · ' . fmt_date($dot['ngay']) : '');
    if ($locked) {
        echo panel($title, '<div class="alert info">Đã công bố lúc ' . e(fmt_date($dot['cong_bo_luc'], 'H:i d/m/Y'))
            . '. Kết quả đã công bố không sửa được; nếu cần sửa sai sót, đề nghị quản trị viên mở lại đợt này.</div>' . table($head, $rows));
    } elseif ($readonly) {
        echo panel($title, '<div class="alert info">Lớp đã kết thúc; đợt này chưa công bố.</div>' . table($head, $rows));
    } else {
        echo panel($title, errors_html($errors)
            . '<form method="post" novalidate>' . csrf_field() . '<input type="hidden" name="lop" value="' . e($lop['id']) . '"><input type="hidden" name="dot" value="' . e($dot['id']) . '">'
            . table($head, $rows, 'Không có học sinh nào trong lớp vào ngày kiểm tra.')
            . '<div class="tools" style="margin-top:14px"><button class="btn ghost" name="action" value="save">Lưu nháp</button>'
            . '<button class="btn sun" name="action" value="publish" onclick="return confirm(\'Công bố kết quả? Học sinh sẽ xem được và không sửa lại được.\')">Công bố kết quả</button>'
            . '<span style="flex:1"></span><button class="btn ghost" name="action" value="delete_test" onclick="return confirm(\'Xóa bản nháp này cùng mọi điểm đã nhập?\')">Xóa bản nháp</button></div></form>');
    }
}

if (!$readonly) echo panel('Tạo đợt kiểm tra mới', '<form method="post" class="tools" style="margin:0;align-items:flex-end" novalidate>' . csrf_field()
    . '<input type="hidden" name="action" value="new_test"><input type="hidden" name="lop" value="' . e($lop['id']) . '">'
    . '<div><label for="t_ten">Tên đợt</label><input id="t_ten" name="ten" placeholder="Kiểm tra giữa kỳ" maxlength="100" required></div>'
    . '<div><label for="t_ngay">Ngày kiểm tra</label><input id="t_ngay" type="date" name="ngay" required value="' . e(max(date('Y-m-d'), (string)$lop['ngay_bat_dau'])) . '"'
    . ' min="' . e($lop['ngay_bat_dau']) . '" max="' . e($lop['ngay_ket_thuc']) . '"></div>'
    . '<button class="btn" type="submit">Tạo đợt</button></form>');
?>
<script>
// Tính trung bình ngay khi nhập
document.querySelectorAll('[data-score]').forEach(i => i.addEventListener('input', () => {
  const tr = i.closest('tr'), v = [...tr.querySelectorAll('[data-score]')].map(x => parseFloat(x.value));
  tr.querySelector('[data-avg]').textContent = v.some(isNaN) ? '—' : (v.reduce((a, b) => a + b) / 4).toFixed(1);
}));
</script>
<?php
render_footer();
