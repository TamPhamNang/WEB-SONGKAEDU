<?php
// Tải tệp lên dùng chung (hiện dùng cho tệp bài giảng của giáo viên).
// Tệp được kiểm tra phần mở rộng + nội dung thật (finfo, cấu trúc gói Office), lưu trong uploads/ với tên ngẫu nhiên.

/** Loại tệp bài giảng: phần mở rộng => kiểu MIME chấp nhận. */
const LECTURE_TYPES = [
    'pdf'  => ['application/pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'doc'  => ['application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
    'ppt'  => ['application/vnd.ms-powerpoint', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office'],
];
const LECTURE_MAX = 20 * 1024 * 1024;

/** Gói Office mới (docx, pptx) là tệp zip có phần nội dung chính tương ứng. */
function office_package_ok(string $path, string $ext): bool
{
    $part = ['docx' => 'word/document.xml', 'pptx' => 'ppt/presentation.xml'][$ext] ?? null;
    if ($part === null) return true;
    $data = file_get_contents($path);
    return $data !== false && str_starts_with($data, "PK\x03\x04") && str_contains($data, $part);
}

/**
 * Kiểm tra tệp tải lên ($_FILES[...]). Trả về [lỗi hoặc null, phần mở rộng].
 * $types: [ext => [mime...]], $max: dung lượng tối đa (byte).
 */
function check_upload(?array $f, array $types, int $max): array
{
    $mb = round($max / 1048576);
    $list = strtoupper(implode(', ', array_keys($types)));
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return ['Chọn tệp cần tải lên.', ''];
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > $max) return ["Tệp vượt quá $mb MB.", ''];
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return ['Tải tệp lên không thành công, vui lòng thử lại.', ''];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset($types[$ext])) return ["Chỉ nhận tệp $list.", $ext];
    if ($f['size'] === 0) return ['Tệp rỗng.', $ext];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, $types[$ext], true) || !office_package_ok($f['tmp_name'], $ext)) return ['Nội dung tệp không khớp định dạng .' . $ext . '.', $ext];
    return [null, $ext];
}

/** Lưu tệp đã kiểm tra vào uploads/; trả về [tên lưu, tên gốc đã làm sạch] hoặc null nếu không ghi được. */
function store_upload(array $f, string $ext): ?array
{
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $orig = mb_substr(preg_replace('/[\x00-\x1F\/\\\\]/u', '_', basename($f['name'])), 0, 200);
    return move_uploaded_file($f['tmp_name'], APP_ROOT . '/uploads/' . $stored) ? [$stored, $orig] : null;
}

/** Dung lượng dễ đọc: 820 KB, 3,4 MB. */
function file_size_text(int $b): string
{
    return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
}

/** Biểu tượng tải về (mũi tên xuống). */
function dl_icon(string $href, string $name): string
{
    return '<a class="dl-ic" href="' . e($href) . '" download title="Tải về ' . e($name) . '" aria-label="Tải về ' . e($name) . '">'
        . '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/></svg></a>';
}

/**
 * Dòng tệp: tên (nhấn để xem, mở tab mới) + dòng phụ, biểu tượng tải về bên phải.
 * $titleHtml đã escape; $dlHref null thì không có nút tải (link ngoài).
 */
function file_row(string $titleHtml, string $viewHref, ?string $dlHref, string $metaHtml = '', string $name = ''): string
{
    return '<div class="file-row"><div class="file-main"><a class="file-name" href="' . e($viewHref) . '" target="_blank" rel="noopener noreferrer">' . $titleHtml . '</a>'
        . ($metaHtml !== '' ? '<span class="note">' . $metaHtml . '</span>' : '') . '</div>'
        . ($dlHref ? dl_icon($dlHref, $name) : '') . '</div>';
}

/** Dòng tệp cho bài giảng: tên là tiêu đề, dòng phụ là $metaHtml hoặc tên tệp · dung lượng. */
function lecture_row(array $g, ?string $metaHtml = null): string
{
    $file = !empty($g['tep_luu']);
    $meta = $metaHtml ?? ($file ? e($g['ten_tep_goc'] . ' · ' . file_size_text((int)$g['kich_thuoc'])) : 'Liên kết ngoài');
    return file_row(e($g['tieu_de']), lecture_href($g), $file ? url('taibaigiang.php?id=' . $g['id'] . '&tai=1') : null, $meta, $file ? $g['ten_tep_goc'] : '');
}

/** Dòng tệp cho bài làm học sinh nộp: nhấn tên để xem (PDF mở trên trình duyệt), biểu tượng để tải về. */
function submission_row(int $nopId, string $fileName, int $size, string $extraMeta = ''): string
{
    return file_row(e($fileName), url('tainop.php?id=' . $nopId . '&xem=1'), url('tainop.php?id=' . $nopId),
        e(file_size_text($size) . $extraMeta), $fileName);
}

/** Đường dẫn mở tài liệu của bài giảng: tệp tải lên (qua taibaigiang.php) hoặc link ngoài. */
function lecture_href(array $g): string
{
    return !empty($g['tep_luu']) ? url('taibaigiang.php?id=' . $g['id']) : (string)$g['duong_dan'];
}
