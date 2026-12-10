<?php
// 4.6 Quản lý lớp học - Đóng lớp / Xóa lớp (chỉ nhận POST). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/classes/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id     = (int) ($_POST['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

$stmt = db()->prepare('SELECT id, class_code, name, status FROM classes WHERE id = ?');
$stmt->execute([$id]);
$class = $stmt->fetch();
if (!$class) {
    set_flash('danger', 'Lớp học không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}

if ($action === 'close') {
    if ($class['status'] === 'closed') {
        set_flash('warning', 'Lớp "' . $class['class_code'] . '" đã được đóng từ trước.');
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE classes SET status = 'closed' WHERE id = ?")->execute([$id]);
            sync_enrollments_for_status($pdo, $id, 'closed');
            $pdo->commit();
            log_activity('class_close', 'Đóng lớp ' . $class['class_code'] . ' - ' . $class['name']);
            set_flash('success', 'Đã đóng lớp "' . $class['class_code'] . '". Học viên trong lớp được ghi nhận là đã hoàn thành.');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Lỗi đóng lớp: ' . $e->getMessage());
            set_flash('danger', 'Không đóng được lớp. Vui lòng thử lại sau.');
        }
    }
} elseif ($action === 'delete') {
    // Lớp đã có học viên đăng ký (kể cả đã hủy) thì giữ lại để không mất lịch sử học phí, điểm, chuyên cần
    $enrollments = (int) db_scalar('SELECT COUNT(*) FROM enrollments WHERE class_id = ?', [$id]);
    if ($enrollments > 0) {
        set_flash('danger', 'Không thể xóa lớp "' . $class['class_code'] . '" vì đã có ' . $enrollments . ' lượt đăng ký. Hãy dùng chức năng "Đóng" lớp.');
    } else {
        try {
            db()->prepare('DELETE FROM classes WHERE id = ?')->execute([$id]);   // lịch học của lớp tự xóa theo
            log_activity('class_delete', 'Xóa lớp ' . $class['class_code'] . ' - ' . $class['name']);
            set_flash('success', 'Đã xóa lớp "' . $class['class_code'] . '".');
        } catch (PDOException $e) {
            error_log('Lỗi xóa lớp: ' . $e->getMessage());
            set_flash('danger', 'Không thể xóa lớp này vì dữ liệu đang được sử dụng.');
        }
    }
} else {
    set_flash('danger', 'Thao tác không hợp lệ.');
}
redirect($listUrl);
