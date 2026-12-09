# Song Ka Edu – Quản lý học sinh và giáo viên

PHP thuần + MySQL (MariaDB của XAMPP). Giao diện theo bản mẫu `Song Ka Edu – Quản lý học sinh và giáo viên.html`.

## Chạy trên XAMPP

1. Bật **Apache** và **MySQL** trong XAMPP Control Panel.
2. Tạo CSDL: phpMyAdmin → Import `database/schema.sql`, rồi Import `database/seed.sql`.
   Hoặc dùng dòng lệnh:
   ```
   C:\xampp\mysql\bin\mysql.exe -uroot < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -uroot < database\seed.sql
   ```
   (Chạy lại `schema.sql` sẽ **xóa và tạo lại** CSDL `songka_edu`.)

   **Bộ dữ liệu "chạy thật" (thay cho seed.sql):** `C:\xampp\php\php.exe database\du_lieu_thuc.php`
   - Tạo lại CSDL từ `schema.sql` (xóa dữ liệu cũ và tệp bài nộp trong `uploads/`), dựng lịch sử từ 06/2026 tới ngày chạy:
     4 khóa (IELTS Foundation, Intermediate, Advanced, Giao tiếp), 4 phòng, 8 giáo viên (1 người chưa phân lớp), ~42 học sinh,
     8 lớp (1 đã kết thúc, 6 đang học, 1 chờ khai giảng), buổi học theo lịch cố định bỏ ngày lễ, điểm danh đã chốt,
     bài giảng gắn tài liệu thật (IELTS Liz, British Council LearnEnglish, đề luyện takeielts.britishcouncil.org),
     bài tập + bài nộp PDF + điểm, các đợt kiểm tra, chuyển lớp / bảo lưu / ngừng học, đề nghị, nhật ký.
   - Họ tên, số điện thoại, email là hư cấu. Mật khẩu mọi tài khoản thử là `1234`, danh sách tài khoản trong `database/tai_khoan_thu.txt`
     (chỉ dùng trên máy phát triển, không đưa lên git / máy chủ).
3. Mở `http://localhost/WEB%20SONGKAEDU/` (Apache máy này đang trỏ DocumentRoot về `D:/WEB`).
   Nếu đặt thư mục ở chỗ khác, sửa `BASE_URL` trong `config/config.php`, hoặc để trống cho tự nhận.

## Tài khoản mẫu (mật khẩu chung `songka@123`)

| Tên đăng nhập | Vai trò | Ghi chú |
|---|---|---|
| admin | Quản trị viên | |
| gv_chau, gv_nam, gv_trang | Giáo viên | gv_chau dạy L-101 và L-201 |
| hs0412, hs0301, hs0420, hs0425, hs0250 | Học sinh | |
| hs0388 | Học sinh | đang **bị khóa** để thử chức năng khóa |

## Cấu trúc

```
config/config.php      thông số CSDL, BASE_URL, giới hạn đăng nhập
includes/bootstrap.php nạp ở đầu mọi trang (phiên, header bảo mật)
includes/db.php        PDO + hàm q(), q_all(), q_one(), q_val()
includes/auth.php      đăng nhập, khóa tạm, kiểm tra quyền mỗi yêu cầu, require_role()
includes/helpers.php   e(), url(), CSRF, flash, nhật ký, nhãn trạng thái, lưới lịch tuần
includes/layout.php    thanh bên + thanh trên, menu theo vai trò, panel/table/stats
includes/form.php      ô nhập, kiểm tra dữ liệu, thanh lọc, phân trang
includes/lop.php       nghiệp vụ lớp: đăng ký, chuyển lớp, kiểm tra trùng phòng/giáo viên/học sinh
includes/xlsx.php      bộ ghi .xlsx thuần PHP (cần extension zip, XAMPP có sẵn)
includes/backup.php    sao lưu / phục hồi CSDL thuần PHP
admin/ giaovien/ hocsinh/   trang theo vai trò
hoso.php               hồ sơ của tôi (mọi vai trò, bấm tên / ảnh đại diện ở thanh trên): xem, sửa thông tin liên lạc, nút đổi mật khẩu
matkhau.php            đổi mật khẩu (mọi vai trò)
tainop.php             tải tệp bài nộp (chỉ học sinh nộp và giáo viên phụ trách)
database/schema.sql, seed.sql
uploads/ backups/ exports/   tệp nộp bài, bản sao lưu, tệp Excel (chặn truy cập trực tiếp)
```

Mục menu nào chưa có tệp `.php` tương ứng sẽ hiện mờ; tạo tệp là mục tự bật.

## Chức năng theo vai trò

| Vai trò | Trang |
|---|---|
| Quản trị viên | Tổng quan · Khóa học & 4 phòng cố định · Lớp học (mở lớp kèm lịch cố định phòng + ca + thứ, tự sinh đủ buổi, chặn trùng phòng/giáo viên; danh sách học sinh, phân công, bảo lưu, cho phép chốt bù điểm danh, mở lại điểm đã công bố, hủy, kết thúc) · Xếp lớp & đề nghị (thêm lẻ, chuyển lớp, duyệt chuyển lớp / ngừng học / báo nghỉ / đổi buổi) · Ngày nghỉ lễ · Tài khoản & vai trò (tạo tài khoản kèm đầy đủ thông tin cá nhân, xem & sửa thông tin, đối chiếu nghi trùng, khóa, đặt lại mật khẩu) · Nhật ký · Xuất Excel · Sao lưu & phục hồi |
| Giáo viên | Lịch dạy + báo nghỉ · Học bù & xin đổi buổi (theo ca cố định, kiểm tra trùng; đổi buổi chờ quản trị viên duyệt) · Điểm danh (nháp/chốt trước 23:00 cùng ngày) · Điểm 4 kỹ năng (nháp/công bố) · Bài giảng, bài tập, chấm bài |
| Học sinh | Tổng quan · Lịch học · Điểm danh & điểm · Bài giảng · Bài tập (mỗi bài tập có trang chi tiết kiểu Classroom: đề bài, hạn, tài liệu buổi học, nộp / nộp lại / hủy nộp, điểm và nhận xét) · Gửi đề nghị chuyển lớp/ngừng học |

## Sao lưu

- Tệp `.sql` do trang Sao lưu tạo có dòng nhận dạng đầu tệp (`-- SONGKA-EDU-BACKUP v2`); trang Phục hồi chỉ nhận đúng định dạng này. Bản v1 cũ bị từ chối kèm thông báo (cấu trúc dữ liệu đã đổi).
- Trước mỗi lần phục hồi, hệ thống tự sao lưu dữ liệu hiện tại (`..._truoc_phuc_hoi.sql`); nếu phục hồi lỗi giữa chừng sẽ tự quay về bản này.
- Tệp bài nộp trong `uploads/` được kèm trong tệp sao lưu (mỗi tệp một dòng `-- TEP <tên> <base64>`) và được ghi lại khi phục hồi.

## Quy tắc bảo mật đã áp dụng

- Mật khẩu `password_hash`; sai 5 lần liên tiếp → tạm khóa 15 phút.
- Đổi ID phiên khi đăng nhập; cookie HttpOnly + SameSite; hết phiên sau 60 phút không thao tác.
- Mỗi yêu cầu đọc lại tài khoản: bị khóa hoặc đặt lại mật khẩu (`phien_ban_quyen` tăng) → đăng xuất ngay.
- Tạo tài khoản / đặt lại mật khẩu: hệ thống sinh **mật khẩu tạm** ngẫu nhiên (10 ký tự, bỏ ký tự dễ nhầm), hiện **một lần** trên phiếu bàn giao in được (tên đăng nhập, mật khẩu tạm, địa chỉ đăng nhập, hướng dẫn); quản trị viên in hoặc chụp gửi cho người dùng. Tải lại trang không xem lại được; cần thì đặt lại để có phiếu mới.
- `tai_khoan.phai_doi_mk = 1` khi đang dùng mật khẩu tạm: đăng nhập xong bị đưa tới trang Đổi mật khẩu, mọi trang khác chuyển hướng về đó cho tới khi đổi xong. Danh sách tài khoản gắn nhãn "Chưa đổi mật khẩu tạm". Quản trị viên không tự đặt lại mật khẩu của mình (dùng Đổi mật khẩu).
- Mọi vai trò có trang **Hồ sơ của tôi** (bấm vào tên hoặc ảnh đại diện ở góc trên bên phải): xem tài khoản và hồ sơ, tự sửa thông tin liên lạc (điện thoại, email; học sinh thêm người liên hệ, SĐT liên hệ; giáo viên thêm chuyên môn; quản trị viên sửa tên hiển thị), đổi mật khẩu. Mã, họ tên, ngày sinh, trạng thái chỉ quản trị viên sửa. Mỗi lần sửa ghi nhật ký các trường đã đổi.
- Giáo viên "Nghỉ việc", học sinh "Ngừng học" không đăng nhập được (phiên đang mở cũng bị đăng xuất); giáo viên tạm nghỉ, học sinh bảo lưu vẫn vào được.
- Mọi form POST có CSRF; truy cập sai vai trò → 403 và ghi nhật ký.
- Mọi truy vấn dùng prepared statement; mọi dữ liệu in ra qua `e()`.

## Ghi chú thiết kế CSDL

- Lịch học theo **ca cố định** 1,5 giờ, các ca cách nhau 30 phút, nghỉ trưa 11:30–14:00: Ca 1 08:00–09:30, Ca 2 10:00–11:30, Ca 3 14:00–15:30, Ca 4 16:00–17:30, Ca 5 18:00–19:30, Ca 6 20:00–21:30 (sửa ở `CA_HOC` trong `includes/helpers.php`). Mọi buổi học phải đúng một ca.
- `lop_hoc.phong_hoc_id`, `ca_hoc`, `thu_hoc` lưu lịch cố định của lớp; `buoi_hoc` là từng buổi cụ thể được sinh ra khi mở lớp.
- `dang_ky` giữ lịch sử theo ngày hiệu lực; chuyển lớp = kết thúc đăng ký cũ + tạo đăng ký mới.
  Mỗi học sinh chỉ học **một** khóa (một lớp) tại một thời điểm: tối đa một đăng ký `hieu_luc` (khóa duy nhất `uq_dk_hieu_luc` trên cột sinh); đổi lớp thì dùng Chuyển lớp.
- 4 phòng cố định, sức chứa cố định; sĩ số tối đa của lớp = sức chứa phòng của lớp. Không có lớp phụ đạo.
- Quản trị viên đổi lịch cố định của lớp / dời khai giảng ở trang Lớp học (bỏ buổi chưa học, tạo lại đủ số buổi) – **chỉ khi lớp chưa khai giảng** (`class_started()`: đang học và đã tới ngày khai giảng). Lớp đã khai giảng không đổi lịch được, kể cả đề nghị đổi buổi của giáo viên; buổi giáo viên nghỉ thì duyệt báo nghỉ (hủy buổi) rồi xếp buổi bù. Lớp đang học có thể kết thúc sớm (hủy các buổi chưa diễn ra).
- Lớp "Chờ khai giảng" đã qua ngày khai giảng không tự chuyển sang "Đang học": phải dời khai giảng hoặc hủy lớp.
- Không có dạy thay: `buoi_hoc.giao_vien_id` luôn là giáo viên phụ trách lớp. Báo nghỉ (chỉ buổi chưa tới giờ vào ca) được duyệt thì buổi bị hủy, giáo viên xếp buổi bù.
- Giáo viên không tự hủy / đổi buổi: đổi buổi là đề nghị `doi_buoi` (`ngay_moi`, `ca_moi`, `phong_moi`), kiểm tra trùng khi gửi và kiểm tra lại khi quản trị viên duyệt. Thêm buổi chỉ để bù buổi đã hủy: tổng số buổi không vượt `khoa_hoc.so_buoi`; số buổi còn thiếu hiện ở trang lớp, tổng quan và lịch dạy.
- Không xếp buổi vào ca đã bắt đầu hôm nay và ngày nghỉ lễ (`ngay_nghi`). Thêm ngày nghỉ thì các buổi đã lên lịch trong ngày bị hủy (thành buổi thiếu để bù).
- Số buổi của khóa học bị khóa khi khóa đã có lớp đang học.
- Vào / rời lớp trong ngày: nếu buổi hôm nay của lớp đã bắt đầu, thay đổi tính từ ngày mai (học sinh vẫn có trong buổi đã học). Học sinh mới không vào lớp đã học quá nửa khóa; chuyển lớp cùng khóa không giới hạn, sang khóa khác chỉ vào lớp chưa bắt đầu học.
- Bảo lưu: đăng ký kết thúc ở trạng thái `bao_luu` (ghi số buổi còn lại), hồ sơ học sinh "Bảo lưu"; xếp lại vào lớp thì hồ sơ về "Đang học".
- Hạn điểm danh: 23:00 ngày học (`buoi_hoc.han_chot` khi quản trị viên cho phép chốt bù).
- Đợt kiểm tra bắt buộc có ngày trong thời gian học của lớp; chỉ công bố khi đã tới ngày; quản trị viên mở lại được (ghi lý do vào nhật ký).
- Bài giảng: giáo viên tải tệp lên (PDF, Word, PowerPoint, tối đa 20 MB; kiểm tra nội dung thật của tệp), lưu trong `uploads/` tên ngẫu nhiên, chỉ mở qua `taibaigiang.php` (quản trị viên, giáo viên gửi / phụ trách lớp, học sinh có đăng ký lớp vào ngày của buổi học). PDF mở trên trình duyệt, tệp Office tải về. Xóa bài giảng xóa luôn tệp. Bài giảng cũ dạng link (`duong_dan`) vẫn hiển thị.
- Bài tập: hạn nộp không sau ngày kết thúc lớp; bài đã chấm không nộp lại được; .docx phải là tài liệu Word thật. Học sinh xem lại bài giảng, bài tập của lớp cũ; chỉ nộp cho lớp đang học.
- Rút đề nghị chuyển trạng thái `da_rut` (không xóa).
- `ket_qua.trung_binh` là cột tính tự động, NULL khi còn thiếu kỹ năng; CHECK điểm 1.0–9.0 (giao diện nhận bước 0.5).
- Điểm danh lấy danh sách theo đăng ký có hiệu lực tại ngày học (`ngay_hieu_luc <= ngày < ngay_ket_thuc`).
- "Chưa đủ sĩ số" không lưu mà tính từ số đăng ký hiệu lực so với `si_so_toi_thieu`.
