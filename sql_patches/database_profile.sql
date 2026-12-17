-- Hồ sơ cá nhân, lịch xem phòng, thông báo
-- Chạy MỘT LẦN trong phpMyAdmin (tab SQL) trên database student_housing hiện có.
-- Nếu báo "Duplicate column name 'phone'" nghĩa là đã chạy rồi, bỏ qua.
USE student_housing;

ALTER TABLE users
  ADD COLUMN phone VARCHAR(20) NULL AFTER full_name,
  ADD COLUMN school VARCHAR(100) NULL AFTER phone;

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
