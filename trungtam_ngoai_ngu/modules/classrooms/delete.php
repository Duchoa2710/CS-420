<?php
// 4.9 Quản lý phòng học - Xóa phòng (chỉ nhận POST). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN]);

$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/classrooms/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id = (int) ($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT id, room_code, name FROM classrooms WHERE id = ?');
$stmt->execute([$id]);
$room = $stmt->fetch();
if (!$room) {
    set_flash('danger', 'Phòng học không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}

// Phòng đã được dùng cho lớp hoặc lịch học thì giữ lại để không mất lịch sử
$classes   = (int) db_scalar('SELECT COUNT(*) FROM classes WHERE classroom_id = ?', [$id]);
$schedules = (int) db_scalar('SELECT COUNT(*) FROM schedules WHERE classroom_id = ?', [$id]);
if ($classes > 0 || $schedules > 0) {
    set_flash('danger', 'Không thể xóa phòng "' . $room['room_code'] . '" vì đang được dùng cho ' . $classes . ' lớp (phòng chính) và '
        . $schedules . ' buổi học. Hãy chuyển trạng thái sang "Đang bảo trì" để ngừng sử dụng.');
    redirect($listUrl);
}

try {
    db()->prepare('DELETE FROM classrooms WHERE id = ?')->execute([$id]);
    log_activity('classroom_delete', 'Xóa phòng ' . $room['room_code'] . ' - ' . $room['name']);
    set_flash('success', 'Đã xóa phòng "' . $room['room_code'] . '".');
} catch (PDOException $e) {
    error_log('Lỗi xóa phòng học: ' . $e->getMessage());
    set_flash('danger', 'Không thể xóa phòng này vì dữ liệu đang được sử dụng.');
}
redirect($listUrl);
