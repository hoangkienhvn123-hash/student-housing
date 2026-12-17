# Student Housing Finder
Hệ thống tìm kiếm và đánh giá nhà trọ cho sinh viên. PHP thuần + MySQL + Gemini AI. Giao diện HTML/Bootstrap/Fetch API.

**Chủ đề áp dụng: Chủ đề 22.** Batch Upload và xử lý AI bất đồng bộ (Asynchronous Background Job / Queue Processing).

## Cài đặt (máy mới)
1. Bật WampServer (hoặc XAMPP), biểu tượng W phải màu xanh.
2. phpMyAdmin (http://localhost/phpmyadmin, user `root`, mật khẩu trống) → tab **Import** → chọn `database.sql` → Go.
   File này tạo sẵn database `student_housing`, đủ 9 bảng và dữ liệu mẫu. Chỉ cần file này.
3. Copy thư mục `student-housing` vào `C:\wamp64\www\` (XAMPP: `C:\xampp\htdocs\`).
4. Sao chép `config/config.local.example.php` thành `config/config.local.php`, dán API key Gemini vào `gemini_key` (lấy tại aistudio.google.com).
   Nếu MySQL có mật khẩu root, bỏ dấu `//` ở dòng `db_pass` và điền mật khẩu.
5. php.ini (Wamp: W → PHP → php.ini): `upload_max_filesize = 8M`, `post_max_size = 64M`, rồi Restart All Services.
6. Mở http://localhost/student-housing/public/  (phải bắt đầu bằng http://localhost, không mở trực tiếp file index.html)

Lỗi SSL khi gọi AI trên máy khác: tải `cacert.pem`, đặt cạnh `config.php` và điền `'cacert_path' => __DIR__ . '/cacert.pem'`.

## Tài khoản demo (mật khẩu 123456)
| Email | Vai trò |
|---|---|
| admin@test.com | Admin |
| chutro@test.com | Chủ trọ |
| sinhvien@test.com | Sinh viên |

## Cấu trúc
- `public/` giao diện: `index.html` (tìm trọ), `profile.html` (tài khoản), `admin.html` (quản trị), `js/`
- `api/` 11 endpoint: auth, houses, reviews, images, image, queue, retry_ai, admin, profile, viewings, notifications
- `src/` lõi: Database, AIService, Queue, ImageStore, Settings, Notifier, helpers
- `storage/` ảnh upload (bị chặn truy cập trực tiếp), `worker_cli.php` worker chạy nền
- `sql_patches/` chỉ dùng khi nâng cấp một database cũ (chạy theo thứ tự topic22, admin, profile)

## Chức năng
- Đăng ký/đăng nhập, phân quyền 3 vai trò, khóa tài khoản, đổi mật khẩu
- CRUD nhà trọ, tìm kiếm, lọc giá/khu vực/mức sao/có ảnh, phân trang keyset
- Review 1-5 sao: AI tóm tắt, phân loại cảm xúc, gắn thẻ; AI tổng hợp ưu/nhược điểm theo trọ
- **Chủ đề 22:** tải tối đa 10 ảnh/lần, kiểm tra MIME thật, mã hóa lại bằng GD, tạo thumbnail; mỗi ảnh vào hàng đợi `ai_jobs` cùng transaction;
  worker nhận job không trùng, retry với backoff, quá số lần thì `failed`, AI Vision sinh alt text/mô tả/loại phòng/thẻ
- Đặt lịch xem phòng (sinh viên đặt, chủ trọ xác nhận/từ chối, hai bên hủy được), thông báo trong ứng dụng
- Trang quản trị: thống kê, token AI, xuất CSV, in báo cáo, quản lý người dùng, cài đặt hệ thống có hiệu lực ngay, quét lại AI lỗi
- Fallback: AI lỗi thì vẫn lưu dữ liệu, trạng thái `pending`, xử lý lại sau; có nhật ký token trong `ai_usage_logs`

## Bảo mật
PDO prepared statements (chống SQL Injection) · tách chỉ thị và dữ liệu + whitelist đầu ra AI (chống Prompt Injection) ·
escape khi hiển thị (chống XSS) · password_hash, session_regenerate_id · kiểm tra quyền sở hữu khi sửa/xóa ·
upload an toàn (MIME thật, giới hạn kích thước và độ phân giải, tên ngẫu nhiên, ảnh mã hóa lại) · chống CSV injection khi xuất báo cáo

## Tiêu chí đánh giá chéo (xem `docs/TESTCASES.md`)
- **Phiên hết hạn:** mặc định 30 phút không hoạt động (chỉnh ở Quản trị > Cài đặt), hết hạn thì tự về trang đăng nhập.
- **Chống XSS:** mã hóa mọi dữ liệu khi hiển thị + Content-Security-Policy (`public/.htaccess`).
- **Upload:** kiểm tra định dạng/dung lượng ngay ở trình duyệt, kiểm tra lại ở server.
- **Chống gửi đôi:** khóa nút submit + ràng buộc UNIQUE/kiểm tra trùng ở server.
- **Trang 404 tùy chỉnh:** `public/404.html`, khai báo trong `.htaccess`. Nếu đổi tên thư mục `student-housing`, sửa đường dẫn trong `.htaccess` và thẻ `<base>` của `404.html`.
- Các thư mục `config/` và `src/` bị chặn truy cập qua trình duyệt.

## Hợp đồng thuê và dữ liệu mẫu đa dạng
- Nhà trọ có trạng thái **Còn trống / Đã cho thuê**. Chủ trọ tạo hợp đồng thuê (email sinh viên, ngày bắt đầu, số tháng, tiền cọc) ở trang chi tiết nhà trọ; kết thúc hợp đồng thì trọ trở lại còn trống.
- Quy tắc: mỗi phòng chỉ có 1 hợp đồng hiệu lực (khóa dòng bằng transaction), mỗi sinh viên chỉ thuê 1 phòng cùng lúc, hợp đồng quá hạn tự kết thúc, trọ đang cho thuê không đặt lịch xem và không xóa được.
- Sinh viên xem hợp đồng ở trang **Tài khoản**; admin xem doanh thu thuê hàng tháng và xuất CSV hợp đồng.
- `database.sql` đã có 24 nhà trọ giá từ 1.000.000 đến 12.000.000 đ (8 giá thấp, 8 trung bình, 8 cao cấp) ở 12 quận, 47 review, 9 hợp đồng, 4 lịch xem phòng. Tài khoản mẫu thêm: `chutro2@test.com`, `chutro3@test.com`, `sv01@test.com` đến `sv08@test.com` (mật khẩu 123456).

## Đưa lên mạng
Xem `DEPLOY.md` (Railway + MySQL, có Dockerfile sẵn).
