<?php
// Hàm tiện ích dùng chung.

/** Thoát HTML. */
function e(mixed $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Đường dẫn gốc của website (đã mã hóa URL, không có dấu / cuối). */
function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;
    if (BASE_URL !== '') return $base = rtrim(BASE_URL, '/');

    $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $app = realpath(APP_ROOT) ?: APP_ROOT;
    $doc = rtrim(str_replace('\\', '/', $doc), '/');
    $app = str_replace('\\', '/', $app);
    if ($doc !== '' && stripos($app, $doc) === 0) {
        $rel = trim(substr($app, strlen($doc)), '/');
        $base = $rel === '' ? '' : '/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
    } else {
        $base = '';
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Gọi ở đầu mọi xử lý POST. */
function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Phiên làm việc đã hết hạn hoặc yêu cầu không hợp lệ. Vui lòng tải lại trang.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/* ---------- Thông báo một lần (flash) ---------- */

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function flash_html(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        $out .= '<div class="alert ' . e($type) . '" role="status">' . e($msg) . '</div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/* ---------- Nhật ký hệ thống (chỉ ghi thêm) ---------- */

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

function write_log(string $action, ?string $object = null, ?string $detail = null, ?array $actor = null): void
{
    $actor ??= current_user();
    q('INSERT INTO nhat_ky (tai_khoan_id, ten_dang_nhap, hanh_dong, doi_tuong, chi_tiet, ip) VALUES (?,?,?,?,?,?)', [
        $actor['id'] ?? null,
        $actor['ten_dang_nhap'] ?? null,
        $action, $object, $detail, client_ip(),
    ]);
}

/* ---------- Nhãn trạng thái ---------- */

const LABELS = [
    'vai_tro'      => ['admin' => 'Quản trị viên', 'giaovien' => 'Giáo viên', 'hocsinh' => 'Học sinh'],
    'tk'           => ['hoat_dong' => ['Hoạt động', 'g'], 'bi_khoa' => ['Bị khóa', 'r']],
    'hs'           => ['dang_hoc' => ['Đang học', 'g'], 'ngung_hoc' => ['Ngừng học', 'y'], 'bao_luu' => ['Bảo lưu', 'y']],
    'gv'           => ['dang_day' => ['Đang dạy', 'g'], 'tam_nghi' => ['Tạm nghỉ', 'y'], 'nghi_viec' => ['Nghỉ việc', 'r']],
    'khoa'         => ['dang_mo' => ['Đang mở', 'g'], 'tam_ngung' => ['Tạm ngưng', 'y']],
    'lop'          => ['cho_lich' => ['Chờ khai giảng', 'y'], 'dang_hoc' => ['Đang học', 'g'], 'ket_thuc' => ['Kết thúc', ''], 'da_huy' => ['Đã hủy', 'r']],
    'dk'           => ['hieu_luc' => ['Hiệu lực', 'g'], 'da_chuyen' => ['Đã chuyển', ''], 'ngung_hoc' => ['Ngừng học', 'y'], 'bao_luu' => ['Bảo lưu', 'y'], 'ket_thuc' => ['Kết thúc', ''], 'da_huy' => ['Đã hủy', 'r']],
    'buoi'         => ['da_len_lich' => ['Đã lên lịch', ''], 'hoan_tat' => ['Hoàn tất', 'g'], 'da_huy' => ['Đã hủy', 'r']],
    'dd'           => ['co_mat' => ['Có mặt', 'g'], 'di_muon' => ['Đi muộn', 'y'], 'vang_co_phep' => ['Vắng có phép', 'y'], 'vang_khong_phep' => ['Vắng không phép', 'r']],
    'dn_loai'      => ['chuyen_lop' => 'Chuyển lớp', 'ngung_hoc' => 'Ngừng học', 'bao_nghi' => 'Báo nghỉ', 'doi_buoi' => 'Đổi buổi'],
    'dn'           => ['cho_xu_ly' => ['Chờ xử lý', 'y'], 'da_duyet' => ['Đã duyệt', 'g'], 'tu_choi' => ['Từ chối', 'r'], 'da_rut' => ['Đã rút', '']],
];

function tag(string $text, string $cls = ''): string
{
    return '<span class="tag ' . e($cls) . '">' . e($text) . '</span>';
}

/** Hiển thị nhãn trạng thái có màu: status_tag('lop', 'dang_hoc'). */
function status_tag(string $group, ?string $value): string
{
    $v = LABELS[$group][$value ?? ''] ?? null;
    if ($v === null) return e($value);
    return is_array($v) ? tag($v[0], $v[1]) : e($v);
}

function label(string $group, ?string $value): string
{
    $v = LABELS[$group][$value ?? ''] ?? $value;
    return is_array($v) ? $v[0] : (string)$v;
}

/* ---------- Ngày giờ ---------- */

function fmt_date(?string $d, string $f = 'd/m/Y'): string
{
    return $d ? date($f, strtotime($d)) : '—';
}

function fmt_time(?string $t): string
{
    return $t ? substr($t, 0, 5) : '';
}

const THU = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];

function thu_ngay(string $d): string
{
    return THU[(int)date('w', strtotime($d))] . ', ' . date('d/m', strtotime($d));
}

/** Thứ 2 của tuần chứa ngày $d (Y-m-d). */
function week_monday(?string $d = null): string
{
    $t = strtotime($d ?? 'today');
    return date('Y-m-d', strtotime('-' . ((int)date('N', $t) - 1) . ' days', $t));
}

/* ---------- Lưới lịch tuần (giống bản mẫu) ---------- */

/* Ca học cố định: mỗi buổi học 1,5 giờ, hai ca liền nhau cách 30 phút; nghỉ trưa 11:30–14:00.
   Mọi buổi học phải rơi đúng một ca. */
const CA_HOC = [
    1 => ['08:00', '09:30'],
    2 => ['10:00', '11:30'],
    3 => ['14:00', '15:30'],
    4 => ['16:00', '17:30'],
    5 => ['18:00', '19:30'],
    6 => ['20:00', '21:30'],
];

/** Thứ trong tuần theo ISO (1 = Thứ 2 … 7 = Chủ nhật). */
const THU_TUAN = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];

function ca_label(int $ca): string
{
    return isset(CA_HOC[$ca]) ? 'Ca ' . $ca . ' · ' . CA_HOC[$ca][0] . '–' . CA_HOC[$ca][1] : '';
}

/** [số ca => "Ca 1 · 08:00–09:30"] cho ô chọn. */
function ca_options(): array
{
    $o = [];
    foreach (CA_HOC as $k => $_) $o[$k] = ca_label($k);
    return $o;
}

/** Số ca ứng với giờ bắt đầu (HH:MM hoặc HH:MM:SS), null nếu không phải ca cố định. */
function ca_of(?string $start): ?int
{
    foreach (CA_HOC as $k => [$s]) if ($s === fmt_time($start)) return $k;
    return null;
}

/** "1,3,5" -> "T2, T4, T6". */
function thu_text(?string $thu): string
{
    if (!$thu) return '';
    return implode(', ', array_map(fn($d) => THU_TUAN[(int)$d] ?? '?', explode(',', $thu)));
}

/**
 * $sessions: mảng buổi học có các khóa ngay, gio_bat_dau, gio_ket_thuc, ten_lop, ten_phong.
 * Hiển thị thứ 2 → Chủ nhật; mỗi buổi đặt vào ca theo giờ bắt đầu.
 */
function week_grid(array $sessions, string $monday): string
{
    $cells = [];
    $starts = array_column(CA_HOC, 0);
    foreach ($sessions as $s) {
        $day = (int)((strtotime($s['ngay']) - strtotime($monday)) / 86400);
        if ($day < 0 || $day > 6) continue;
        $start = fmt_time($s['gio_bat_dau']);
        // ca cuối cùng có giờ bắt đầu <= giờ của buổi (buổi lệch ca vẫn hiện ở ca gần nhất)
        $slot = 1;
        foreach ($starts as $i => $from) if ($start >= $from) $slot = $i + 1;
        $cells[$day][$slot][] = $s;
    }
    $today = date('Y-m-d');
    $h = '<div class="week"><div></div>';
    for ($d = 0; $d < 7; $d++) {
        $date = date('Y-m-d', strtotime("$monday +$d day"));
        $h .= '<div class="h">' . THU[($d + 1) % 7] . ' <span class="note">' . date('d/m', strtotime($date)) . '</span></div>';
    }
    foreach (CA_HOC as $i => [$from, $to]) {
        $h .= '<div class="ca">Ca ' . $i . '<br><span class="note">' . $from . '–' . $to . '</span></div>';
        for ($d = 0; $d < 7; $d++) {
            $isToday = date('Y-m-d', strtotime("$monday +$d day")) === $today ? ' today' : '';
            $list = $cells[$d][$i] ?? [];
            if (!$list) { $h .= '<div class="c' . $isToday . '"></div>'; continue; }
            $h .= '<div class="c has' . $isToday . '">';
            foreach ($list as $s) {
                $h .= '<b>' . e($s['ten_lop']) . '</b><small>' . e($s['ten_phong']) . ' · '
                    . fmt_time($s['gio_bat_dau']) . '–' . fmt_time($s['gio_ket_thuc']) . '</small>';
            }
            $h .= '</div>';
        }
    }
    return $h . '</div>';
}

/** Đường dẫn tệp tĩnh kèm phiên bản theo thời điểm sửa, để trình duyệt tải lại khi tệp thay đổi. */
function asset(string $path): string
{
    $file = APP_ROOT . '/' . ltrim($path, '/');
    return url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}
