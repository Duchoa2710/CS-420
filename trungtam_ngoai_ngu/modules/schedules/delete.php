<?php
// 4.8 Quản lý lịch học - Xóa buổi học (chỉ nhận POST). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/schedules/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id = (int) ($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT s.id, s.class_id, s.study_date, k.class_code, k.status AS class_status FROM schedules s JOIN classes k ON k.id = s.class_id WHERE s.id = ?');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) {
    set_flash('danger', 'Buổi học không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}
if ($row['class_status'] === 'closed') {
    set_flash('danger', 'Lớp ' . $row['class_code'] . ' đã đóng nên không thể xóa lịch học.');
    redirect($listUrl);
}
if (schedule_has_attendance((int) $row['class_id'], $row['study_date'])) {
    set_flash('danger', 'Buổi học ngày ' . format_date($row['study_date']) . ' của lớp ' . $row['class_code'] . ' đã có điểm danh nên không thể xóa.');
    redirect($listUrl);
}

try {
    db()->prepare('DELETE FROM schedules WHERE id = ?')->execute([$id]);
    log_activity('schedule_delete', 'Xóa lịch học lớp ' . $row['class_code'] . ' ngày ' . format_date($row['study_date']));
    set_flash('success', 'Đã xóa buổi học lớp ' . $row['class_code'] . ' ngày ' . format_date($row['study_date']) . '.');
} catch (PDOException $e) {
    error_log('Lỗi xóa lịch học: ' . $e->getMessage());
    set_flash('danger', 'Không thể xóa buổi học này.');
}
redirect($listUrl);
