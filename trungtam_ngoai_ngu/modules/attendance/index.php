<?php
// 4.12 Quản lý chuyên cần - Giáo viên chọn lớp để điểm danh hoặc xem thống kê. Chỉ Giáo viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_TEACHER]);

// Liên kết ?class=ID (từ trang "Lớp được phân công") chuyển thẳng tới trang điểm danh của lớp đó
if (isset($_GET['class']) && (int) $_GET['class'] > 0) {
    redirect('modules/attendance/class.php?id=' . (int) $_GET['class']);
}

$teacherId = current_teacher_id();
$today = date('Y-m-d');

$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.status, c.name AS course_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status IN ('studying', 'completed')) AS student_count,
            (SELECT COUNT(DISTINCT s.study_date) FROM schedules s WHERE s.class_id = k.id AND s.study_date <= ?) AS held_count,
            (SELECT COUNT(DISTINCT a.attendance_date) FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id WHERE e.class_id = k.id) AS recorded_count
       FROM classes k JOIN courses c ON c.id = k.course_id
      WHERE k.teacher_id = ?
      ORDER BY CASE k.status WHEN 'ongoing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, k.start_date DESC, k.id DESC"
);
$stmt->execute([$today, $teacherId ?? 0]);
$classes = $stmt->fetchAll();

$pageTitle = 'Quản lý chuyên cần';
require ROOT_PATH . '/includes/header.php';
?>
<?php if ($teacherId === null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ giáo viên. Vui lòng liên hệ Quản trị viên.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-clipboard-check text-primary"></i> Chọn lớp để điểm danh</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Lớp</th><th>Khóa học</th><th>Trạng thái</th><th class="text-center">Học viên</th><th class="text-center">Buổi đã học</th><th class="text-center">Đã điểm danh</th><th class="text-end">Thao tác</th></tr></thead>
      <tbody>
        <?php if (!$classes): ?><tr><td colspan="7" class="text-center text-muted py-4">Bạn chưa được phân công lớp nào.</td></tr><?php endif; ?>
        <?php foreach ($classes as $k):
            $held = (int) $k['held_count']; $rec = (int) $k['recorded_count']; $pending = max(0, $held - $rec); ?>
          <tr>
            <td class="fw-semibold"><?= e($k['class_code']) ?><div class="small text-muted fw-normal"><?= e($k['name']) ?></div></td>
            <td><?= e($k['course_name']) ?></td>
            <td><?= class_status_badge($k['status']) ?></td>
            <td class="text-center"><?= (int) $k['student_count'] ?></td>
            <td class="text-center"><?= $held ?></td>
            <td class="text-center"><?= $rec ?>/<?= $held ?>
              <?php if ($pending > 0 && $k['status'] === 'ongoing'): ?><span class="badge bg-warning-subtle text-warning-emphasis">Còn <?= $pending ?> buổi chưa điểm danh</span><?php endif; ?></td>
            <td class="text-end text-nowrap">
              <?php if ($k['status'] === 'open'): ?>
                <span class="small text-muted">Lớp chưa khai giảng</span>
              <?php else: ?>
                <a href="<?= e(url('modules/attendance/class.php?id=' . (int) $k['id'])) ?>" class="btn btn-sm btn-primary"><i class="bi bi-clipboard-check"></i> <?= $k['status'] === 'ongoing' ? 'Điểm danh' : 'Xem' ?></a>
                <a href="<?= e(url('modules/attendance/history.php?id=' . (int) $k['id'])) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart"></i> Lịch sử &amp; thống kê</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
