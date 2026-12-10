<?php
// Tổng quan: thẻ thống kê, biểu đồ, thông báo và hoạt động gần đây theo vai trò (cùng số liệu với trang PHP cũ).
function dashboard_show(): void
{
    $user = api_user();
    $role = $user['role'];

    $cards = [];   // [nhãn, giá trị hiển thị, biểu tượng, màu]
    if (in_array($role, [ROLE_ADMIN, ROLE_ACADEMIC], true)) {
        $cards[] = ['Học viên đang học', (int) db_scalar("SELECT COUNT(*) FROM students WHERE status = 'active'"), 'bi-people', 'primary'];
        $cards[] = ['Giáo viên', (int) db_scalar("SELECT COUNT(*) FROM teachers WHERE status = 'active'"), 'bi-person-workspace', 'info'];
        $cards[] = ['Khóa học đang mở', (int) db_scalar("SELECT COUNT(*) FROM courses WHERE status = 'open'"), 'bi-journal-bookmark', 'success'];
        $cards[] = ['Lớp đang hoạt động', (int) db_scalar("SELECT COUNT(*) FROM classes WHERE status IN ('open','ongoing')"), 'bi-easel', 'warning'];
    } elseif ($role === ROLE_ACCOUNTANT) {
        $cards[] = ['Tổng đã thu', format_money(db_scalar('SELECT COALESCE(SUM(amount_paid), 0) FROM tuition_payments')), 'bi-cash-coin', 'success'];
        $cards[] = ['Còn phải thu', format_money(db_scalar('SELECT COALESCE(SUM(amount_due - amount_paid), 0) FROM tuition_payments')), 'bi-hourglass-split', 'warning'];
        $cards[] = ['Chưa đóng đủ', (int) db_scalar("SELECT COUNT(*) FROM tuition_payments WHERE status <> 'paid'"), 'bi-exclamation-circle', 'danger'];
        $cards[] = ['Biên lai đã lập', (int) db_scalar('SELECT COUNT(*) FROM payment_receipts'), 'bi-receipt', 'primary'];
    } elseif ($role === ROLE_TEACHER) {
        $tid = current_teacher_id() ?? 0;
        $cards[] = ['Lớp được phân công', (int) db_scalar("SELECT COUNT(*) FROM classes WHERE teacher_id = ? AND status <> 'closed'", [$tid]), 'bi-easel2', 'primary'];
        $cards[] = ['Buổi dạy sắp tới', (int) db_scalar('SELECT COUNT(*) FROM schedules WHERE teacher_id = ? AND study_date >= CURDATE()', [$tid]), 'bi-calendar-week', 'success'];
        $cards[] = ['Học viên đang dạy', (int) db_scalar("SELECT COUNT(*) FROM enrollments e JOIN classes c ON c.id = e.class_id WHERE c.teacher_id = ? AND e.status IN ('registered','studying')", [$tid]), 'bi-people', 'info'];
    } elseif ($role === ROLE_STUDENT) {
        $sid = current_student_id() ?? 0;
        $cards[] = ['Khóa học đã đăng ký', (int) db_scalar("SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND status <> 'cancelled'", [$sid]), 'bi-journal-check', 'primary'];
        $cards[] = ['Buổi học sắp tới', (int) db_scalar("SELECT COUNT(*) FROM schedules s JOIN enrollments e ON e.class_id = s.class_id WHERE e.student_id = ? AND e.status <> 'cancelled' AND s.study_date >= CURDATE()", [$sid]), 'bi-calendar-check', 'success'];
    }

    $targets = $role === ROLE_TEACHER ? ['all', 'teacher'] : ($role === ROLE_STUDENT ? ['all', 'student'] : ['all', 'teacher', 'student']);
    $in = implode(',', array_fill(0, count($targets), '?'));
    $stmt = db()->prepare("SELECT title, category, created_at FROM notifications WHERE target IN ($in) ORDER BY created_at DESC, id DESC LIMIT 5");
    $stmt->execute($targets);
    $notices = array_map(fn($n) => [
        'title' => $n['title'], 'category' => notification_category_label($n['category']), 'created_at' => format_datetime($n['created_at']),
    ], $stmt->fetchAll());

    $logs = [];
    if (in_array($role, [ROLE_ADMIN, ROLE_ACADEMIC], true)) {
        $rows = db()->query('SELECT l.description, l.created_at, u.full_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.created_at DESC, l.id DESC LIMIT 8')->fetchAll();
        $logs = array_map(fn($l) => ['description' => $l['description'], 'who' => $l['full_name'], 'created_at' => format_datetime($l['created_at'])], $rows);
    }

    $chart = null;
    if (in_array($role, [ROLE_ADMIN, ROLE_ACADEMIC], true)) {
        $rows = db()->query(
            "SELECT c.name, COUNT(DISTINCT e.student_id) AS n FROM courses c
               LEFT JOIN classes k ON k.course_id = c.id
               LEFT JOIN enrollments e ON e.class_id = k.id AND e.status <> 'cancelled'
              GROUP BY c.id, c.name ORDER BY c.id"
        )->fetchAll();
        $chart = ['title' => 'Số học viên theo khóa học', 'type' => 'bar', 'labels' => array_column($rows, 'name'), 'values' => array_map('intval', array_column($rows, 'n'))];
    } elseif ($role === ROLE_ACCOUNTANT) {
        $chart = ['title' => 'Học phí đã thu / còn phải thu (đ)', 'type' => 'doughnut', 'labels' => ['Đã thu', 'Còn phải thu'], 'values' => [
            (int) db_scalar('SELECT COALESCE(SUM(amount_paid), 0) FROM tuition_payments'),
            (int) db_scalar('SELECT COALESCE(SUM(amount_due - amount_paid), 0) FROM tuition_payments'),
        ]];
    }

    json_ok([
        'cards' => array_map(fn($c) => ['label' => $c[0], 'value' => $c[1], 'icon' => $c[2], 'color' => $c[3]], $cards),
        'notices' => $notices, 'logs' => $logs, 'chart' => $chart,
    ]);
}
