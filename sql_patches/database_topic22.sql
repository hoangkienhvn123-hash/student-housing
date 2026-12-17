-- Chủ đề 22: Batch Upload + AI bất đồng bộ (Queue)
-- Chạy file này MỘT LẦN trong phpMyAdmin (tab SQL hoặc Import) trên database student_housing hiện có.
USE student_housing;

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
