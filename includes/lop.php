<?php
// Nghiệp vụ lớp học dùng chung: đăng ký, chuyển lớp, ngừng học, kiểm tra trùng lịch.
// Các hàm ném DomainException kèm thông báo tiếng Việt khi vi phạm quy tắc;
// nơi gọi bọc trong tx() để mọi thay đổi cùng thành công hoặc cùng hủy.

/** Chạy $fn trong một giao dịch (dùng lại giao dịch đang mở nếu có). */
function tx(callable $fn): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Số đăng ký đang hiệu lực của lớp. */
function class_size(int $lopId): int
{
    return (int)q_val("SELECT COUNT(*) FROM dang_ky WHERE lop_hoc_id = ? AND trang_thai = 'hieu_luc'", [$lopId]);
}

/** Tên ngày nghỉ lễ nếu $ngay là ngày nghỉ, ngược lại null. */
function holiday_name(string $ngay): ?string
{
    $t = q_val('SELECT ten FROM ngay_nghi WHERE ngay = ?', [$ngay]);
    return $t === null ? null : (string)$t;
}

/**
 * Ngày cắt danh sách lớp khi vào / rời lớp trong ngày: nếu hôm nay lớp đã có buổi bắt đầu thì danh sách của buổi đó
 * giữ nguyên, thay đổi tính từ ngày mai. Ngày khác hôm nay trả về nguyên.
 */
function cut_date(int $lopId, string $date): string
{
    if ($date !== date('Y-m-d')) return $date;
    $started = q_val("SELECT 1 FROM buoi_hoc WHERE lop_hoc_id = ? AND ngay = CURDATE() AND trang_thai <> 'da_huy'
                      AND gio_bat_dau <= CURTIME() LIMIT 1", [$lopId]);
    return $started ? date('Y-m-d', strtotime('+1 day')) : $date;
}

/** Số buổi lớp còn thiếu so với số buổi của khóa học (buổi đã hủy mà chưa xếp bù). */
function owed_sessions(int $lopId): int
{
    return (int)q_val("SELECT GREATEST(0, k.so_buoi - (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy'))
                       FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id WHERE l.id = ?", [$lopId]);
}

/** Lớp đã khai giảng (đang học, đã tới ngày khai giảng): không được đổi lịch nữa. */
function class_started(array $lop): bool
{
    return $lop['trang_thai'] === 'dang_hoc' && $lop['ngay_bat_dau'] && $lop['ngay_bat_dau'] <= date('Y-m-d');
}

/**
 * Ô chọn buổi học nhóm theo lớp và tuần học: ["Lớp · Tuần 5" => [id => "Buổi 13 · nội dung"]] (không hiện ngày).
 * Tuần tính từ tuần khai giảng của lớp (tuần chứa ngày khai giảng là Tuần 1); số buổi đếm các buổi không bị hủy theo thứ tự thời gian.
 * $where: điều kiện SQL thêm trên bảng buoi_hoc b; $desc: buổi mới nhất lên trước.
 */
function session_week_options(string $where, array $params, bool $desc = false): array
{
    $rows = q_all("SELECT * FROM (
                       SELECT b.id, b.ngay, b.gio_bat_dau, b.noi_dung, b.lop_hoc_id, l.ma ma_lop, l.ten ten_lop, l.ngay_bat_dau,
                              ROW_NUMBER() OVER (PARTITION BY b.lop_hoc_id ORDER BY b.ngay, b.gio_bat_dau, b.id) so_buoi
                       FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id WHERE b.trang_thai <> 'da_huy' AND b.lop_hoc_id IN (
                           SELECT b.lop_hoc_id FROM buoi_hoc b WHERE $where)) x
                   WHERE x.id IN (SELECT b.id FROM buoi_hoc b WHERE $where)
                   ORDER BY x.ma_lop, x.ngay " . ($desc ? 'DESC' : 'ASC') . ", x.gio_bat_dau " . ($desc ? 'DESC' : 'ASC'), [...$params, ...$params]);
    $out = [];
    foreach ($rows as $r) {
        $start = $r['ngay_bat_dau'] ?: $r['ngay'];
        $mon0 = strtotime('monday this week', strtotime($start));
        $mon = strtotime('monday this week', strtotime($r['ngay']));
        $week = intdiv((int)round(($mon - $mon0) / 86400), 7) + 1;
        $group = "{$r['ten_lop']} ({$r['ma_lop']}) · Tuần $week";
        $out[$group][$r['id']] = "Buổi {$r['so_buoi']}" . ($r['noi_dung'] ? " · {$r['noi_dung']}" : '');
    }
    return $out;
}

/** Số buổi lớp đã học (đã tới giờ bắt đầu, không bị hủy). */
function held_sessions(int $lopId): int
{
    return (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy'
                       AND TIMESTAMP(ngay, gio_bat_dau) <= NOW()", [$lopId]);
}

/** Điều kiện SQL: lớp chờ khai giảng đã quá ngày khai giảng (lịch của lớp không còn giá trị cho tới khi dời lịch). */
function overdue_sql(string $l = 'l'): string
{
    return "($l.trang_thai = 'cho_lich' AND $l.ngay_bat_dau < CURDATE())";
}

/** Điều kiện SQL: hạn chốt điểm danh của buổi $b (mặc định 23:00 ngày học, quản trị viên có thể gia hạn). */
function deadline_sql(string $b = 'b'): string
{
    return "COALESCE($b.han_chot, TIMESTAMP($b.ngay, '23:00:00'))";
}

/** Mô tả ngắn một buổi: "Thứ 2, 08/12 18:00–19:30". */
function session_text(array $b): string
{
    return thu_ngay($b['ngay']) . ' ' . fmt_time($b['gio_bat_dau']) . '–' . fmt_time($b['gio_ket_thuc']);
}

/**
 * Buổi sắp tới của lớp $lopId trùng giờ với lớp khác mà học sinh đang học.
 * $ignoreLopId: bỏ qua lớp này (lớp cũ khi chuyển lớp).
 */
function student_conflicts(int $hsId, int $lopId, ?int $ignoreLopId = null): array
{
    return q_all(
        "SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma, l.ten
         FROM buoi_hoc a
         JOIN buoi_hoc b ON b.ngay = a.ngay AND a.gio_bat_dau < b.gio_ket_thuc AND b.gio_bat_dau < a.gio_ket_thuc
                        AND b.lop_hoc_id <> a.lop_hoc_id AND b.trang_thai <> 'da_huy'
         JOIN dang_ky d ON d.lop_hoc_id = b.lop_hoc_id AND d.hoc_sinh_id = ? AND d.trang_thai = 'hieu_luc'
         JOIN lop_hoc l ON l.id = b.lop_hoc_id
         WHERE a.lop_hoc_id = ? AND a.ngay >= CURDATE() AND a.trang_thai <> 'da_huy' AND b.lop_hoc_id <> ?
         ORDER BY a.ngay, a.gio_bat_dau LIMIT 3",
        [$hsId, $lopId, $ignoreLopId ?? 0]);
}

/** Buổi khác của giáo viên trùng khoảng thời gian (bỏ qua buổi $exceptBuoi). Trả về buổi trùng đầu tiên hoặc null. */
function teacher_busy(int $gvId, string $ngay, string $start, string $end, ?int $exceptBuoi = null): ?array
{
    return q_one(
        "SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma, l.ten FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
         WHERE b.giao_vien_id = ? AND b.ngay = ? AND b.gio_bat_dau < ? AND ? < b.gio_ket_thuc
               AND b.trang_thai <> 'da_huy' AND b.id <> ? LIMIT 1",
        [$gvId, $ngay, $end, $start, $exceptBuoi ?? 0]);
}

/** Câu thông báo trùng lịch. */
function conflict_msg(string $who, array $c): string
{
    return "$who trùng lịch với lớp {$c['ma']} – {$c['ten']} (" . session_text($c) . ').';
}

/**
 * Cho học sinh vào lớp. Kiểm tra: lớp còn tiếp nhận, hồ sơ đang học, chưa có trong lớp,
 * còn chỗ, không trùng lịch. Khóa dòng lớp (FOR UPDATE) để hai người thêm cùng lúc không vượt sĩ số.
 * Trả về id đăng ký mới.
 */
function enroll(int $hsId, int $lopId, string $date, int $by, ?int $fromDk = null, ?int $ignoreLopId = null): int
{
    $lop = q_one('SELECT * FROM lop_hoc WHERE id = ? FOR UPDATE', [$lopId]);
    if (!$lop) throw new DomainException('Không tìm thấy lớp.');
    $hs = q_one('SELECT ma, ho_ten, trang_thai FROM hoc_sinh WHERE id = ?', [$hsId]);
    if (!$hs) throw new DomainException('Không tìm thấy học sinh.');
    $who = "{$hs['ma']} – {$hs['ho_ten']}";

    if (!in_array($lop['trang_thai'], ['cho_lich', 'dang_hoc'], true)) {
        throw new DomainException("Lớp {$lop['ma']} đang ở trạng thái \"" . label('lop', $lop['trang_thai']) . '", không tiếp nhận học sinh.');
    }
    if ($lop['trang_thai'] === 'cho_lich' && $lop['ngay_bat_dau'] && $lop['ngay_bat_dau'] < date('Y-m-d')) {
        throw new DomainException("Lớp {$lop['ma']} đã quá ngày khai giảng (" . fmt_date($lop['ngay_bat_dau']) . ') mà chưa khai giảng. Dời lịch khai giảng trước khi xếp học sinh.');
    }
    // Học sinh đang bảo lưu được xếp lại lớp; hồ sơ trở về "Đang học"
    if (!in_array($hs['trang_thai'], ['dang_hoc', 'bao_luu'], true)) {
        throw new DomainException("$who đang ở trạng thái \"" . label('hs', $hs['trang_thai']) . '". Cập nhật hồ sơ trước khi xếp lớp.');
    }
    if (!valid_date($date)) throw new DomainException('Ngày hiệu lực không hợp lệ.');
    // Không ghi lùi: đổi danh sách lớp ở quá khứ sẽ làm sai các buổi đã điểm danh
    if ($date < date('Y-m-d')) throw new DomainException('Ngày hiệu lực không được ở quá khứ (sớm nhất là hôm nay).');
    // Buổi hôm nay đã bắt đầu thì học sinh mới vào từ ngày mai
    $date = cut_date($lopId, $date);
    if ($lop['ngay_ket_thuc'] && $date > $lop['ngay_ket_thuc']) {
        throw new DomainException("Ngày hiệu lực sau ngày kết thúc của lớp {$lop['ma']} (" . fmt_date($lop['ngay_ket_thuc']) . ').');
    }
    if (q_val("SELECT 1 FROM dang_ky WHERE hoc_sinh_id = ? AND lop_hoc_id = ? AND trang_thai = 'hieu_luc'", [$hsId, $lopId])) {
        throw new DomainException("$who đã có trong lớp {$lop['ma']}.");
    }
    // Mỗi học sinh chỉ học một khóa học tại một thời điểm (khi chuyển lớp, đăng ký cũ đã được kết thúc trước)
    if ($cur = q_one("SELECT l.ma, l.ten, k.ten ten_khoa FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id JOIN khoa_hoc k ON k.id = l.khoa_hoc_id
                      WHERE d.hoc_sinh_id = ? AND d.trang_thai = 'hieu_luc' LIMIT 1", [$hsId])) {
        throw new DomainException("$who đang học lớp {$cur['ma']} – {$cur['ten']} (khóa {$cur['ten_khoa']}). Mỗi học sinh chỉ học một khóa tại một thời điểm: "
            . 'hãy dùng Chuyển lớp, hoặc kết thúc lớp hiện tại trước.');
    }
    $size = class_size($lopId);
    if ($size >= (int)$lop['si_so_toi_da']) {
        throw new DomainException("Lớp {$lop['ma']} đã đủ sĩ số ($size/{$lop['si_so_toi_da']}). Hãy chọn lớp khác.");
    }
    // Phòng của các buổi sắp tới phải đủ chỗ cho sĩ số mới (buổi có thể đã được đổi sang phòng nhỏ hơn)
    $minRoom = q_one("SELECT p.ten, p.suc_chua FROM buoi_hoc b JOIN phong_hoc p ON p.id = b.phong_hoc_id
                      WHERE b.lop_hoc_id = ? AND b.trang_thai <> 'da_huy' AND TIMESTAMP(b.ngay, b.gio_bat_dau) > NOW()
                      ORDER BY p.suc_chua LIMIT 1", [$lopId]);
    if ($minRoom && (int)$minRoom['suc_chua'] < $size + 1) {
        throw new DomainException("Lớp {$lop['ma']} có buổi sắp tới ở phòng {$minRoom['ten']} chỉ {$minRoom['suc_chua']} chỗ, không thêm được học sinh thứ " . ($size + 1) . '.');
    }
    // Tiến độ: học sinh mới chỉ vào lớp chưa học quá nửa khóa; chuyển lớp cùng khóa thì không giới hạn,
    // chuyển sang khóa khác chỉ vào lớp chưa bắt đầu học
    $soBuoi = (int)q_val('SELECT so_buoi FROM khoa_hoc WHERE id = ?', [$lop['khoa_hoc_id']]);
    $held = held_sessions($lopId);
    $oldKhoa = $ignoreLopId ? (int)q_val('SELECT khoa_hoc_id FROM lop_hoc WHERE id = ?', [$ignoreLopId]) : null;
    if ($fromDk === null && $held * 2 > $soBuoi) {
        throw new DomainException("Lớp {$lop['ma']} đã học $held/$soBuoi buổi (quá nửa khóa), không nhận học sinh mới. Hãy chọn lớp sắp khai giảng.");
    }
    if ($fromDk !== null && $oldKhoa !== (int)$lop['khoa_hoc_id'] && $held > 0) {
        throw new DomainException("Lớp {$lop['ma']} thuộc khóa học khác và đã học $held/$soBuoi buổi. Chỉ chuyển sang khóa khác vào lớp chưa bắt đầu học.");
    }
    if ($c = student_conflicts($hsId, $lopId, $ignoreLopId)) {
        throw new DomainException(conflict_msg($who, $c[0]));
    }

    q('INSERT INTO dang_ky (hoc_sinh_id, lop_hoc_id, ngay_hieu_luc, chuyen_tu_id, created_by) VALUES (?,?,?,?,?)',
        [$hsId, $lopId, $date, $fromDk, $by]);
    $id = (int)db()->lastInsertId();
    if ($hs['trang_thai'] === 'bao_luu') q("UPDATE hoc_sinh SET trang_thai = 'dang_hoc' WHERE id = ?", [$hsId]);
    refresh_class_status($lopId);
    return $id;
}

/** Lấy đăng ký đang hiệu lực (khóa dòng). */
function active_enrollment(int $dkId): array
{
    $dk = q_one("SELECT d.*, h.ma ma_hs, h.ho_ten, l.ma ma_lop FROM dang_ky d
                 JOIN hoc_sinh h ON h.id = d.hoc_sinh_id JOIN lop_hoc l ON l.id = d.lop_hoc_id
                 WHERE d.id = ? FOR UPDATE", [$dkId]);
    if (!$dk) throw new DomainException('Không tìm thấy đăng ký.');
    if ($dk['trang_thai'] !== 'hieu_luc') throw new DomainException("Đăng ký của {$dk['ma_hs']} ở lớp {$dk['ma_lop']} không còn hiệu lực.");
    return $dk;
}

/**
 * Chuyển lớp: kết thúc đăng ký cũ (giữ lịch sử điểm danh, điểm) và tạo đăng ký mới, trong một giao dịch.
 * Trả về id đăng ký mới.
 */
function transfer(int $dkId, int $newLopId, string $date, int $by): int
{
    return tx(function () use ($dkId, $newLopId, $date, $by) {
        $dk = active_enrollment($dkId);
        if ((int)$dk['lop_hoc_id'] === $newLopId) throw new DomainException('Lớp mới trùng với lớp hiện tại.');
        if (!valid_date($date) || $date < date('Y-m-d')) throw new DomainException('Ngày chuyển không được ở quá khứ (sớm nhất là hôm nay).');
        // Chuyển trong ngày: buổi đã bắt đầu (của lớp cũ hoặc lớp mới) giữ nguyên danh sách, chuyển tính từ ngày mai
        $date = max(cut_date((int)$dk['lop_hoc_id'], $date), cut_date($newLopId, $date));
        if ($date < $dk['ngay_hieu_luc']) {
            throw new DomainException('Ngày chuyển phải từ ngày vào lớp cũ (' . fmt_date($dk['ngay_hieu_luc']) . ') trở đi.');
        }
        q("UPDATE dang_ky SET trang_thai = 'da_chuyen', ngay_ket_thuc = ? WHERE id = ?", [$date, $dkId]);
        close_requests('dang_ky_id = ?', [$dkId], "Học sinh đã được chuyển sang lớp khác.");
        return enroll((int)$dk['hoc_sinh_id'], $newLopId, $date, $by, $dkId, (int)$dk['lop_hoc_id']);
    });
}

/**
 * Kết thúc đăng ký (ngừng học / hủy). Nếu $markStudent và học sinh không còn lớp nào,
 * hồ sơ chuyển sang "Ngừng học".
 */
function end_enrollment(int $dkId, string $status, string $date, bool $markStudent = false): array
{
    return tx(function () use ($dkId, $status, $date, $markStudent) {
        $dk = active_enrollment($dkId);
        $date = cut_date((int)$dk['lop_hoc_id'], $date);
        if ($date < $dk['ngay_hieu_luc']) $date = $dk['ngay_hieu_luc'];
        q('UPDATE dang_ky SET trang_thai = ?, ngay_ket_thuc = ? WHERE id = ?', [$status, $date, $dkId]);
        close_requests('dang_ky_id = ?', [$dkId], 'Đăng ký ở lớp này đã kết thúc.');
        if ($markStudent && !q_val("SELECT COUNT(*) FROM dang_ky WHERE hoc_sinh_id = ? AND trang_thai = 'hieu_luc'", [$dk['hoc_sinh_id']])) {
            q("UPDATE hoc_sinh SET trang_thai = 'ngung_hoc' WHERE id = ?", [$dk['hoc_sinh_id']]);
        }
        return $dk;
    });
}

/**
 * Bảo lưu: kết thúc đăng ký ở trạng thái "Bảo lưu", ghi lại số buổi còn lại, hồ sơ học sinh chuyển sang "Bảo lưu".
 * Khi quay lại, quản trị viên xếp học sinh vào lớp cùng khóa (hàm enroll nhận học sinh bảo lưu).
 * Trả về [đăng ký, số buổi còn lại].
 */
function reserve_enrollment(int $dkId, string $date, string $note): array
{
    return tx(function () use ($dkId, $date, $note) {
        if (!valid_date($date) || $date < date('Y-m-d')) throw new DomainException('Ngày bảo lưu không được ở quá khứ.');
        $dk = active_enrollment($dkId);
        $lopId = (int)$dk['lop_hoc_id'];
        $date = max(cut_date($lopId, $date), $dk['ngay_hieu_luc']);
        $left = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy' AND ngay >= ?", [$lopId, $date])
              + owed_sessions($lopId);
        q("UPDATE dang_ky SET trang_thai = 'bao_luu', ngay_ket_thuc = ?, ghi_chu = ? WHERE id = ?",
            [$date, mb_substr("Bảo lưu từ " . fmt_date($date) . ", còn $left buổi" . ($note !== '' ? ": $note" : ''), 0, 255), $dkId]);
        close_requests('dang_ky_id = ?', [$dkId], 'Học sinh đã bảo lưu.');
        q("UPDATE hoc_sinh SET trang_thai = 'bao_luu' WHERE id = ?", [$dk['hoc_sinh_id']]);
        return [$dk, $left];
    });
}

/**
 * Đề nghị đang chờ không còn ý nghĩa (đăng ký đã kết thúc, buổi đã hủy, lớp đã đóng) -> tự đóng ở trạng thái "Từ chối"
 * kèm lý do, để quản trị viên không duyệt nhầm và người gửi biết kết quả. $where là điều kiện SQL trên bảng de_nghi.
 */
function close_requests(string $where, array $params, string $reason): int
{
    return q("UPDATE de_nghi SET trang_thai = 'tu_choi', xu_ly_luc = NOW(), phan_hoi = ?
              WHERE trang_thai = 'cho_xu_ly' AND ($where)", ['Tự đóng: ' . $reason, ...$params])->rowCount();
}

/** Đóng mọi đề nghị đang chờ liên quan đến lớp: của học sinh trong lớp, xin chuyển sang lớp, báo nghỉ buổi của lớp. */
function close_class_requests(int $lopId, string $reason): int
{
    return close_requests('dang_ky_id IN (SELECT id FROM dang_ky WHERE lop_hoc_id = ?) OR lop_dich_id = ?
                           OR buoi_hoc_id IN (SELECT id FROM buoi_hoc WHERE lop_hoc_id = ?)', [$lopId, $lopId, $lopId], $reason);
}

/**
 * Lớp "Chờ khai giảng" tự chuyển sang "Đang học" khi có giáo viên, có lịch và đủ sĩ số tối thiểu.
 * Lớp đã qua ngày khai giảng mà vẫn chờ thì không tự chuyển (các buổi đã qua không được học):
 * quản trị viên phải dời lịch khai giảng hoặc hủy lớp.
 * Gọi sau khi mở lớp, thêm học sinh hoặc thêm buổi học.
 */
function refresh_class_status(int $lopId): void
{
    $lop = q_one('SELECT trang_thai, si_so_toi_thieu, giao_vien_id, ngay_bat_dau FROM lop_hoc WHERE id = ?', [$lopId]);
    if (!$lop || $lop['trang_thai'] !== 'cho_lich' || !$lop['giao_vien_id']) return;
    if ($lop['ngay_bat_dau'] && $lop['ngay_bat_dau'] < date('Y-m-d')) return;
    $hasSchedule = q_val("SELECT 1 FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy' LIMIT 1", [$lopId]);
    if ($hasSchedule && class_size($lopId) >= (int)$lop['si_so_toi_thieu']) {
        q("UPDATE lop_hoc SET trang_thai = 'dang_hoc' WHERE id = ?", [$lopId]);
    }
}

/** Lớp còn nhận học sinh, cho ô chọn: [id => "L-101 · Tên (12/15)"]. */
function open_class_options(?int $exceptId = null): array
{
    $rows = q_all("SELECT l.id, l.ma, l.ten, l.si_so_toi_da, k.so_buoi,
                          (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.trang_thai = 'hieu_luc') si_so,
                          (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy'
                                  AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW()) da_hoc
                   FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id
                   WHERE l.trang_thai IN ('cho_lich','dang_hoc') AND NOT " . overdue_sql() . " AND l.id <> ? ORDER BY l.ma", [$exceptId ?? 0]);
    $out = [];
    foreach ($rows as $r) {
        $out[$r['id']] = "{$r['ma']} · {$r['ten']} ({$r['si_so']}/{$r['si_so_toi_da']}, đã học {$r['da_hoc']}/{$r['so_buoi']} buổi)"
            . ($r['si_so'] >= $r['si_so_toi_da'] ? ' – đã đủ' : '');
    }
    return $out;
}

/* =====================================================================
   LỊCH HỌC: kiểm tra trùng phòng, giáo viên, lớp, học sinh
   Hai khoảng [s1,e1) và [s2,e2) chồng lấn khi s1 < e2 AND s2 < e1.
   ===================================================================== */

function valid_time(string $t): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

/** Lớp đang mở do giáo viên $gvId phụ trách, hoặc null. */
function my_class(?int $lopId, int $gvId): ?array
{
    if (!$lopId) return null;
    return q_one("SELECT * FROM lop_hoc WHERE id = ? AND giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc')", [$lopId, $gvId]);
}

/** Các lớp đang mở của giáo viên: [id => "L-101 · Tên"]. */
function my_class_options(int $gvId): array
{
    return array_column(q_all("SELECT id, CONCAT(ma, ' · ', ten) t FROM lop_hoc WHERE giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc') ORDER BY ma",
        [$gvId]), 't', 'id');
}

function room_busy(int $phongId, string $ngay, string $s, string $e, ?int $except = null): ?array
{
    return q_one("SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma, l.ten FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                  WHERE b.phong_hoc_id = ? AND b.ngay = ? AND b.gio_bat_dau < ? AND ? < b.gio_ket_thuc
                        AND b.trang_thai <> 'da_huy' AND b.id <> ? LIMIT 1", [$phongId, $ngay, $e, $s, $except ?? 0]);
}

function class_busy(int $lopId, string $ngay, string $s, string $e, ?int $except = null): ?array
{
    return q_one("SELECT ngay, gio_bat_dau, gio_ket_thuc FROM buoi_hoc
                  WHERE lop_hoc_id = ? AND ngay = ? AND gio_bat_dau < ? AND ? < gio_ket_thuc AND trang_thai <> 'da_huy' AND id <> ? LIMIT 1",
        [$lopId, $ngay, $e, $s, $except ?? 0]);
}

/** Học sinh của lớp $lopId đang có buổi ở lớp khác trùng khoảng thời gian. */
function students_busy(int $lopId, string $ngay, string $s, string $e, ?int $except = null): array
{
    return q_all("SELECT DISTINCT h.ma, h.ho_ten, l.ma ma_lop
                  FROM dang_ky d
                  JOIN dang_ky d2 ON d2.hoc_sinh_id = d.hoc_sinh_id AND d2.trang_thai = 'hieu_luc' AND d2.lop_hoc_id <> d.lop_hoc_id
                  JOIN buoi_hoc b ON b.lop_hoc_id = d2.lop_hoc_id AND b.ngay = ? AND b.gio_bat_dau < ? AND ? < b.gio_ket_thuc
                                 AND b.trang_thai <> 'da_huy' AND b.id <> ?
                  JOIN hoc_sinh h ON h.id = d.hoc_sinh_id JOIN lop_hoc l ON l.id = d2.lop_hoc_id
                  WHERE d.lop_hoc_id = ? AND d.trang_thai = 'hieu_luc' LIMIT 3", [$ngay, $e, $s, $except ?? 0, $lopId]);
}

/**
 * Kiểm tra một buổi học trước khi lưu. Trả về danh sách lỗi (rỗng = hợp lệ).
 * $seats: số chỗ cần (mặc định: sĩ số tối đa của lớp).
 */
function check_session(array $lop, int $gvId, int $phongId, string $ngay, string $s, string $e, ?int $except = null, ?int $seats = null): array
{
    $err = [];
    $when = valid_date($ngay) ? thu_ngay($ngay) . " {$s}–{$e}" : $ngay;
    if (!valid_date($ngay)) return ['Ngày học không hợp lệ.'];
    if (!valid_time($s) || !valid_time($e)) return ['Giờ học không hợp lệ (định dạng HH:MM).'];
    if ($s >= $e) return ['Giờ bắt đầu phải trước giờ kết thúc.'];
    $ca = ca_of($s);
    if (!$ca || CA_HOC[$ca][1] !== $e) return ["Giờ học {$s}–{$e} không đúng ca cố định. Chọn một ca: " . implode('; ', ca_options()) . '.'];
    if ($ngay < date('Y-m-d')) $err[] = "$when: không lập lịch cho ngày đã qua.";
    elseif ($ngay === date('Y-m-d') && $s <= date('H:i')) $err[] = "$when: ca này hôm nay đã bắt đầu, không lập lịch được.";
    if ($h = holiday_name($ngay)) $err[] = "$when: ngày nghỉ ($h).";
    if ($lop['ngay_bat_dau'] && $ngay < $lop['ngay_bat_dau']) $err[] = "$when: trước ngày bắt đầu của lớp (" . fmt_date($lop['ngay_bat_dau']) . ').';
    if ($lop['ngay_ket_thuc'] && $ngay > $lop['ngay_ket_thuc']) $err[] = "$when: sau ngày kết thúc của lớp (" . fmt_date($lop['ngay_ket_thuc']) . ').';

    $room = q_one('SELECT ten, suc_chua FROM phong_hoc WHERE id = ?', [$phongId]);
    if (!$room) return array_merge($err, ['Phòng không hợp lệ.']);
    $seats ??= (int)$lop['si_so_toi_da'];
    if ((int)$room['suc_chua'] < $seats) $err[] = "Phòng {$room['ten']} chỉ có {$room['suc_chua']} chỗ, lớp cần $seats.";

    if ($c = class_busy((int)$lop['id'], $ngay, $s, $e, $except)) $err[] = "$when: lớp đã có buổi " . fmt_time($c['gio_bat_dau']) . '–' . fmt_time($c['gio_ket_thuc']) . '.';
    if ($c = room_busy($phongId, $ngay, $s, $e, $except)) $err[] = "$when: phòng {$room['ten']} đã được lớp {$c['ma']} dùng (" . fmt_time($c['gio_bat_dau']) . '–' . fmt_time($c['gio_ket_thuc']) . ').';
    if ($c = teacher_busy($gvId, $ngay, $s, $e, $except)) $err[] = "$when: giáo viên đang dạy lớp {$c['ma']} (" . fmt_time($c['gio_bat_dau']) . '–' . fmt_time($c['gio_ket_thuc']) . ').';
    foreach (students_busy((int)$lop['id'], $ngay, $s, $e, $except) as $c) {
        $err[] = "$when: học sinh {$c['ma']} – {$c['ho_ten']} đang học lớp {$c['ma_lop']}.";
    }
    return $err;
}

/** Các ngày học tính từ $start theo các thứ $thu (1 = Thứ 2 … 7 = CN) cho đủ $n buổi, tối đa 2 năm. */
function plan_dates(string $start, array $thu, int $n): array
{
    $out = [];
    $t = strtotime($start);
    $limit = strtotime('+2 years', $t);
    $off = array_flip(array_column(q_all('SELECT ngay FROM ngay_nghi WHERE ngay >= ?', [$start]), 'ngay'));
    while (count($out) < $n && $t <= $limit) {
        $d = date('Y-m-d', $t);
        if (in_array((int)date('N', $t), $thu, true) && !isset($off[$d])) $out[] = $d;
        $t = strtotime('+1 day', $t);
    }
    return $out;
}

/** Điều kiện "có buổi chồng lên ca $ca trong các ngày $dates" dùng trong NOT EXISTS; trả về [sql, params]. */
function overlap_sql(string $col, array $dates, int $ca): array
{
    [$s, $e] = CA_HOC[$ca];
    $in = implode(',', array_fill(0, count($dates), '?'));
    return ["SELECT 1 FROM buoi_hoc b WHERE b.$col AND b.ngay IN ($in) AND b.gio_bat_dau < ? AND ? < b.gio_ket_thuc AND b.trang_thai <> 'da_huy'",
            [...$dates, $e, $s]];
}

/** Tên các phòng đủ chỗ, còn trống ở ca $ca trong mọi ngày $dates. */
function free_rooms(array $dates, int $ca, int $seats): array
{
    if (!$dates) return [];
    [$sql, $p] = overlap_sql('phong_hoc_id = r.id', $dates, $ca);
    return array_column(q_all("SELECT r.ten FROM phong_hoc r WHERE r.suc_chua >= ? AND NOT EXISTS ($sql) ORDER BY r.ten",
        [$seats, ...$p]), 'ten');
}

/** Tên các giáo viên đang dạy, còn trống ở ca $ca trong mọi ngày $dates. */
function free_teachers(array $dates, int $ca): array
{
    if (!$dates) return [];
    [$sql, $p] = overlap_sql('giao_vien_id = g.id', $dates, $ca);
    return array_column(q_all("SELECT g.ho_ten FROM giao_vien g WHERE g.trang_thai = 'dang_day' AND NOT EXISTS ($sql) ORDER BY g.ho_ten", $p), 'ho_ten');
}

/** Phòng học cho ô chọn. */
function room_options(): array
{
    return array_column(q_all("SELECT id, CONCAT(ten, ' (', suc_chua, ' chỗ)') t FROM phong_hoc ORDER BY ten"), 't', 'id');
}

/** Danh sách đăng ký thuộc lớp tại một ngày (điểm danh theo đăng ký có hiệu lực ngày đó). */
function roster_on(int $lopId, string $ngay): array
{
    return q_all("SELECT d.id dk_id, h.id hs_id, h.ma, h.ho_ten FROM dang_ky d JOIN hoc_sinh h ON h.id = d.hoc_sinh_id
                  WHERE d.lop_hoc_id = ? AND d.ngay_hieu_luc <= ? AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > ?)
                  ORDER BY h.ho_ten", [$lopId, $ngay, $ngay]);
}

/* =====================================================================
   HỌC SINH: chỉ thấy buổi học nằm trong thời gian đăng ký có hiệu lực của mình
   ===================================================================== */

/** Buổi học của học sinh trong khoảng ngày [$from, $to]. */
function student_sessions(int $hsId, string $from, string $to, bool $withCancelled = false): array
{
    return q_all("SELECT b.*, l.ma ma_lop, l.ten ten_lop, p.ten ten_phong, g.ho_ten ten_gv
                  FROM buoi_hoc b
                  JOIN dang_ky d ON d.lop_hoc_id = b.lop_hoc_id AND d.hoc_sinh_id = ?
                                 AND d.ngay_hieu_luc <= b.ngay AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > b.ngay)
                  JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id JOIN giao_vien g ON g.id = b.giao_vien_id
                  WHERE b.ngay BETWEEN ? AND ? AND NOT " . overdue_sql() . ($withCancelled ? '' : " AND b.trang_thai <> 'da_huy'") . "
                  ORDER BY b.ngay, b.gio_bat_dau", [$hsId, $from, $to]);
}

/* =====================================================================
   ĐỔI LỊCH CỐ ĐỊNH CỦA LỚP (quản trị viên): dời khai giảng, đổi phòng / ca / thứ
   ===================================================================== */

/** Lỗi trùng lịch khi đổi lịch cả lớp; mang theo danh sách thông báo. */
class ScheduleConflict extends DomainException
{
    public function __construct(public array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}

/**
 * Thay các buổi chưa học của lớp bằng lịch mới (phòng, ca, các thứ) tính từ ngày $from, giữ đủ số buổi của khóa học.
 * - Buổi bị thay: đã lên lịch, chưa chốt, chưa có điểm danh; lớp "Chờ khai giảng" thay mọi buổi như vậy
 *   (kể cả buổi đã qua ngày, vì lớp chưa khai giảng nên các buổi đó không được học), lớp đang học chỉ thay từ $from.
 * - Buổi đã học / đã hủy được giữ nguyên; số buổi mới = số buổi khóa học − số buổi còn giữ (buổi đã hủy được bù lại).
 * - Sĩ số tối đa của lớp đổi theo sức chứa phòng mới.
 * Phải gọi trong tx(): khi trùng lịch ném ScheduleConflict và toàn bộ thay đổi bị hủy.
 * Trả về [số buổi bỏ, danh sách ngày mới].
 */
function reschedule_class(array $lop, int $phongId, int $ca, array $thu, string $from, int $by): array
{
    $gv = (int)$lop['giao_vien_id'];
    if (!$gv) throw new DomainException('Lớp chưa có giáo viên phụ trách.');
    if (!isset(CA_HOC[$ca])) throw new DomainException('Chọn ca học.');
    if (!$thu) throw new DomainException('Chọn ít nhất một thứ trong tuần.');
    if (!valid_date($from) || $from < date('Y-m-d')) throw new DomainException('Ngày áp dụng không được ở quá khứ.');
    $room = q_one('SELECT id, ten, suc_chua FROM phong_hoc WHERE id = ?', [$phongId]);
    if (!$room) throw new DomainException('Chọn phòng học.');
    $size = class_size((int)$lop['id']);
    if ($size > (int)$room['suc_chua']) throw new DomainException("Phòng {$room['ten']} chỉ có {$room['suc_chua']} chỗ, lớp đang có $size học sinh.");
    if ((int)$lop['si_so_toi_thieu'] > (int)$room['suc_chua']) throw new DomainException("Sĩ số tối thiểu của lớp ({$lop['si_so_toi_thieu']}) lớn hơn sức chứa phòng {$room['ten']}.");
    $soBuoi = (int)q_val('SELECT so_buoi FROM khoa_hoc WHERE id = ?', [$lop['khoa_hoc_id']]);

    // Buổi sẽ bị thay
    $ids = array_map('intval', array_column(q_all(
        "SELECT b.id FROM buoi_hoc b WHERE b.lop_hoc_id = ? AND b.trang_thai = 'da_len_lich' AND b.diem_danh_chot = 0
           AND NOT EXISTS (SELECT 1 FROM diem_danh dd WHERE dd.buoi_hoc_id = b.id)"
        . ($lop['trang_thai'] === 'cho_lich' ? '' : ' AND b.ngay >= ?'),
        $lop['trang_thai'] === 'cho_lich' ? [$lop['id']] : [$lop['id'], $from]), 'id'));
    if ($ids) {
        $in = implode(',', $ids);   // chỉ là số nguyên
        close_requests("buoi_hoc_id IN ($in)", [], 'Lịch của lớp đã được đổi.');
        // Buổi không gắn bài giảng / đề nghị thì xóa hẳn; còn lại đánh dấu hủy để giữ liên kết
        q("DELETE FROM buoi_hoc WHERE id IN ($in) AND NOT EXISTS (SELECT 1 FROM bai_giang g WHERE g.buoi_hoc_id = buoi_hoc.id)
              AND NOT EXISTS (SELECT 1 FROM de_nghi n WHERE n.buoi_hoc_id = buoi_hoc.id)");
        q("UPDATE buoi_hoc SET trang_thai = 'da_huy', ly_do_doi = 'Đổi lịch lớp' WHERE id IN ($in)");
    }

    $kept = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy'", [$lop['id']]);
    $need = max(0, $soBuoi - $kept);
    $dates = $need ? plan_dates($from, $thu, $need) : [];
    if (count($dates) < $need) throw new DomainException("Không xếp đủ $need buổi trong 2 năm với các thứ đã chọn.");

    [$s, $e] = CA_HOC[$ca];
    $probe = ['id' => (int)$lop['id'], 'si_so_toi_da' => (int)$room['suc_chua'], 'ngay_bat_dau' => null, 'ngay_ket_thuc' => null];
    $clash = [];
    foreach ($dates as $d) {
        $clash = array_values(array_unique(array_merge($clash, check_session($probe, $gv, $phongId, $d, $s, $e))));
        if (count($clash) >= 6) break;
    }
    if ($clash) {
        $rooms = free_rooms($dates, $ca, max($size, 1));
        $teacherFree = free_teachers($dates, $ca);
        $clash[] = 'Ở ' . ca_label($ca) . ', ' . thu_text(implode(',', $thu)) . ' (' . count($dates) . ' buổi từ ' . fmt_date($dates[0]) . '): '
            . ($rooms ? 'phòng còn trống: ' . implode(', ', $rooms) : 'không còn phòng nào trống đủ chỗ')
            . (in_array($lop['ten_gv'] ?? '', $teacherFree, true) || !$teacherFree ? '' : '; giáo viên còn trống: ' . implode(', ', $teacherFree)) . '.';
        throw new ScheduleConflict(array_slice($clash, 0, 7));
    }

    foreach ($dates as $d) {
        q('INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, created_by) VALUES (?,?,?,?,?,?,?)',
            [$lop['id'], $gv, $phongId, $d, $s, $e, $by]);
    }
    $range = q_one("SELECT MIN(ngay) dau, MAX(ngay) cuoi FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy'", [$lop['id']]);
    q('UPDATE lop_hoc SET phong_hoc_id = ?, ca_hoc = ?, thu_hoc = ?, si_so_toi_da = ?, ngay_ket_thuc = ?,
                          ngay_bat_dau = IF(trang_thai = \'cho_lich\', ?, ngay_bat_dau) WHERE id = ?',
        [$phongId, $ca, implode(',', $thu), (int)$room['suc_chua'], $range['cuoi'], $range['dau'], $lop['id']]);
    refresh_class_status((int)$lop['id']);
    return [count($ids), $dates];
}
