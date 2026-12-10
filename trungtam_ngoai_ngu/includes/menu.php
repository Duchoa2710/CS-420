<?php
// ============================================================
// MENU THANH BÊN TRÁI
// Mỗi mục chỉ hiện khi: (1) vai trò hiện tại được phép, và
// (2) file trang đó đã tồn tại. Nhờ vậy menu "lớn dần" cùng các
// chức năng đã hoàn thành, không bao giờ có nút dẫn tới trang lỗi.
// ============================================================

function menu_items(): array
{
    $staff = [ROLE_ADMIN, ROLE_ACADEMIC];
    return [
        ['label' => 'Tổng quan',          'icon' => 'bi-speedometer2',    'path' => 'dashboard.php',                      'roles' => [ROLE_ADMIN, ROLE_ACADEMIC, ROLE_ACCOUNTANT, ROLE_TEACHER, ROLE_STUDENT]],
        ['label' => 'Quản lý tài khoản',  'icon' => 'bi-person-gear',     'path' => 'modules/accounts/index.php',         'roles' => [ROLE_ADMIN]],
        ['label' => 'Quản lý giáo viên',  'icon' => 'bi-person-workspace','path' => 'modules/teachers/index.php',         'roles' => [ROLE_ADMIN]],
        ['label' => 'Quản lý phòng học',  'icon' => 'bi-door-open',       'path' => 'modules/classrooms/index.php',       'roles' => [ROLE_ADMIN]],
        ['label' => 'Tra cứu phòng trống','icon' => 'bi-search-heart',    'path' => 'modules/classrooms/available.php',   'roles' => [ROLE_ADMIN, ROLE_ACADEMIC]],
        ['label' => 'Quản lý học viên',   'icon' => 'bi-people',          'path' => 'modules/students/index.php',         'roles' => $staff],
        ['label' => 'Quản lý khóa học',   'icon' => 'bi-journal-bookmark','path' => 'modules/courses/index.php',          'roles' => $staff],
        ['label' => 'Quản lý lớp học',    'icon' => 'bi-easel',           'path' => 'modules/classes/index.php',          'roles' => $staff],
        ['label' => 'Quản lý lịch học',   'icon' => 'bi-calendar3',       'path' => 'modules/schedules/index.php',        'roles' => $staff],
        ['label' => 'Theo dõi đăng ký',   'icon' => 'bi-card-checklist',  'path' => 'modules/enrollments/index.php',      'roles' => $staff],
        ['label' => 'Quản lý học phí',    'icon' => 'bi-cash-coin',       'path' => 'modules/tuition/index.php',          'roles' => [ROLE_ADMIN, ROLE_ACCOUNTANT]],
        ['label' => 'Giao dịch online',   'icon' => 'bi-credit-card-2-front', 'path' => 'modules/payments/transactions.php',  'roles' => [ROLE_ADMIN, ROLE_ACCOUNTANT]],
        ['label' => 'Lịch giảng dạy',     'icon' => 'bi-calendar-week',   'path' => 'modules/schedules/teacher.php',      'roles' => [ROLE_TEACHER]],
        ['label' => 'Lớp được phân công', 'icon' => 'bi-easel2',          'path' => 'modules/classes/my_classes.php',     'roles' => [ROLE_TEACHER]],
        ['label' => 'Quản lý điểm số',    'icon' => 'bi-pencil-square',   'path' => 'modules/grades/index.php',           'roles' => [ROLE_TEACHER]],
        ['label' => 'Quản lý chuyên cần', 'icon' => 'bi-clipboard-check', 'path' => 'modules/attendance/index.php',       'roles' => [ROLE_TEACHER]],
        ['label' => 'Đăng ký khóa học',   'icon' => 'bi-journal-plus',    'path' => 'modules/enrollments/register.php',   'roles' => [ROLE_STUDENT]],
        ['label' => 'Khóa học đã đăng ký','icon' => 'bi-journal-check',   'path' => 'modules/enrollments/my.php',         'roles' => [ROLE_STUDENT]],
        ['label' => 'Lịch học của tôi',   'icon' => 'bi-calendar-check',  'path' => 'modules/schedules/student.php',      'roles' => [ROLE_STUDENT]],
        ['label' => 'Kết quả học tập',    'icon' => 'bi-award',           'path' => 'modules/grades/my_results.php',      'roles' => [ROLE_STUDENT]],
        ['label' => 'Tài liệu học tập',   'icon' => 'bi-folder2-open',    'path' => 'modules/materials/index.php',        'roles' => [ROLE_TEACHER, ROLE_STUDENT]],
        ['label' => 'Học phí',            'icon' => 'bi-credit-card',     'path' => 'modules/payments/index.php',         'roles' => [ROLE_STUDENT]],
        ['label' => 'Thông báo',          'icon' => 'bi-bell',            'path' => 'modules/notifications/index.php',    'roles' => [ROLE_ADMIN, ROLE_ACADEMIC, ROLE_ACCOUNTANT, ROLE_TEACHER, ROLE_STUDENT]],
        ['label' => 'Báo cáo thống kê',   'icon' => 'bi-bar-chart-line',  'path' => 'modules/reports/index.php',          'roles' => [ROLE_ADMIN]],
    ];
}

/** Các mục menu mà vai trò này được thấy và trang đã được xây dựng. */
function visible_menu(string $role): array
{
    $items = [];
    foreach (menu_items() as $item) {
        if (in_array($role, $item['roles'], true) && is_file(ROOT_PATH . '/' . $item['path'])) {
            $items[] = $item;
        }
    }
    return $items;
}
