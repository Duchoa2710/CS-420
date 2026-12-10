<?php
// 4.4 Quản lý giáo viên - Xóa giáo viên (chỉ nhận POST). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN]);

$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/teachers/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id = (int) ($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT id, teacher_code, full_name FROM teachers WHERE id = ?');
$stmt->execute([$id]);
$teacher = $stmt->fetch();
if (!$teacher) {
    set_flash('danger', 'Giáo viên không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}

// Giáo viên đã được phân công lớp hoặc có lịch dạy thì giữ lại để không mất dữ liệu liên quan
$classes   = (int) db_scalar('SELECT COUNT(*) FROM classes WHERE teacher_id = ?', [$id]);
$schedules = (int) db_scalar('SELECT COUNT(*) FROM schedules WHERE teacher_id = ?', [$id]);
if ($classes > 0 || $schedules > 0) {
    set_flash('danger', 'Không thể xóa "' . $teacher['full_name'] . '" vì giáo viên đang được phân công '
        . $classes . ' lớp và có ' . $schedules . ' buổi dạy. Hãy chuyển trạng thái sang "Ngừng giảng dạy".');
    redirect($listUrl);
}

try {
    db()->prepare('DELETE FROM teachers WHERE id = ?')->execute([$id]);
    log_activity('teacher_delete', 'Xóa giáo viên ' . $teacher['teacher_code'] . ' - ' . $teacher['full_name']);
    set_flash('success', 'Đã xóa giáo viên "' . $teacher['full_name'] . '". Tài khoản đăng nhập liên kết (nếu có) vẫn được giữ lại trong mục Quản lý tài khoản.');
} catch (PDOException $e) {
    error_log('Lỗi xóa giáo viên: ' . $e->getMessage());
    set_flash('danger', 'Không thể xóa giáo viên này vì dữ liệu đang được sử dụng.');
}
redirect($listUrl);
