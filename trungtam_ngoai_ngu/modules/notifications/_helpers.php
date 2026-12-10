<?php
// Hàm dùng chung cho 4.14 Quản lý thông báo.
//
// QUY ĐỊNH (ghi trong README):
//  - Admin, Giáo vụ, Kế toán được tạo thông báo. Giáo viên và Học viên chỉ được xem.
//  - Admin sửa/xóa được mọi thông báo; Giáo vụ, Kế toán chỉ sửa/xóa thông báo do chính mình tạo.
//  - Thông báo gửi cho: Tất cả / Giáo viên / Học viên. Nhân viên (Admin, Giáo vụ, Kế toán) xem được tất cả.

const NOTIFICATION_TITLE_MAX   = 200;
const NOTIFICATION_CONTENT_MAX = 5000;

/** Các vai trò được tạo thông báo. */
function notification_writer_roles(): array
{
    return [ROLE_ADMIN, ROLE_ACADEMIC, ROLE_ACCOUNTANT];
}

function can_write_notifications(string $role): bool
{
    return in_array($role, notification_writer_roles(), true);
}

/** Admin sửa/xóa mọi thông báo; vai trò khác chỉ sửa/xóa thông báo của mình. */
function can_manage_notification(array $user, array $notice): bool
{
    if (!can_write_notifications($user['role'])) {
        return false;
    }
    return $user['role'] === ROLE_ADMIN || (int) $notice['created_by'] === (int) $user['id'];
}

/** Những nhóm "đối tượng nhận" mà vai trò này được xem. */
function notification_visible_targets(string $role): array
{
    if ($role === ROLE_TEACHER) {
        return ['all', 'teacher'];
    }
    if ($role === ROLE_STUDENT) {
        return ['all', 'student'];
    }
    return ['all', 'teacher', 'student'];
}

function notification_target_label(string $target): string
{
    $labels = ['all' => 'Tất cả', 'teacher' => 'Giáo viên', 'student' => 'Học viên'];
    return $labels[$target] ?? $target;
}

function notification_categories(): array
{
    return ['general', 'schedule', 'course', 'tuition'];
}

function notification_target_badge(string $target): string
{
    $cls = ['all' => 'bg-dark-subtle text-dark-emphasis', 'teacher' => 'bg-info-subtle text-info-emphasis', 'student' => 'bg-warning-subtle text-warning-emphasis'];
    return '<span class="badge ' . ($cls[$target] ?? 'bg-light text-dark') . '">' . e(notification_target_label($target)) . '</span>';
}

/** Thông báo đăng trong 7 ngày gần nhất được gắn nhãn "Mới". */
function notification_is_new(string $createdAt): bool
{
    $t = strtotime($createdAt);
    return $t !== false && $t >= time() - 7 * 86400;
}

/** Lấy 1 thông báo mà vai trò này được phép xem; không được xem hoặc không tồn tại đều trả về null. */
function find_visible_notification(int $id, string $role): ?array
{
    $targets = notification_visible_targets($role);
    $in = implode(',', array_fill(0, count($targets), '?'));
    $stmt = db()->prepare(
        "SELECT n.id, n.title, n.content, n.category, n.target, n.created_by, n.created_at, u.full_name AS author_name
           FROM notifications n LEFT JOIN users u ON u.id = n.created_by
          WHERE n.id = ? AND n.target IN ($in)"
    );
    $stmt->execute(array_merge([$id], $targets));
    $row = $stmt->fetch();
    return $row ?: null;
}
