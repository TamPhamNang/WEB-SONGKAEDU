<?php
// Ô nhập, kiểm tra dữ liệu, phân trang dùng chung cho các trang quản lý.

/* ---------- Ô nhập ---------- */

/**
 * $opt: type, required, full (chiếm cả dòng), attrs (chuỗi thuộc tính thêm), err (thông báo lỗi), hint.
 */
function input_field(string $name, string $label, mixed $value = '', array $opt = []): string
{
    $id = 'f_' . $name;
    $type = $opt['type'] ?? 'text';
    $req = !empty($opt['required']);
    $err = $opt['err'] ?? null;
    $h = '<div' . (!empty($opt['full']) ? ' class="full"' : '') . '>';
    $h .= '<label for="' . $id . '">' . e($label) . ($req ? ' <span aria-hidden="true" style="color:var(--red)">*</span>' : '') . '</label>';
    if ($type === 'textarea') {
        $h .= '<textarea id="' . $id . '" name="' . e($name) . '" rows="3"' . ($opt['attrs'] ?? '') . '>' . e($value) . '</textarea>';
    } else {
        $h .= '<input id="' . $id . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '"'
            . ($req ? ' required' : '') . ($err ? ' aria-invalid="true"' : '') . ($opt['attrs'] ?? '') . '>';
    }
    if ($err) $h .= '<small style="color:var(--red)">' . e($err) . '</small>';
    elseif (!empty($opt['hint'])) $h .= '<small class="note">' . e($opt['hint']) . '</small>';
    return $h . '</div>';
}

/** $options: [giá trị => nhãn]. Nhãn có thể là [nhãn, màu] như LABELS.
 *  $opt['groups'] = true: $options là [tên nhóm => [giá trị => nhãn]], hiển thị thành các nhóm (optgroup). */
function select_field(string $name, string $label, array $options, mixed $value = '', array $opt = []): string
{
    $id = 'f_' . $name;
    $h = '<div' . (!empty($opt['full']) ? ' class="full"' : '') . '><label for="' . $id . '">' . e($label) . '</label>';
    $h .= '<select id="' . $id . '" name="' . e($name) . '"' . ($opt['attrs'] ?? '') . '>';
    if (isset($opt['placeholder'])) $h .= '<option value="">' . e($opt['placeholder']) . '</option>';
    $render = function (array $opts) use ($value): string {
        $h = '';
        foreach ($opts as $k => $v) {
            $text = is_array($v) ? $v[0] : $v;
            $h .= '<option value="' . e($k) . '"' . ((string)$k === (string)$value ? ' selected' : '') . '>' . e($text) . '</option>';
        }
        return $h;
    };
    if (!empty($opt['groups'])) {
        foreach ($options as $group => $opts) $h .= '<optgroup label="' . e($group) . '">' . $render($opts) . '</optgroup>';
    } else {
        $h .= $render($options);
    }
    $h .= '</select>';
    if (!empty($opt['err'])) $h .= '<small style="color:var(--red)">' . e($opt['err']) . '</small>';
    return $h . '</div>';
}

/** Form nhỏ chỉ có một nút POST (khóa, xóa...). $confirm: câu hỏi xác nhận. */
function action_button(string $action, array $fields, string $text, string $cls = 'btn sm ghost', ?string $confirm = null): string
{
    $h = '<form method="post" style="display:inline"' . ($confirm ? ' onsubmit="return confirm(' . e(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>';
    $h .= csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="' . e($cls) . '" type="submit">' . e($text) . '</button></form>';
}

/* ---------- Đọc & kiểm tra dữ liệu ---------- */

/** Lấy chuỗi đã cắt khoảng trắng từ POST. */
function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function get_str(string $key, int $max = 100): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function post_int(string $key): ?int
{
    $v = $_POST[$key] ?? '';
    return is_string($v) && preg_match('/^\d+$/', $v) ? (int)$v : null;
}

function get_int(string $key): ?int
{
    $v = $_GET[$key] ?? '';
    return is_string($v) && preg_match('/^\d+$/', $v) ? (int)$v : null;
}

/** Ngày Y-m-d hợp lệ? */
function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

/** Chuẩn hóa số điện thoại: bỏ khoảng trắng, dấu chấm, gạch; null nếu không hợp lệ. */
function normalize_phone(string $p): ?string
{
    $p = preg_replace('/[\s.\-()]/', '', $p);
    if (str_starts_with($p, '+84')) $p = '0' . substr($p, 3);
    return preg_match('/^0\d{9,10}$/', $p) ? $p : null;
}

function fmt_phone(?string $p): string
{
    if (!$p) return '—';
    return strlen($p) === 10 ? substr($p, 0, 4) . ' ' . substr($p, 4, 3) . ' ' . substr($p, 7) : $p;
}

/** Giá trị có nằm trong danh sách khóa của LABELS[$group] không. */
function in_labels(string $group, string $v): bool
{
    return array_key_exists($v, LABELS[$group]);
}

/** Mã kế tiếp, vd next_code('hoc_sinh', 'HS-', 4) -> HS-0426. Bảng/tiền tố do code truyền vào, không từ người dùng. */
function next_code(string $table, string $prefix, int $pad): string
{
    $n = (int)q_val("SELECT MAX(CAST(SUBSTRING(ma, ?) AS UNSIGNED)) FROM `$table` WHERE ma LIKE ?",
        [strlen($prefix) + 1, $prefix . '%']);
    return $prefix . str_pad((string)($n + 1), $pad, '0', STR_PAD_LEFT);
}

function errors_html(array $errors): string
{
    if (!$errors) return '';
    if (count($errors) === 1) return '<div class="alert err" role="alert">' . e(reset($errors)) . '</div>';
    return '<div class="alert err" role="alert">Vui lòng sửa các lỗi sau:<ul class="plain">'
        . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', $errors)) . '</ul></div>';
}

/** Lỗi trùng khóa duy nhất của MySQL? */
function is_duplicate(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? 0) === 1062;
}

/** Lỗi do còn dữ liệu khác tham chiếu (khóa ngoại)? */
function is_fk_blocked(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? 0) === 1451;
}

/* ---------- Đường dẫn & phân trang ---------- */

/** Chuỗi truy vấn hiện tại, ghi đè một số khóa (null = bỏ). */
function qs(array $override = []): string
{
    $q = array_merge($_GET, $override);
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    return $q ? '?' . http_build_query($q) : '?';
}

const PER_PAGE = 20;

/** Trả về [offset, html phân trang]. $param: tên tham số trang (cho nhiều bảng trên một trang). */
function paginate(int $total, string $param = 'p'): array
{
    $pages = max(1, (int)ceil($total / PER_PAGE));
    $page = min($pages, max(1, get_int($param) ?? 1));
    $html = '';
    if ($pages > 1) {
        $html = '<div class="tools" style="margin:12px 0 0;align-items:center">';
        if ($page > 1) $html .= '<a class="btn sm ghost" href="' . e(qs([$param => $page - 1])) . '">← Trước</a>';
        $html .= '<span class="note">Trang ' . $page . '/' . $pages . ' · ' . $total . ' dòng</span>';
        if ($page < $pages) $html .= '<a class="btn sm ghost" href="' . e(qs([$param => $page + 1])) . '">Sau →</a>';
        $html .= '</div>';
    }
    return [($page - 1) * PER_PAGE, $html];
}

/** Escape ký tự đại diện cho LIKE. */
function like(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

/**
 * Thanh tìm kiếm + lọc trạng thái + nút thêm, như "tools" trong bản mẫu.
 * $prefix: tiền tố tham số GET (vd 'hs' -> q_hs, tt_hs, p_hs) để nhiều bảng trên một trang không lẫn nhau.
 * $statusOptions: [giá trị => nhãn]; $addHref: đường dẫn nút thêm (null = không có nút).
 */
function filter_bar(string $prefix, array $statusOptions, string $placeholder, ?string $addLabel = null, ?string $addHref = null): string
{
    $h = '<form class="tools" method="get">';
    // giữ bộ lọc của các bảng khác trên cùng trang
    foreach ($_GET as $k => $v) {
        if (!is_string($v) || in_array($k, ["q_$prefix", "tt_$prefix", "p_$prefix", 'form', 'id'], true)) continue;
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    $h .= '<input type="search" name="q_' . e($prefix) . '" value="' . e(get_str("q_$prefix")) . '" placeholder="' . e($placeholder) . '" aria-label="Tìm kiếm">';
    if ($statusOptions) {
        $h .= '<select name="tt_' . e($prefix) . '" aria-label="Lọc trạng thái" onchange="this.form.submit()"><option value="">Tất cả trạng thái</option>';
        foreach ($statusOptions as $k => $v) {
            $h .= '<option value="' . e($k) . '"' . (get_str("tt_$prefix") === (string)$k ? ' selected' : '') . '>' . e(is_array($v) ? $v[0] : $v) . '</option>';
        }
        $h .= '</select>';
    }
    $h .= '<button class="btn ghost" type="submit">Lọc</button><span style="flex:1"></span>';
    if ($addLabel && $addHref) $h .= '<a class="btn" href="' . e($addHref) . '">' . e($addLabel) . '</a>';
    return $h . '</form>';
}
