-- Student Housing Finder - database.sql
-- Mật khẩu của 3 tài khoản mẫu: 123456

CREATE DATABASE IF NOT EXISTS student_housing
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE student_housing;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(100) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NULL,
  school VARCHAR(100) NULL,
  role ENUM('student','landlord','admin') DEFAULT 'student',
  status ENUM('active','locked') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE houses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  owner_id INT NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT,
  address VARCHAR(255) NOT NULL,
  district VARCHAR(80),
  price INT NOT NULL,
  area_m2 DECIMAL(5,1),
  status ENUM('available','rented') NOT NULL DEFAULT 'available',
  avg_rating DECIMAL(2,1) DEFAULT 0,
  review_count INT DEFAULT 0,
  ai_summary TEXT NULL,
  ai_summary_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (owner_id) REFERENCES users(id),
  INDEX idx_district_price (district, price),
  FULLTEXT idx_search (title, description, address)
) ENGINE=InnoDB;

CREATE TABLE reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  house_id INT NOT NULL,
  user_id INT NOT NULL,
  rating TINYINT NOT NULL,
  content TEXT NOT NULL,
  ai_summary VARCHAR(300) NULL,
  sentiment ENUM('positive','neutral','negative') NULL,
  ai_tags JSON NULL,
  ai_status ENUM('pending','done','failed') DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (house_id) REFERENCES houses(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id),
  UNIQUE KEY uq_user_house (user_id, house_id),
  INDEX idx_house_created (house_id, created_at),
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE ai_usage_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  review_id INT NULL,
  house_id INT NULL,
  task VARCHAR(30),
  model VARCHAR(50),
  prompt_tokens INT DEFAULT 0,
  completion_tokens INT DEFAULT 0,
  status ENUM('ok','error') NOT NULL,
  error_message VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Dữ liệu mẫu (mật khẩu: 123456)
INSERT INTO users (email, password_hash, full_name, role) VALUES
('admin@test.com',    '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Admin',       'admin'),
('chutro@test.com',   '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Chủ trọ A',   'landlord'),
('sinhvien@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Sinh viên B', 'student');

INSERT INTO houses (owner_id, title, description, address, district, price, area_m2) VALUES
(2, 'Phòng trọ gần ĐH Bách Khoa', 'Phòng sạch, có gác lửng, wifi miễn phí.', '12 Lý Thường Kiệt', 'Quận 10', 2500000, 20.0),
(2, 'Trọ giá rẻ khu Thủ Đức', 'Gần chợ, an ninh tốt, giờ giấc tự do.', '45 Võ Văn Ngân', 'Thủ Đức', 1800000, 18.5);

CREATE TABLE IF NOT EXISTS house_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  house_id INT NOT NULL,
  uploader_id INT NOT NULL,
  filename VARCHAR(64) NOT NULL,            -- tên ngẫu nhiên (không dùng tên gốc của người dùng)
  original_name VARCHAR(150) NULL,
  width INT NULL,
  height INT NULL,
  size_bytes INT NULL,
  ai_alt VARCHAR(200) NULL,                 -- alt text do AI sinh
  ai_description VARCHAR(500) NULL,
  ai_tags JSON NULL,
  ai_room_type VARCHAR(30) NULL,
  ai_status ENUM('pending','processing','done','failed') DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (house_id) REFERENCES houses(id) ON DELETE CASCADE,
  FOREIGN KEY (uploader_id) REFERENCES users(id),
  INDEX idx_house (house_id, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ai_jobs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  job_type VARCHAR(30) NOT NULL,            -- 'image_ai'
  ref_id INT NOT NULL,                      -- id của house_images
  status ENUM('pending','processing','done','failed') DEFAULT 'pending',
  attempts TINYINT DEFAULT 0,
  last_error VARCHAR(255) NULL,
  available_at DATETIME DEFAULT CURRENT_TIMESTAMP,   -- thời điểm được phép chạy (dùng cho backoff khi retry)
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pick (status, available_at, id),
  UNIQUE KEY uq_job (job_type, ref_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  name VARCHAR(50) PRIMARY KEY,
  value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS viewings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  house_id INT NOT NULL,
  student_id INT NOT NULL,
  visit_at DATETIME NOT NULL,
  note VARCHAR(255) NULL,
  status ENUM('pending','confirmed','declined','cancelled') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (house_id) REFERENCES houses(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_viewing (student_id, house_id, visit_at),
  INDEX idx_house (house_id, visit_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  message VARCHAR(255) NOT NULL,
  link VARCHAR(100) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_user (user_id, is_read, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rentals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  house_id INT NOT NULL,
  tenant_id INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  monthly_price INT NOT NULL,               -- giá thuê chốt tại thời điểm ký (VNĐ/tháng)
  deposit INT NOT NULL DEFAULT 0,           -- tiền cọc
  note VARCHAR(255) NULL,
  status ENUM('active','ended','cancelled') NOT NULL DEFAULT 'active',
  created_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  FOREIGN KEY (house_id) REFERENCES houses(id) ON DELETE CASCADE,
  FOREIGN KEY (tenant_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_house (house_id, status),
  INDEX idx_tenant (tenant_id, status),
  INDEX idx_expire (status, end_date)
) ENGINE=InnoDB;

-- Dữ liệu mẫu: sinh viên B đang thuê trọ Thủ Đức
INSERT INTO rentals (house_id, tenant_id, start_date, end_date, monthly_price, deposit, status, created_by)
SELECT 2, 3, '2026-09-01', '2027-08-31', 1800000, 3600000, 'active', 2
WHERE EXISTS (SELECT 1 FROM houses WHERE id = 2) AND EXISTS (SELECT 1 FROM users WHERE id = 3);
UPDATE houses SET status = 'rented' WHERE id = 2 AND EXISTS (SELECT 1 FROM rentals WHERE house_id = 2 AND status = 'active');

-- =====================================================================
-- DỮ LIỆU MẪU ĐA DẠNG: 24 nhà trọ từ giá thấp đến cao cấp, review, hợp đồng thuê, lịch xem phòng
-- Tất cả tài khoản mới có mật khẩu 123456. Chạy MỘT LẦN, sau khi đã có đủ bảng.
-- =====================================================================
INSERT INTO users (email, password_hash, full_name, phone, school, role) VALUES
('chutro2@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Chủ trọ Bình', '0903111222', NULL, 'landlord'),
('chutro3@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Cô Lan (chủ nhà)', '0903333444', NULL, 'landlord'),
('sv01@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Nguyễn Minh Anh', '0912000001', 'ĐH Bách Khoa', 'student'),
('sv02@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Trần Quốc Bảo', '0912000002', 'ĐH Kinh Tế', 'student'),
('sv03@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Lê Thu Hà', '0912000003', 'ĐH Sư Phạm Kỹ Thuật', 'student'),
('sv04@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Phạm Đức Huy', '0912000004', 'ĐH Công Nghiệp', 'student'),
('sv05@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Võ Ngọc Lan', '0912000005', 'ĐH Tôn Đức Thắng', 'student'),
('sv06@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Đặng Hoàng Nam', '0912000006', 'ĐH Công nghệ Thông tin', 'student'),
('sv07@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Bùi Thanh Tú', '0912000007', 'ĐH Ngân Hàng', 'student'),
('sv08@test.com', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 'Hoàng Gia Khang', '0912000008', 'ĐH Khoa học Tự nhiên', 'student');

INSERT INTO houses (owner_id, title, description, address, district, price, area_m2) VALUES
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Phòng trọ sinh viên giá rẻ Gò Vấp', 'Phòng cũ nhưng sạch, có quạt trần, nhà vệ sinh chung, điện nước theo giá nhà nước, gần chợ.', '86 Phạm Văn Chiêu', 'Gò Vấp', 1200000, 14.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Trọ bình dân gần ĐH Công Nghiệp', 'Dãy trọ 10 phòng, có chỗ để xe, wifi tính riêng, chủ nhà ở cùng khu.', '12 Nguyễn Văn Bảo', 'Gò Vấp', 1500000, 16.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Phòng trọ nhỏ hẻm Thủ Đức', 'Phòng nhỏ giá thấp nhất khu vực, không có gác, nhà vệ sinh chung cho 4 phòng.', '23 Đường số 8, Linh Chiểu', 'Thủ Đức', 1000000, 12.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Nhà trọ Tân Phú giờ giấc tự do', 'Có khóa vân tay cổng, giờ giấc tự do, phòng có cửa sổ, gần chợ Tân Phú.', '215 Lũy Bán Bích', 'Tân Phú', 1600000, 15.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Phòng trọ ghép Quận 12', 'Phòng rộng ở ghép 3 người, chia đầu người rất rẻ, có bếp chung.', '45 Nguyễn Ảnh Thủ', 'Quận 12', 1100000, 18.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Trọ giá rẻ Bình Thạnh hẻm xe máy', 'Hẻm xe máy rộng, phòng có gác thấp, gần chợ Bà Chiểu.', '31 Bùi Hữu Nghĩa', 'Bình Thạnh', 1800000, 15.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Phòng trọ Quận 8 ven kênh', 'Gần kênh Tàu Hũ, phòng mát về chiều, có chỗ phơi đồ.', '120 Phạm Thế Hiển', 'Quận 8', 1300000, 13.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Trọ cũ Tân Bình gần sân bay', 'Nhà trọ lâu năm, giá mềm, nghe máy bay buổi sáng, gần công viên Hoàng Văn Thụ.', '54 Hồng Hà', 'Tân Bình', 1700000, 16.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Phòng có gác lửng gần ĐH Sư Phạm Kỹ Thuật', 'Phòng có gác lửng, nhà vệ sinh riêng, wifi miễn phí, camera hành lang.', '18 Võ Văn Ngân', 'Thủ Đức', 2300000, 20.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Phòng máy lạnh gần ĐH Kinh Tế', 'Máy lạnh, nóng lạnh, tủ quần áo, cách trường 5 phút đi bộ.', '67 Nguyễn Tri Phương', 'Quận 10', 3000000, 22.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Phòng full nội thất Phú Nhuận', 'Giường, tủ, bàn học, máy lạnh, bếp riêng, giờ giấc tự do.', '9 Phan Xích Long', 'Phú Nhuận', 3500000, 24.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Trọ mới xây Tân Bình có thang máy', 'Tòa nhà 5 tầng có thang máy, bảo vệ ban đêm, phòng sạch sẽ.', '102 Cộng Hòa', 'Tân Bình', 2800000, 20.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Phòng cửa sổ thoáng Quận 5', 'Phòng có cửa sổ lớn, thoáng mát, gần ĐH Y Dược, nhiều quán ăn.', '240 An Dương Vương', 'Quận 5', 2500000, 18.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Phòng ban công Bình Thạnh', 'Ban công riêng phơi đồ, máy lạnh, gần Hàng Xanh, đi lại thuận tiện.', '77 Điện Biên Phủ', 'Bình Thạnh', 3200000, 25.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Phòng trọ gần ĐH Tôn Đức Thắng', 'Phòng mới, máy lạnh, gửi xe miễn phí, khu dân cư an ninh.', '33 Huỳnh Tấn Phát', 'Quận 7', 3700000, 26.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Phòng tiện nghi gần Công viên Gia Định', 'Gần công viên, phòng có gác và bếp, giờ giấc tự do.', '15 Hoàng Minh Giám', 'Gò Vấp', 2200000, 19.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Studio full nội thất Quận 1', 'Studio 32 m² trung tâm, nội thất đẹp, thang máy, bảo vệ 24/7, giặt sấy chung.', '25 Nguyễn Thị Minh Khai', 'Quận 1', 7500000, 32.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Căn hộ mini ban công Quận 3', 'Căn hộ mini có ban công, bếp từ, máy giặt riêng, khu yên tĩnh.', '48 Võ Văn Tần', 'Quận 3', 6200000, 30.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Căn hộ dịch vụ cao cấp Phú Mỹ Hưng', 'Căn hộ dịch vụ có hồ bơi, phòng gym, dọn phòng hàng tuần, an ninh cao.', '88 Nguyễn Lương Bằng', 'Quận 7', 9000000, 40.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Chung cư mini 2 phòng ngủ Bình Thạnh', '2 phòng ngủ phù hợp ở ghép 2 đến 4 người, bếp và phòng khách riêng.', '190 Nguyễn Gia Trí', 'Bình Thạnh', 10500000, 55.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Studio view sông Thủ Đức', 'Studio tầng cao view sông, nội thất mới, gần tuyến metro.', '12 Đường 1, Thảo Điền', 'Thủ Đức', 6800000, 35.0),
((SELECT id FROM users WHERE email = 'chutro2@test.com'), 'Căn hộ penthouse mini Phú Nhuận', 'Tầng thượng có sân riêng, 2 phòng ngủ, nội thất cao cấp, bãi xe hơi.', '70 Nguyễn Văn Trỗi', 'Phú Nhuận', 12000000, 60.0),
((SELECT id FROM users WHERE email = 'chutro3@test.com'), 'Phòng cao cấp có bếp riêng Tân Bình', 'Phòng 28 m² có bếp riêng, máy lạnh inverter, tủ lạnh, khóa vân tay.', '5 Bạch Đằng', 'Tân Bình', 4800000, 28.0),
((SELECT id FROM users WHERE email = 'chutro@test.com'), 'Căn hộ dịch vụ Quận 10 có bảo vệ 24/7', 'Căn hộ có bảo vệ, thang máy, dọn vệ sinh định kỳ, gần ĐH Bách Khoa.', '101 Sư Vạn Hạnh', 'Quận 10', 5500000, 30.0);

INSERT INTO reviews (house_id, user_id, rating, content, ai_summary, sentiment, ai_tags, ai_status, created_at) VALUES
((SELECT id FROM houses WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp'), (SELECT id FROM users WHERE email = 'sv01@test.com'), 2, 'Phòng rẻ nhưng nóng, buổi trưa không ngồi học nổi. Nhà vệ sinh chung hơi đông.', 'Giá rẻ nhưng phòng nóng, nhà vệ sinh chung đông.', 'negative', CAST('["giá rẻ", "nóng", "vệ sinh chung"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 80 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 3, 'Giá phù hợp sinh viên, chủ nhà dễ tính. Tiếng xe ngoài hẻm hơi ồn buổi tối.', 'Giá hợp lý, chủ nhà dễ tính, hơi ồn buổi tối.', 'neutral', CAST('["giá rẻ", "chủ nhà tốt", "ồn"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 60 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp'), (SELECT id FROM users WHERE email = 'sv06@test.com'), 2, 'Mùa mưa phòng bị ẩm, quần áo lâu khô. Mình ở được 3 tháng thì chuyển.', 'Phòng ẩm vào mùa mưa, ở không lâu dài.', 'negative', CAST('["ẩm", "giá rẻ"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 40 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ bình dân gần ĐH Công Nghiệp'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 3, 'Gần trường nên đi bộ được. Wifi yếu, phải dùng 4G khi học online.', 'Gần trường nhưng wifi yếu.', 'neutral', CAST('["gần trường", "wifi yếu"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 70 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ bình dân gần ĐH Công Nghiệp'), (SELECT id FROM users WHERE email = 'sv02@test.com'), 4, 'Dãy trọ yên tĩnh, chủ nhà ở cùng nên an tâm. Giá hợp lý so với khu vực.', 'Yên tĩnh, an tâm, giá hợp lý.', 'positive', CAST('["yên tĩnh", "an ninh tốt", "giá rẻ"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 45 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ nhỏ hẻm Thủ Đức'), (SELECT id FROM users WHERE email = 'sv01@test.com'), 2, 'Phòng quá nhỏ, để cái bàn học là hết chỗ. Chỉ phù hợp ở ngủ.', 'Phòng rất nhỏ, chỉ phù hợp để ngủ.', 'negative', CAST('["phòng nhỏ", "giá rẻ"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 65 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ nhỏ hẻm Thủ Đức'), (SELECT id FROM users WHERE email = 'sv05@test.com'), 3, 'Giá thấp nhất khu, ai tiết kiệm thì ổn. Nhà vệ sinh chung 4 phòng hơi bất tiện.', 'Giá thấp nhưng vệ sinh chung bất tiện.', 'neutral', CAST('["giá rẻ", "vệ sinh chung"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 30 DAY)),
((SELECT id FROM houses WHERE title = 'Nhà trọ Tân Phú giờ giấc tự do'), (SELECT id FROM users WHERE email = 'sv03@test.com'), 4, 'Cổng vân tay nên ra vào tự do, không bị hỏi giờ giấc. Phòng nhỏ nhưng sạch.', 'Giờ giấc tự do, phòng sạch nhưng nhỏ.', 'positive', CAST('["giờ giấc tự do", "sạch"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 55 DAY)),
((SELECT id FROM houses WHERE title = 'Nhà trọ Tân Phú giờ giấc tự do'), (SELECT id FROM users WHERE email = 'sv07@test.com'), 3, 'Gần chợ tiện mua đồ ăn, tuy nhiên buổi sáng khá ồn do chợ họp sớm.', 'Gần chợ tiện nhưng ồn buổi sáng.', 'neutral', CAST('["gần chợ", "ồn"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 35 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ ghép Quận 12'), (SELECT id FROM users WHERE email = 'sv08@test.com'), 3, 'Ở ghép 3 người chia ra rất rẻ, nhưng ít riêng tư và khó học bài buổi tối.', 'Rẻ nhưng thiếu riêng tư.', 'neutral', CAST('["giá rẻ", "ở ghép"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 50 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ ghép Quận 12'), (SELECT id FROM users WHERE email = 'sv02@test.com'), 2, 'Bếp chung hay bẩn, ai cũng ngại dọn. Xa trung tâm, đi xe buýt mất gần 1 tiếng.', 'Bếp chung bẩn, xa trung tâm.', 'negative', CAST('["bẩn", "xa trung tâm"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 25 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ giá rẻ Bình Thạnh hẻm xe máy'), (SELECT id FROM users WHERE email = 'sv05@test.com'), 3, 'Hẻm rộng, để xe dễ. Phòng gác thấp nên hơi bí vào mùa nóng.', 'Hẻm rộng nhưng gác thấp, hơi bí.', 'neutral', CAST('["gần chợ", "nóng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 42 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ Quận 8 ven kênh'), (SELECT id FROM users WHERE email = 'sv06@test.com'), 3, 'Chiều mát nhờ gần kênh nhưng muỗi nhiều, phải mắc màn.', 'Mát buổi chiều nhưng nhiều muỗi.', 'neutral', CAST('["thoáng", "muỗi"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 38 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ cũ Tân Bình gần sân bay'), (SELECT id FROM users WHERE email = 'sv01@test.com'), 2, 'Sáng nào cũng nghe máy bay, ngủ không sâu. Phòng cũ, sơn bong tróc.', 'Ồn tiếng máy bay, phòng cũ.', 'negative', CAST('["ồn", "phòng cũ"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 48 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ cũ Tân Bình gần sân bay'), (SELECT id FROM users WHERE email = 'sv03@test.com'), 3, 'Gần công viên chạy bộ rất thích. Giá ổn nhưng phòng xuống cấp.', 'Gần công viên, giá ổn nhưng xuống cấp.', 'neutral', CAST('["gần công viên", "giá rẻ"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 20 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng có gác lửng gần ĐH Sư Phạm Kỹ Thuật'), (SELECT id FROM users WHERE email = 'sv03@test.com'), 5, 'Phòng có gác rộng, wifi mạnh, camera hành lang nên an tâm. Rất hợp sinh viên Sư Phạm Kỹ Thuật.', 'Phòng có gác rộng, wifi mạnh, an ninh tốt.', 'positive', CAST('["gần trường", "wifi mạnh", "an ninh tốt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 75 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng có gác lửng gần ĐH Sư Phạm Kỹ Thuật'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 4, 'Sạch sẽ, chủ nhà nhiệt tình sửa đồ nhanh. Giá hơi nhỉnh so với khu.', 'Sạch, chủ nhà nhiệt tình, giá hơi cao.', 'positive', CAST('["sạch", "chủ nhà tốt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 52 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng có gác lửng gần ĐH Sư Phạm Kỹ Thuật'), (SELECT id FROM users WHERE email = 'sv05@test.com'), 4, 'Nhà vệ sinh riêng sạch sẽ, điện nước minh bạch.', 'Vệ sinh riêng sạch, điện nước minh bạch.', 'positive', CAST('["sạch", "minh bạch"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 28 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng máy lạnh gần ĐH Kinh Tế'), (SELECT id FROM users WHERE email = 'sv02@test.com'), 5, 'Máy lạnh mát, đi bộ 5 phút tới Kinh Tế. Phòng sạch, chủ nhà thân thiện.', 'Máy lạnh mát, gần trường, sạch.', 'positive', CAST('["có máy lạnh", "gần trường", "sạch"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 66 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng máy lạnh gần ĐH Kinh Tế'), (SELECT id FROM users WHERE email = 'sv08@test.com'), 4, 'Tiện nghi đầy đủ. Chỉ tiếc đường phố hơi ồn lúc cao điểm.', 'Tiện nghi đủ nhưng ồn lúc cao điểm.', 'positive', CAST('["tiện nghi", "ồn"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 33 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng máy lạnh gần ĐH Kinh Tế'), (SELECT id FROM users WHERE email = 'sv07@test.com'), 4, 'Giá 3 triệu mà có máy lạnh, nóng lạnh là hợp lý.', 'Giá hợp lý với tiện nghi.', 'positive', CAST('["có máy lạnh", "giá hợp lý"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 18 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng full nội thất Phú Nhuận'), (SELECT id FROM users WHERE email = 'sv06@test.com'), 5, 'Nội thất đầy đủ, vào ở luôn không cần mua gì. Bếp riêng nấu ăn tiện.', 'Nội thất đầy đủ, bếp riêng tiện.', 'positive', CAST('["nội thất đẹp", "bếp riêng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 58 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng full nội thất Phú Nhuận'), (SELECT id FROM users WHERE email = 'sv02@test.com'), 4, 'Giờ giấc tự do, khu Phú Nhuận ăn uống phong phú. Giá hơi cao với sinh viên.', 'Giờ giấc tự do, giá hơi cao.', 'positive', CAST('["giờ giấc tự do", "đắt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 41 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ mới xây Tân Bình có thang máy'), (SELECT id FROM users WHERE email = 'sv05@test.com'), 4, 'Có thang máy nên lên tầng 4 không mệt. Bảo vệ ban đêm tốt.', 'Có thang máy, bảo vệ tốt.', 'positive', CAST('["thang máy", "an ninh tốt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 47 DAY)),
((SELECT id FROM houses WHERE title = 'Trọ mới xây Tân Bình có thang máy'), (SELECT id FROM users WHERE email = 'sv08@test.com'), 3, 'Tòa nhà mới nhưng cách âm kém, nghe được hàng xóm.', 'Tòa mới nhưng cách âm kém.', 'neutral', CAST('["cách âm kém"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 22 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng cửa sổ thoáng Quận 5'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 4, 'Cửa sổ lớn nên phòng thoáng, gần ĐH Y Dược và nhiều quán ăn rẻ.', 'Thoáng mát, gần nhiều quán ăn.', 'positive', CAST('["thoáng", "gần trường"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 44 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng ban công Bình Thạnh'), (SELECT id FROM users WHERE email = 'sv07@test.com'), 5, 'Ban công phơi đồ tiện, phòng rộng 25 m² ở thoải mái. Đi lại Hàng Xanh rất gần.', 'Ban công tiện, phòng rộng, đi lại gần.', 'positive', CAST('["ban công", "phòng rộng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 36 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng ban công Bình Thạnh'), (SELECT id FROM users WHERE email = 'sv01@test.com'), 4, 'Máy lạnh mới, chủ nhà ít làm phiền. Giá hơi cao so với mặt bằng.', 'Máy lạnh mới nhưng giá hơi cao.', 'positive', CAST('["có máy lạnh", "đắt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 15 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng trọ gần ĐH Tôn Đức Thắng'), (SELECT id FROM users WHERE email = 'sv03@test.com'), 4, 'Phòng mới, khu dân cư an ninh, gửi xe miễn phí.', 'Phòng mới, an ninh, gửi xe miễn phí.', 'positive', CAST('["an ninh tốt", "phòng mới"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 39 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng tiện nghi gần Công viên Gia Định'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 4, 'Gần công viên, buổi sáng chạy bộ rất thích. Phòng gọn gàng.', 'Gần công viên, gọn gàng.', 'positive', CAST('["gần công viên", "sạch"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 31 DAY)),
((SELECT id FROM houses WHERE title = 'Studio full nội thất Quận 1'), (SELECT id FROM users WHERE email = 'sv06@test.com'), 5, 'Studio đẹp như khách sạn, vị trí trung tâm đi đâu cũng gần. Đắt nhưng đáng tiền.', 'Studio đẹp, trung tâm, đáng tiền.', 'positive', CAST('["nội thất đẹp", "trung tâm", "thang máy"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 62 DAY)),
((SELECT id FROM houses WHERE title = 'Studio full nội thất Quận 1'), (SELECT id FROM users WHERE email = 'sv02@test.com'), 5, 'Bảo vệ 24/7, giặt sấy chung sạch. Phù hợp sinh viên có điều kiện.', 'Bảo vệ 24/7, giặt sấy sạch.', 'positive', CAST('["an ninh tốt", "sạch"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 34 DAY)),
((SELECT id FROM houses WHERE title = 'Studio full nội thất Quận 1'), (SELECT id FROM users WHERE email = 'sv08@test.com'), 4, 'Mọi thứ rất tốt, chỉ có giá là cao so với túi tiền sinh viên.', 'Rất tốt nhưng giá cao.', 'positive', CAST('["đắt", "tiện nghi"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 12 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ mini ban công Quận 3'), (SELECT id FROM users WHERE email = 'sv07@test.com'), 5, 'Căn hộ yên tĩnh, bếp từ và máy giặt riêng rất tiện. Chủ nhà chu đáo.', 'Yên tĩnh, tiện nghi, chủ nhà chu đáo.', 'positive', CAST('["yên tĩnh", "tiện nghi", "chủ nhà tốt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 57 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ mini ban công Quận 3'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 4, 'Ban công thoáng, khu Quận 3 nhiều quán cà phê. Gửi xe hơi chật.', 'Ban công thoáng nhưng gửi xe chật.', 'positive', CAST('["ban công", "thoáng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 26 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ dịch vụ cao cấp Phú Mỹ Hưng'), (SELECT id FROM users WHERE email = 'sv05@test.com'), 5, 'Có hồ bơi và gym, dọn phòng hàng tuần. Môi trường sống rất tốt.', 'Hồ bơi, gym, dọn phòng hàng tuần.', 'positive', CAST('["hồ bơi", "gym", "an ninh tốt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 70 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ dịch vụ cao cấp Phú Mỹ Hưng'), (SELECT id FROM users WHERE email = 'sv03@test.com'), 5, 'An ninh cao, khu Phú Mỹ Hưng sạch đẹp. Xa trung tâm hơn một chút.', 'An ninh cao, khu sạch đẹp, hơi xa trung tâm.', 'positive', CAST('["an ninh tốt", "sạch"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 43 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ dịch vụ cao cấp Phú Mỹ Hưng'), (SELECT id FROM users WHERE email = 'sv01@test.com'), 4, 'Dịch vụ tốt, nhưng phí dịch vụ tính thêm khá nhiều.', 'Dịch vụ tốt, phí phát sinh nhiều.', 'positive', CAST('["dịch vụ tốt", "đắt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 19 DAY)),
((SELECT id FROM houses WHERE title = 'Chung cư mini 2 phòng ngủ Bình Thạnh'), (SELECT id FROM users WHERE email = 'sv06@test.com'), 4, 'Ở ghép 4 người chia ra khoảng 2,6 triệu mỗi người, rất hợp lý. Phòng khách rộng.', 'Ở ghép chia rẻ, phòng khách rộng.', 'positive', CAST('["ở ghép", "phòng rộng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 54 DAY)),
((SELECT id FROM houses WHERE title = 'Chung cư mini 2 phòng ngủ Bình Thạnh'), (SELECT id FROM users WHERE email = 'sv08@test.com'), 3, 'Đẹp nhưng giá tổng cao, khó tìm bạn ở ghép đủ người.', 'Đẹp nhưng khó tìm người ở ghép.', 'neutral', CAST('["đắt", "ở ghép"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 27 DAY)),
((SELECT id FROM houses WHERE title = 'Studio view sông Thủ Đức'), (SELECT id FROM users WHERE email = 'sv02@test.com'), 5, 'View sông cực đẹp, tầng cao mát. Gần metro đi học rất nhanh.', 'View sông đẹp, gần metro.', 'positive', CAST('["view đẹp", "gần metro", "thoáng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 49 DAY)),
((SELECT id FROM houses WHERE title = 'Studio view sông Thủ Đức'), (SELECT id FROM users WHERE email = 'sv07@test.com'), 5, 'Nội thất mới, wifi nhanh, khu yên tĩnh. Rất hài lòng.', 'Nội thất mới, wifi nhanh, yên tĩnh.', 'positive', CAST('["wifi mạnh", "yên tĩnh", "nội thất đẹp"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 21 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ penthouse mini Phú Nhuận'), (SELECT id FROM users WHERE email = 'sv03@test.com'), 4, 'Sân thượng riêng rất thích, tiếc là leo cầu thang bộ vài tầng cuối.', 'Sân thượng riêng, phải leo thang bộ.', 'positive', CAST('["sân thượng", "phòng rộng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 46 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng cao cấp có bếp riêng Tân Bình'), (SELECT id FROM users WHERE email = 'sv01@test.com'), 5, 'Bếp riêng, tủ lạnh, máy lạnh inverter. Khóa vân tay nên rất tiện.', 'Bếp riêng, máy lạnh inverter, khóa vân tay.', 'positive', CAST('["tiện nghi", "bếp riêng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 37 DAY)),
((SELECT id FROM houses WHERE title = 'Phòng cao cấp có bếp riêng Tân Bình'), (SELECT id FROM users WHERE email = 'sv05@test.com'), 4, 'Phòng sạch và rộng, giá 4,8 triệu đã gồm nhiều thứ.', 'Sạch, rộng, giá gồm nhiều tiện ích.', 'positive', CAST('["sạch", "phòng rộng"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 16 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ dịch vụ Quận 10 có bảo vệ 24/7'), (SELECT id FROM users WHERE email = 'sv04@test.com'), 5, 'Gần Bách Khoa, bảo vệ 24/7, thang máy chạy êm. Rất an tâm.', 'Gần trường, bảo vệ 24/7, thang máy êm.', 'positive', CAST('["gần trường", "an ninh tốt", "thang máy"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 53 DAY)),
((SELECT id FROM houses WHERE title = 'Căn hộ dịch vụ Quận 10 có bảo vệ 24/7'), (SELECT id FROM users WHERE email = 'sv06@test.com'), 4, 'Dọn vệ sinh định kỳ rất tiện. Giá hơi cao nhưng xứng đáng.', 'Dọn vệ sinh định kỳ, giá hơi cao.', 'positive', CAST('["dịch vụ tốt", "đắt"]' AS JSON), 'done', DATE_SUB(NOW(), INTERVAL 23 DAY));

-- Cập nhật điểm trung bình và số review của mọi nhà trọ
UPDATE houses SET review_count = (SELECT COUNT(*) FROM reviews r WHERE r.house_id = houses.id),
                  avg_rating = COALESCE((SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.house_id = houses.id), 0);

-- Bản AI tóm tắt đánh giá cho các trọ có từ 3 review trở lên
UPDATE houses SET ai_summary = '{"overview": "Giá rẻ nhưng phòng nóng và ẩm, phù hợp ở ngắn hạn.", "pros": ["giá rẻ", "chủ nhà dễ tính"], "cons": ["nóng", "ẩm", "vệ sinh chung đông"]}', ai_summary_at = NOW() WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp';
UPDATE houses SET ai_summary = '{"overview": "Phòng sạch, an ninh tốt và gần trường, được sinh viên đánh giá cao.", "pros": ["gần trường", "wifi mạnh", "an ninh tốt", "chủ nhà nhiệt tình"], "cons": ["giá hơi cao so với khu vực"]}', ai_summary_at = NOW() WHERE title = 'Phòng có gác lửng gần ĐH Sư Phạm Kỹ Thuật';
UPDATE houses SET ai_summary = '{"overview": "Phòng máy lạnh tiện nghi, gần ĐH Kinh Tế, giá hợp lý.", "pros": ["có máy lạnh", "gần trường", "sạch"], "cons": ["hơi ồn lúc cao điểm"]}', ai_summary_at = NOW() WHERE title = 'Phòng máy lạnh gần ĐH Kinh Tế';
UPDATE houses SET ai_summary = '{"overview": "Studio trung tâm, nội thất đẹp, an ninh tốt nhưng giá cao.", "pros": ["trung tâm", "nội thất đẹp", "bảo vệ 24/7"], "cons": ["giá cao so với sinh viên"]}', ai_summary_at = NOW() WHERE title = 'Studio full nội thất Quận 1';
UPDATE houses SET ai_summary = '{"overview": "Căn hộ dịch vụ cao cấp với hồ bơi, gym, dọn phòng định kỳ.", "pros": ["hồ bơi và gym", "an ninh cao", "dọn phòng hàng tuần"], "cons": ["phí dịch vụ phát sinh", "xa trung tâm"]}', ai_summary_at = NOW() WHERE title = 'Căn hộ dịch vụ cao cấp Phú Mỹ Hưng';
UPDATE houses SET ai_summary = '{"overview": "Dãy trọ yên tĩnh, gần trường nhưng wifi yếu.", "pros": ["yên tĩnh", "gần trường", "giá hợp lý"], "cons": ["wifi yếu"]}', ai_summary_at = NOW() WHERE title = 'Trọ bình dân gần ĐH Công Nghiệp';

INSERT INTO rentals (house_id, tenant_id, start_date, end_date, monthly_price, deposit, status, created_by, ended_at) VALUES
((SELECT id FROM houses WHERE title = 'Phòng trọ nhỏ hẻm Thủ Đức'), (SELECT id FROM users WHERE email = 'sv01@test.com'), '2026-08-01', '2027-07-31', (SELECT price FROM houses WHERE title = 'Phòng trọ nhỏ hẻm Thủ Đức'), 1000000, 'active', (SELECT owner_id FROM houses WHERE title = 'Phòng trọ nhỏ hẻm Thủ Đức'), NULL),
((SELECT id FROM houses WHERE title = 'Phòng trọ ghép Quận 12'), (SELECT id FROM users WHERE email = 'sv02@test.com'), '2026-09-01', '2027-02-28', (SELECT price FROM houses WHERE title = 'Phòng trọ ghép Quận 12'), 1100000, 'active', (SELECT owner_id FROM houses WHERE title = 'Phòng trọ ghép Quận 12'), NULL),
((SELECT id FROM houses WHERE title = 'Phòng full nội thất Phú Nhuận'), (SELECT id FROM users WHERE email = 'sv03@test.com'), '2026-10-01', '2027-09-30', (SELECT price FROM houses WHERE title = 'Phòng full nội thất Phú Nhuận'), 3500000, 'active', (SELECT owner_id FROM houses WHERE title = 'Phòng full nội thất Phú Nhuận'), NULL),
((SELECT id FROM houses WHERE title = 'Trọ mới xây Tân Bình có thang máy'), (SELECT id FROM users WHERE email = 'sv05@test.com'), '2026-07-15', '2027-07-14', (SELECT price FROM houses WHERE title = 'Trọ mới xây Tân Bình có thang máy'), 2800000, 'active', (SELECT owner_id FROM houses WHERE title = 'Trọ mới xây Tân Bình có thang máy'), NULL),
((SELECT id FROM houses WHERE title = 'Studio full nội thất Quận 1'), (SELECT id FROM users WHERE email = 'sv06@test.com'), '2026-11-01', '2027-10-31', (SELECT price FROM houses WHERE title = 'Studio full nội thất Quận 1'), 7500000, 'active', (SELECT owner_id FROM houses WHERE title = 'Studio full nội thất Quận 1'), NULL),
((SELECT id FROM houses WHERE title = 'Căn hộ mini ban công Quận 3'), (SELECT id FROM users WHERE email = 'sv07@test.com'), '2026-09-15', '2027-09-14', (SELECT price FROM houses WHERE title = 'Căn hộ mini ban công Quận 3'), 6200000, 'active', (SELECT owner_id FROM houses WHERE title = 'Căn hộ mini ban công Quận 3'), NULL),
((SELECT id FROM houses WHERE title = 'Phòng ban công Bình Thạnh'), (SELECT id FROM users WHERE email = 'sv07@test.com'), '2025-09-01', '2026-06-30', (SELECT price FROM houses WHERE title = 'Phòng ban công Bình Thạnh'), 3200000, 'ended', (SELECT owner_id FROM houses WHERE title = 'Phòng ban công Bình Thạnh'), '2026-06-30 09:00:00'),
((SELECT id FROM houses WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp'), (SELECT id FROM users WHERE email = 'sv08@test.com'), '2025-08-01', '2026-05-31', (SELECT price FROM houses WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp'), 1200000, 'ended', (SELECT owner_id FROM houses WHERE title = 'Phòng trọ sinh viên giá rẻ Gò Vấp'), '2026-05-31 09:00:00'),
((SELECT id FROM houses WHERE title = 'Trọ cũ Tân Bình gần sân bay'), (SELECT id FROM users WHERE email = 'sv04@test.com'), '2025-10-01', '2026-03-31', (SELECT price FROM houses WHERE title = 'Trọ cũ Tân Bình gần sân bay'), 1700000, 'ended', (SELECT owner_id FROM houses WHERE title = 'Trọ cũ Tân Bình gần sân bay'), '2026-03-31 09:00:00');
UPDATE houses SET status = 'rented' WHERE id IN (SELECT house_id FROM rentals WHERE status = 'active');

INSERT INTO viewings (house_id, student_id, visit_at, note, status) VALUES
((SELECT id FROM houses WHERE title = 'Căn hộ dịch vụ cao cấp Phú Mỹ Hưng'), (SELECT id FROM users WHERE email = 'sv07@test.com'), '2026-12-20 15:00:00', 'Muốn xem phòng buổi chiều, có thể đi cùng bạn.', 'pending'),
((SELECT id FROM houses WHERE title = 'Studio view sông Thủ Đức'), (SELECT id FROM users WHERE email = 'sv08@test.com'), '2026-12-21 09:30:00', 'Xem view sông và hỏi về phí gửi xe.', 'confirmed'),
((SELECT id FROM houses WHERE title = 'Phòng trọ gần ĐH Tôn Đức Thắng'), (SELECT id FROM users WHERE email = 'sv07@test.com'), '2026-12-22 14:00:00', NULL, 'confirmed'),
((SELECT id FROM houses WHERE title = 'Phòng tiện nghi gần Công viên Gia Định'), (SELECT id FROM users WHERE email = 'sv08@test.com'), '2026-12-23 10:00:00', 'Xem thử phòng gác và bếp.', 'pending');

INSERT INTO ai_usage_logs (task, model, prompt_tokens, completion_tokens, status, error_message) VALUES
('review_summary', 'gemini-2.5-flash', 412, 96, 'ok', NULL),
('review_summary', 'gemini-2.5-flash', 388, 88, 'ok', NULL),
('review_summary', 'gemini-2.5-flash', 455, 102, 'ok', NULL),
('house_summary', 'gemini-2.5-flash', 1320, 240, 'ok', NULL),
('house_summary', 'gemini-2.5-flash', 1180, 215, 'ok', NULL),
('image_describe', 'gemini-2.5-flash', 1650, 110, 'ok', NULL),
('image_describe', 'gemini-2.5-flash', 1702, 118, 'ok', NULL),
('review_summary', 'gemini-2.5-flash', 0, 0, 'error', 'Rate limit / quota'),
('image_describe', 'gemini-2.5-flash', 0, 0, 'error', 'Rate limit / quota');
