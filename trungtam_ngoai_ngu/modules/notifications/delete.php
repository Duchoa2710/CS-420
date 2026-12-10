<?php
// 4.14 Quản lý thông báo - Xóa (chỉ nhận POST). Admin xóa mọi thông báo; Giáo vụ/Kế toán chỉ xóa thông báo của mình.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role(notification_writer_roles());

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/notifications/index.php');
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect('modules/notifications/index.php');
}

$stmt = db()->prepare('SELECT id, title, created_by FROM notifications WHERE id = ?');
$stmt->execute([(int) ($_POST['id'] ?? 0)]);
$n = $stmt->fetch();

if (!$n) {
    set_flash('danger', 'Thông báo không tồn tại hoặc đã bị xóa.');
} elseif (!can_manage_notification($me, $n)) {
    set_flash('danger', 'Bạn chỉ được xóa thông báo do chính mình tạo.');
} else {
    try {
        db()->prepare('DELETE FROM notifications WHERE id = ?')->execute([(int) $n['id']]);
        log_activity('notification_delete', 'Xóa thông báo "' . $n['title'] . '"');
        set_flash('success', 'Đã xóa thông báo "' . $n['title'] . '".');
    } catch (PDOException $e) {
        error_log('Lỗi xóa thông báo: ' . $e->getMessage());
        set_flash('danger', 'Không xóa được thông báo. Vui lòng thử lại sau.');
    }
}
redirect('modules/notifications/index.php');
