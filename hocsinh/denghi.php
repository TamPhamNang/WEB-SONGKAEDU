<?php
// Học sinh gửi đề nghị chuyển lớp / ngừng học. Quản trị viên xem xét; học sinh không tự sửa đăng ký hay điểm.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

$mine = q_all("SELECT d.id, d.ngay_hieu_luc, l.id lop_id, l.ma, l.ten FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
               WHERE d.hoc_sinh_id = ? AND d.trang_thai = 'hieu_luc' ORDER BY l.ma", [$hs]);
$mineOpts = array_column(array_map(fn($d) => ['id' => $d['id'], 't' => "{$d['ma']} · {$d['ten']}"
    . ($d['ngay_hieu_luc'] > date('Y-m-d') ? ' (vào lớp từ ' . fmt_date($d['ngay_hieu_luc']) . ')' : '')], $mine), 't', 'id');
// Lớp cũ đã được xếp chuyển đi từ một ngày sau: vẫn đang học tới ngày đó, không gửi đề nghị cho lớp này nữa
$leaving = q_all("SELECT l.ma, l.ten, d.ngay_ket_thuc FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
                  WHERE d.hoc_sinh_id = ? AND d.trang_thai = 'da_chuyen' AND d.ngay_ket_thuc > CURDATE()", [$hs]);

$errors = [];
$old = ['loai' => get_str('loai') ?: 'chuyen_lop', 'dk' => null, 'lop_dich' => null, 'noi_dung' => ''];

if (is_post()) {
    csrf_check();
    $action = post_str('action');

    if ($action === 'send') {
        $old = ['loai' => post_str('loai', 20), 'dk' => post_int('dk'), 'lop_dich' => post_int('lop_dich'), 'noi_dung' => post_str('noi_dung', 500)];
        if (!in_array($old['loai'], ['chuyen_lop', 'ngung_hoc'], true)) $errors[] = 'Chọn loại đề nghị.';
        if (!isset($mineOpts[$old['dk']])) $errors[] = 'Chọn lớp bạn đang học.';
        if ($old['loai'] === 'chuyen_lop') {
            $target = $old['lop_dich'] ? q_one("SELECT id, ma FROM lop_hoc WHERE id = ? AND trang_thai IN ('cho_lich','dang_hoc')", [$old['lop_dich']]) : null;
            if (!$target) $errors[] = 'Chọn lớp mong muốn chuyển sang.';
            elseif (in_array((int)$target['id'], array_map('intval', array_column($mine, 'lop_id')), true)) $errors[] = 'Bạn đang học lớp này rồi.';
        } else {
            $old['lop_dich'] = null;
        }
        if ($old['noi_dung'] === '') $errors[] = 'Nhập lý do để quản trị viên xem xét.';
        // Mỗi lớp chỉ một đề nghị đang chờ (không gửi cùng lúc cả chuyển lớp lẫn ngừng học)
        if (!$errors && ($p = q_val("SELECT loai FROM de_nghi WHERE tai_khoan_id = ? AND dang_ky_id = ? AND trang_thai = 'cho_xu_ly'", [$u['id'], $old['dk']]))) {
            $errors[] = 'Bạn đã có đề nghị ' . mb_strtolower(label('dn_loai', $p)) . ' cho lớp này đang chờ xử lý. Hãy rút đề nghị đó trước nếu muốn đổi.';
        }
        if (!$errors) {
            q('INSERT INTO de_nghi (tai_khoan_id, loai, dang_ky_id, lop_dich_id, noi_dung) VALUES (?,?,?,?,?)',
                [$u['id'], $old['loai'], $old['dk'], $old['lop_dich'], $old['noi_dung']]);
            write_log('Gửi đề nghị', label('dn_loai', $old['loai']), $old['noi_dung']);
            flash('ok', 'Đã gửi đề nghị ' . mb_strtolower(label('dn_loai', $old['loai'])) . '. Quản trị viên sẽ xem xét và phản hồi.');
            redirect('hocsinh/denghi.php');
        }
    }

    if ($action === 'withdraw' && ($id = post_int('id'))) {
        // Rút = đổi trạng thái (giữ lại lịch sử), không xóa
        $n = q("UPDATE de_nghi SET trang_thai = 'da_rut', xu_ly_luc = NOW() WHERE id = ? AND tai_khoan_id = ? AND trang_thai = 'cho_xu_ly'", [$id, $u['id']])->rowCount();
        if ($n) write_log('Rút đề nghị', null, "#$id");
        flash($n ? 'ok' : 'err', $n ? 'Đã rút đề nghị.' : 'Đề nghị đã được xử lý, không rút được.');
        redirect('hocsinh/denghi.php');
    }
}

$sent = q_all("SELECT n.*, lc.ma lop_cu, ld.ma lop_dich FROM de_nghi n
               LEFT JOIN dang_ky d ON d.id = n.dang_ky_id LEFT JOIN lop_hoc lc ON lc.id = d.lop_hoc_id LEFT JOIN lop_hoc ld ON ld.id = n.lop_dich_id
               WHERE n.tai_khoan_id = ? ORDER BY n.id DESC LIMIT 30", [$u['id']]);

// Lớp đang mở để chuyển sang (bỏ các lớp đang học)
$targets = array_diff_key(open_class_options(), array_flip(array_column($mine, 'lop_id')));

render_header('Gửi đề nghị', 'hocsinh/denghi.php');
echo page_head('Gửi đề nghị', 'Quản trị viên sẽ xem xét và phản hồi. Bạn không tự sửa đăng ký hay điểm.');

echo '<div class="cols">';
echo panel('Đề nghị mới', implode('', array_map(fn($l) => '<p class="note">Bạn học lớp ' . e("{$l['ma']} – {$l['ten']}") . ' đến hết ngày '
        . e(fmt_date(date('Y-m-d', strtotime($l['ngay_ket_thuc'] . ' -1 day')))) . ' (đã được xếp chuyển lớp).</p>', $leaving))
    . ($mine ? errors_html($errors)
    . '<form method="post" class="form" style="border:0;padding:0;grid-template-columns:1fr" novalidate>' . csrf_field()
    . '<input type="hidden" name="action" value="send">'
    . select_field('loai', 'Loại đề nghị', ['chuyen_lop' => 'Chuyển lớp', 'ngung_hoc' => 'Ngừng học'], $old['loai'], ['attrs' => ' data-loai'])
    . select_field('dk', 'Lớp hiện tại', $mineOpts, $old['dk'] ?? array_key_first($mineOpts))
    . '<div data-target>' . select_field('lop_dich', 'Lớp mong muốn', $targets, $old['lop_dich'], ['placeholder' => '— Chọn lớp —']) . '</div>'
    . input_field('noi_dung', 'Lý do', $old['noi_dung'], ['type' => 'textarea', 'required' => true, 'attrs' => ' maxlength="500"'])
    . '<div><button class="btn" type="submit">Gửi đề nghị</button></div></form>'
    : '<p class="empty">Bạn chưa có lớp đang học nên chưa gửi đề nghị được.</p>'));

echo panel('Đề nghị đã gửi', table(['Ngày', 'Loại', 'Chi tiết', 'Trạng thái', ''], array_map(fn($n) => [
    e(fmt_date($n['created_at'], 'd/m')), e(label('dn_loai', $n['loai'])),
    e($n['loai'] === 'chuyen_lop' ? "{$n['lop_cu']} → {$n['lop_dich']}" : ($n['lop_cu'] ?? '')) . ($n['phan_hoi'] ? '<br><span class="note">Phản hồi: ' . e($n['phan_hoi']) . '</span>' : ''),
    status_tag('dn', $n['trang_thai']),
    $n['trang_thai'] === 'cho_xu_ly' ? action_button('withdraw', ['id' => $n['id']], 'Rút', 'btn sm ghost', 'Rút đề nghị này?') : '',
], $sent), 'Bạn chưa gửi đề nghị nào.'));
echo '</div>';
?>
<script>
// Ẩn "Lớp mong muốn" khi đề nghị ngừng học
const loai = document.querySelector('[data-loai]'), box = document.querySelector('[data-target]');
if (loai && box) { const sync = () => box.hidden = loai.value !== 'chuyen_lop'; loai.addEventListener('change', sync); sync(); }
</script>
<?php
render_footer();
