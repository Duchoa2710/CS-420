<?php
// 4.3 Quản lý học viên - Xóa học viên (chỉ nhận POST). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/students/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id = (int) ($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT id, student_code, full_name FROM students WHERE id = ?');
$stmt->execute([$id]);
$student = $stmt->fetch();
if (!$student) {
    set_flash('danger', 'Học viên không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}

// Học viên đã từng đăng ký lớp thì giữ lại để không mất lịch sử học phí, điểm, chuyên cần
if ((int) db_scalar('SELECT COUNT(*) FROM enrollments WHERE student_id = ?', [$id]) > 0) {
    set_flash('danger', 'Không thể xóa "' . $student['full_name'] . '" vì học viên đã có đăng ký khóa học. Hãy chuyển trạng thái sang "Ngừng học".');
    redirect($listUrl);
}

try {
    db()->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
    log_activity('student_delete', 'Xóa học viên ' . $student['student_code'] . ' - ' . $student['full_name']);
    set_flash('success', 'Đã xóa học viên "' . $student['full_name'] . '".');
} catch (PDOException $e) {
    error_log('Lỗi xóa học viên: ' . $e->getMessage());
    set_flash('danger', 'Không thể xóa học viên này vì dữ liệu đang được sử dụng.');
}
redirect($listUrl);
