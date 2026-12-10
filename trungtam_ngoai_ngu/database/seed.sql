-- =====================================================================
-- DỮ LIỆU MẪU ĐỂ DEMO (chạy sau schema.sql)
-- Tất cả tài khoản demo dùng chung mật khẩu:  Demo@123
-- (mật khẩu trong CSDL đã được băm bằng bcrypt / password_hash)
-- Mốc thời gian mẫu: tháng 11/2026
-- =====================================================================
USE trungtam_ngoai_ngu;
SET NAMES utf8mb4;

INSERT INTO roles (id, code, name) VALUES
  (1, 'admin', 'Quản trị viên'),
  (2, 'academic', 'Giáo vụ'),
  (3, 'accountant', 'Kế toán'),
  (4, 'teacher', 'Giáo viên'),
  (5, 'student', 'Học viên');

-- Tài khoản: mỗi dòng dùng một chuỗi băm riêng (cùng mật khẩu Demo@123)
INSERT INTO users (id, username, password_hash, full_name, email, role_id, status) VALUES
  (1, 'admin', '$2y$10$GMkvCTKzLLIcBZ3Q4fVUq.tZGQ92jwrdN1yjmrmkupug30TehnNQC', 'Quản trị viên hệ thống', 'admin@trungtam.edu.vn', 1, 'active'),
  (2, 'giaovu', '$2y$10$e3.vIqZcG1q9x2ilq.QiKOaMadb5CYrBybsiOu6Ibc/Oy4VwCwr9u', 'Phạm Thị Lan', 'lan.pham@trungtam.edu.vn', 2, 'active'),
  (3, 'ketoan', '$2y$10$gi2tP0B3x5h0NHbYYDZwT.J4Max9M6DuWf/UaCQL6waIY/ZRwFLNC', 'Hoàng Văn Nam', 'nam.hoang@trungtam.edu.vn', 3, 'active'),
  (4, 'giaovien1', '$2y$10$9yUO8n0S8mZs91oYHLycA.PJjXv7lNUULvUpdXgkbQU.ueuHkcCQK', 'Nguyễn Văn An', 'an.nguyen@trungtam.edu.vn', 4, 'active'),
  (5, 'giaovien2', '$2y$10$1zLRUFunCQSgYh1SeaLGDu3ZawdZAlZdHgGKTO23qy55LbWYqOyx6', 'Trần Thị Bình', 'binh.tran@trungtam.edu.vn', 4, 'active'),
  (6, 'giaovien3', '$2y$10$X055YCCuVtBzSFm2woBF0.h7LyCbmD.wAMjp102P1nS3a33qJ5UUS', 'Lê Minh Châu', 'chau.le@trungtam.edu.vn', 4, 'active'),
  (7, 'hocvien1', '$2y$10$hg9dFXVrVp0.WC1G5DsUCOAVy5WzwWwRP7kqxjX0ywVLC0OTuVVoy', 'Nguyễn Thị Mai', 'mai.nguyen@gmail.com', 5, 'active'),
  (8, 'hocvien2', '$2y$10$7ulzcxgpIhfCahARmPzqZO3Ixa8FSFE3z79XvV/ASmaku5RlOxpiC', 'Trần Quốc Huy', 'huy.tran@gmail.com', 5, 'active'),
  (9, 'hocvien3', '$2y$10$jl3lHDLh4mkIcNqkWcA7WO0QKSsLuo9sTO4R1YowA1GigcIld27RS', 'Lê Hoàng Phúc', 'phuc.le@gmail.com', 5, 'active'),
  (10, 'hocvien4', '$2y$10$kGHSXbAvN0Nj4Y94c77Qm.EdQ4dxK5bJ5SWM1g29ASmTyX/akG9rm', 'Phạm Ngọc Anh', 'anh.pham@gmail.com', 5, 'active'),
  (11, 'hocvien5', '$2y$10$dqQcHwCqT9FO2iylff5zpeQDrE0iit/X6/B2zc5/cERJdz4Rp2KUS', 'Võ Thanh Tùng', 'tung.vo@gmail.com', 5, 'active'),
  (12, 'hocvien6', '$2y$10$CqnE5kw3ikMqGa8Cz.294.JrKKVjsUg0M8e/kLBajOrkjNPaMdq5.', 'Đặng Khánh Linh', 'linh.dang@gmail.com', 5, 'active'),
  (13, 'hocvien_khoa', '$2y$10$GsZdhaywVPYAlQsSgVZ4FO4mbDWk6rJAfcz4K.kKX53NHfXvedg9.', 'Tài khoản bị khóa (để kiểm thử)', 'khoa.test@gmail.com', 5, 'locked');

INSERT INTO students (id, student_code, user_id, full_name, birth_date, gender, phone, email, address, status) VALUES
  (1, 'HV001', 7, 'Nguyễn Thị Mai', '2002-03-15', 'female', '0905123456', 'mai.nguyen@gmail.com', '12 Nguyễn Văn Linh, Hải Châu, Đà Nẵng', 'active'),
  (2, 'HV002', 8, 'Trần Quốc Huy', '2001-07-22', 'male', '0935234567', 'huy.tran@gmail.com', '45 Lê Duẩn, Thanh Khê, Đà Nẵng', 'active'),
  (3, 'HV003', 9, 'Lê Hoàng Phúc', '2003-11-02', 'male', '0976345678', 'phuc.le@gmail.com', '78 Hoàng Diệu, Hải Châu, Đà Nẵng', 'active'),
  (4, 'HV004', 10, 'Phạm Ngọc Anh', '2000-01-30', 'female', '0913456789', 'anh.pham@gmail.com', '5 Trần Phú, Hải Châu, Đà Nẵng', 'active'),
  (5, 'HV005', 11, 'Võ Thanh Tùng', '1999-09-09', 'male', '0988567890', 'tung.vo@gmail.com', '99 Ông Ích Khiêm, Hải Châu, Đà Nẵng', 'active'),
  (6, 'HV006', 12, 'Đặng Khánh Linh', '2004-05-18', 'female', '0868678901', 'linh.dang@gmail.com', '23 Điện Biên Phủ, Thanh Khê, Đà Nẵng', 'active'),
  (7, 'HV007', NULL, 'Bùi Quang Vinh', '2002-12-25', 'male', '0777789012', 'vinh.bui@gmail.com', '61 Núi Thành, Hải Châu, Đà Nẵng', 'active');

INSERT INTO teachers (id, teacher_code, user_id, full_name, phone, email, specialty, status) VALUES
  (1, 'GV001', 4, 'Nguyễn Văn An', '0905111222', 'an.nguyen@trungtam.edu.vn', 'IELTS, TOEIC', 'active'),
  (2, 'GV002', 5, 'Trần Thị Bình', '0935222333', 'binh.tran@trungtam.edu.vn', 'Tiếng Anh giao tiếp', 'active'),
  (3, 'GV003', 6, 'Lê Minh Châu', '0976333444', 'chau.le@trungtam.edu.vn', 'Tiếng Hàn', 'active');

INSERT INTO courses (id, course_code, name, level, duration_hours, tuition_fee, description, status) VALUES
  (1, 'IELTS-65', 'IELTS 6.5', 'Trung cấp', 60, 4500000, 'Luyện thi IELTS mục tiêu 6.5, đủ 4 kỹ năng Nghe - Nói - Đọc - Viết.', 'open'),
  (2, 'TOEIC-600', 'TOEIC 600+', 'Trung cấp', 48, 3200000, 'Luyện thi TOEIC mục tiêu 600 điểm, tập trung từ vựng và kỹ năng làm bài.', 'open'),
  (3, 'GT-CB', 'Tiếng Anh giao tiếp', 'Cơ bản', 36, 2400000, 'Giao tiếp tiếng Anh hằng ngày cho người mới bắt đầu.', 'open'),
  (4, 'KOR-SC1', 'Tiếng Hàn sơ cấp 1', 'Sơ cấp', 60, 3800000, 'Bảng chữ cái Hangul, ngữ pháp và giao tiếp cơ bản.', 'open'),
  (5, 'JPN-N5', 'Tiếng Nhật N5', 'Sơ cấp', 60, 3600000, 'Khóa học tạm dừng tuyển sinh (dùng để kiểm thử khóa đã đóng).', 'closed');

INSERT INTO classrooms (id, room_code, name, capacity, status, is_virtual) VALUES
  (1, 'P101', 'Phòng 101', 20, 'available', 0),
  (2, 'P102', 'Phòng 102', 25, 'available', 0),
  (3, 'P201', 'Phòng 201', 30, 'available', 0),
  (4, 'LAB1', 'Phòng Lab ngoại ngữ 1', 15, 'available', 0),
  (5, 'P301', 'Phòng 301 (đang sửa chữa)', 20, 'maintenance', 0),
  (6, 'ONLINE', 'Phòng học trực tuyến', 200, 'available', 1);

INSERT INTO classes (id, class_code, name, course_id, teacher_id, classroom_id, max_students, start_date, end_date, status, delivery_mode, meeting_url, meeting_info) VALUES
  (1, 'IELTS-K01', 'IELTS 6.5 - Khóa 01', 1, 1, 1, 20, '2026-11-03', '2027-01-28', 'ongoing', 'offline', NULL, NULL),
  (2, 'TOEIC-K01', 'TOEIC 600+ - Khóa 01', 2, 1, 2, 25, '2026-11-09', '2027-01-27', 'ongoing', 'offline', NULL, NULL),
  (3, 'GT-K01', 'Giao tiếp cơ bản - Khóa 01', 3, 2, 3, 15, '2026-12-05', '2027-03-06', 'open', 'offline', NULL, NULL),
  (4, 'KOR-K01', 'Tiếng Hàn sơ cấp 1 - Khóa 01', 4, 3, 4, 4, '2026-12-06', '2027-03-07', 'open', 'offline', NULL, NULL),
  (5, 'GT-ON01', 'Giao tiếp cơ bản Online - Khóa 01', 3, 2, 6, 30, '2026-12-08', '2027-02-02', 'open', 'online', 'https://meet.google.com/abc-defg-hij', 'Mã phòng: abc-defg-hij (dùng link mẫu để demo)');

INSERT INTO enrollments (id, student_id, class_id, status, enrolled_at) VALUES
  (1, 1, 1, 'studying', '2026-10-11 09:00:00'),
  (2, 2, 1, 'studying', '2026-10-12 09:00:00'),
  (3, 3, 1, 'studying', '2026-10-13 09:00:00'),
  (4, 4, 2, 'studying', '2026-10-14 09:00:00'),
  (5, 1, 2, 'studying', '2026-10-15 09:00:00'),
  (6, 5, 3, 'registered', '2026-10-16 09:00:00'),
  (7, 2, 4, 'registered', '2026-10-17 09:00:00'),
  (8, 3, 4, 'registered', '2026-10-18 09:00:00'),
  (9, 4, 4, 'registered', '2026-10-19 09:00:00'),
  (10, 6, 4, 'registered', '2026-10-20 09:00:00'),
  (11, 7, 3, 'cancelled', '2026-10-21 09:00:00'),
  (12, 1, 5, 'registered', '2026-12-04 10:00:00');

INSERT INTO schedules (class_id, teacher_id, classroom_id, study_date, start_time, end_time, note) VALUES
  (1, 1, 1, '2026-11-03', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-05', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-10', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-12', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-17', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-19', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-24', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-11-26', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-12-01', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (1, 1, 1, '2026-12-03', '18:00:00', '20:00:00', 'Buổi học IELTS'),
  (2, 1, 2, '2026-11-09', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-11-11', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-11-16', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-11-18', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-11-23', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-11-25', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-11-30', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (2, 1, 2, '2026-12-02', '18:30:00', '20:30:00', 'Buổi học TOEIC'),
  (3, 2, 3, '2026-12-05', '09:00:00', '11:00:00', 'Buổi học giao tiếp'),
  (3, 2, 3, '2026-12-12', '09:00:00', '11:00:00', 'Buổi học giao tiếp'),
  (3, 2, 3, '2026-12-19', '09:00:00', '11:00:00', 'Buổi học giao tiếp'),
  (3, 2, 3, '2026-12-26', '09:00:00', '11:00:00', 'Buổi học giao tiếp'),
  (4, 3, 4, '2026-12-06', '09:00:00', '11:30:00', 'Buổi học tiếng Hàn'),
  (4, 3, 4, '2026-12-13', '09:00:00', '11:30:00', 'Buổi học tiếng Hàn'),
  (4, 3, 4, '2026-12-20', '09:00:00', '11:30:00', 'Buổi học tiếng Hàn'),
  (4, 3, 4, '2026-12-27', '09:00:00', '11:30:00', 'Buổi học tiếng Hàn'),
  (5, 2, 6, '2026-12-08', '20:30:00', '22:00:00', 'Buổi học online'),
  (5, 2, 6, '2026-12-10', '20:30:00', '22:00:00', 'Buổi học online'),
  (5, 2, 6, '2026-12-15', '20:30:00', '22:00:00', 'Buổi học online'),
  (5, 2, 6, '2026-12-17', '20:30:00', '22:00:00', 'Buổi học online');

INSERT INTO tuition_payments (id, enrollment_id, amount_due, amount_paid, status, last_paid_date) VALUES
  (1, 1, 4500000, 4500000, 'paid', '2026-10-28'),
  (2, 2, 4500000, 2000000, 'partial', '2026-10-28'),
  (3, 3, 4500000, 0, 'unpaid', NULL),
  (4, 4, 3200000, 3200000, 'paid', '2026-10-28'),
  (5, 5, 3200000, 1600000, 'partial', '2026-10-28'),
  (6, 6, 2400000, 0, 'unpaid', NULL),
  (7, 7, 3800000, 1900000, 'partial', '2026-10-28'),
  (8, 8, 3800000, 0, 'unpaid', NULL),
  (9, 9, 3800000, 0, 'unpaid', NULL),
  (10, 10, 3800000, 0, 'unpaid', NULL),
  (11, 12, 2400000, 0, 'unpaid', NULL);

INSERT INTO payment_receipts (id, payment_id, receipt_code, amount, paid_at, method, note, received_by) VALUES
  (1, 1, 'BL2026-0001', 4500000, '2026-10-28 10:15:00', 'cash', 'Đóng đủ học phí', 3),
  (2, 2, 'BL2026-0002', 2000000, '2026-10-28 10:40:00', 'transfer', 'Đóng đợt 1', 3),
  (3, 4, 'BL2026-0003', 3200000, '2026-10-29 14:05:00', 'cash', 'Đóng đủ học phí', 3),
  (4, 5, 'BL2026-0004', 1600000, '2026-10-29 14:20:00', 'cash', 'Đóng đợt 1', 3),
  (5, 7, 'BL2026-0005', 1900000, '2026-10-30 09:30:00', 'transfer', 'Đóng đợt 1', 3);

INSERT INTO class_materials (class_id, title, url, material_type, description, created_by, created_at) VALUES
  (1, 'Từ vựng IELTS theo chủ đề (tuần 1-4)', 'https://drive.google.com/file/d/demo-ielts-vocab/view', 'document', 'Tài liệu mẫu để demo, thay bằng link thật.', 4, '2026-11-04 08:00:00'),
  (1, 'Video bài giảng Listening Part 1', 'https://www.youtube.com/watch?v=demo-ielts-listening', 'video', 'Xem trước buổi học ngày 12/11.', 4, '2026-11-10 20:00:00'),
  (5, 'Bài tập chào hỏi và giới thiệu bản thân', 'https://docs.google.com/document/d/demo-greeting/edit', 'exercise', 'Hoàn thành trước buổi học đầu tiên.', 5, '2026-12-04 15:00:00');

INSERT INTO grades (enrollment_id, test_score, final_score, updated_by) VALUES
  (1, 7.5, 8.0, 4),
  (2, 6.0, NULL, 4),
  (4, 4.0, 4.5, 4);

INSERT INTO attendance (enrollment_id, attendance_date, status, note, recorded_by) VALUES
  (1, '2026-11-03', 'present', NULL, 4),
  (1, '2026-11-05', 'present', NULL, 4),
  (1, '2026-11-10', 'late', NULL, 4),
  (1, '2026-11-12', 'present', NULL, 4),
  (2, '2026-11-03', 'present', NULL, 4),
  (2, '2026-11-05', 'absent', NULL, 4),
  (2, '2026-11-10', 'present', NULL, 4),
  (2, '2026-11-12', 'excused', NULL, 4),
  (3, '2026-11-03', 'present', NULL, 4),
  (3, '2026-11-05', 'present', NULL, 4),
  (3, '2026-11-10', 'absent', NULL, 4),
  (3, '2026-11-12', 'absent', NULL, 4),
  (4, '2026-11-09', 'present', NULL, 4),
  (4, '2026-11-11', 'present', NULL, 4),
  (5, '2026-11-09', 'present', NULL, 4),
  (5, '2026-11-11', 'late', NULL, 4);

INSERT INTO notifications (title, content, category, target, created_by, created_at) VALUES
  ('Chào mừng khai giảng tháng 11/2026', 'Trung tâm chúc các học viên và giáo viên một khóa học thật hiệu quả.', 'general', 'all', 1, '2026-11-01 08:00:00'),
  ('Lịch khai giảng lớp Giao tiếp cơ bản và Tiếng Hàn', 'Lớp GT-K01 khai giảng ngày 05/12/2026, lớp KOR-K01 khai giảng ngày 06/12/2026. Học viên đã đăng ký vui lòng đến đúng giờ.', 'schedule', 'student', 2, '2026-11-05 09:00:00'),
  ('Mở đăng ký khóa học mới', 'Khóa Tiếng Anh giao tiếp và Tiếng Hàn sơ cấp 1 đang nhận đăng ký. Lớp Tiếng Hàn chỉ còn số lượng chỗ rất ít.', 'course', 'student', 2, '2026-11-06 10:00:00'),
  ('Nhắc đóng học phí', 'Học viên còn nợ học phí vui lòng hoàn tất trước ngày 30/11/2026 để được xếp lớp chính thức.', 'tuition', 'student', 3, '2026-11-10 08:30:00'),
  ('Họp giáo viên đầu tháng 12', 'Toàn thể giáo viên họp tổng kết lúc 17:00 ngày 01/12/2026 tại phòng 201.', 'general', 'teacher', 1, '2026-11-12 15:00:00');

INSERT INTO activity_logs (user_id, action, description, ip_address, created_at) VALUES
  (1, 'login', 'Quản trị viên hệ thống đăng nhập', '127.0.0.1', '2026-11-12 08:00:00'),
  (2, 'class_create', 'Mở lớp KOR-K01', '127.0.0.1', '2026-11-12 09:10:00'),
  (3, 'payment', 'Ghi nhận thu học phí BL2026-0005', '127.0.0.1', '2026-10-30 09:30:00');

