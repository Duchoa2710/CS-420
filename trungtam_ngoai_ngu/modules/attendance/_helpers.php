<?php
// Hàm dùng chung cho module Quản lý chuyên cần.

/** Các trạng thái điểm danh: mã => [nhãn, lớp màu badge]. */
function attendance_statuses(): array
{
    return [
        'present' => ['Có mặt',  'bg-success-subtle text-success-emphasis'],
        'late'    => ['Đi muộn', 'bg-warning-subtle text-warning-emphasis'],
        'excused' => ['Có phép', 'bg-info-subtle text-info-emphasis'],
        'absent'  => ['Vắng',    'bg-danger-subtle text-danger-emphasis'],
    ];
}

function attendance_badge(?string $status): string
{
    $all = attendance_statuses();
    if ($status === null || !isset($all[$status])) {
        return '<span class="text-muted">Chưa điểm danh</span>';
    }
    return '<span class="badge ' . $all[$status][1] . '">' . e($all[$status][0]) . '</span>';
}

/**
 * Các buổi học của lớp đã tới ngày (không quá $today), mới nhất trước.
 * Mỗi ngày chỉ tính một buổi dù có nhiều dòng lịch. Chỉ cho điểm danh các ngày này.
 */
function class_session_dates(int $classId, string $today): array
{
    $stmt = db()->prepare(
        'SELECT s.study_date, MIN(s.start_time) AS start_time, MAX(s.end_time) AS end_time
           FROM schedules s
          WHERE s.class_id = ? AND s.study_date <= ?
          GROUP BY s.study_date
          ORDER BY s.study_date DESC'
    );
    $stmt->execute([$classId, $today]);
    return $stmt->fetchAll();
}

/** Số học viên đã được điểm danh theo từng ngày: [ngày => số lượt]. */
function class_recorded_counts(int $classId): array
{
    $stmt = db()->prepare(
        'SELECT a.attendance_date, COUNT(*) AS n
           FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id
          WHERE e.class_id = ?
          GROUP BY a.attendance_date'
    );
    $stmt->execute([$classId]);
    return array_column($stmt->fetchAll(), 'n', 'attendance_date');
}

/** Tỷ lệ tham dự (%) = (có mặt + đi muộn) / số buổi đã điểm danh; null nếu chưa có buổi nào. */
function attendance_rate(int $present, int $late, int $recorded): ?int
{
    if ($recorded <= 0) {
        return null;
    }
    return (int) round(($present + $late) * 100 / $recorded);
}
