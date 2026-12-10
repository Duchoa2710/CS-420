<?php
// Hàm dùng chung cho module Quản lý tài khoản (file bắt đầu bằng "_" không phải là trang).

/** Có phải tài khoản Admin đang hoạt động DUY NHẤT (ngoài $userId)? Dùng để không khóa/xóa hết Admin. */
function is_last_active_admin(int $userId): bool
{
    $others = (int) db_scalar(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.code = 'admin' AND u.status = 'active' AND u.id <> ?",
        [$userId]
    );
    return $others === 0;
}

function role_badge_class(string $roleCode): string
{
    $map = [
        ROLE_ADMIN      => 'bg-danger',
        ROLE_ACADEMIC   => 'bg-primary',
        ROLE_ACCOUNTANT => 'bg-success',
        ROLE_TEACHER    => 'bg-info text-dark',
        ROLE_STUDENT    => 'bg-secondary',
    ];
    return $map[$roleCode] ?? 'bg-secondary';
}
