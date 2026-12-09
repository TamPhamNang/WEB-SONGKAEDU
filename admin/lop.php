<?php
// Lớp học: mở lớp (kèm danh sách học sinh), sửa, phân công giáo viên, đổi lịch cố định / dời khai giảng,
// hủy lớp, kết thúc lớp (kể cả kết thúc sớm), xem danh sách lớp. Sĩ số tối đa = sức chứa phòng.
// Mở lớp kèm lịch cố định (phòng + ca + các thứ trong tuần): hệ thống sinh đủ số buổi của khóa học
// và chặn nếu phòng hoặc giáo viên đã có lịch ở ca đó.
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_role('admin');

$errors = [];
$form = get_str('form');          // 'new' | 'edit' | 'lich' | 'huy'
$old = [];

/** Giáo viên có thể phân công: đang dạy, cộng giáo viên hiện tại của lớp (nếu có). */
function teacher_options(?int $current = null): array
{
    $rows = q_all("SELECT id, ma, ho_ten, chuyen_mon FROM giao_vien WHERE trang_thai = 'dang_day' OR id = ? ORDER BY ho_ten", [$current ?? 0]);
    $out = [];
    foreach ($rows as $r) $out[$r['id']] = "{$r['ma']} · {$r['ho_ten']}" . ($r['chuyen_mon'] ? " ({$r['chuyen_mon']})" : '');
    return $out;
}

/** Đọc & kiểm tra các trường chung của form lớp. */
function read_class_form(array &$errors): array
{
    $d = [
        'ma' => strtoupper(post_str('ma', 20)),
        'ten' => post_str('ten', 120),
        'khoa_hoc_id' => post_int('khoa_hoc_id'),
        'giao_vien_id' => post_int('giao_vien_id'),
        'si_so_toi_thieu' => post_str('si_so_toi_thieu', 4),
    ];
    if ($d['ma'] !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-]{1,19}$/', $d['ma'])) $errors['ma'] = 'Mã chỉ gồm chữ không dấu, số và dấu gạch.';
    if ($d['ten'] === '') $errors['ten'] = 'Tên lớp không được để trống.';
    if (!preg_match('/^\d{1,3}$/', $d['si_so_toi_thieu']) || (int)$d['si_so_toi_thieu'] < 1) $errors['si_so_toi_thieu'] = 'Sĩ số tối thiểu là số nguyên dương.';
    if ($d['giao_vien_id'] && !q_val("SELECT 1 FROM giao_vien WHERE id = ?", [$d['giao_vien_id']])) $errors['giao_vien_id'] = 'Giáo viên không hợp lệ.';
    return $d;
}

if (is_post()) {
    csrf_check();
    $action = post_str('action');
    $id = post_int('id');

    /* ---------- Mở lớp mới ---------- */
    if ($action === 'create') {
        $form = 'new';
        $old = read_class_form($errors);
        $students = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['hoc_sinh'] ?? [])))));
        $old['hoc_sinh'] = $students;
        // Lịch cố định
        $old['phong_hoc_id'] = post_int('phong_hoc_id');
        $old['ca_hoc'] = post_int('ca_hoc');
        $old['thu'] = array_values(array_intersect([1, 2, 3, 4, 5, 6, 7], array_map('intval', (array)($_POST['thu'] ?? []))));
        $old['ngay_bat_dau'] = post_str('ngay_bat_dau', 10);

        $kh = $old['khoa_hoc_id'] ? q_one('SELECT ma, trang_thai, so_buoi FROM khoa_hoc WHERE id = ?', [$old['khoa_hoc_id']]) : null;
        if (!$kh) $errors['khoa_hoc_id'] = 'Chọn khóa học.';
        elseif ($kh['trang_thai'] !== 'dang_mo') $errors['khoa_hoc_id'] = 'Khóa học đang tạm ngưng, không mở được lớp mới.';
        if (!$old['giao_vien_id']) $errors['giao_vien_id'] = 'Chọn giáo viên phụ trách.';
        elseif (q_val("SELECT trang_thai FROM giao_vien WHERE id = ?", [$old['giao_vien_id']]) !== 'dang_day') {
            $errors['giao_vien_id'] = 'Giáo viên không ở trạng thái đang dạy.';
        }
        // Sĩ số tối đa = sức chứa phòng
        $cap = $old['phong_hoc_id'] ? q_val('SELECT suc_chua FROM phong_hoc WHERE id = ?', [$old['phong_hoc_id']]) : null;
        if (!$cap) $errors['phong_hoc_id'] = 'Chọn phòng học.';
        else {
            $old['si_so_toi_da'] = (int)$cap;
            if (!isset($errors['si_so_toi_thieu']) && (int)$old['si_so_toi_thieu'] > $cap) $errors['si_so_toi_thieu'] = "Sĩ số tối thiểu không được lớn hơn sức chứa phòng ($cap chỗ).";
        }
        if (!isset(CA_HOC[$old['ca_hoc'] ?? 0])) $errors['ca_hoc'] = 'Chọn ca học.';
        if (!$old['thu']) $errors['thu'] = 'Chọn ít nhất một thứ trong tuần.';
        if (!valid_date($old['ngay_bat_dau'])) $errors['ngay_bat_dau'] = 'Chọn ngày khai giảng.';
        elseif ($old['ngay_bat_dau'] < date('Y-m-d')) $errors['ngay_bat_dau'] = 'Ngày khai giảng không được ở quá khứ.';
        if ($cap && count($students) > (int)$cap) {
            $errors[] = 'Đã chọn ' . count($students) . ' học sinh, vượt sức chứa phòng (' . (int)$cap . ' chỗ).';
        }

        // Sinh đủ số buổi của khóa học rồi kiểm tra từng buổi: phòng, giáo viên (cùng ca, cùng ngày)
        $dates = [];
        if (!$errors) {
            $dates = plan_dates($old['ngay_bat_dau'], $old['thu'], (int)$kh['so_buoi']);
            if (count($dates) < (int)$kh['so_buoi']) $errors[] = 'Không xếp đủ ' . $kh['so_buoi'] . ' buổi trong 2 năm với các thứ đã chọn.';
        }
        if (!$errors) {
            [$s, $e] = CA_HOC[$old['ca_hoc']];
            $probe = ['id' => 0, 'si_so_toi_da' => (int)$old['si_so_toi_da'], 'ngay_bat_dau' => null, 'ngay_ket_thuc' => null];
            $clash = [];
            foreach ($dates as $d) {
                $clash = array_merge($clash, check_session($probe, $old['giao_vien_id'], $old['phong_hoc_id'], $d, $s, $e));
                if (count(array_unique($clash)) >= 6) break;
            }
            if ($clash) {
                $errors = array_merge($errors, array_slice(array_values(array_unique($clash)), 0, 6));
                $rooms = free_rooms($dates, $old['ca_hoc'], (int)$old['si_so_toi_da']);
                $teachers = free_teachers($dates, $old['ca_hoc']);
                $errors[] = 'Ở ' . ca_label($old['ca_hoc']) . ', ' . thu_text(implode(',', $old['thu'])) . ' (' . count($dates) . ' buổi từ ' . fmt_date($dates[0]) . '): '
                    . ($rooms ? 'phòng còn trống: ' . implode(', ', $rooms) : 'không còn phòng nào trống đủ chỗ') . '; '
                    . ($teachers ? 'giáo viên còn trống: ' . implode(', ', $teachers) : 'không còn giáo viên nào trống') . '.';
            }
        }

        if (!$errors) {
            try {
                $ma = tx(function () use ($old, $students, $u, $dates, $s, $e) {
                    $ma = $old['ma'] !== '' ? $old['ma'] : next_code('lop_hoc', 'L-', 3);
                    q('INSERT INTO lop_hoc (ma, ten, khoa_hoc_id, giao_vien_id, si_so_toi_thieu, si_so_toi_da, phong_hoc_id, ca_hoc, thu_hoc, ngay_bat_dau, ngay_ket_thuc, created_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [$ma, $old['ten'], $old['khoa_hoc_id'], $old['giao_vien_id'],
                        (int)$old['si_so_toi_thieu'], (int)$old['si_so_toi_da'], $old['phong_hoc_id'], $old['ca_hoc'], implode(',', $old['thu']),
                        $dates[0], end($dates), $u['id']]);
                    $lopId = (int)db()->lastInsertId();
                    foreach ($dates as $i => $d) {
                        q('INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by) VALUES (?,?,?,?,?,?,?,?)',
                            [$lopId, $old['giao_vien_id'], $old['phong_hoc_id'], $d, $s, $e, 'Buổi ' . ($i + 1), $u['id']]);
                    }
                    // Thêm học sinh sau khi có lịch để kiểm tra trùng lịch với lớp khác của từng em
                    foreach ($students as $hs) enroll($hs, $lopId, max(date('Y-m-d'), $dates[0]), (int)$u['id']);
                    refresh_class_status($lopId);
                    return $ma;
                });
                write_log('Mở lớp', $ma, $old['ten'] . ' · ' . thu_text(implode(',', $old['thu'])) . ' ' . ca_label($old['ca_hoc']) . ' · ' . count($dates) . ' buổi · ' . count($students) . ' học sinh');
                $st = q_val('SELECT trang_thai FROM lop_hoc WHERE ma = ?', [$ma]);
                flash('ok', "Đã mở lớp $ma – {$old['ten']}: " . count($dates) . ' buổi, ' . thu_text(implode(',', $old['thu'])) . ', ' . ca_label($old['ca_hoc'])
                    . ', từ ' . fmt_date($dates[0]) . ' đến ' . fmt_date(end($dates)) . ', ' . count($students) . ' học sinh.'
                    . ($st === 'cho_lich' ? ' Lớp ở trạng thái "Chờ khai giảng" cho đến khi đủ sĩ số tối thiểu.' : ''));
                redirect('admin/lop.php');
            } catch (DomainException $e) {
                $errors[] = $e->getMessage();
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                $errors['ma'] = 'Mã lớp đã tồn tại.';
            }
        }
    }

    /* ---------- Sửa lớp / phân công giáo viên ---------- */
    elseif ($action === 'update' && $id) {
        $form = 'edit';
        $cur = q_one('SELECT * FROM lop_hoc WHERE id = ?', [$id]);
        if (!$cur) { flash('err', 'Không tìm thấy lớp.'); redirect('admin/lop.php'); }
        $old = array_intersect_key($cur, array_flip(['khoa_hoc_id', 'phong_hoc_id', 'ca_hoc', 'thu_hoc', 'ngay_bat_dau', 'ngay_ket_thuc', 'si_so_toi_da', 'trang_thai']))
            + ['id' => $id] + read_class_form($errors);
        if (!in_array($cur['trang_thai'], ['cho_lich', 'dang_hoc'], true)) $errors[] = 'Lớp đã kết thúc hoặc đã hủy, không sửa được.';
        if (!isset($errors['si_so_toi_thieu']) && (int)$old['si_so_toi_thieu'] > (int)$cur['si_so_toi_da']) {
            $errors['si_so_toi_thieu'] = "Sĩ số tối thiểu không được lớn hơn sức chứa phòng ({$cur['si_so_toi_da']} chỗ).";
        }

        $newGv = $old['giao_vien_id'];
        $oldGv = $cur['giao_vien_id'] ? (int)$cur['giao_vien_id'] : null;
        $moving = [];
        if (!$errors && $newGv !== $oldGv) {
            // Không có dạy thay: mọi buổi chưa học của lớp chuyển sang giáo viên mới.
            $moving = q_all("SELECT id, ngay, gio_bat_dau, gio_ket_thuc FROM buoi_hoc
                             WHERE lop_hoc_id = ? AND trang_thai = 'da_len_lich' AND diem_danh_chot = 0
                               AND (ngay >= CURDATE() OR NOT EXISTS (SELECT 1 FROM diem_danh dd WHERE dd.buoi_hoc_id = buoi_hoc.id))", [$id]);
            if (!$newGv && $moving) {
                $errors['giao_vien_id'] = 'Lớp còn ' . count($moving) . ' buổi sắp tới, cần có giáo viên phụ trách.';
            } elseif ($newGv) {
                if (q_val("SELECT trang_thai FROM giao_vien WHERE id = ?", [$newGv]) !== 'dang_day') {
                    $errors['giao_vien_id'] = 'Giáo viên không ở trạng thái đang dạy.';
                } else {
                    foreach ($moving as $b) {
                        if ($c = teacher_busy($newGv, $b['ngay'], $b['gio_bat_dau'], $b['gio_ket_thuc'], (int)$b['id'])) {
                            $errors['giao_vien_id'] = 'Giáo viên mới bận buổi ' . session_text($b) . " (đang dạy lớp {$c['ma']}).";
                            break;
                        }
                    }
                }
            }
        }

        if (!$errors) {
            try {
                tx(function () use ($old, $id, $cur, $newGv, $moving) {
                    q('UPDATE lop_hoc SET ma = ?, ten = ?, giao_vien_id = ?, si_so_toi_thieu = ? WHERE id = ?',
                        [$old['ma'] !== '' ? $old['ma'] : $cur['ma'], $old['ten'], $newGv, (int)$old['si_so_toi_thieu'], $id]);
                    foreach ($moving as $b) q('UPDATE buoi_hoc SET giao_vien_id = ? WHERE id = ?', [$newGv, $b['id']]);
                    refresh_class_status($id);
                });
                $detail = $newGv !== ($cur['giao_vien_id'] ? (int)$cur['giao_vien_id'] : null)
                    ? 'Phân công: ' . (q_val('SELECT ho_ten FROM giao_vien WHERE id = ?', [$newGv]) ?? 'bỏ trống') . ' · ' . count($moving) . ' buổi chuyển theo'
                    : null;
                write_log($detail ? 'Phân công giáo viên' : 'Sửa lớp', $cur['ma'], $detail);
                flash('ok', "Đã cập nhật lớp {$cur['ma']}." . ($moving && $newGv ? ' ' . count($moving) . ' buổi sắp tới đã chuyển sang giáo viên mới.' : ''));
                redirect('admin/lop.php?xem=' . $id);
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                $errors['ma'] = 'Mã lớp đã tồn tại.';
            }
        }
    }

    /* ---------- Hủy lớp ---------- */
    elseif ($action === 'cancel' && $id) {
        $form = 'huy';
        $cur = q_one('SELECT * FROM lop_hoc WHERE id = ?', [$id]);
        $reason = post_str('ly_do', 255);
        $old = ['id' => $id, 'ly_do' => $reason];
        if (!$cur || !in_array($cur['trang_thai'], ['cho_lich', 'dang_hoc'], true)) $errors[] = 'Lớp không ở trạng thái có thể hủy.';
        if ($reason === '') $errors['ly_do'] = 'Nhập lý do hủy lớp.';
        if (!$errors) {
            $n = tx(function () use ($id, $reason) {
                q("UPDATE lop_hoc SET trang_thai = 'da_huy', ly_do_huy = ? WHERE id = ?", [$reason, $id]);
                $n = q("UPDATE dang_ky SET trang_thai = 'da_huy', ngay_ket_thuc = GREATEST(ngay_hieu_luc, CURDATE())
                        WHERE lop_hoc_id = ? AND trang_thai = 'hieu_luc'", [$id])->rowCount();
                // Buổi chưa học (kể cả buổi đã qua mà chưa chốt, khi lớp chưa khai giảng) đều hủy
                q("UPDATE buoi_hoc SET trang_thai = 'da_huy', ly_do_doi = 'Hủy lớp' WHERE lop_hoc_id = ? AND trang_thai = 'da_len_lich' AND diem_danh_chot = 0
                     AND (ngay >= CURDATE() OR NOT EXISTS (SELECT 1 FROM diem_danh dd WHERE dd.buoi_hoc_id = buoi_hoc.id))", [$id]);
                close_class_requests($id, 'Lớp đã bị hủy.');
                return $n;
            });
            write_log('Hủy lớp', $cur['ma'], $reason);
            flash('ok', "Đã hủy lớp {$cur['ma']}. $n đăng ký đã kết thúc, các buổi sắp tới đã hủy; lịch sử được giữ lại.");
            redirect('admin/lop.php');
        }
    }

    /* ---------- Kết thúc lớp (kể cả kết thúc sớm: các buổi chưa diễn ra bị hủy) ---------- */
    elseif ($action === 'finish' && $id) {
        $cur = q_one('SELECT * FROM lop_hoc WHERE id = ?', [$id]);
        $problems = [];
        $future = 0;
        if (!$cur || $cur['trang_thai'] !== 'dang_hoc') $problems[] = 'Chỉ kết thúc được lớp đang học.';
        else {
            // "Chưa diễn ra" tính theo giờ vào ca: buổi sáng nay đã học thì không bị hủy
            $future = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND TIMESTAMP(ngay, gio_bat_dau) > NOW() AND trang_thai = 'da_len_lich' AND diem_danh_chot = 0", [$id]);
            // Buổi đã bắt đầu chưa chốt mà có học sinh trong danh sách: giáo viên phải chốt điểm danh trước
            $open = q_val("SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = ? AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW() AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0
                             AND EXISTS (SELECT 1 FROM dang_ky d WHERE d.lop_hoc_id = b.lop_hoc_id AND d.ngay_hieu_luc <= b.ngay
                                         AND (d.ngay_ket_thuc IS NULL OR d.ngay_ket_thuc > b.ngay))", [$id]);
            $draft = q_val("SELECT COUNT(*) FROM dot_kiem_tra WHERE lop_hoc_id = ? AND trang_thai = 'nhap'", [$id]);
            if ($open) $problems[] = "$open buổi đã học chưa chốt điểm danh";
            if ($draft) $problems[] = "$draft đợt kiểm tra chưa công bố điểm (công bố hoặc xóa bản nháp)";
        }
        if ($problems) {
            flash('err', "Chưa thể kết thúc lớp: " . implode('; ', $problems) . '. Giáo viên cần hoàn thiện dữ liệu trước.');
        } else {
            tx(function () use ($id) {
                // Buổi chưa tới giờ vào ca -> hủy; buổi đã bắt đầu mà không có học sinh nào -> hủy (không có gì để điểm danh)
                q("UPDATE buoi_hoc SET trang_thai = 'da_huy', ly_do_doi = 'Kết thúc lớp sớm'
                   WHERE lop_hoc_id = ? AND TIMESTAMP(ngay, gio_bat_dau) > NOW() AND trang_thai = 'da_len_lich' AND diem_danh_chot = 0", [$id]);
                q("UPDATE buoi_hoc b SET b.trang_thai = 'da_huy', b.ly_do_doi = 'Không có học sinh'
                   WHERE b.lop_hoc_id = ? AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= NOW() AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0", [$id]);
                q("UPDATE lop_hoc SET trang_thai = 'ket_thuc',
                          ngay_ket_thuc = GREATEST(ngay_bat_dau, LEAST(COALESCE(ngay_ket_thuc, CURDATE()), CURDATE())) WHERE id = ?", [$id]);
                q("UPDATE dang_ky SET trang_thai = 'ket_thuc', ngay_ket_thuc = GREATEST(ngay_hieu_luc, CURDATE()) WHERE lop_hoc_id = ? AND trang_thai = 'hieu_luc'", [$id]);
                close_class_requests($id, 'Lớp đã kết thúc.');
            });
            $short = owed_sessions($id);
            write_log('Kết thúc lớp', $cur['ma'], ($future ? "Kết thúc sớm, hủy $future buổi chưa diễn ra" : 'Kết thúc') . ($short ? " · thiếu $short buổi so với khóa học" : ''));
            flash('ok', "Lớp {$cur['ma']} đã kết thúc" . ($future ? ", $future buổi chưa diễn ra đã được hủy" : '')
                . ($short ? ". Lớp học thiếu $short buổi so với khóa học" : '') . '. Dữ liệu được giữ để tra cứu.');
        }
        redirect('admin/lop.php?xem=' . $id);
    }

    /* ---------- Đổi lịch cố định / dời khai giảng ---------- */
    elseif ($action === 'reschedule' && $id) {
        $form = 'lich';
        $cur = q_one('SELECT l.*, g.ho_ten ten_gv FROM lop_hoc l LEFT JOIN giao_vien g ON g.id = l.giao_vien_id WHERE l.id = ?', [$id]);
        if (!$cur) { flash('err', 'Không tìm thấy lớp.'); redirect('admin/lop.php'); }
        $old = ['id' => $id, 'phong_hoc_id' => post_int('phong_hoc_id'), 'ca_hoc' => post_int('ca_hoc'),
                'thu' => array_values(array_intersect([1, 2, 3, 4, 5, 6, 7], array_map('intval', (array)($_POST['thu'] ?? [])))),
                'tu_ngay' => post_str('tu_ngay', 10), 'ly_do' => post_str('ly_do', 255)];
        if (class_started($cur)) $errors[] = 'Lớp đã khai giảng, đang học nên không được đổi lịch. Buổi giáo viên nghỉ thì duyệt báo nghỉ và xếp buổi bù.';
        elseif (!in_array($cur['trang_thai'], ['cho_lich', 'dang_hoc'], true)) $errors[] = 'Lớp đã kết thúc hoặc đã hủy.';
        if ($old['ly_do'] === '') $errors['ly_do'] = 'Nhập lý do đổi lịch.';
        if (!$errors) {
            try {
                [$removed, $dates] = tx(fn() => reschedule_class($cur, (int)$old['phong_hoc_id'], (int)$old['ca_hoc'], $old['thu'], $old['tu_ngay'], (int)$u['id']));
                $room = q_val('SELECT ten FROM phong_hoc WHERE id = ?', [$old['phong_hoc_id']]);
                $what = thu_text(implode(',', $old['thu'])) . ' · ' . ca_label((int)$old['ca_hoc']) . " · $room";
                write_log('Đổi lịch lớp', $cur['ma'], "$what · từ " . fmt_date($old['tu_ngay']) . " · bỏ $removed buổi, tạo " . count($dates) . " buổi · {$old['ly_do']}");
                $st = q_val('SELECT trang_thai FROM lop_hoc WHERE id = ?', [$id]);
                flash('ok', "Đã đổi lịch lớp {$cur['ma']} sang $what: bỏ $removed buổi chưa học, tạo " . count($dates) . ' buổi mới'
                    . ($dates ? ' (' . fmt_date($dates[0]) . ' – ' . fmt_date(end($dates)) . ')' : '') . '.'
                    . ($cur['trang_thai'] === 'cho_lich' && $st === 'dang_hoc' ? ' Lớp đã chuyển sang "Đang học".' : ''));
                redirect('admin/lop.php?xem=' . $id);
            } catch (ScheduleConflict $e) {
                $errors = array_merge($errors, $e->errors);
            } catch (DomainException $e) {
                $errors[] = $e->getMessage();
            }
        }
    }

    /* ---------- Bảo lưu: học sinh tạm dừng, giữ số buổi còn lại để học tiếp ở lớp sau ---------- */
    elseif ($action === 'reserve' && ($dk = post_int('dk'))) {
        $lopId = post_int('lop');
        try {
            [$row, $left] = reserve_enrollment($dk, date('Y-m-d'), post_str('ly_do', 150));
            write_log('Bảo lưu', $row['ma_lop'], "{$row['ma_hs']} – {$row['ho_ten']} · còn $left buổi");
            flash('ok', "{$row['ho_ten']} đã bảo lưu ở lớp {$row['ma_lop']} (còn $left buổi). Khi quay lại, xếp học sinh vào lớp cùng khóa ở trang Xếp lớp.");
        } catch (DomainException $e) {
            flash('err', $e->getMessage());
        }
        redirect('admin/lop.php?xem=' . $lopId);
    }

    /* ---------- Cho phép chốt bù điểm danh: buổi quá hạn 23:00 được gia hạn tới 23:00 hôm nay ---------- */
    elseif ($action === 'extend' && ($bId = post_int('buoi'))) {
        $b = q_one("SELECT b.*, l.ma FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                    WHERE b.id = ? AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0 AND " . deadline_sql() . " < NOW()", [$bId]);
        if (!$b) flash('err', 'Buổi không cần gia hạn (đã chốt, đã hủy hoặc còn hạn).');
        else {
            q("UPDATE buoi_hoc SET han_chot = TIMESTAMP(CURDATE(), '23:00:00') WHERE id = ?", [$bId]);
            write_log('Cho phép chốt bù', $b['ma'], session_text($b));
            flash('ok', "Giáo viên được chốt điểm danh buổi " . session_text($b) . ' đến 23:00 hôm nay.');
        }
        redirect('admin/lop.php?xem=' . (int)($b['lop_hoc_id'] ?? 0));
    }

    /* ---------- Mở lại đợt kiểm tra đã công bố để giáo viên sửa điểm ---------- */
    elseif ($action === 'reopen_test' && ($dotId = post_int('dot'))) {
        $dot = q_one("SELECT d.*, l.ma, l.trang_thai tt_lop FROM dot_kiem_tra d JOIN lop_hoc l ON l.id = d.lop_hoc_id WHERE d.id = ?", [$dotId]);
        $reason = post_str('ly_do', 200);
        if (!$dot || $dot['trang_thai'] !== 'cong_bo') flash('err', 'Đợt kiểm tra không ở trạng thái đã công bố.');
        elseif ($dot['tt_lop'] !== 'dang_hoc') flash('err', 'Chỉ mở lại điểm của lớp đang học.');
        elseif ($reason === '') flash('err', 'Nhập lý do mở lại để sửa điểm.');
        else {
            q("UPDATE dot_kiem_tra SET trang_thai = 'nhap', cong_bo_luc = NULL WHERE id = ?", [$dotId]);
            write_log('Mở lại điểm', $dot['ma'], "{$dot['ten']} · $reason");
            flash('ok', "Đợt \"{$dot['ten']}\" đã về bản nháp; giáo viên sửa điểm rồi công bố lại.");
        }
        redirect('admin/lop.php?xem=' . (int)($dot['lop_hoc_id'] ?? 0));
    }

    /* ---------- Cho một học sinh ngừng học ở lớp ---------- */
    elseif ($action === 'drop' && ($dk = post_int('dk'))) {
        $lopId = post_int('lop');
        try {
            $row = end_enrollment($dk, 'ngung_hoc', date('Y-m-d'));
            write_log('Ngừng học', $row['ma_lop'], $row['ma_hs'] . ' – ' . $row['ho_ten']);
            flash('ok', "{$row['ho_ten']} đã ngừng học ở lớp {$row['ma_lop']}.");
        } catch (DomainException $e) {
            flash('err', $e->getMessage());
        }
        redirect('admin/lop.php?xem=' . $lopId);
    }
}

/* ---------- Dữ liệu cho form ---------- */
if (!is_post() && $form === 'edit' && ($id = get_int('id'))) {
    $old = q_one('SELECT * FROM lop_hoc WHERE id = ?', [$id]) ?? [];
    if (!$old) { flash('err', 'Không tìm thấy lớp.'); redirect('admin/lop.php'); }
}
if (!is_post() && $form === 'huy' && ($id = get_int('id'))) $old = ['id' => $id];
if (!is_post() && $form === 'lich' && ($id = get_int('id')) && ($l = q_one('SELECT * FROM lop_hoc WHERE id = ?', [$id]))) {
    $old = ['id' => $id, 'phong_hoc_id' => $l['phong_hoc_id'], 'ca_hoc' => $l['ca_hoc'],
            'thu' => array_map('intval', array_filter(explode(',', (string)$l['thu_hoc']))),
            'tu_ngay' => max(date('Y-m-d'), $l['trang_thai'] === 'cho_lich' ? (string)$l['ngay_bat_dau'] : date('Y-m-d')), 'ly_do' => ''];
}

$v = fn($k, $d = '') => $old[$k] ?? $d;
$err = fn($k) => $errors[$k] ?? null;
$back = e(url('admin/lop.php'));
$generalErrors = errors_html(array_filter($errors, 'is_int', ARRAY_FILTER_USE_KEY));

render_header('Lớp học', 'admin/lop.php');
echo page_head('Lớp học', 'Mở lớp kèm lịch cố định theo ca (1,5 giờ/buổi, các ca cách nhau 30 phút). Hệ thống chặn nếu phòng hoặc giáo viên đã có lịch ở ca đó.');

/* ================= FORM MỞ LỚP / SỬA ================= */
if ($form === 'new' || $form === 'edit') {
    $isEdit = $form === 'edit';
    $courses = $isEdit
        ? q_all('SELECT id, CONCAT(ma, " · ", ten) t FROM khoa_hoc WHERE id = ?', [$v('khoa_hoc_id')])
        : q_all("SELECT id, CONCAT(ma, ' · ', ten, COALESCE(CONCAT(' (', trinh_do, ')'), '')) t FROM khoa_hoc WHERE trang_thai = 'dang_mo' ORDER BY ma");
    $h = $generalErrors . '<form method="post" class="form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="' . ($isEdit ? 'update' : 'create') . '"><input type="hidden" name="id" value="' . e($v('id')) . '">'
        . select_field('khoa_hoc_id', 'Khóa học', array_column($courses, 't', 'id'), $v('khoa_hoc_id'),
            ['placeholder' => $isEdit ? null : '— Chọn khóa học —', 'err' => $err('khoa_hoc_id'), 'attrs' => $isEdit ? ' disabled' : ''])
        . input_field('ten', 'Tên lớp', $v('ten'), ['required' => true, 'err' => $err('ten'), 'attrs' => ' maxlength="120"', 'hint' => 'vd: IELTS 5.5 – A3'])
        . input_field('ma', 'Mã lớp', $v('ma'), ['err' => $err('ma'), 'hint' => $isEdit ? '' : 'Để trống để hệ thống tự cấp mã.'])
        . select_field('giao_vien_id', 'Giáo viên phụ trách', teacher_options($v('giao_vien_id') ? (int)$v('giao_vien_id') : null), $v('giao_vien_id'),
            ['placeholder' => '— Chưa phân công —', 'err' => $err('giao_vien_id')])
        . input_field('si_so_toi_thieu', 'Sĩ số tối thiểu', $v('si_so_toi_thieu', '8'), ['type' => 'number', 'required' => true, 'err' => $err('si_so_toi_thieu'), 'attrs' => ' min="1"'])
        . ($isEdit ? '<p class="note" style="align-self:end">Sĩ số tối đa: <b>' . (int)$v('si_so_toi_da') . '</b> (bằng sức chứa phòng của lớp)</p>'
                   : '<p class="note" style="align-self:end">Sĩ số tối đa bằng sức chứa của phòng học đã chọn.</p>')
        ;

    if ($isEdit) {
        $h .= '<p class="full note">Lịch học: <b>' . e(thu_text($v('thu_hoc')) ?: '—') . ' · ' . e($v('ca_hoc') ? ca_label((int)$v('ca_hoc')) : '—')
            . ' · ' . e(q_val('SELECT ten FROM phong_hoc WHERE id = ?', [$v('phong_hoc_id') ?: 0]) ?? '—') . '</b> · '
            . e(fmt_date($v('ngay_bat_dau'))) . ' – ' . e(fmt_date($v('ngay_ket_thuc')))
            . (!class_started(['trang_thai' => $v('trang_thai'), 'ngay_bat_dau' => $v('ngay_bat_dau')])
                ? '. Đổi phòng, ca, thứ hoặc dời khai giảng ở nút <a href="?form=lich&id=' . e($v('id')) . '">Dời khai giảng / đổi lịch</a>.</p>'
                : '. Lớp đã khai giảng nên không được đổi lịch; buổi giáo viên nghỉ được hủy qua báo nghỉ và xếp buổi bù.</p>');
    } else {
        // Lịch cố định của lớp
        $thuBoxes = '<div class="full"><label>Học vào các thứ <span style="color:var(--red)">*</span></label><div class="tools" style="margin:0">';
        foreach (THU_TUAN as $k => $t) {
            $thuBoxes .= '<label style="font-weight:500;margin:0"><input type="checkbox" name="thu[]" value="' . $k . '" style="width:auto"'
                . (in_array($k, $old['thu'] ?? [], true) ? ' checked' : '') . '> ' . $t . '</label>';
        }
        $thuBoxes .= '</div>' . ($err('thu') ? '<small style="color:var(--red)">' . e($err('thu')) . '</small>' : '') . '</div>';
        $h .= '<h3 class="full" style="margin:8px 0 0;font-size:15px">Lịch học cố định</h3>'
            . select_field('phong_hoc_id', 'Phòng học', room_options(), $v('phong_hoc_id'), ['placeholder' => '— Chọn phòng —', 'err' => $err('phong_hoc_id')])
            . select_field('ca_hoc', 'Ca học', ca_options(), $v('ca_hoc'), ['placeholder' => '— Chọn ca —', 'err' => $err('ca_hoc')])
            . input_field('ngay_bat_dau', 'Ngày khai giảng', $v('ngay_bat_dau'), ['type' => 'date', 'required' => true, 'err' => $err('ngay_bat_dau'), 'attrs' => ' min="' . date('Y-m-d') . '"',
                'hint' => 'Hệ thống tạo đủ số buổi của khóa học từ ngày này theo các thứ đã chọn.'])
            . '<div></div>'
            . $thuBoxes;
    }

    if (!$isEdit) {
        // Danh sách học sinh ban đầu
        $hsList = q_all("SELECT h.id, h.ma, h.ho_ten, h.ngay_sinh,
                                (SELECT GROUP_CONCAT(l.ma ORDER BY l.ma SEPARATOR ', ') FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
                                 WHERE d.hoc_sinh_id = h.id AND d.trang_thai = 'hieu_luc') lop
                         FROM hoc_sinh h WHERE h.trang_thai = 'dang_hoc' ORDER BY h.ho_ten");
        $picked = array_flip($old['hoc_sinh'] ?? []);
        $h .= '<div class="full"><label for="hs_filter">Danh sách học sinh của lớp <span class="note" style="font-weight:400">· đã chọn <b data-count>'
            . count($picked) . '</b></span></label>'
            . '<input id="hs_filter" type="search" placeholder="Lọc theo mã hoặc tên..." style="margin-bottom:8px">'
            . '<div class="tw" style="max-height:300px;overflow-y:auto;border:1px solid var(--line);border-radius:6px"><table><thead><tr><th></th><th>Mã</th><th>Họ tên</th><th>Ngày sinh</th><th>Đang học lớp</th></tr></thead><tbody>';
        foreach ($hsList as $s) {
            // Học sinh đang học lớp khác không chọn được (mỗi học sinh chỉ học một khóa tại một thời điểm)
            $h .= '<tr data-q="' . e(mb_strtolower($s['ma'] . ' ' . $s['ho_ten'])) . '"><td><input type="checkbox" name="hoc_sinh[]" value="' . e($s['id']) . '"'
                . (isset($picked[$s['id']]) ? ' checked' : '') . ($s['lop'] ? ' disabled title="Đang học lớp khác"' : '') . ' aria-label="Chọn ' . e($s['ho_ten']) . '" style="width:auto"></td>'
                . '<td>' . e($s['ma']) . '</td><td>' . e($s['ho_ten']) . '</td><td>' . e(fmt_date($s['ngay_sinh'])) . '</td><td>' . e($s['lop'] ?? '—') . '</td></tr>';
        }
        $h .= '</tbody></table></div><small class="note">Mỗi học sinh chỉ học một khóa tại một thời điểm: học sinh đang học lớp khác không chọn được (dùng Chuyển lớp). Có thể bỏ trống và thêm từng học sinh sau ở trang Xếp lớp.</small></div>';
    }
    $h .= '<div class="full"><button class="btn" type="submit">' . ($isEdit ? 'Lưu thay đổi' : 'Lưu lớp') . '</button> <a class="btn ghost" href="' . $back . '">Hủy</a> '
        . '<span class="note">Lớp chuyển sang “Đang học” khi đủ sĩ số tối thiểu.</span></div></form>';
    echo panel($isEdit ? 'Sửa lớp ' . $v('ma') : 'Mở lớp mới', $h);
}

/* ================= FORM ĐỔI LỊCH LỚP ================= */
if ($form === 'lich' && ($lop = q_one('SELECT l.*, k.so_buoi FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id WHERE l.id = ?', [$v('id')]))
    && (class_started($lop) || !in_array($lop['trang_thai'], ['cho_lich', 'dang_hoc'], true))) {
    echo panel("Đổi lịch lớp {$lop['ma']}", '<div class="alert err">Lớp ' . (class_started($lop) ? 'đã khai giảng ngày ' . e(fmt_date($lop['ngay_bat_dau'])) : e(mb_strtolower(strip_tags(label('lop', $lop['trang_thai'])))))
        . ' nên không đổi lịch được. Chỉ lớp chưa khai giảng mới dời khai giảng / đổi lịch. Buổi giáo viên nghỉ: duyệt báo nghỉ rồi giáo viên xếp buổi bù.</div>'
        . '<a class="btn ghost" href="?xem=' . e($lop['id']) . '">Quay lại lớp</a>');
} elseif ($form === 'lich' && $lop) {
    $done = (int)q_val("SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = ? AND b.trang_thai <> 'da_huy'
                          AND (b.diem_danh_chot = 1 OR EXISTS (SELECT 1 FROM diem_danh dd WHERE dd.buoi_hoc_id = b.id))", [$lop['id']]);
    $thuBoxes = '<div class="full"><label>Học vào các thứ <span style="color:var(--red)">*</span></label><div class="tools" style="margin:0">';
    foreach (THU_TUAN as $k => $t) {
        $thuBoxes .= '<label style="font-weight:500;margin:0"><input type="checkbox" name="thu[]" value="' . $k . '" style="width:auto"'
            . (in_array($k, $old['thu'] ?? [], true) ? ' checked' : '') . '> ' . $t . '</label>';
    }
    $thuBoxes .= '</div></div>';
    $isWaiting = $lop['trang_thai'] === 'cho_lich';
    echo panel(($isWaiting ? 'Dời khai giảng / đổi lịch lớp ' : 'Đổi lịch lớp ') . "{$lop['ma']} – {$lop['ten']}", $generalErrors
        . '<p class="note">Lịch hiện tại: <b>' . e(thu_text($lop['thu_hoc']) . ' · ' . ($lop['ca_hoc'] ? ca_label((int)$lop['ca_hoc']) : '—')) . '</b> · '
        . e(fmt_date($lop['ngay_bat_dau'])) . ' – ' . e(fmt_date($lop['ngay_ket_thuc'])) . " · đã học $done/{$lop['so_buoi']} buổi.</p>"
        . '<p class="note">' . ($isWaiting
            ? 'Lớp chưa khai giảng: mọi buổi chưa học (kể cả các buổi đã qua ngày) được bỏ và tạo lại đủ số buổi từ ngày khai giảng mới.'
            : 'Các buổi chưa học từ ngày áp dụng được bỏ và tạo lại theo lịch mới cho đủ số buổi của khóa học; buổi đã học giữ nguyên, buổi đã hủy được bù.')
        . ' Sĩ số tối đa đổi theo sức chứa phòng mới. Hệ thống chặn nếu phòng, giáo viên hoặc học sinh đã có lịch.</p>'
        . '<form method="post" class="form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="reschedule"><input type="hidden" name="id" value="' . e($lop['id']) . '">'
        . select_field('phong_hoc_id', 'Phòng học', room_options(), $v('phong_hoc_id'), ['placeholder' => '— Chọn phòng —'])
        . select_field('ca_hoc', 'Ca học', ca_options(), $v('ca_hoc'), ['placeholder' => '— Chọn ca —'])
        . input_field('tu_ngay', $isWaiting ? 'Ngày khai giảng mới' : 'Áp dụng từ ngày', $v('tu_ngay'), ['type' => 'date', 'required' => true, 'attrs' => ' min="' . date('Y-m-d') . '"'])
        . input_field('ly_do', 'Lý do', $v('ly_do'), ['required' => true, 'err' => $err('ly_do'), 'hint' => $isWaiting ? 'vd: Chưa đủ sĩ số, dời 2 tuần' : 'vd: Đổi sang buổi tối'])
        . $thuBoxes
        . '<div class="full"><button class="btn" type="submit">Lưu lịch mới</button> <a class="btn ghost" href="?xem=' . e($lop['id']) . '">Hủy</a></div></form>');
}

/* ================= FORM HỦY LỚP ================= */
if ($form === 'huy' && ($lop = q_one('SELECT * FROM lop_hoc WHERE id = ?', [$v('id')]))) {
    echo panel("Hủy lớp {$lop['ma']} – {$lop['ten']}", $generalErrors
        . '<p>Lớp đang có <b>' . class_size((int)$lop['id']) . '</b> học sinh. Khi hủy: các đăng ký kết thúc, các buổi chưa học bị hủy, đề nghị đang chờ liên quan tự đóng.'
        . ' Điểm danh và điểm đã có vẫn được giữ.</p>'
        . '<form method="post" class="form" style="grid-template-columns:1fr" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="' . e($lop['id']) . '">'
        . input_field('ly_do', 'Lý do hủy', $v('ly_do'), ['required' => true, 'err' => $err('ly_do'), 'hint' => 'vd: Không đủ sĩ số tối thiểu'])
        . '<div><button class="btn" type="submit" style="background:var(--red)">Xác nhận hủy lớp</button> <a class="btn ghost" href="' . $back . '">Quay lại</a></div></form>');
}

/* ================= XEM DANH SÁCH LỚP ================= */
if ($xem = get_int('xem')) {
    $lop = q_one("SELECT l.*, k.ten ten_khoa, k.so_buoi, g.ho_ten ten_gv, p.ten ten_phong FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id
                  LEFT JOIN phong_hoc p ON p.id = l.phong_hoc_id
                  LEFT JOIN giao_vien g ON g.id = l.giao_vien_id WHERE l.id = ?", [$xem]);
    if ($lop) {
        $active = q_all("SELECT d.id, d.ngay_hieu_luc, h.ma, h.ho_ten, h.dien_thoai, h.ngay_sinh FROM dang_ky d JOIN hoc_sinh h ON h.id = d.hoc_sinh_id
                         WHERE d.lop_hoc_id = ? AND d.trang_thai = 'hieu_luc' ORDER BY h.ho_ten", [$xem]);
        $history = q_all("SELECT d.*, h.ma, h.ho_ten FROM dang_ky d JOIN hoc_sinh h ON h.id = d.hoc_sinh_id
                          WHERE d.lop_hoc_id = ? AND d.trang_thai <> 'hieu_luc' ORDER BY d.ngay_ket_thuc DESC", [$xem]);
        $sess = q_one("SELECT SUM(trang_thai = 'hoan_tat') xong, SUM(trang_thai <> 'da_huy') tong FROM buoi_hoc WHERE lop_hoc_id = ?", [$xem]);
        $open = in_array($lop['trang_thai'], ['cho_lich', 'dang_hoc'], true);
        $owed = $open ? owed_sessions($xem) : 0;
        // Buổi quá hạn chốt điểm danh (mặc định 23:00 ngày học)
        $late = q_all("SELECT b.* FROM buoi_hoc b WHERE b.lop_hoc_id = ? AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0
                       AND " . deadline_sql() . " < NOW() ORDER BY b.ngay, b.gio_bat_dau", [$xem]);
        $tests = q_all("SELECT * FROM dot_kiem_tra WHERE lop_hoc_id = ? ORDER BY ngay, id", [$xem]);

        $tools = '<div class="tools">';
        if ($open) {
            $tools .= '<a class="btn" href="' . e(url('admin/xeplop.php?lop=' . $xem)) . '">Thêm học sinh</a>'
                . '<a class="btn ghost" href="?form=edit&id=' . $xem . '">Sửa / phân công</a>'
                . (!class_started($lop) ? '<a class="btn ghost" href="?form=lich&id=' . $xem . '">Dời khai giảng / đổi lịch</a>' : '');
            if ($lop['trang_thai'] === 'dang_hoc') {
                $left = (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND TIMESTAMP(ngay, gio_bat_dau) > NOW() AND trang_thai = 'da_len_lich'", [$xem]);
                $short = owed_sessions($xem) + $left;
                $tools .= action_button('finish', ['id' => $xem], $left ? 'Kết thúc sớm' : 'Kết thúc lớp', 'btn ghost',
                    "Kết thúc lớp {$lop['ma']}?" . ($left ? " $left buổi chưa diễn ra sẽ bị hủy." : '')
                    . ($short ? " Lớp sẽ học thiếu $short/{$lop['so_buoi']} buổi so với khóa học." : '') . ' Lớp sẽ không nhận học sinh mới.');
            }
            $tools .= '<a class="btn ghost" href="?form=huy&id=' . $xem . '">Hủy lớp</a>';
        }
        $tools .= '<span style="flex:1"></span><a class="btn ghost" href="' . $back . '">Đóng</a></div>';

        echo panel("Danh sách lớp {$lop['ma']} – {$lop['ten']}",
            $tools
            . ($lop['trang_thai'] === 'cho_lich' && $lop['ngay_bat_dau'] && $lop['ngay_bat_dau'] < date('Y-m-d')
                ? '<div class="alert err">Lớp đã qua ngày khai giảng (' . e(fmt_date($lop['ngay_bat_dau'])) . ') mà chưa đủ sĩ số. Hãy dời khai giảng hoặc hủy lớp để giải phóng phòng và giáo viên.</div>' : '')
            . '<p class="note">' . e($lop['ten_khoa'])
            . ' · Giáo viên: ' . e($lop['ten_gv'] ?? 'chưa phân công')
            . ($lop['ca_hoc'] ? ' · Lịch: ' . e(thu_text($lop['thu_hoc']) . ' · ' . ca_label((int)$lop['ca_hoc']) . ' · ' . ($lop['ten_phong'] ?? '')) : '')
            . ' · ' . e(fmt_date($lop['ngay_bat_dau'])) . ' – ' . e(fmt_date($lop['ngay_ket_thuc']))
            . ' · Buổi đã học: ' . (int)$sess['xong'] . '/' . (int)$sess['tong'] . ' · ' . status_tag('lop', $lop['trang_thai'])
            . ($lop['ly_do_huy'] ? ' · Lý do hủy: ' . e($lop['ly_do_huy']) : '') . '</p>'
            . '<p class="note">Ngày lập danh sách: ' . date('d/m/Y') . ' · Sĩ số ' . count($active) . '/' . (int)$lop['si_so_toi_da']
            . ' (tối thiểu ' . (int)$lop['si_so_toi_thieu'] . ')</p>'
            . ($owed ? '<div class="alert err">Lớp đang thiếu <b>' . $owed . '/' . (int)$lop['so_buoi'] . '</b> buổi so với khóa học (buổi đã hủy chưa xếp bù). Giáo viên xếp buổi bù ở trang Đổi lịch & học bù.</div>' : '')
            . ($late ? '<div class="alert err">Buổi quá hạn chốt điểm danh (23:00 ngày học): '
                . implode(' ', array_map(fn($b) => '<span style="white-space:nowrap">' . e(session_text($b)) . ' '
                    . action_button('extend', ['buoi' => $b['id']], 'Cho phép chốt bù', 'btn sm ghost', 'Cho giáo viên chốt điểm danh buổi ' . session_text($b) . ' đến 23:00 hôm nay?') . '</span>', $late))
                . '</div>' : '')
            . table(['#', 'Mã', 'Họ tên', 'Ngày sinh', 'Điện thoại', 'Vào lớp từ', ''], array_map(function ($r, $i) use ($xem, $open) {
                return [$i + 1, e($r['ma']), e($r['ho_ten']), e(fmt_date($r['ngay_sinh'])), e(fmt_phone($r['dien_thoai'])), e(fmt_date($r['ngay_hieu_luc'])),
                    $open ? '<a class="btn sm ghost" href="' . e(url('admin/xeplop.php?dk=' . $r['id'])) . '">Chuyển lớp</a> '
                        . action_button('reserve', ['dk' => $r['id'], 'lop' => $xem], 'Bảo lưu', 'btn sm ghost', "Bảo lưu cho {$r['ho_ten']}? Số buổi còn lại được ghi lại để học tiếp ở lớp cùng khóa sau này.") . ' '
                        . action_button('drop', ['dk' => $r['id'], 'lop' => $xem], 'Ngừng học', 'btn sm ghost', "Cho {$r['ho_ten']} ngừng học ở lớp này? Lịch sử điểm danh và điểm được giữ.") : ''];
            }, $active, array_keys($active)), 'Lớp chưa có học sinh.')
            . ($tests ? '<h3 style="margin:18px 0 10px;font-size:15px">Đợt kiểm tra</h3>'
                . table(['Đợt', 'Ngày', 'Trạng thái', ''], array_map(fn($t) => [
                    e($t['ten']), e(fmt_date($t['ngay'])), $t['trang_thai'] === 'cong_bo' ? tag('Đã công bố', 'g') : tag('Nháp', 'y'),
                    $t['trang_thai'] === 'cong_bo' && $lop['trang_thai'] === 'dang_hoc'
                        ? '<form method="post" class="tools" style="margin:0">' . csrf_field() . '<input type="hidden" name="action" value="reopen_test">'
                          . '<input type="hidden" name="dot" value="' . e($t['id']) . '"><input name="ly_do" placeholder="Lý do sửa điểm" maxlength="200" required style="width:200px">'
                          . '<button class="btn sm ghost" type="submit">Mở lại để sửa</button></form>' : '',
                ], $tests)) : '')
            . ($history ? '<h3 style="margin:18px 0 10px;font-size:15px">Lịch sử đăng ký đã kết thúc</h3>'
                . table(['Mã', 'Họ tên', 'Từ ngày', 'Đến ngày', 'Trạng thái', 'Ghi chú'], array_map(fn($r) => [
                    e($r['ma']), e($r['ho_ten']), e(fmt_date($r['ngay_hieu_luc'])), e(fmt_date($r['ngay_ket_thuc'])), status_tag('dk', $r['trang_thai']), e($r['ghi_chu'] ?? ''),
                ], $history)) : ''));
    }
}

/* ================= DANH SÁCH LỚP ================= */
$where = ['1=1']; $params = [];
if ($q = get_str('q_lop')) { $where[] = '(l.ma LIKE ? OR l.ten LIKE ? OR g.ho_ten LIKE ?)'; array_push($params, like($q), like($q), like($q)); }
if (($tt = get_str('tt_lop')) && in_labels('lop', $tt)) { $where[] = 'l.trang_thai = ?'; $params[] = $tt; }
$from = 'FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id LEFT JOIN giao_vien g ON g.id = l.giao_vien_id WHERE ' . implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) $from", $params);
[$off, $pager] = paginate($total, 'p_lop');
$rows = q_all("SELECT l.*, k.ten ten_khoa, g.ho_ten ten_gv, (SELECT ten FROM phong_hoc WHERE id = l.phong_hoc_id) ten_phong,
                      (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.trang_thai = 'hieu_luc') si_so
               $from ORDER BY FIELD(l.trang_thai, 'cho_lich', 'dang_hoc', 'ket_thuc', 'da_huy'), l.ma DESC
               LIMIT " . PER_PAGE . " OFFSET $off", $params);

echo panel('Danh sách lớp',
    filter_bar('lop', LABELS['lop'], 'Mã lớp, tên lớp, giáo viên...', 'Thêm lớp', '?form=new')
    . table(['Mã lớp', 'Tên lớp', 'Khóa học', 'Giáo viên', 'Lịch học', 'Sĩ số', 'Bắt đầu', 'Trạng thái', 'Thao tác'], array_map(function ($r) {
        $open = in_array($r['trang_thai'], ['cho_lich', 'dang_hoc'], true);
        $status = status_tag('lop', $r['trang_thai']);
        if ($open && $r['si_so'] < $r['si_so_toi_thieu']) $status .= ' ' . tag('Chưa đủ sĩ số', 'r');
        if ($r['trang_thai'] === 'cho_lich' && $r['ngay_bat_dau'] && $r['ngay_bat_dau'] < date('Y-m-d')) $status .= ' ' . tag('Quá ngày khai giảng', 'r');
        return [
            e($r['ma']), e($r['ten']), e($r['ten_khoa']),
            $r['ten_gv'] ? e($r['ten_gv']) : tag('Chưa phân công', 'y'),
            $r['ca_hoc'] ? e(thu_text($r['thu_hoc'])) . '<br><span class="note">' . e(ca_label((int)$r['ca_hoc']) . ' · ' . $r['ten_phong']) . '</span>' : '—',
            e($r['si_so'] . '/' . $r['si_so_toi_da']), e(fmt_date($r['ngay_bat_dau'])), $status,
            '<a class="btn sm ghost" href="?xem=' . $r['id'] . '">Danh sách lớp</a>'
            . ($open ? ' <a class="btn sm ghost" href="?form=edit&id=' . $r['id'] . '">Sửa</a>' : ''),
        ];
    }, $rows), 'Không có lớp phù hợp.') . $pager);
?>
<script>
// Lọc danh sách học sinh khi mở lớp và đếm số đã chọn
const f = document.getElementById('hs_filter');
if (f) {
  const rows = f.parentElement.querySelectorAll('tbody tr');
  f.addEventListener('input', () => { const q = f.value.trim().toLowerCase(); rows.forEach(r => r.hidden = q && !r.dataset.q.includes(q)); });
  const cnt = f.parentElement.querySelector('[data-count]');
  f.parentElement.addEventListener('change', () => cnt.textContent = f.parentElement.querySelectorAll('input[type=checkbox]:checked').length);
}
</script>
<?php
render_footer();
