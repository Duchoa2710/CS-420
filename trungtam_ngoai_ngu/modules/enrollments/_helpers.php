<?php
// Hàm dùng chung cho module Đăng ký khóa học.

function enrollment_badge(string $status): string
{
    $map = [
        'registered' => ['Đã đăng ký', 'bg-info-subtle text-info-emphasis'],
        'studying'   => ['Đang học',   'bg-success-subtle text-success-emphasis'],
        'completed'  => ['Hoàn thành', 'bg-primary-subtle text-primary-emphasis'],
        'cancelled'  => ['Đã hủy',     'bg-secondary-subtle text-secondary-emphasis'],
    ];
    [$label, $cls] = $map[$status] ?? [$status, 'bg-light text-dark'];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

function tuition_badge(?string $status): string
{
    $map = [
        'paid'    => ['Đã đóng đủ',    'bg-success-subtle text-success-emphasis'],
        'partial' => ['Đóng một phần', 'bg-warning-subtle text-warning-emphasis'],
        'unpaid'  => ['Chưa đóng',     'bg-danger-subtle text-danger-emphasis'],
    ];
    if ($status === null || !isset($map[$status])) {
        return '<span class="text-muted">-</span>';
    }
    return '<span class="badge ' . $map[$status][1] . '">' . e($map[$status][0]) . '</span>';
}

/** Hồ sơ học viên của tài khoản đang đăng nhập (hoặc null nếu chưa liên kết). */
function get_student_profile(): ?array
{
    $user = require_login();
    $stmt = db()->prepare('SELECT id, student_code, full_name, status FROM students WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Kiểm tra học viên có được đăng ký lớp này không.
 * Trả về null nếu được; nếu không được thì trả về lý do (tiếng Việt) để hiển thị.
 */
function register_blocker(int $studentId, int $classId): ?string
{
    $stmt = db()->prepare(
        'SELECT k.id, k.class_code, k.status, k.max_students, k.course_id, c.status AS course_status
           FROM classes k JOIN courses c ON c.id = k.course_id WHERE k.id = ?'
    );
    $stmt->execute([$classId]);
    $class = $stmt->fetch();
    if (!$class) {
        return 'Lớp học không tồn tại.';
    }
    if ($class['status'] !== 'open') {
        return 'Lớp này không còn nhận đăng ký (đã khai giảng hoặc đã đóng).';
    }
    if ($class['course_status'] !== 'open') {
        return 'Khóa học này đang tạm dừng tuyển sinh.';
    }

    // 1. Đã đăng ký đúng lớp này (đăng ký đã hủy thì được đăng ký lại)
    $stmt = db()->prepare('SELECT status FROM enrollments WHERE student_id = ? AND class_id = ?');
    $stmt->execute([$studentId, $classId]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false && $existing !== 'cancelled') {
        return 'Bạn đã đăng ký lớp này rồi.';
    }

    // 2. Đang đăng ký/học cùng khóa học ở lớp khác
    $stmt = db()->prepare(
        "SELECT k.class_code FROM enrollments e JOIN classes k ON k.id = e.class_id
          WHERE e.student_id = ? AND k.course_id = ? AND k.id <> ? AND e.status IN ('registered', 'studying') LIMIT 1"
    );
    $stmt->execute([$studentId, $class['course_id'], $classId]);
    $sameCourse = $stmt->fetchColumn();
    if ($sameCourse !== false) {
        return 'Bạn đang đăng ký hoặc đang học khóa này ở lớp ' . $sameCourse . '.';
    }

    // 3. Còn chỗ không
    $enrolled = (int) db_scalar("SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND status <> 'cancelled'", [$classId]);
    if ($enrolled >= (int) $class['max_students']) {
        return 'Lớp đã đủ sĩ số (' . $enrolled . '/' . $class['max_students'] . ').';
    }

    // 4. Trùng giờ học với lớp khác mà học viên đang đăng ký/học
    $stmt = db()->prepare(
        "SELECT k2.class_code FROM schedules s
           JOIN schedules o ON o.class_id <> s.class_id AND o.study_date = s.study_date
                           AND o.start_time < s.end_time AND s.start_time < o.end_time
           JOIN enrollments e ON e.class_id = o.class_id AND e.student_id = ? AND e.status IN ('registered', 'studying')
           JOIN classes k2 ON k2.id = o.class_id
          WHERE s.class_id = ? LIMIT 1"
    );
    $stmt->execute([$studentId, $classId]);
    $clash = $stmt->fetchColumn();
    if ($clash !== false) {
        return 'Lịch học trùng giờ với lớp ' . $clash . ' mà bạn đã đăng ký.';
    }

    return null;
}
