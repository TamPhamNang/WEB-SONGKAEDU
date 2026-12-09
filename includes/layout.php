<?php
// Khung giao diện: thanh bên theo vai trò + thanh trên, bám bản mẫu songka-layout.

/** Menu theo vai trò: [tệp, nhãn]. Mục nào chưa có tệp sẽ hiện mờ (đang xây dựng). */
const MENU = [
    'admin' => [
        ['admin/index.php',    'Tổng quan'],
        ['admin/khoahoc.php',  'Khóa học & phòng học'],
        ['admin/lop.php',      'Lớp học'],
        ['admin/xeplop.php',   'Xếp lớp & đề nghị'],
        ['admin/taikhoan.php', 'Tài khoản & vai trò'],
        ['admin/nhatky.php',   'Nhật ký hệ thống'],
        ['admin/xuat.php',     'Xuất Excel'],
        ['admin/saoluu.php',   'Sao lưu & phục hồi'],
    ],
    'giaovien' => [
        ['giaovien/index.php',     'Lịch dạy & lớp của tôi'],
        ['giaovien/lichhoc.php',   'Đổi lịch & học bù'],
        ['giaovien/diemdanh.php',  'Điểm danh'],
        ['giaovien/diem.php',      'Kết quả học tập'],
        ['giaovien/baigiang.php',  'Bài giảng & bài tập'],
    ],
    'hocsinh' => [
        ['hocsinh/index.php',    'Tổng quan'],
        ['hocsinh/lich.php',     'Lịch học'],
        ['hocsinh/ketqua.php',   'Điểm danh & điểm'],
        ['hocsinh/baigiang.php', 'Bài giảng'],
        ['hocsinh/baitap.php',   'Bài tập'],
        ['hocsinh/denghi.php',   'Gửi đề nghị'],
    ],
];

/**
 * In phần đầu trang ứng dụng.
 * $active: đường dẫn tệp của mục menu đang mở (vd 'admin/index.php').
 */
function render_header(string $title, string $active): void
{
    $u = current_user();
    $role = $u['vai_tro'] ?? '';
    $name = $u['ho_ten'] ?? '';
    $parts = preg_split('/\s+/u', trim($name));
    $initial = mb_strtoupper(mb_substr((string)end($parts), 0, 1));
    ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?> – <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body>
<div class="app">
  <aside class="side">
    <a class="brand" href="<?= e(url(home_path($role))) ?>"><i></i><?= e(APP_NAME) ?></a>
    <div class="role"><?= e(label('vai_tro', $role)) ?></div>
    <nav aria-label="Chức năng">
    <?php foreach (MENU[$role] ?? [] as [$file, $text]):
        if (!is_file(APP_ROOT . '/' . $file)): ?>
      <span class="soon" title="Đang xây dựng"><?= e($text) ?></span>
    <?php else: ?>
      <a href="<?= e(url($file)) ?>" class="<?= $file === $active ? 'on' : '' ?>"<?= $file === $active ? ' aria-current="page"' : '' ?>><?= e($text) ?></a>
    <?php endif; endforeach; ?>
    </nav>
  </aside>
  <div class="main">
    <div class="bar">
      <span class="note"><?= e(label('vai_tro', $role)) ?></span>
      <span class="sp"></span>
      <a class="me" href="<?= e(url('hoso.php')) ?>" title="Hồ sơ của tôi · đổi mật khẩu"><span><?= e($name) ?></span><span class="av" aria-hidden="true"><?= e($initial) ?></span></a>
      <form method="post" action="<?= e(url('logout.php')) ?>" style="margin:0">
        <?= csrf_field() ?>
        <button class="btn sm ghost" type="submit">Đăng xuất</button>
      </form>
    </div>
    <main class="content">
      <?= flash_html() ?>
<?php
}

function render_footer(): void
{
    ?>
    </main>
  </div>
</div>
</body>
</html>
<?php
}

/* Các khối giao diện nhỏ giống bản mẫu */

function page_head(string $title, string $sub = ''): string
{
    return '<h1>' . e($title) . '</h1><p class="note">' . e($sub) . '</p>';
}

/** $items: [[số, nhãn], ...] */
function stats(array $items): string
{
    $h = '<div class="stats">';
    foreach ($items as [$n, $l]) $h .= '<div class="stat"><b>' . e($n) . '</b><span>' . e($l) . '</span></div>';
    return $h . '</div>';
}

function panel(string $title, string $bodyHtml): string
{
    return '<div class="panel"><h3>' . e($title) . '</h3>' . $bodyHtml . '</div>';
}

/** Bảng: $head là tiêu đề (văn bản), $rows là các ô đã là HTML an toàn. */
function table(array $head, array $rows, string $empty = 'Chưa có dữ liệu.'): string
{
    if (!$rows) return '<p class="empty">' . e($empty) . '</p>';
    $h = '<div class="tw"><table><thead><tr>';
    foreach ($head as $c) $h .= '<th>' . e($c) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr>';
        foreach ($r as $c) $h .= '<td>' . $c . '</td>';
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}
