-- =====================================================================
--  Dữ liệu mẫu cho songka_edu. Chạy SAU schema.sql.
--  Mật khẩu mọi tài khoản mẫu: songka@123  (đổi ngay khi dùng thật)
--  Lịch học được tạo theo tuần hiện tại để giao diện luôn có dữ liệu.
-- =====================================================================
USE songka_edu;
SET NAMES utf8mb4;

SET @pw  = '$2y$12$A495HKJlMhEoiyDZuGqc3.uewhhHUpYWAnsLq.wSJeTyDxYkNnEyW';
SET @mon = CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY;   -- thứ 2 tuần này

INSERT INTO giao_vien (id, ma, ho_ten, dien_thoai, email, chuyen_mon, trang_thai) VALUES
 (1,'GV-007','Phạm Minh Châu','0988111222','chau.pm@songka.edu.vn','IELTS','dang_day'),
 (2,'GV-011','Hoàng Nam','0977333444','nam.h@songka.edu.vn','IELTS, Giao tiếp','dang_day'),
 (3,'GV-015','Lê Thu Trang','0966555777','trang.lt@songka.edu.vn','Giao tiếp','dang_day');

INSERT INTO hoc_sinh (id, ma, ho_ten, ngay_sinh, dien_thoai, email, nguoi_lien_he, sdt_lien_he, trang_thai) VALUES
 (1,'HS-0412','Nguyễn Gia Linh','2010-05-12','0912345678',NULL,'Mẹ','0903111222','dang_hoc'),
 (2,'HS-0388','Vũ Đức Anh','2008-09-03','0987654321',NULL,'Bố','0977222333','dang_hoc'),
 (3,'HS-0301','Lê Thảo My','2005-01-21','0935222111','my.lt@gmail.com',NULL,NULL,'dang_hoc'),
 (4,'HS-0420','Đặng Bảo Ngọc','2009-11-30','0918777666',NULL,'Mẹ','0909888777','dang_hoc'),
 (5,'HS-0425','Trần Minh Khôi','2007-04-18','0934111999',NULL,NULL,NULL,'dang_hoc'),
 (6,'HS-0250','Phan Thu Hà','2004-02-02','0945666333',NULL,NULL,NULL,'ngung_hoc');

INSERT INTO tai_khoan (id, ten_dang_nhap, mat_khau, ho_ten, vai_tro, hoc_sinh_id, giao_vien_id, trang_thai) VALUES
 (1,'admin',  @pw,'Trần Quốc Bảo','admin',   NULL,NULL,'hoat_dong'),
 (2,'gv_chau',@pw,'Phạm Minh Châu','giaovien',NULL,1,'hoat_dong'),
 (3,'gv_nam', @pw,'Hoàng Nam','giaovien',     NULL,2,'hoat_dong'),
 (4,'gv_trang',@pw,'Lê Thu Trang','giaovien', NULL,3,'hoat_dong'),
 (5,'hs0412', @pw,'Nguyễn Gia Linh','hocsinh',1,NULL,'hoat_dong'),
 (6,'hs0388', @pw,'Vũ Đức Anh','hocsinh',     2,NULL,'bi_khoa'),
 (7,'hs0301', @pw,'Lê Thảo My','hocsinh',     3,NULL,'hoat_dong'),
 (8,'hs0420', @pw,'Đặng Bảo Ngọc','hocsinh',  4,NULL,'hoat_dong'),
 (9,'hs0425', @pw,'Trần Minh Khôi','hocsinh', 5,NULL,'hoat_dong'),
 (10,'hs0250',@pw,'Phan Thu Hà','hocsinh',    6,NULL,'hoat_dong');

INSERT INTO khoa_hoc (id, ma, ten, trinh_do, so_buoi, hoc_phi, trang_thai) VALUES
 (1,'KH-01','IELTS Foundation','5.0 – 5.5',36,4500000,'dang_mo'),
 (2,'KH-02','IELTS Intensive','6.5+',48,6800000,'dang_mo'),
 (3,'KH-03','Giao tiếp','A2 – B1',30,3600000,'tam_ngung');

INSERT INTO phong_hoc (id, ten, suc_chua) VALUES
 (1,'P.201',20), (2,'P.305',15), (3,'P.102',25), (4,'P.103',18);   -- cố định 4 phòng, sức chứa cố định

INSERT INTO ngay_nghi (ngay, ten) VALUES
 ('2026-12-25','Nghỉ Giáng sinh'), ('2027-01-01','Tết Dương lịch'),
 ('2027-02-05','Nghỉ Tết Nguyên đán'), ('2027-02-06','Nghỉ Tết Nguyên đán'), ('2027-02-07','Nghỉ Tết Nguyên đán'),
 ('2027-02-08','Nghỉ Tết Nguyên đán'), ('2027-02-09','Nghỉ Tết Nguyên đán'), ('2027-02-10','Nghỉ Tết Nguyên đán'),
 ('2027-04-16','Giỗ Tổ Hùng Vương'), ('2027-04-30','Ngày Giải phóng miền Nam'), ('2027-05-01','Quốc tế Lao động');

-- Ca học (includes/helpers.php CA_HOC): 1 = 08:00, 2 = 10:00, 3 = 14:00, 4 = 16:00, 5 = 18:00, 6 = 20:00 (mỗi ca 1,5 giờ)
-- si_so_toi_da = sức chứa phòng của lớp
-- thu_hoc: 1 = Thứ 2 … 7 = Chủ nhật
INSERT INTO lop_hoc (id, ma, ten, khoa_hoc_id, giao_vien_id, si_so_toi_thieu, si_so_toi_da, phong_hoc_id, ca_hoc, thu_hoc, ngay_bat_dau, ngay_ket_thuc, trang_thai, created_by) VALUES
 (1,'L-101','IELTS 5.5 – A1',1,1,8,20, 1,5,'1,3,5', @mon - INTERVAL 28 DAY, @mon + INTERVAL 90 DAY,'dang_hoc',1),
 (2,'L-104','IELTS 5.5 – A3',1,2,8,15, 2,5,'2,4',   @mon + INTERVAL 14 DAY, NULL,'cho_lich',1),
 (3,'L-090','Giao tiếp B1',3,3,8,18,   4,2,'1,3',   @mon + INTERVAL 21 DAY, NULL,'cho_lich',1),
 (4,'L-201','IELTS 7.0 – B2',2,1,6,15, 2,1,'2,5',   @mon - INTERVAL 14 DAY, @mon + INTERVAL 150 DAY,'dang_hoc',1);

INSERT INTO dang_ky (id, hoc_sinh_id, lop_hoc_id, ngay_hieu_luc, trang_thai, created_by) VALUES
 (1,1,1, @mon - INTERVAL 28 DAY,'hieu_luc',1),
 (2,2,1, @mon - INTERVAL 28 DAY,'hieu_luc',1),
 (3,3,1, @mon - INTERVAL 28 DAY,'hieu_luc',1),
 (4,4,1, @mon - INTERVAL 28 DAY,'hieu_luc',1),
 (5,5,4, @mon - INTERVAL 14 DAY,'hieu_luc',1);   -- mỗi học sinh chỉ có một lớp đang học

-- Lịch: L-101 T2/T4/T6 ca 5 (P.201); L-201 T3/T6 ca 1 (P.305). L-104 và L-090 sinh đủ buổi ở dưới.
INSERT INTO buoi_hoc (id, lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, trang_thai, diem_danh_chot, created_by) VALUES
 (1,1,1,1, @mon - INTERVAL 7 DAY,'18:00','19:30','Listening: Map labelling','hoan_tat',1,2),
 (2,1,1,1, @mon - INTERVAL 5 DAY,'18:00','19:30','Reading: True/False/Not Given','hoan_tat',1,2),
 (3,1,1,1, @mon - INTERVAL 3 DAY,'18:00','19:30','Speaking Part 2','hoan_tat',1,2),
 (4,1,1,1, @mon,                 '18:00','19:30','Writing Task 1','da_len_lich',0,2),
 (5,1,1,1, @mon + INTERVAL 2 DAY,'18:00','19:30','Writing Task 2','da_len_lich',0,2),
 (6,4,1,2, @mon + INTERVAL 4 DAY,'08:00','09:30','Academic vocabulary','da_len_lich',0,2),
 (7,4,1,2, @mon + INTERVAL 1 DAY,'08:00','09:30','Reading: Matching headings','da_len_lich',0,2);

-- Lớp chờ khai giảng: sinh đủ số buổi của khóa học theo lịch cố định (giống khi mở lớp trên web)
INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by)
WITH RECURSIVE d AS (SELECT @mon + INTERVAL 14 DAY x UNION ALL SELECT x + INTERVAL 1 DAY FROM d WHERE x < @mon + INTERVAL 200 DAY)
SELECT 2, 2, 2, x, '18:00', '19:30', NULL, 1 FROM d WHERE WEEKDAY(x) IN (1, 3) AND x NOT IN (SELECT ngay FROM ngay_nghi) ORDER BY x LIMIT 36;

INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by)
WITH RECURSIVE d AS (SELECT @mon + INTERVAL 21 DAY x UNION ALL SELECT x + INTERVAL 1 DAY FROM d WHERE x < @mon + INTERVAL 200 DAY)
SELECT 3, 3, 4, x, '10:00', '11:30', NULL, 1 FROM d WHERE WEEKDAY(x) IN (0, 2) AND x NOT IN (SELECT ngay FROM ngay_nghi) ORDER BY x LIMIT 30;

-- Lớp đang học: các buổi còn lại cho đủ số buổi của khóa (L-101: 36 buổi, L-201: 48 buổi)
INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by)
WITH RECURSIVE d AS (SELECT @mon + INTERVAL 4 DAY x UNION ALL SELECT x + INTERVAL 1 DAY FROM d WHERE x < @mon + INTERVAL 200 DAY)
SELECT 1, 1, 1, x, '18:00', '19:30', NULL, 1 FROM d WHERE WEEKDAY(x) IN (0, 2, 4) AND x NOT IN (SELECT ngay FROM ngay_nghi) ORDER BY x LIMIT 31;

INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by)
WITH RECURSIVE d AS (SELECT @mon + INTERVAL 8 DAY x UNION ALL SELECT x + INTERVAL 1 DAY FROM d WHERE x < @mon + INTERVAL 300 DAY)
SELECT 4, 1, 2, x, '08:00', '09:30', NULL, 1 FROM d WHERE WEEKDAY(x) IN (1, 4) AND x NOT IN (SELECT ngay FROM ngay_nghi) ORDER BY x LIMIT 46;

UPDATE lop_hoc l SET ngay_ket_thuc = (SELECT MAX(ngay) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id);

INSERT INTO diem_danh (buoi_hoc_id, dang_ky_id, trang_thai, nguoi_ghi_id) VALUES
 (1,1,'co_mat',2),(1,2,'co_mat',2),(1,3,'vang_khong_phep',2),(1,4,'co_mat',2),
 (2,1,'di_muon',2),(2,2,'co_mat',2),(2,3,'co_mat',2),(2,4,'co_mat',2),
 (3,1,'vang_co_phep',2),(3,2,'co_mat',2),(3,3,'co_mat',2),(3,4,'di_muon',2);

INSERT INTO dot_kiem_tra (id, lop_hoc_id, ten, ngay, trang_thai, cong_bo_luc, created_by) VALUES
 (1,1,'Kiểm tra giữa kỳ', @mon - INTERVAL 3 DAY,'cong_bo', NOW(), 2);
INSERT INTO ket_qua (dot_kiem_tra_id, dang_ky_id, nghe, noi, doc, viet, nhan_xet, nguoi_nhap_id) VALUES
 (1,1,6.0,5.5,6.5,5.5,'Cần luyện thêm Writing Task 2',2),
 (1,2,5.0,5.0,5.5,4.5,'Tăng vốn từ học thuật',2),
 (1,3,6.5,6.0,6.5,6.0,NULL,2),
 (1,4,5.5,5.0,6.0,5.0,NULL,2);

INSERT INTO bai_giang (buoi_hoc_id, tieu_de, duong_dan, giao_vien_id) VALUES
 (1,'Listening: Map labelling','https://example.com/video/l101-b1',1),
 (2,'Reading: True/False/Not Given','https://example.com/video/l101-b2',1);

INSERT INTO bai_tap (id, lop_hoc_id, buoi_hoc_id, tieu_de, mo_ta, han_nop, giao_vien_id) VALUES
 (1,1,4,'Writing Task 1 – Bar chart','Viết 150 từ mô tả biểu đồ.', TIMESTAMP(@mon + INTERVAL 1 DAY, '23:59:00'),1);

INSERT INTO de_nghi (tai_khoan_id, loai, dang_ky_id, lop_dich_id, buoi_hoc_id, noi_dung, created_at) VALUES
 (5,'chuyen_lop',1,2,NULL,'Muốn học buổi tối khác', NOW() - INTERVAL 1 DAY),
 (6,'ngung_hoc', 2,NULL,NULL,'Bận lịch thi', NOW() - INTERVAL 2 DAY),
 (2,'bao_nghi',  NULL,NULL,5,'Đi công tác', NOW() - INTERVAL 1 DAY);

INSERT INTO nhat_ky (tai_khoan_id, ten_dang_nhap, hanh_dong, doi_tuong, thoi_gian) VALUES
 (1,'admin','Sao lưu cơ sở dữ liệu',NULL, NOW() - INTERVAL 1 DAY),
 (1,'admin','Mở lớp','L-104', NOW() - INTERVAL 3 HOUR),
 (1,'admin','Khóa tài khoản','hs0388', NOW() - INTERVAL 2 HOUR);
