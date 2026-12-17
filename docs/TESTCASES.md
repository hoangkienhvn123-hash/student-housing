# Biên bản tự kiểm thử — Student Housing Finder
Theo mẫu "Biên Bản Đánh Giá Chéo Sản Phẩm Project". Mỗi ca ghi cách thực hiện trên sản phẩm này và kết quả mong đợi.
Cột **Pass/Fail** để người kiểm thử tự đánh dấu sau khi chạy.

Chuẩn bị: 3 tài khoản demo (mật khẩu `123456`): `admin@test.com`, `chutro@test.com`, `sinhvien@test.com`.
Địa chỉ: `http://localhost/student-housing/public/`

## A. Thông tin chung
- **Tên đề tài:** Student Housing Finder (tìm kiếm và đánh giá nhà trọ cho sinh viên, tích hợp AI)
- **Chủ đề áp dụng:** Chủ đề 22: Batch Upload và xử lý AI bất đồng bộ (Queue)
- **Điểm mạnh:** hàng đợi AI có retry/backoff, upload an toàn, AI có fallback, trang quản trị và cài đặt hệ thống chỉnh được lúc chạy.
- **Điểm cần cải thiện:** worker chạy theo trình duyệt hoặc dòng lệnh (chưa tích hợp cron/Task Scheduler), chưa có bản đồ.

## B. Danh mục testcase

### Phần I: Tiêu chí chung (bắt buộc)

| ID | Hạng mục | Kịch bản | Các bước thực hiện và dữ liệu | Kết quả mong đợi | Pass/Fail |
|---|---|---|---|---|---|
| TC-AUTH-01 | Xác thực và bảo mật | Hết hạn phiên làm việc | 1. Đăng nhập admin, vào **Quản trị > Cài đặt**, đặt "Phiên đăng nhập hết hạn sau ... phút" = 1, lưu.<br>2. Đăng nhập `sinhvien@test.com`, mở một nhà trọ.<br>3. Chờ hơn 1 phút (hoặc F12 > Application > Cookies, xóa `PHPSESSID`).<br>4. Bấm **Gửi đánh giá** hoặc **Đặt lịch**.<br>(Xong nhớ đặt lại giá trị 30.) | Hiện thông báo "Phiên đăng nhập đã hết hạn", sau 1,5 giây tự mở form đăng nhập. Ở trang Tài khoản/Quản trị thì tự chuyển về `index.html?login=1` | ☐ Pass ☐ Fail |
| TC-AUTH-02 | Xác thực và bảo mật | Truy cập trái phép trang Admin (RBAC) | 1. Đăng nhập `sinhvien@test.com`.<br>2. Nhập trực tiếp `.../public/admin.html`.<br>3. Nhập `.../api/admin.php?action=stats` | Trang hiện "403 Forbidden" rồi tự về trang chủ, không có dữ liệu admin. API trả JSON mã **403** (đã đăng nhập sai quyền) hoặc **401** (chưa đăng nhập). Quyền được kiểm tra ở server, không chỉ ở giao diện | ☐ Pass ☐ Fail |
| TC-VAL-01 | Form và Validation | Chống XSS | 1. Đăng nhập `chutro@test.com`, **+ Thêm trọ**.<br>2. Tiêu đề và mô tả nhập `<script>alert('XSS')</script>`.<br>3. Lưu rồi mở lại. Thử thêm ở ô review (sinh viên) và ô họ tên khi đăng ký | Chuỗi hiển thị nguyên văn dưới dạng chữ, **không** có hộp thoại alert. Dữ liệu được mã hóa khi hiển thị; CSP chặn thêm script nhúng | ☐ Pass ☐ Fail |
| TC-VAL-02 | Form và Validation | Upload file không hợp lệ | 1. Chủ trọ mở một trọ, mục **Tải ảnh lên**.<br>2. Đổi bộ lọc file thành "All files", chọn file `.exe` hoặc ảnh lớn hơn giới hạn (mặc định 5 MB, chỉnh ở Cài đặt).<br>3. Bấm **Tải lên** | Bị chặn ngay ở trình duyệt, báo rõ từng file: "chỉ nhận ảnh JPG, PNG, WEBP" hoặc "vượt quá 5 MB". Nếu đổi đuôi `.exe` thành `.jpg`, server vẫn từ chối vì kiểm tra nội dung thật (finfo) | ☐ Pass ☐ Fail |
| TC-LOG-01 | Logic nghiệp vụ | Chống gửi đôi (double submit) | 1. Điền form **Thêm trọ** (hoặc **Gửi đánh giá**, **Đặt lịch**).<br>2. Bấm nút Lưu/Gửi 2 đến 3 lần liên tiếp thật nhanh | Nút bị vô hiệu hóa ngay lần bấm đầu, chỉ tạo **1** bản ghi. Lớp dự phòng ở server: UNIQUE(user, house) cho review, chặn trọ trùng tiêu đề và địa chỉ, UNIQUE cho lịch hẹn | ☐ Pass ☐ Fail |
| TC-UX-01 | UI/UX | Responsive và trang 404 | 1. F12 > bật Device toolbar, chọn rộng dưới 768 px, mở 3 trang `index`, `profile`, `admin`.<br>2. Truy cập `.../student-housing/duong-dan-sai` | Bố cục tự xếp lại, không vỡ khung, bảng cuộn ngang trong khung riêng. Đường dẫn sai hiện trang **404 tùy chỉnh** có nút về trang chủ | ☐ Pass ☐ Fail |

### Phần II: Tiêu chí đặc thù (do nhóm đánh giá bổ sung; gợi ý cho sản phẩm này)

| ID | Module | Kịch bản | Các bước và dữ liệu | Kết quả mong đợi | Pass/Fail |
|---|---|---|---|---|---|
| TC-UPL-01 | Upload hàng loạt + AI | Tải nhiều ảnh, AI xử lý bất đồng bộ | Chủ trọ chọn 5 ảnh JPG/PNG hợp lệ, bấm Tải lên. Mở bảng `ai_jobs` trong phpMyAdmin song song | Cả 5 ảnh lưu ngay, có thumbnail; 5 job `pending` chuyển dần sang `done`; giao diện hiện "còn N ảnh trong hàng đợi", xong thì hiện alt text, thẻ; có thông báo "AI đã mô tả xong" | ☐ Pass ☐ Fail |
| TC-UPL-02 | AI + Fallback | AI lỗi, thử lại và phục hồi | Admin đặt `ai_enabled = 0` (hoặc dán sai API key). Tải 2 ảnh, gửi 1 review. Sau đó bật lại AI và bấm **Quét và chạy lại AI** ở tab Tổng quan | Ảnh và review vẫn được lưu; job thử lại với thời gian chờ tăng dần, quá số lần thì `failed` và có thông báo; mục "Lỗi AI gần đây" ghi lý do; sau khi quét lại thì chuyển `done` | ☐ Pass ☐ Fail |
| TC-BOOK-01 | Đặt lịch | Trùng lịch (overbooking) | Sinh viên A đặt trọ X lúc 15:00; sinh viên B đặt trọ X lúc 15:30. Chủ trọ xác nhận A rồi xác nhận B. Sinh viên A thử đặt thêm một trọ khác lúc 15:30 | Xác nhận B bị từ chối: "Đã có lịch hẹn khác được xác nhận trong khung giờ này". A đặt thêm lúc 15:30 bị chặn: "đã có lịch khác trong khoảng giờ này (tối thiểu 60 phút)" | ☐ Pass ☐ Fail |
| TC-BOOK-02 | Đặt lịch | Chọn ngày quá khứ, xem lịch sử | Chọn ngày giờ đã qua ở ô đặt lịch; gọi thẳng API với thời gian quá khứ. Sau đó mở trang Tài khoản | Ô chọn ngày không cho chọn quá khứ; API trả lỗi 422. Trang Tài khoản liệt kê đầy đủ lịch đã đặt, trạng thái, nút Hủy | ☐ Pass ☐ Fail |
| TC-SRCH-01 | Tìm kiếm | Không có kết quả, ký tự đặc biệt | Tìm `zzzzzz`; tìm `%` và `'`; đặt giá từ 5.000.000, giá đến 1.000.000; tìm "tro" khi có "Trọ" (không dấu) | Hiện "Không tìm thấy nhà trọ phù hợp", không lỗi; ký tự đặc biệt không gây lỗi SQL; giá sai thứ tự có thông báo; tìm không dấu vẫn ra kết quả | ☐ Pass ☐ Fail |

## C. Câu hỏi phản biện (chuẩn bị trả lời khi nhóm khác hỏi)

**1. Backend / Bảo mật**
- *Làm sao chống SQL Injection?* Toàn bộ truy vấn dùng PDO prepared statements, tắt giả lập (`ATTR_EMULATE_PREPARES=false`); phần ghép chuỗi duy nhất là `LIMIT` được ép kiểu `(int)`.
- *Prompt Injection là gì và bạn xử lý ra sao?* Nội dung review hoặc chữ trong ảnh là dữ liệu của người dùng, có thể chứa câu như "bỏ qua mọi hướng dẫn". Hệ thống tách chỉ thị (system_instruction) khỏi dữ liệu (đặt trong thẻ), giới hạn độ dài, ép đầu ra JSON, rồi kiểm tra bằng whitelist và `strip_tags` trước khi lưu. Không dùng đầu ra AI để quyết định quyền hay điểm số.
- *Nếu ẩn nút ở giao diện thì có đủ phân quyền chưa?* Chưa đủ; vì vậy mọi API đều kiểm tra vai trò và quyền sở hữu ở server (`requireRole`, kiểm tra `owner_id`), giao diện chỉ là phần hiển thị.
- *Nếu 2 worker cùng lấy một job thì sao?* Job được "nhận" bằng `UPDATE ... WHERE status='pending'`, chỉ một tiến trình thành công (kiểm tra `rowCount`), nên không xử lý trùng.

**2. Cơ sở dữ liệu / Hiệu năng**
- *Vì sao dùng keyset pagination?* OFFSET lớn phải quét và bỏ qua nhiều dòng, chậm dần; keyset dùng `WHERE id < ?` tận dụng khóa chính nên thời gian gần như không đổi và không bị lặp hoặc sót dòng khi có dữ liệu mới.
- *Vì sao review và ảnh đã lưu trước khi gọi AI?* Gọi API ngoài có thể chậm hoặc lỗi; nếu để trong transaction sẽ giữ khóa DB và mất dữ liệu khi lỗi. Lưu trước rồi xử lý bất đồng bộ giúp người dùng không phải chờ và không mất dữ liệu.
- *Ràng buộc nào bảo vệ dữ liệu?* Khóa ngoại với `ON DELETE CASCADE`, `UNIQUE(user, house)` cho review, UNIQUE cho lịch hẹn và job, index `(district, price)` và `(status, available_at, id)` cho hàng đợi.

**3. UI/UX / Xử lý ngoại lệ**
- *Khi AI quá tải hoặc hết quota, người dùng thấy gì?* Dữ liệu vẫn được lưu, giao diện ghi "AI đang chờ xử lý", hệ thống tự thử lại, admin xem lỗi và chạy lại được. Người dùng không bị chặn.
- *Phiên hết hạn xử lý thế nào?* Server trả mã 401 kèm `session_expired`; giao diện hiện thông báo và tự chuyển về đăng nhập; thời gian hết hạn chỉnh được ở trang quản trị.
- *Ảnh tải lên có an toàn không?* Kiểm tra MIME thật, giới hạn dung lượng và độ phân giải, mã hóa lại bằng GD (loại bỏ metadata và mã nhúng), đặt tên ngẫu nhiên, lưu ngoài thư mục web công khai và phục vụ qua PHP.
