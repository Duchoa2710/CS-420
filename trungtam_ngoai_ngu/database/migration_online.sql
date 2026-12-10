-- =====================================================================
-- NÂNG CẤP CSDL ĐÃ CÓ SẴN: thêm tính năng học online + thanh toán online.
-- Chỉ chạy file này nếu bạn ĐÃ import schema.sql/seed.sql bản cũ và muốn giữ dữ liệu.
-- (Nếu import lại schema.sql + seed.sql bản mới thì KHÔNG cần chạy file này.)
-- Chạy MỘT LẦN duy nhất trong phpMyAdmin (chọn CSDL trungtam_ngoai_ngu -> tab SQL).
-- =====================================================================
USE trungtam_ngoai_ngu;
SET NAMES utf8mb4;

ALTER TABLE classrooms ADD COLUMN is_virtual TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
ALTER TABLE classes
  ADD COLUMN delivery_mode ENUM('offline','online') NOT NULL DEFAULT 'offline' AFTER status,
  ADD COLUMN meeting_url  VARCHAR(255) NULL AFTER delivery_mode,
  ADD COLUMN meeting_info VARCHAR(255) NULL AFTER meeting_url;
ALTER TABLE payment_receipts MODIFY method ENUM('cash','transfer','online') NOT NULL DEFAULT 'cash';

INSERT INTO classrooms (room_code, name, capacity, status, is_virtual)
SELECT 'ONLINE', 'Phòng học trực tuyến', 200, 'available', 1
 WHERE NOT EXISTS (SELECT 1 FROM classrooms WHERE room_code = 'ONLINE');

CREATE TABLE IF NOT EXISTS class_materials (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  class_id      INT UNSIGNED NOT NULL,
  title         VARCHAR(150) NOT NULL,
  url           VARCHAR(500) NOT NULL,
  material_type ENUM('document','video','exercise','other') NOT NULL DEFAULT 'document',
  description   VARCHAR(255) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_materials_class (class_id),
  CONSTRAINT fk_material_class FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_material_user  FOREIGN KEY (created_by) REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS online_payments (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  txn_ref      VARCHAR(30)  NOT NULL,
  payment_id   INT UNSIGNED NOT NULL,
  student_id   INT UNSIGNED NOT NULL,
  amount       DECIMAL(12,0) NOT NULL,
  channel      ENUM('qr','wallet','card') NOT NULL DEFAULT 'qr',
  status       ENUM('pending','success','failed','cancelled','expired','refunded') NOT NULL DEFAULT 'pending',
  receipt_id   INT UNSIGNED NULL,
  fail_reason  VARCHAR(255) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  UNIQUE KEY uq_online_txn (txn_ref),
  KEY idx_online_student (student_id),
  KEY idx_online_payment (payment_id),
  CONSTRAINT chk_online_amount CHECK (amount > 0),
  CONSTRAINT fk_online_payment FOREIGN KEY (payment_id) REFERENCES tuition_payments(id) ON DELETE CASCADE,
  CONSTRAINT fk_online_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_online_receipt FOREIGN KEY (receipt_id) REFERENCES payment_receipts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
