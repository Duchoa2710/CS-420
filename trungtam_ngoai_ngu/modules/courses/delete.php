<?php
// 4.5 Quản lý khóa học - Xóa khóa học (chỉ nhận POST). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/courses/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id = (int) ($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT id, course_code, name FROM courses WHERE id = ?');
$stmt->execute([$id]);
$course = $stmt->fetch();
if (!$course) {
    set_flash('danger', 'Khóa học không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}

// Khóa học đã có lớp (kể cả lớp đã đóng) thì giữ lại để không mất lịch sử lớp, đăng ký, học phí
$classes = (int) db_scalar('SELECT COUNT(*) FROM classes WHERE course_id = ?', [$id]);
if ($classes > 0) {
    set_flash('danger', 'Không thể xóa khóa học "' . $course['name'] . '" vì đã có ' . $classes . ' lớp học thuộc khóa này. Hãy chuyển trạng thái sang "Đã đóng" để ngừng tuyển sinh.');
    redirect($listUrl);
}

try {
    db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$id]);
    log_activity('course_delete', 'Xóa khóa học ' . $course['course_code'] . ' - ' . $course['name']);
    set_flash('success', 'Đã xóa khóa học "' . $course['name'] . '".');
} catch (PDOException $e) {
    error_log('Lỗi xóa khóa học: ' . $e->getMessage());
    set_flash('danger', 'Không thể xóa khóa học này vì dữ liệu đang được sử dụng.');
}
redirect($listUrl);
