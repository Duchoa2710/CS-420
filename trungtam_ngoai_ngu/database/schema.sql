-- =====================================================================
-- HỆ THỐNG QUẢN LÝ TRUNG TÂM NGOẠI NGỮ - CẤU TRÚC CƠ SỞ DỮ LIỆU
-- Chạy file này TRƯỚC, sau đó chạy seed.sql để nạp dữ liệu mẫu.
-- Chạy lại file này sẽ XÓA toàn bộ dữ liệu cũ và tạo lại từ đầu.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS trungtam_ngoai_ngu
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE trungtam_ngoai_ngu;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS online_payments;
DROP TABLE IF EXISTS class_materials;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS grades;
DROP TABLE IF EXISTS payment_receipts;
DROP TABLE IF EXISTS tuition_payments;
DROP TABLE IF EXISTS schedules;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS classes;
DROP TABLE IF EXISTS classrooms;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS teachers;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Vai trò: admin, academic (giáo vụ), accountant (kế toán), teacher, student
CREATE TABLE roles (
  id   INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20)  NOT NULL,
  name VARCHAR(50)  NOT NULL,
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Tài khoản đăng nhập (mật khẩu lưu bằng password_hash)
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(100) NOT NULL,
  role_id       INT UNSIGNED NOT NULL,
  status        ENUM('active','locked') NOT NULL DEFAULT 'active',
  last_login    DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Học viên (user_id: tài khoản đăng nhập của học viên, có thể chưa có)
CREATE TABLE students (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_code VARCHAR(20)  NOT NULL,
  user_id      INT UNSIGNED NULL,
  full_name    VARCHAR(100) NOT NULL,
  birth_date   DATE NOT NULL,
  gender       ENUM('male','female','other') NOT NULL,
  phone        VARCHAR(15)  NOT NULL,
  email        VARCHAR(100) NOT NULL,
  address      VARCHAR(255) NULL,
  status       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_students_code (student_code),
  UNIQUE KEY uq_students_email (email),
  UNIQUE KEY uq_students_user (user_id),
  CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Giáo viên
CREATE TABLE teachers (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  teacher_code VARCHAR(20)  NOT NULL,
  user_id      INT UNSIGNED NULL,
  full_name    VARCHAR(100) NOT NULL,
  phone        VARCHAR(15)  NOT NULL,
  email        VARCHAR(100) NOT NULL,
  specialty    VARCHAR(150) NOT NULL,
  status       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_teachers_code (teacher_code),
  UNIQUE KEY uq_teachers_email (email),
  UNIQUE KEY uq_teachers_user (user_id),
  CONSTRAINT fk_teachers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Khóa học
CREATE TABLE courses (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  course_code    VARCHAR(20)  NOT NULL,
  name           VARCHAR(150) NOT NULL,
  level          VARCHAR(50)  NOT NULL,
  duration_hours INT UNSIGNED NOT NULL,
  tuition_fee    DECIMAL(12,0) NOT NULL,
  description    TEXT NULL,
  status         ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_courses_code (course_code),
  CONSTRAINT chk_courses_fee CHECK (tuition_fee >= 0),
  CONSTRAINT chk_courses_hours CHECK (duration_hours > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Phòng học
CREATE TABLE classrooms (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_code VARCHAR(20)  NOT NULL,
  name      VARCHAR(100) NOT NULL,
  capacity  INT UNSIGNED NOT NULL,
  status    ENUM('available','maintenance') NOT NULL DEFAULT 'available',
  is_virtual TINYINT(1) NOT NULL DEFAULT 0,   -- 1 = phòng học trực tuyến (không giới hạn trùng phòng)
  UNIQUE KEY uq_classrooms_code (room_code),
  CONSTRAINT chk_classrooms_capacity CHECK (capacity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Lớp học (open = đang nhận đăng ký/chưa khai giảng, ongoing = đang học, closed = đã đóng)
CREATE TABLE classes (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  class_code   VARCHAR(20)  NOT NULL,
  name         VARCHAR(150) NOT NULL,
  course_id    INT UNSIGNED NOT NULL,
  teacher_id   INT UNSIGNED NOT NULL,
  classroom_id INT UNSIGNED NULL,
  max_students INT UNSIGNED NOT NULL,
  start_date   DATE NOT NULL,
  end_date     DATE NOT NULL,
  status       ENUM('open','ongoing','closed') NOT NULL DEFAULT 'open',
  delivery_mode ENUM('offline','online') NOT NULL DEFAULT 'offline',   -- hình thức học
  meeting_url  VARCHAR(255) NULL,                                       -- link phòng học online (Zoom/Meet/Teams)
  meeting_info VARCHAR(255) NULL,                                       -- ID phòng / mật khẩu phòng (nếu có)
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_classes_code (class_code),
  CONSTRAINT fk_classes_course    FOREIGN KEY (course_id)    REFERENCES courses(id),
  CONSTRAINT fk_classes_teacher   FOREIGN KEY (teacher_id)   REFERENCES teachers(id),
  CONSTRAINT fk_classes_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE SET NULL,
  CONSTRAINT chk_classes_max CHECK (max_students > 0),
  CONSTRAINT chk_classes_dates CHECK (end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Đăng ký khóa học (mỗi học viên chỉ đăng ký 1 lần cho 1 lớp)
CREATE TABLE enrollments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id  INT UNSIGNED NOT NULL,
  class_id    INT UNSIGNED NOT NULL,
  status      ENUM('registered','studying','completed','cancelled') NOT NULL DEFAULT 'registered',
  enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_enroll_student_class (student_id, class_id),
  CONSTRAINT fk_enroll_student FOREIGN KEY (student_id) REFERENCES students(id),
  CONSTRAINT fk_enroll_class   FOREIGN KEY (class_id)   REFERENCES classes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Lịch học
CREATE TABLE schedules (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  class_id     INT UNSIGNED NOT NULL,
  teacher_id   INT UNSIGNED NOT NULL,
  classroom_id INT UNSIGNED NOT NULL,
  study_date   DATE NOT NULL,
  start_time   TIME NOT NULL,
  end_time     TIME NOT NULL,
  note         VARCHAR(255) NULL,
  CONSTRAINT fk_sched_class     FOREIGN KEY (class_id)     REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_sched_teacher   FOREIGN KEY (teacher_id)   REFERENCES teachers(id),
  CONSTRAINT fk_sched_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(id),
  CONSTRAINT chk_sched_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Học phí: mỗi lượt đăng ký có 1 dòng học phí (số phải đóng / đã đóng)
CREATE TABLE tuition_payments (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  enrollment_id  INT UNSIGNED NOT NULL,
  amount_due     DECIMAL(12,0) NOT NULL,
  amount_paid    DECIMAL(12,0) NOT NULL DEFAULT 0,
  status         ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  last_paid_date DATE NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tuition_enrollment (enrollment_id),
  CONSTRAINT fk_tuition_enroll FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT chk_tuition_amounts CHECK (amount_due >= 0 AND amount_paid >= 0 AND amount_paid <= amount_due)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10b. Biên lai: mỗi lần thu tiền là 1 biên lai
CREATE TABLE payment_receipts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payment_id   INT UNSIGNED NOT NULL,
  receipt_code VARCHAR(30)  NOT NULL,
  amount       DECIMAL(12,0) NOT NULL,
  paid_at      DATETIME NOT NULL,
  method       ENUM('cash','transfer','online') NOT NULL DEFAULT 'cash',
  note         VARCHAR(255) NULL,
  received_by  INT UNSIGNED NULL,
  UNIQUE KEY uq_receipts_code (receipt_code),
  CONSTRAINT fk_receipt_payment FOREIGN KEY (payment_id)  REFERENCES tuition_payments(id) ON DELETE CASCADE,
  CONSTRAINT fk_receipt_user    FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_receipt_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Điểm số (điểm kiểm tra + điểm cuối khóa, trong khoảng 0-10)
CREATE TABLE grades (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT UNSIGNED NOT NULL,
  test_score    DECIMAL(4,2) NULL,
  final_score   DECIMAL(4,2) NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_grades_enrollment (enrollment_id),
  CONSTRAINT fk_grades_enroll FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT fk_grades_user   FOREIGN KEY (updated_by)    REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_grades_test  CHECK (test_score  IS NULL OR (test_score  >= 0 AND test_score  <= 10)),
  CONSTRAINT chk_grades_final CHECK (final_score IS NULL OR (final_score >= 0 AND final_score <= 10))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Chuyên cần: có mặt / vắng / đi muộn / có phép
CREATE TABLE attendance (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  enrollment_id   INT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  status          ENUM('present','absent','late','excused') NOT NULL,
  note            VARCHAR(255) NULL,
  recorded_by     INT UNSIGNED NULL,
  UNIQUE KEY uq_attendance_day (enrollment_id, attendance_date),
  CONSTRAINT fk_att_enroll FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_user   FOREIGN KEY (recorded_by)   REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Thông báo (target: gửi cho ai xem)
CREATE TABLE notifications (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title      VARCHAR(200) NOT NULL,
  content    TEXT NOT NULL,
  category   ENUM('general','schedule','course','tuition') NOT NULL DEFAULT 'general',
  target     ENUM('all','teacher','student') NOT NULL DEFAULT 'all',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Nhật ký hoạt động (hiển thị "hoạt động gần đây" ở Dashboard)
CREATE TABLE activity_logs (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(50)  NOT NULL,
  description VARCHAR(255) NOT NULL,
  ip_address  VARCHAR(45)  NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Tài liệu học tập (link tài liệu, video bài giảng, bài tập) do giáo viên đăng cho từng lớp
CREATE TABLE class_materials (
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

-- 16. Giao dịch thanh toán online (cổng thanh toán GIẢ LẬP dùng cho demo)
CREATE TABLE online_payments (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  txn_ref      VARCHAR(30)  NOT NULL,                 -- mã giao dịch, ví dụ TT20261205-A1B2C3
  payment_id   INT UNSIGNED NOT NULL,                 -- khoản học phí đang thanh toán
  student_id   INT UNSIGNED NOT NULL,
  amount       DECIMAL(12,0) NOT NULL,
  channel      ENUM('qr','wallet','card') NOT NULL DEFAULT 'qr',
  status       ENUM('pending','success','failed','cancelled','expired','refunded') NOT NULL DEFAULT 'pending',
  receipt_id   INT UNSIGNED NULL,                     -- biên lai được tạo khi thanh toán thành công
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
