<?php
// Điểm danh chốt theo từng buổi học: mỗi buổi điểm danh và chốt riêng, chỉ mở khi buổi đã bắt đầu (đúng ngày, tới giờ vào ca).
// Danh sách lấy từ đăng ký có hiệu lực tại ngày học. Lưu nháp được thiếu; chốt cần đủ mọi học sinh,
// sau khi chốt không sửa được và buổi chuyển "Hoàn tất". Hạn điểm danh / chốt: 23:00 cùng ngày học;
// quá hạn thì chỉ quản trị viên cho phép chốt bù (gia hạn tới 23:00 ngày được cho phép).
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

/** Buổi do giáo viên này dạy, đã bắt đầu (tới giờ vào ca), chưa hủy, của lớp đã khai giảng. */
function my_session(?int $id, int $gv): ?array
{
    if (!$id) return null;
    return q_one("SELECT b.*, l.ma ma_lop, l.ten ten_lop, p.ten ten_phong, " . deadline_sql() . " han, " . deadline_sql() . " < NOW() qua_han FROM buoi_hoc b
                  JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id
                  WHERE b.id = ? AND b.giao_vien_id = ? AND b.trang_thai <> 'da_huy' AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW()
                    AND l.trang_thai IN ('dang_hoc','ket_thuc')", [$id, $gv]);
}

// Các buổi đã bắt đầu: mọi buổi chưa chốt (không giới hạn thời gian, để lớp kết thúc được)
// cùng các buổi đã chốt trong 30 ngày gần nhất. Lớp "Chờ khai giảng" chưa học nên không điểm danh.
$sessions = q_all("SELECT b.id, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, b.diem_danh_chot, b.chot_luc, l.id lop_id, l.ma ma_lop, l.ten ten_lop,
                          " . deadline_sql() . " han, " . deadline_sql() . " < NOW() qua_han,
                          (SELECT COUNT(*) FROM diem_danh dd WHERE dd.buoi_hoc_id = b.id) da_ghi,
                          (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = b.lop_hoc_id AND d.ngay_hieu_luc <= b.ngay
                                                          AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > b.ngay)) si_so
                   FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                   WHERE b.giao_vien_id = ? AND b.trang_thai <> 'da_huy' AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW()
                     AND l.trang_thai IN ('dang_hoc','ket_thuc')
                     AND (b.diem_danh_chot = 0 OR b.ngay >= CURDATE() - INTERVAL 30 DAY)
                   ORDER BY b.diem_danh_chot, b.ngay DESC, b.gio_bat_dau DESC", [$gv]);
$defaultId = null;
foreach ($sessions as $s) if (!$s['diem_danh_chot']) { $defaultId = (int)$s['id']; break; }
$buoi = my_session(get_int('buoi') ?? post_int('buoi') ?? $defaultId ?? ($sessions[0]['id'] ?? null), $gv);

$errors = [];
if (is_post() && $buoi) {
    csrf_check();
    $finalize = post_str('action') === 'chot';
    if ($buoi['diem_danh_chot']) {
        flash('err', 'Buổi này đã chốt điểm danh, không sửa được.');
        redirect('giaovien/diemdanh.php?buoi=' . $buoi['id']);
    }
    // Kiểm tra hạn ở máy chủ: quá 23:00 ngày học (hoặc hạn được gia hạn) thì không lưu, không chốt
    if ($buoi['qua_han']) {
        flash('err', 'Đã quá hạn điểm danh buổi ' . session_text($buoi) . ' (' . fmt_date($buoi['han'], 'H:i d/m') . '). Liên hệ quản trị viên để được cho phép chốt bù.');
        redirect('giaovien/diemdanh.php?buoi=' . $buoi['id']);
    }
    $roster = roster_on((int)$buoi['lop_hoc_id'], $buoi['ngay']);
    $st = (array)($_POST['tt'] ?? []);
    $notes = (array)($_POST['gc'] ?? []);
    $missing = 0;
    foreach ($roster as $r) {
        $v = $st[$r['dk_id']] ?? '';
        if (!is_string($v) || $v === '') { $missing++; continue; }
        if (!in_labels('dd', $v)) $errors[] = 'Trạng thái không hợp lệ.';
    }
    if ($finalize && $missing) $errors[] = "Chưa đánh dấu đủ trạng thái cho các học sinh (còn $missing).";

    if (!$errors) {
        tx(function () use ($roster, $st, $notes, $buoi, $u, $finalize) {
            foreach ($roster as $r) {
                $v = $st[$r['dk_id']] ?? '';
                $note = mb_substr(trim((string)($notes[$r['dk_id']] ?? '')), 0, 255) ?: null;
                if (!is_string($v) || $v === '') {
                    q('DELETE FROM diem_danh WHERE buoi_hoc_id = ? AND dang_ky_id = ?', [$buoi['id'], $r['dk_id']]);
                    continue;
                }
                q('INSERT INTO diem_danh (buoi_hoc_id, dang_ky_id, trang_thai, ghi_chu, nguoi_ghi_id) VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE trang_thai = VALUES(trang_thai), ghi_chu = VALUES(ghi_chu), nguoi_ghi_id = VALUES(nguoi_ghi_id)',
                    [$buoi['id'], $r['dk_id'], $v, $note, $u['id']]);
            }
            q('UPDATE buoi_hoc SET noi_dung = ? WHERE id = ?', [post_str('noi_dung', 255) ?: null, $buoi['id']]);
            if ($finalize) q("UPDATE buoi_hoc SET diem_danh_chot = 1, chot_luc = NOW(), trang_thai = 'hoan_tat' WHERE id = ?", [$buoi['id']]);
        });
        write_log($finalize ? 'Chốt điểm danh' : 'Lưu nháp điểm danh', $buoi['ma_lop'], session_text($buoi) . ($roster ? '' : ' · không có học sinh'));
        flash('ok', $finalize ? 'Đã chốt điểm danh buổi ' . session_text($buoi) . ($roster ? '.' : ' (buổi không có học sinh trong danh sách).') : 'Đã lưu nháp điểm danh.');
        redirect('giaovien/diemdanh.php?buoi=' . $buoi['id']);
    }
}

render_header('Điểm danh', 'giaovien/diemdanh.php');

if (!$sessions || !$buoi) {
    echo page_head('Điểm danh', 'Chọn buổi học bạn dạy để điểm danh.');
    echo panel('Không có buổi học', '<p class="empty">Không có buổi học nào cần điểm danh. Mỗi buổi chỉ mở điểm danh khi tới giờ vào ca; lớp chờ khai giảng chưa điểm danh.</p>');
    render_footer();
    exit;
}

echo page_head('Điểm danh', "{$buoi['ten_lop']} · " . session_text($buoi) . " · {$buoi['ten_phong']}");

// Danh sách buổi: mỗi buổi điểm danh và chốt riêng
$pending = array_values(array_filter($sessions, fn($s) => !$s['diem_danh_chot']));
$closed = array_values(array_filter($sessions, fn($s) => $s['diem_danh_chot']));
$sessRow = fn($s) => [
    e($s['ma_lop']), e(session_text($s)),
    $s['diem_danh_chot'] ? status_tag('buoi', 'hoan_tat') . ' <span class="note">' . e(fmt_date($s['chot_luc'], 'H:i d/m')) . '</span>'
        : ((int)$s['da_ghi'] ? tag('Nháp ' . (int)$s['da_ghi'] . '/' . (int)$s['si_so'], 'y') : tag('Chưa điểm danh', 'r'))
          . ($s['qua_han'] ? ' ' . tag('Quá hạn chốt', 'r') : ' <span class="note">hạn ' . e(fmt_date($s['han'], 'H:i d/m')) . '</span>'),
    (int)$s['id'] === (int)$buoi['id'] ? tag('Đang xem') : '<a class="btn sm ' . ($s['diem_danh_chot'] ? 'ghost' : '') . '" href="?buoi=' . e($s['id']) . '">'
        . ($s['diem_danh_chot'] ? 'Xem' : 'Điểm danh') . '</a>',
];
echo panel('Buổi chưa chốt điểm danh (' . count($pending) . ')',
    table(['Lớp', 'Buổi học', 'Tình trạng', ''], array_map($sessRow, $pending), 'Mọi buổi đã bắt đầu đều đã chốt điểm danh.')
    . ($closed ? '<details style="margin-top:10px"><summary class="note">Buổi đã chốt trong 30 ngày (' . count($closed) . ')</summary>'
        . table(['Lớp', 'Buổi học', 'Tình trạng', ''], array_map($sessRow, $closed)) . '</details>' : ''));

$roster = roster_on((int)$buoi['lop_hoc_id'], $buoi['ngay']);
$saved = [];
foreach (q_all('SELECT dang_ky_id, trang_thai, ghi_chu FROM diem_danh WHERE buoi_hoc_id = ?', [$buoi['id']]) as $r) $saved[$r['dang_ky_id']] = $r;
$locked = (bool)$buoi['diem_danh_chot'] || (bool)$buoi['qua_han'];
$posted = is_post() ? (array)($_POST['tt'] ?? []) : [];
$postedNotes = is_post() ? (array)($_POST['gc'] ?? []) : [];

$rows = [];
foreach ($roster as $r) {
    $cur = $posted[$r['dk_id']] ?? ($saved[$r['dk_id']]['trang_thai'] ?? '');
    $note = $postedNotes[$r['dk_id']] ?? ($saved[$r['dk_id']]['ghi_chu'] ?? '');
    if ($locked) {
        $rows[] = [e($r['ma']), e($r['ho_ten']), $cur ? status_tag('dd', $cur) : '—', e($note ?: '')];
        continue;
    }
    $sel = '<select name="tt[' . e($r['dk_id']) . ']" aria-label="Trạng thái ' . e($r['ho_ten']) . '" style="width:auto"><option value="">— Chọn —</option>';
    foreach (LABELS['dd'] as $k => [$t]) $sel .= '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . e($t) . '</option>';
    $sel .= '</select>';
    $rows[] = [e($r['ma']), e($r['ho_ten']), $sel, '<input name="gc[' . e($r['dk_id']) . ']" value="' . e($note) . '" aria-label="Ghi chú ' . e($r['ho_ten']) . '" maxlength="255">'];
}

$body = errors_html($errors);
if (!$buoi['diem_danh_chot'] && $buoi['qua_han']) {
    $body .= '<div class="alert err">Đã quá hạn điểm danh (' . e(fmt_date($buoi['han'], 'H:i d/m/Y')) . '): buổi phải được chốt trước 23:00 cùng ngày. '
        . 'Liên hệ quản trị viên để được cho phép chốt bù.</div>'
        . table(['Mã', 'Học sinh', 'Trạng thái tham gia (nháp)', 'Ghi chú'], $rows, 'Không có học sinh.');
} elseif ($locked) {
    $body .= '<div class="alert info">Đã chốt lúc ' . e(fmt_date($buoi['chot_luc'], 'H:i d/m/Y')) . '. Điểm danh đã chốt không sửa được.</div>'
        . '<p class="note">Nội dung buổi: ' . e($buoi['noi_dung'] ?? '—') . '</p>'
        . table(['Mã', 'Học sinh', 'Trạng thái tham gia', 'Ghi chú'], $rows);
} else {
    $body .= '<p class="note">Hạn điểm danh và chốt: <b>' . e(fmt_date($buoi['han'], 'H:i d/m/Y')) . '</b>.</p>'
        . '<form method="post" novalidate>' . csrf_field() . '<input type="hidden" name="buoi" value="' . e($buoi['id']) . '">'
        . '<div class="tools"><button type="button" class="btn sm ghost" data-allpresent>Đánh dấu tất cả có mặt</button></div>'
        . table(['Mã', 'Học sinh', 'Trạng thái tham gia', 'Ghi chú'], $rows, 'Không có học sinh có đăng ký hiệu lực vào ngày này. Vẫn chốt được để đóng buổi.')
        . '<div style="margin-top:14px">' . input_field('noi_dung', 'Nội dung / nhận xét buổi học', is_post() ? post_str('noi_dung') : ($buoi['noi_dung'] ?? '')) . '</div>'
        . '<div class="tools" style="margin-top:14px"><button class="btn ghost" name="action" value="nhap">Lưu nháp</button>'
        . '<button class="btn" name="action" value="chot" onclick="return confirm(\'Chốt điểm danh? Sau khi chốt không sửa được.\')">Chốt điểm danh buổi này</button></div></form>';
}
echo panel('Điểm danh buổi ' . session_text($buoi) . ' · ' . $buoi['ma_lop'], $body);
?>
<script>
document.querySelector('[data-allpresent]')?.addEventListener('click', e =>
  e.target.form.querySelectorAll('select[name^="tt["]').forEach(s => { if (!s.value) s.value = 'co_mat'; }));
</script>
<?php
render_footer();
