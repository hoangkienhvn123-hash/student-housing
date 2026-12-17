-- Trang quản trị: khóa tài khoản + bảng cài đặt hệ thống
-- Chạy MỘT LẦN trong phpMyAdmin (tab SQL) trên database student_housing hiện có.
-- Nếu báo "Duplicate column name 'status'" nghĩa là đã chạy rồi, bỏ qua.
USE student_housing;

ALTER TABLE users ADD COLUMN status ENUM('active','locked') NOT NULL DEFAULT 'active' AFTER role;

CREATE TABLE IF NOT EXISTS settings (
  name VARCHAR(50) PRIMARY KEY,
  value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
