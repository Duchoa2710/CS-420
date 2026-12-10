<?php
// 4.6 Quản lý lớp học - Xem danh sách học viên trong lớp. Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare(
    'SELECT k.id, k.class_code, k.name, k.max_students, k.start_date, k.end_date, k.status,
            c.course_code, c.name AS course_name, t.full_name AS teacher_name, r.room_code, r.name AS room_name
       FROM classes k
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = k.teacher_id
       LEFT JOIN classrooms r ON r.id = k.classroom_id
      WHERE k.id = ?'
);
$stmt->execute([$id]);
$class = $stmt->fetch();
if (!$class) {
    set_flash('danger', 'Không tìm thấy lớp học.');
    redirect('modules/classes/index.php');
}

$stmt = db()->prepare(
    'SELECT s.student_code, s.full_name, s.phone, s.email, e.status AS enroll_status, e.enrolled_at,
            tp.status AS tuition_status
       FROM enrollments e
       JOIN students s ON s.id = e.student_id
       LEFT JOIN tuition_payments tp ON tp.enrollment_id = e.id
      WHERE e.class_id = ?
      ORDER BY CASE e.status WHEN \'cancelled\' THEN 1 ELSE 0 END, s.student_code'
);
$stmt->execute([$id]);
$students = $stmt->fetchAll();
$enrolled = class_enrolled_count($id);
$percent  = min(100, (int) round($enrolled * 100 / max(1, (int) $class['max_students'])));

$enrollLabels = [
    'registered' => ['Đã đăng ký', 'bg-info-subtle text-info-emphasis'],
    'studying'   => ['Đang học', 'bg-success-subtle text-success-emphasis'],
    'completed'  => ['Hoàn thành', 'bg-primary-subtle text-primary-emphasis'],
    'cancelled'  => ['Đã hủy', 'bg-secondary-subtle text-secondary-emphasis'],
];
$tuitionLabels = [
    'paid'    => ['Đã đóng đủ', 'bg-success-subtle text-success-emphasis'],
    'partial' => ['Đóng một phần', 'bg-warning-subtle text-warning-emphasis'],
    'unpaid'  => ['Chưa đóng', 'bg-danger-subtle text-danger-emphasis'],
];

$pageTitle = 'Học viên trong lớp ' . $class['class_code'];
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2">
      <div>
        <h5 class="mb-1"><?= e($class['class_code']) ?> - <?= e($class['name']) ?> <?= class_status_badge($class['status']) ?></h5>
        <div class="text-muted small">
          Khóa học: <?= e($class['course_code']) ?> - <?= e($class['course_name']) ?> |
          Giáo viên: <?= e($class['teacher_name']) ?> |
          Phòng: <?= $class['room_code'] ? e($class['room_code']) : 'chưa xếp' ?> |
          <?= e(format_date($class['start_date'])) ?> - <?= e(format_date($class['end_date'])) ?>
        </div>
      </div>
      <a href="<?= e(url('modules/classes/index.php')) ?>" class="btn btn-outline-secondary align-self-start"><i class="bi bi-arrow-left"></i> Quay lại</a>
    </div>
    <div class="mt-3">
      <div class="d-flex justify-content-between small mb-1">
        <span>Sĩ số (không tính đăng ký đã hủy)</span><strong><?= $enrolled ?>/<?= (int) $class['max_students'] ?></strong>
      </div>
      <div class="progress" style="height:8px">
        <div class="progress-bar<?= $enrolled >= (int) $class['max_students'] ? ' bg-danger' : '' ?>" style="width:<?= $percent ?>%"></div>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>#</th><th>Mã HV</th><th>Họ tên</th><th>Điện thoại</th><th>Email</th><th>Ngày đăng ký</th><th>Đăng ký</th><th>Học phí</th></tr>
      </thead>
      <tbody>
        <?php if (!$students): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Lớp chưa có học viên đăng ký.</td></tr>
        <?php endif; ?>
        <?php foreach ($students as $i => $s):
            [$eLabel, $eClass] = $enrollLabels[$s['enroll_status']] ?? [$s['enroll_status'], 'bg-light text-dark'];
            $tp = $tuitionLabels[$s['tuition_status'] ?? ''] ?? null; ?>
          <tr<?= $s['enroll_status'] === 'cancelled' ? ' class="text-muted"' : '' ?>>
            <td><?= $i + 1 ?></td>
            <td class="fw-semibold"><?= e($s['student_code']) ?></td>
            <td><?= e($s['full_name']) ?></td>
            <td class="text-nowrap"><?= e($s['phone']) ?></td>
            <td><?= e($s['email']) ?></td>
            <td class="text-nowrap"><?= e(format_datetime($s['enrolled_at'])) ?></td>
            <td><span class="badge <?= e($eClass) ?>"><?= e($eLabel) ?></span></td>
            <td><?= $tp ? '<span class="badge ' . e($tp[1]) . '">' . e($tp[0]) . '</span>' : '<span class="text-muted">-</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
