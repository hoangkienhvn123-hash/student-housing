# Đưa Student Housing Finder lên mạng (Railway)

Kết quả: một đường link dạng `https://ten-cua-ban.up.railway.app`, ai mở cũng được, không cần cài Wamp.
Giao diện Railway có thể đổi nhãn nút theo thời gian; ý nghĩa các bước thì giữ nguyên.

## 0. Chuẩn bị
- Tài khoản **GitHub** và **Railway** (đăng nhập Railway bằng GitHub cho nhanh).
- Khóa API Gemini của bạn (aistudio.google.com). **Không** ghi khóa vào code. Khóa chỉ nhập ở bước 4.
- Code đã sạch: `config/config.php` giờ không chứa khóa nên được phép đưa lên GitHub; khóa riêng của máy bạn nằm ở `config/config.local.php` (đã nằm trong `.gitignore`).

## 1. Đưa code lên GitHub
Trong VS Code: mở thư mục project, vào **Source Control**, **Initialize Repository**, commit, rồi **Publish Branch** (chọn public hoặc private đều được).
Kiểm tra trên GitHub: **không** thấy `config/config.local.php`.

## 2. Tạo project trên Railway
1. Railway > **New Project** > **Deploy from GitHub repo** > chọn repo vừa tạo.
2. Railway tự nhận `Dockerfile` và build. Lần đầu có thể lỗi vì chưa có biến, cứ làm tiếp các bước dưới rồi deploy lại.

## 3. Thêm MySQL
Trong project: **+ New** > **Database** > **Add MySQL**. Đợi MySQL chạy xong.

## 4. Đặt biến môi trường cho service web
Mở service chạy code (không phải MySQL) > **Variables** > thêm:

| Tên biến | Giá trị |
|---|---|
| `MYSQLHOST` | `${{MySQL.MYSQLHOST}}` |
| `MYSQLPORT` | `${{MySQL.MYSQLPORT}}` |
| `MYSQLUSER` | `${{MySQL.MYSQLUSER}}` |
| `MYSQLPASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| `MYSQLDATABASE` | `${{MySQL.MYSQLDATABASE}}` |
| `GEMINI_API_KEY` | khóa Gemini của bạn |
| `INSTALL_TOKEN` | một chuỗi bí mật bạn tự đặt, ví dụ `abc123xyz789` |
| `ADMIN_PASSWORD` | mật khẩu mạnh cho tài khoản admin (khuyên dùng) |
| `PORT` | `8080` |

Nếu service MySQL của bạn có tên khác "MySQL" thì thay tên đó trong `${{...}}`.

## 5. Gắn ổ lưu trữ cho ảnh (Volume)
Service web > **Settings** hoặc **Volumes** > **Add Volume** > đường dẫn gắn (mount path): `/var/www/html/storage`.
Không có bước này thì ảnh tải lên sẽ mất mỗi lần deploy lại.

## 6. Tạo link công khai
Service web > **Settings** > **Networking** > **Generate Domain** (cổng `8080`). Bạn sẽ nhận link `https://....up.railway.app`.

## 7. Cài cơ sở dữ liệu (một lần)
Mở trình duyệt:

```
https://<link-của-bạn>/install.php?token=<INSTALL_TOKEN>
```

Thấy dòng "Xong: đã chạy N câu lệnh SQL" là được: đã có 24 nhà trọ mẫu, tài khoản, review, hợp đồng thuê.
**Sau đó xóa hai biến `INSTALL_TOKEN` và `ADMIN_PASSWORD`** trong Railway để tắt trang cài đặt.

## 8. Dùng thử
Mở `https://<link-của-bạn>/`, đăng nhập `admin@test.com` (mật khẩu là `ADMIN_PASSWORD` nếu bạn đã đặt, nếu không là `123456`).
Hai tài khoản `chutro@test.com` và `sinhvien@test.com` vẫn dùng mật khẩu `123456` để người chấm đăng nhập thử.

## Cập nhật sau này
Sửa code, commit, push lên GitHub: Railway tự build lại. Dữ liệu trong MySQL và ảnh trong Volume được giữ nguyên.

## Lỗi thường gặp
| Hiện tượng | Cách xử lý |
|---|---|
| Trang trắng hoặc lỗi 500 | Xem tab **Logs** của service web. Thường do thiếu biến `MYSQL...` |
| "Failed to fetch" hoặc không đăng nhập được | Chưa chạy `install.php` (chưa có bảng), hoặc sai biến MySQL |
| AI không chạy (review ở "đang chờ") | Kiểm tra `GEMINI_API_KEY`; xem Quản trị > Tổng quan > "Lỗi AI gần đây" |
| Tải ảnh báo lỗi ghi file | Kiểm tra Volume đã gắn đúng `/var/www/html/storage` |
| Truy cập chậm lần đầu | Gói miễn phí cho service "ngủ" khi không có người dùng, lần mở đầu sẽ chờ vài giây |

## Lưu ý an toàn
- Không đưa khóa API, mật khẩu MySQL vào code hay README.
- Đổi mật khẩu admin (đã có `ADMIN_PASSWORD`). Dữ liệu và tài khoản demo là công khai theo thiết kế của bài.
- Chi phí và giới hạn của Railway thay đổi theo thời gian, hãy xem trang giá của họ trước khi triển khai.
