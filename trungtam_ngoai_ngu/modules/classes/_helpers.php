<?php
// Hàm dùng chung cho module Quản lý lớp học.

const CLASS_MAX_STUDENTS = 200;

/** Nhãn + màu hiển thị trạng thái lớp. */
function class_status_badge(string $status): string
{
    $map = [
        'open'    => ['Đang nhận đăng ký', 'bg-info-subtle text-info-emphasis'],
        'ongoing' => ['Đang học',          'bg-success-subtle text-success-emphasis'],
        'closed'  => ['Đã đóng',           'bg-secondary-subtle text-secondary-emphasis'],
    ];
    [$label, $cls] = $map[$status] ?? [$status, 'bg-light text-dark'];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

function class_status_label(string $status): string
{
    $labels = ['open' => 'Đang nhận đăng ký', 'ongoing' => 'Đang học', 'closed' => 'Đã đóng'];
    return $labels[$status] ?? $status;
}

/**
 * Các trạng thái được phép chọn. Chỉ đi một chiều: open -> ongoing -> closed.
 * $current = null nghĩa là đang tạo lớp mới.
 */
function allowed_class_statuses(?string $current): array
{
    if ($current === null) {
        return ['open', 'ongoing'];
    }
    $map = [
        'open'    => ['open', 'ongoing', 'closed'],
        'ongoing' => ['ongoing', 'closed'],
        'closed'  => ['closed'],
    ];
    return $map[$current] ?? [$current];
}

/** Đồng bộ trạng thái đăng ký của học viên theo trạng thái mới của lớp. */
function sync_enrollments_for_status(PDO $pdo, int $classId, string $newStatus): void
{
    if ($newStatus === 'ongoing') {
        $pdo->prepare("UPDATE enrollments SET status = 'studying' WHERE class_id = ? AND status = 'registered'")->execute([$classId]);
    } elseif ($newStatus === 'closed') {
        $pdo->prepare("UPDATE enrollments SET status = 'completed' WHERE class_id = ? AND status IN ('registered', 'studying')")->execute([$classId]);
    }
}

/** Số học viên đang giữ chỗ trong lớp (không tính đăng ký đã hủy). */
function class_enrolled_count(int $classId): int
{
    return (int) db_scalar("SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND status <> 'cancelled'", [$classId]);
}

// ----- Hình thức học: trực tiếp / online -----
function delivery_label(string $mode): string
{
    return $mode === 'online' ? 'Online' : 'Trực tiếp';
}

function delivery_badge(?string $mode): string
{
    if ($mode === 'online') {
        return '<span class="badge bg-primary-subtle text-primary-emphasis"><i class="bi bi-camera-video"></i> Online</span>';
    }
    return '<span class="badge bg-light text-secondary border"><i class="bi bi-geo-alt"></i> Trực tiếp</span>';
}

/** Link phòng học online hợp lệ: bắt đầu bằng http:// hoặc https://, tối đa 255 ký tự (chặn javascript:, data:...). */
function is_valid_meeting_url(string $url): bool
{
    return mb_strlen($url) <= 255
        && preg_match('#^https?://#i', $url) === 1
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/** Nút "Vào lớp" mở phòng học online ở tab mới; trả về chuỗi rỗng nếu lớp không online hoặc chưa có link. */
function meeting_join_button(?string $mode, ?string $url, string $extraClass = 'btn-sm'): string
{
    if ($mode !== 'online' || !$url || preg_match('#^https?://#i', $url) !== 1) {
        return '';
    }
    return '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer" class="btn btn-success ' . e($extraClass) . '">'
         . '<i class="bi bi-camera-video"></i> Vào lớp</a>';
}
