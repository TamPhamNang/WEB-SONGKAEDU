<?php
// Bài tập của học sinh. Không có ?id: danh sách bài tập cần nộp và bài tập của tôi.
// Có ?id: trang chi tiết một bài tập (giống Google Classroom): đề bài, hạn nộp, tài liệu của buổi học gắn kèm;
// khung "Bài tập của bạn" để nộp (PDF, DOC, DOCX, tối đa 5 MB), nộp lại / hủy nộp trước hạn khi chưa chấm, xem điểm và nhận xét.
// Xem được bài tập của mọi lớp đã / đang học; chỉ nộp cho lớp đang học tại thời điểm nộp.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

const MAX_UPLOAD = 5 * 1024 * 1024;
const ALLOWED = [   // phần mở rộng => kiểu MIME chấp nhận (kiểm tra nội dung tệp bằng finfo)
    'pdf'  => ['application/pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'doc'  => ['application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office'],
];

/** Tệp .docx thật là gói zip có phần word/document.xml (tên tệp trong zip được lưu dạng chữ thường không nén). */
function is_docx(string $path): bool
{
    $data = file_get_contents($path);
    return $data !== false && str_starts_with($data, "PK\x03\x04") && str_contains($data, 'word/document.xml');
}

/** Bài tập của lớp học sinh đã / đang học, kèm cờ "đang học lớp này hôm nay". */
function load_assignment(?int $id, int $hs): ?array
{
    return $id ? q_one("SELECT bt.*, l.ma ma_lop, l.ten ten_lop, g.ho_ten ten_gv,
                               EXISTS (SELECT 1 FROM dang_ky d WHERE d.lop_hoc_id = bt.lop_hoc_id AND d.hoc_sinh_id = ?
                                       AND d.ngay_hieu_luc <= CURDATE() AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > CURDATE())) dang_hoc
                        FROM bai_tap bt JOIN lop_hoc l ON l.id = bt.lop_hoc_id JOIN giao_vien g ON g.id = bt.giao_vien_id
                        WHERE bt.id = ? AND EXISTS (SELECT 1 FROM dang_ky d WHERE d.lop_hoc_id = bt.lop_hoc_id AND d.hoc_sinh_id = ?
                                                    AND d.ngay_hieu_luc <= CURDATE())", [$hs, $id, $hs]) : null;
}

/* ---------- Không có id: danh sách bài tập ---------- */
if (!is_post() && get_int('id') === null) {
    // Bài tập của mọi lớp học sinh đã / đang học (xem lại được); chỉ lớp đang học hôm nay mới nộp được
    $assignments = q_all("SELECT bt.*, l.ma ma_lop, n.id nop_id, n.nop_luc, n.ten_tep_goc, n.diem, n.nhan_xet,
                                 EXISTS (SELECT 1 FROM dang_ky d WHERE d.lop_hoc_id = bt.lop_hoc_id AND d.hoc_sinh_id = ? AND d.ngay_hieu_luc <= CURDATE() AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > CURDATE())) dang_hoc
                          FROM bai_tap bt JOIN lop_hoc l ON l.id = bt.lop_hoc_id
                          LEFT JOIN bai_nop n ON n.bai_tap_id = bt.id AND n.hoc_sinh_id = ?
                          WHERE EXISTS (SELECT 1 FROM dang_ky d WHERE d.lop_hoc_id = bt.lop_hoc_id AND d.hoc_sinh_id = ? AND d.ngay_hieu_luc <= CURDATE())
                          ORDER BY bt.han_nop < NOW(), bt.han_nop", [$hs, $hs, $hs]);
    $link = fn($a) => '<a class="bt-link" href="' . e(url('hocsinh/baitap.php?id=' . $a['id'])) . '"><b>' . e($a['tieu_de']) . '</b></a>';
    $todo = array_values(array_filter($assignments, fn($a) => $a['dang_hoc'] && !$a['nop_id'] && strtotime($a['han_nop']) >= time()));

    render_header('Bài tập', 'hocsinh/baitap.php');
    echo page_head('Bài tập', 'Bấm vào bài tập để xem đề, nộp bài và xem điểm.');
    echo panel('Bài tập cần nộp', $todo
        ? '<ul class="plain">' . implode('', array_map(fn($a) => '<li>' . $link($a) . ' <span class="note">· ' . e($a['ma_lop'])
            . ' · hạn ' . e(fmt_date($a['han_nop'], 'H:i d/m')) . '</span></li>', $todo)) . '</ul>'
        : '<p class="empty">Bạn đã nộp đủ bài tập.</p>');
    echo panel('Bài tập của tôi', table(['Lớp', 'Bài tập', 'Hạn nộp', 'Bài đã nộp', 'Trạng thái'], array_map(function ($a) use ($link) {
        $past = strtotime($a['han_nop']) < time();
        $status = $a['diem'] !== null ? tag('Đã chấm: ' . number_format((float)$a['diem'], 1), 'g') . ($a['nhan_xet'] ? '<br><span class="note">' . e($a['nhan_xet']) . '</span>' : '')
            : ($a['nop_id'] ? (strtotime($a['nop_luc']) > strtotime($a['han_nop']) ? tag('Nộp muộn', 'y') : tag('Đã nộp', 'g'))
            : ($past ? tag('Quá hạn', 'r') : tag('Chưa nộp', 'y')));
        return [
            e($a['ma_lop']), $link($a),
            e(fmt_date($a['han_nop'], 'H:i d/m/Y')),
            $a['nop_id'] ? '<a href="' . e(url('tainop.php?id=' . $a['nop_id'])) . '">' . e($a['ten_tep_goc']) . '</a><br><span class="note">' . e(fmt_date($a['nop_luc'], 'H:i d/m')) . '</span>' : '—',
            $status,
        ];
    }, $assignments), 'Chưa có bài tập.'));
    render_footer();
    exit;
}

$bt = load_assignment(get_int('id') ?? post_int('id'), $hs);
if (!$bt) {
    flash('err', 'Không tìm thấy bài tập của lớp bạn học.');
    redirect('hocsinh/baitap.php');
}
$self = 'hocsinh/baitap.php?id=' . $bt['id'];
$past = strtotime($bt['han_nop']) < time();
$sub = q_one('SELECT * FROM bai_nop WHERE bai_tap_id = ? AND hoc_sinh_id = ?', [$bt['id'], $hs]);
$graded = $sub && $sub['diem'] !== null;
// Được nộp / nộp lại / hủy nộp: đang học lớp này, còn hạn, bài chưa được chấm
$canChange = $bt['dang_hoc'] && !$past && !$graded;
$errors = [];

if (is_post()) {
    csrf_check();
    $action = post_str('action');

    /* ---------- Nộp / nộp lại ---------- */
    if ($action === 'submit') {
        $f = $_FILES['tep'] ?? null;
        if (!$bt['dang_hoc']) $errors[] = 'Bạn không còn học lớp này nên không nộp được.';
        elseif ($past) $errors[] = 'Đã quá hạn nộp (' . fmt_date($bt['han_nop'], 'H:i d/m/Y') . ').';
        elseif ($graded) $errors[] = 'Bài đã được chấm điểm, không nộp lại được.';
        elseif (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $errors[] = 'Chọn tệp bài làm.';
        elseif ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > MAX_UPLOAD) $errors[] = 'Tệp vượt quá 5 MB.';
        elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $errors[] = 'Tải tệp lên không thành công, vui lòng thử lại.';
        else {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (!isset(ALLOWED[$ext])) $errors[] = 'Chỉ nhận tệp PDF, DOC hoặc DOCX.';
            elseif (!in_array($mime, ALLOWED[$ext], true)) $errors[] = 'Nội dung tệp không khớp định dạng .' . $ext . '.';
            elseif ($ext === 'docx' && !is_docx($f['tmp_name'])) $errors[] = 'Tệp .docx không phải tài liệu Word hợp lệ.';
            elseif ($f['size'] === 0) $errors[] = 'Tệp rỗng.';
        }

        if (!$errors) {
            $stored = bin2hex(random_bytes(16)) . '.' . $ext;        // tên ngẫu nhiên, không dùng tên người dùng đặt
            $orig = mb_substr(preg_replace('/[\x00-\x1F\/\\\\]/u', '_', basename($f['name'])), 0, 200);
            $prev = null;
            if (!move_uploaded_file($f['tmp_name'], APP_ROOT . '/uploads/' . $stored)) {
                $errors[] = 'Không lưu được tệp trên máy chủ.';
            } else {
                // Ghi CSDL trong giao dịch; lỗi thì xóa tệp mới, thành công mới xóa tệp cũ
                try {
                    $prev = tx(function () use ($bt, $hs, $stored, $orig, $f) {
                        $prev = q_one('SELECT id, tep_luu, diem FROM bai_nop WHERE bai_tap_id = ? AND hoc_sinh_id = ? FOR UPDATE', [$bt['id'], $hs]);
                        if ($prev && $prev['diem'] !== null) throw new DomainException('Bài đã được chấm điểm, không nộp lại được.');
                        if ($prev) {
                            q('UPDATE bai_nop SET tep_luu = ?, ten_tep_goc = ?, kich_thuoc = ?, nop_luc = NOW() WHERE id = ?', [$stored, $orig, $f['size'], $prev['id']]);
                        } else {
                            q('INSERT INTO bai_nop (bai_tap_id, hoc_sinh_id, tep_luu, ten_tep_goc, kich_thuoc) VALUES (?,?,?,?,?)', [$bt['id'], $hs, $stored, $orig, $f['size']]);
                        }
                        return $prev;
                    });
                } catch (Throwable $ex) {
                    @unlink(APP_ROOT . '/uploads/' . $stored);
                    if (!$ex instanceof DomainException) throw $ex;
                    $errors[] = $ex->getMessage();
                }
            }
            if (!$errors) {
                if ($prev) @unlink(APP_ROOT . '/uploads/' . basename($prev['tep_luu']));
                write_log($prev ? 'Nộp lại bài tập' : 'Nộp bài tập', $bt['ma_lop'], $bt['tieu_de']);
                flash('ok', ($prev ? 'Đã nộp lại' : 'Đã nộp') . " bài \"{$bt['tieu_de']}\".");
                redirect($self);
            }
        }
    }

    /* ---------- Hủy nộp bài: xóa bài đã nộp (trước hạn, chưa chấm) để nộp lại sau ---------- */
    if ($action === 'unsubmit') {
        $row = null;
        if (!$canChange) flash('err', $graded ? 'Bài đã được chấm, không hủy nộp được.' : 'Đã quá hạn hoặc bạn không còn học lớp này, không hủy nộp được.');
        else {
            $row = tx(function () use ($bt, $hs) {
                $r = q_one('SELECT id, tep_luu, diem FROM bai_nop WHERE bai_tap_id = ? AND hoc_sinh_id = ? FOR UPDATE', [$bt['id'], $hs]);
                if (!$r || $r['diem'] !== null) return null;
                q('DELETE FROM bai_nop WHERE id = ?', [$r['id']]);
                return $r;
            });
            if ($row) {
                @unlink(APP_ROOT . '/uploads/' . basename($row['tep_luu']));
                write_log('Hủy nộp bài tập', $bt['ma_lop'], $bt['tieu_de']);
                flash('ok', 'Đã hủy nộp bài. Bạn có thể nộp lại trước hạn.');
            } else flash('err', 'Không có bài nộp để hủy.');
        }
        redirect($self);
    }
}

/* ---------- Giao diện ---------- */
// Tài liệu của buổi học gắn với bài tập (bài giảng do giáo viên gửi)
$session = $bt['buoi_hoc_id'] ? q_one('SELECT * FROM buoi_hoc WHERE id = ?', [$bt['buoi_hoc_id']]) : null;
$docs = $session ? q_all('SELECT id, tieu_de, duong_dan, tep_luu, ten_tep_goc, mo_ta FROM bai_giang WHERE buoi_hoc_id = ? ORDER BY id', [$session['id']]) : [];

if ($graded) $state = ['Đã chấm', 'g'];
elseif ($sub) $state = strtotime($sub['nop_luc']) > strtotime($bt['han_nop']) ? ['Nộp muộn', 'y'] : ['Đã nộp', 'g'];
elseif ($past) $state = ['Thiếu', 'r'];
else $state = ['Đã giao', ''];
$icon = fn($name) => strtoupper(pathinfo($name, PATHINFO_EXTENSION)) ?: 'TỆP';

$uploadForm = fn(string $label) => '<form method="post" enctype="multipart/form-data" novalidate style="display:grid;gap:10px">' . csrf_field()
    . '<input type="hidden" name="action" value="submit"><input type="hidden" name="id" value="' . e($bt['id']) . '">'
    . '<input type="hidden" name="MAX_FILE_SIZE" value="' . MAX_UPLOAD . '">'
    . '<input type="file" name="tep" accept=".pdf,.doc,.docx" required aria-label="Tệp bài làm">'
    . '<button class="btn" type="submit" style="width:100%">' . e($label) . '</button>'
    . '<small class="note">PDF, DOC hoặc DOCX, tối đa 5 MB.</small></form>';

// Khung "Bài tập của bạn"
$card = '<div class="bt-card"><div class="bt-card-head"><h3>Bài tập của bạn</h3>'
    . '<span class="bt-state ' . e($state[1]) . '">' . e($state[0]) . '</span></div>'
    . errors_html($errors);
if ($sub) {
    $card .= '<div class="bt-file"><span class="bt-file-ic">' . e($icon($sub['ten_tep_goc'])) . '</span>'
        . '<div style="flex:1;min-width:0">' . submission_row((int)$sub['id'], $sub['ten_tep_goc'], (int)$sub['kich_thuoc'], ' · nộp lúc ' . fmt_date($sub['nop_luc'], 'H:i d/m/Y')) . '</div></div>';
}
if ($graded) {
    $card .= '<p class="bt-score">' . e(number_format((float)$sub['diem'], 1)) . '<span>/10</span></p>'
        . '<p class="note" style="text-align:center">Chấm lúc ' . e(fmt_date($sub['cham_luc'], 'H:i d/m/Y')) . '</p>';
} elseif ($canChange) {
    if ($sub) {
        $card .= '<details style="margin-top:12px"><summary class="note" style="cursor:pointer">Thay tệp khác</summary><div style="margin-top:10px">' . $uploadForm('Nộp lại') . '</div></details>'
            . '<div style="margin-top:12px">' . action_button('unsubmit', ['id' => $bt['id']], 'Hủy nộp bài', 'btn ghost bt-wide',
                'Hủy nộp bài? Tệp đã nộp sẽ bị xóa; bạn cần nộp lại trước hạn.') . '</div>';
    } else {
        $card .= $uploadForm('Nộp bài');
    }
}
if (!$graded) {
    $why = !$bt['dang_hoc'] ? 'Bạn không còn học lớp này nên không nộp bài được.'
        : ($past ? 'Không thể nộp bài tập sau ngày đến hạn.' : 'Có thể nộp lại hoặc hủy nộp trước hạn, khi bài chưa được chấm.');
    $card .= '<p class="note" style="text-align:center;font-style:italic;margin:12px 0 0">' . e($why) . '</p>';
}
$card .= '</div>';

$feedback = '<div class="bt-card"><h3 style="margin:0 0 8px">Nhận xét của giáo viên</h3>'
    . ($sub && $sub['nhan_xet'] ? '<p style="margin:0;white-space:pre-line">' . e($sub['nhan_xet']) . '</p><p class="note" style="margin:6px 0 0">' . e($bt['ten_gv']) . '</p>'
        : '<p class="note" style="margin:0">Chưa có nhận xét.</p>')
    . '</div>';

render_header($bt['tieu_de'], 'hocsinh/baitap.php');
echo '<p style="margin:0 0 12px"><a href="' . e(url('hocsinh/baitap.php')) . '">← Bài tập</a></p>';
echo '<div class="bt-wrap"><div class="bt-main">'
    . '<div class="bt-title"><span class="bt-ic" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h4"/></svg></span><h1>' . e($bt['tieu_de']) . '</h1></div>'
    . '<p class="note" style="margin:4px 0 2px">' . e($bt['ten_lop'] . ' (' . $bt['ma_lop'] . ')') . ' · ' . e($bt['ten_gv']) . ' · giao ' . e(fmt_date($bt['created_at'], 'd/m/Y')) . '</p>'
    . '<p style="margin:0;font-weight:600">Điểm tối đa 10 &nbsp;|&nbsp; Đến hạn ' . e(fmt_date($bt['han_nop'], 'H:i d/m/Y'))
    . ($past && !$sub ? ' ' . tag('Đã quá hạn', 'r') : '') . '</p>'
    . '<hr class="bt-hr">'
    . ($bt['mo_ta'] ? '<div style="white-space:pre-line;line-height:1.6">' . e($bt['mo_ta']) . '</div>' : '<p class="note">Giáo viên không ghi thêm hướng dẫn.</p>')
    . ($session ? '<p class="note" style="margin-top:14px">Gắn với buổi học: ' . e(session_text($session)) . ($session['noi_dung'] ? ' · ' . e($session['noi_dung']) : '') . '</p>' : '')
    . ($docs ? '<div class="bt-docs">' . implode('', array_map(fn($d) => '<div class="bt-doc">' . lecture_row($d, e($d['mo_ta'] ?: ($d['tep_luu'] ? $d['ten_tep_goc'] : parse_url((string)$d['duong_dan'], PHP_URL_HOST)) ?: 'Tài liệu')) . '</div>', $docs)) . '</div>' : '')
    . '</div><aside class="bt-side">' . $card . $feedback . '</aside></div>';
render_footer();
