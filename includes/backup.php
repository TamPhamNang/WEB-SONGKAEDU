<?php
// Sao lưu / phục hồi CSDL bằng PHP thuần (không cần mysqldump).
// Định dạng tệp: dòng đầu là dấu nhận dạng; mỗi câu lệnh SQL nằm trên đúng một dòng
// (xuống dòng trong dữ liệu được PDO::quote mã hóa thành \n), nên phục hồi chỉ cần chạy từng dòng.

// Từ v2, tệp bài nộp trong uploads/ được kèm theo: mỗi tệp một dòng "-- TEP <tên> <base64>".
// Bản v1 (cấu trúc dữ liệu cũ, không kèm tệp) không còn phục hồi được.

const BACKUP_DIR = APP_ROOT . '/backups';
const UPLOAD_DIR = APP_ROOT . '/uploads';
const BACKUP_MAGIC = '-- SONGKA-EDU-BACKUP v2';
const UPLOAD_NAME_RE = '/^[0-9a-f]{32}\.(pdf|docx?|pptx?)$/';

/** Tên tệp sao lưu hợp lệ (chặn ../ và tệp lạ). */
function backup_name_ok(string $name): bool
{
    return (bool)preg_match('/^songka_[0-9A-Za-z_\-]+\.sql$/', $name) && is_file(BACKUP_DIR . '/' . $name);
}

/** Tạo bản sao lưu, trả về tên tệp. */
function backup_create(string $suffix = ''): string
{
    set_time_limit(300);
    if (!is_dir(BACKUP_DIR)) mkdir(BACKUP_DIR, 0775, true);
    $name = 'songka_' . date('Ymd_His') . ($suffix ? "_$suffix" : '') . '.sql';
    $fh = fopen(BACKUP_DIR . '/' . $name, 'wb');
    $pdo = db();
    $w = fn(string $line) => fwrite($fh, $line . "\n");

    $w(BACKUP_MAGIC);
    $w('-- Cơ sở dữ liệu: ' . DB_NAME . ' · tạo lúc ' . date('Y-m-d H:i:s'));
    $w('SET NAMES utf8mb4;');
    $w('SET FOREIGN_KEY_CHECKS = 0;');

    $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) {
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        $w("DROP TABLE IF EXISTS `$t`;");
        $w(preg_replace('/\s*\R\s*/', ' ', $create) . ';');

        // Bỏ cột sinh tự động (vd trung_binh) khỏi INSERT – CSDL tự tính lại
        $cols = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `$t`") as $c) {
            if (!preg_match('/GENERATED|VIRTUAL|PERSISTENT|STORED/i', $c['Extra'])) $cols[] = $c['Field'];
        }
        $colList = '`' . implode('`,`', $cols) . '`';
        $st = $pdo->query("SELECT $colList FROM `$t`");
        $batch = [];
        while ($row = $st->fetch(PDO::FETCH_NUM)) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
            if (count($batch) === 200) { $w("INSERT INTO `$t` ($colList) VALUES " . implode(',', $batch) . ';'); $batch = []; }
        }
        if ($batch) $w("INSERT INTO `$t` ($colList) VALUES " . implode(',', $batch) . ';');
    }
    $w('SET FOREIGN_KEY_CHECKS = 1;');
    // Tệp bài nộp (tên do hệ thống sinh ngẫu nhiên)
    foreach (glob(UPLOAD_DIR . '/*') ?: [] as $file) {
        $base = basename($file);
        if (is_file($file) && preg_match(UPLOAD_NAME_RE, $base)) $w("-- TEP $base " . base64_encode((string)file_get_contents($file)));
    }
    $w('-- HET');
    fclose($fh);
    return $name;
}

/** Kiểm tra tệp có đúng định dạng sao lưu của hệ thống. Trả về thông báo lỗi hoặc null. */
function backup_validate(string $path): ?string
{
    $fh = @fopen($path, 'rb');
    if (!$fh) return 'Không đọc được tệp.';
    $first = rtrim((string)fgets($fh), "\r\n");
    fseek($fh, max(0, filesize($path) - 64));
    $tail = stream_get_contents($fh);
    fclose($fh);
    if (str_starts_with($first, '-- SONGKA-EDU-BACKUP v1')) {
        return 'Đây là bản sao lưu định dạng cũ (v1): cấu trúc dữ liệu đã thay đổi (ngày nghỉ, bảo lưu, đổi buổi, hạn chốt điểm danh) và bản này không kèm tệp bài nộp, nên không phục hồi được. Hãy dùng bản sao lưu tạo từ phiên bản hiện tại.';
    }
    if ($first !== BACKUP_MAGIC) return 'Tệp không phải bản sao lưu của hệ thống Song Ka Edu.';
    if (!str_contains($tail, '-- HET')) return 'Tệp sao lưu không đầy đủ (bị cắt ngang).';
    return null;
}

/** Phục hồi từ tệp. Chạy từng câu lệnh; lỗi ở đâu dừng ở đó và ném ngoại lệ. Trả về số câu lệnh đã chạy. */
function backup_restore(string $path): int
{
    set_time_limit(600);
    if ($err = backup_validate($path)) throw new DomainException($err);
    $pdo = db();
    $fh = fopen($path, 'rb');
    $n = 0;
    try {
        while (($line = fgets($fh)) !== false) {
            $line = rtrim($line, "\r\n");
            if (str_starts_with($line, '-- TEP ')) {
                // Khôi phục tệp bài nộp; bỏ qua tên lạ để không ghi ra ngoài thư mục uploads
                [, , $base, $data] = explode(' ', $line, 4) + [null, null, '', ''];
                if (preg_match(UPLOAD_NAME_RE, $base) && ($bin = base64_decode($data, true)) !== false) {
                    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
                    file_put_contents(UPLOAD_DIR . '/' . $base, $bin);
                }
                continue;
            }
            if ($line === '' || str_starts_with($line, '--')) continue;
            $pdo->exec($line);
            $n++;
        }
    } finally {
        fclose($fh);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    return $n;
}
