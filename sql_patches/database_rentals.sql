-- Hợp đồng thuê: trạng thái nhà trọ (còn trống / đã cho thuê) + bảng rentals
-- Chạy MỘT LẦN trong phpMyAdmin (tab SQL) trên database student_housing hiện có.
-- Nếu báo "Duplicate column name 'status'" ở bảng houses nghĩa là đã chạy rồi, bỏ qua.
USE student_housing;

ALTER TABLE houses ADD COLUMN status ENUM('available','rented') NOT NULL DEFAULT 'available' AFTER area_m2;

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
