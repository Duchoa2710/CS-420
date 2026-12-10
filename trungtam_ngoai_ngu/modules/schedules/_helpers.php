<?php
// Hàm dùng chung cho module Quản lý lịch học.

const SCHEDULE_MIN_TIME = '06:00';   // giờ sớm nhất được xếp lịch
const SCHEDULE_MAX_TIME = '22:00';   // giờ muộn nhất được xếp lịch
const SCHEDULE_MAX_REPEAT = 60;      // tối đa số buổi tạo một lần khi lặp hàng tuần

/** Giờ dạng HH:MM hợp lệ (00:00 - 23:59). */
function is_valid_time(string $t): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) === 1;
}

/**
 * Tìm các buổi học khác bị trùng giờ với (giáo viên, phòng, ngày, giờ) này.
 * Trả về danh sách thông báo lỗi (rỗng = không trùng). $excludeId = buổi đang sửa (bỏ qua chính nó).
 * Hai khoảng giờ chỉ "sát nhau" (kết thúc 20:00, bắt đầu 20:00) thì KHÔNG tính là trùng.
 */
function schedule_conflicts(int $teacherId, int $roomId, string $date, string $start, string $end, int $excludeId = 0): array
{
    // Phòng học trực tuyến (is_virtual = 1) chứa được nhiều lớp cùng lúc nên không kiểm tra trùng phòng
    $isVirtual = (int) db_scalar('SELECT is_virtual FROM classrooms WHERE id = ?', [$roomId]) === 1;
    $params = [$date, $excludeId, $end . ':00', $start . ':00', $teacherId];
    $roomSql = '';
    if (!$isVirtual) {
        $roomSql = ' OR s.classroom_id = ?';
        $params[] = $roomId;
    }
    $stmt = db()->prepare(
        'SELECT s.teacher_id, s.classroom_id, s.start_time, s.end_time, k.class_code
           FROM schedules s JOIN classes k ON k.id = s.class_id
          WHERE s.study_date = ? AND s.id <> ? AND s.start_time < ? AND ? < s.end_time
            AND (s.teacher_id = ?' . $roomSql . ')'
    );
    $stmt->execute($params);
    $messages = [];
    foreach ($stmt->fetchAll() as $row) {
        $time = format_time($row['start_time']) . '-' . format_time($row['end_time']);
        if ((int) $row['teacher_id'] === $teacherId) {
            $messages[] = 'giáo viên đã có lịch dạy lớp ' . $row['class_code'] . ' (' . $time . ')';
        }
        if (!$isVirtual && (int) $row['classroom_id'] === $roomId) {
            $messages[] = 'phòng đã được lớp ' . $row['class_code'] . ' sử dụng (' . $time . ')';
        }
    }
    return $messages;
}

/** Buổi học (lớp + ngày) này đã có điểm danh chưa? Nếu có thì không được xóa / đổi ngày / đổi lớp. */
function schedule_has_attendance(int $classId, string $date): bool
{
    return (int) db_scalar(
        'SELECT COUNT(*) FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id
          WHERE e.class_id = ? AND a.attendance_date = ?',
        [$classId, $date]
    ) > 0;
}

/** Đổi lựa chọn khoảng thời gian thành [từ ngày, đến ngày] (chuỗi rỗng = không giới hạn). */
function schedule_period_range(string $when): array
{
    $today = date('Y-m-d');
    switch ($when) {
        case 'upcoming':
            return [$today, ''];
        case 'week':
            $monday = date('Y-m-d', strtotime('monday this week', strtotime($today)));
            return [$monday, date('Y-m-d', strtotime($monday . ' +6 days'))];
        case 'past':
            return ['', date('Y-m-d', strtotime($today . ' -1 day'))];
        default:
            return ['', ''];
    }
}
