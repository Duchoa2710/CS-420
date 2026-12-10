<?php
// 4.7 Đăng ký khóa học - Chi tiết khóa học và lớp học (cho Học viên).
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../classes/_helpers.php';   // dùng lại class_status_badge()
$me = require_role([ROLE_STUDENT]);

$student   = get_student_profile();
$studentId = $student ? (int) $student['id'] : 0;

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.max_students, k.start_date, k.end_date, k.status,
            c.course_code, c.name AS course_name, c.level, c.duration_hours, c.tuition_fee, c.description,
            t.full_name AS teacher_name, t.specialty, r.room_code,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status <> 'cancelled') AS enrolled
       FROM classes k
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = k.teacher_id
       LEFT JOIN classrooms r ON r.id = k.classroom_id
      WHERE k.id = ?"
);
$stmt->execute([$id]);
$class = $stmt->fetch();
if (!$class) {
    set_flash('danger', 'Không tìm thấy lớp học.');
    redirect('modules/enrollments/register.php');
}

$stmt = db()->prepare(
    'SELECT s.study_date, s.start_time, s.end_time, r.room_code
       FROM schedules s JOIN classrooms r ON r.id = s.classroom_id
      WHERE s.class_id = ? ORDER BY s.study_date, s.start_time LIMIT 40'
);
$stmt->execute([$id]);
$sessions = $stmt->fetchAll();

$stmt = db()->prepare('SELECT status FROM enrollments WHERE student_id = ? AND class_id = ?');
$stmt->execute([$studentId, $id]);
$myStatus = $stmt->fetchColumn();
$myStatus = $myStatus === false ? null : $myStatus;

$ready   = $student && $student['status'] === 'active';
$blocker = $ready ? register_blocker($studentId, $id) : 'Hồ sơ học viên chưa sẵn sàng để đăng ký. Vui lòng liên hệ Giáo vụ.';
$left    = (int) $class['max_students'] - (int) $class['enrolled'];

$pageTitle = 'Chi tiết lớp ' . $class['class_code'];
require ROOT_PATH . '/includes/header.php';
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <h5><?= e($class['course_name']) ?></h5>
          <span class="badge bg-primary-subtle text-primary-emphasis"><?= e($class['level']) ?></span>
        </div>
        <p class="text-muted"><?= $class['description'] ? nl2br(e($class['description'])) : 'Chưa có mô tả.' ?></p>
        <table class="table table-sm table-borderless mb-0">
          <tr><th class="w-25">Lớp</th><td><?= e($class['class_code']) ?> - <?= e($class['name']) ?> <?= class_status_badge($class['status']) ?></td></tr>
          <tr><th>Giáo viên</th><td><?= e($class['teacher_name']) ?> <span class="text-muted">(<?= e($class['specialty']) ?>)</span></td></tr>
          <tr><th>Thời gian</th><td><?= e(format_date($class['start_date'])) ?> - <?= e(format_date($class['end_date'])) ?> (<?= (int) $class['duration_hours'] ?> giờ)</td></tr>
          <tr><th>Phòng chính</th><td><?= $class['room_code'] ? e($class['room_code']) : 'Chưa xếp' ?></td></tr>
          <tr><th>Học phí</th><td><strong><?= e(format_money($class['tuition_fee'])) ?></strong></td></tr>
          <tr><th>Sĩ số</th><td><?= (int) $class['enrolled'] ?>/<?= (int) $class['max_students'] ?> <?= $left > 0 ? '(còn ' . $left . ' chỗ)' : '<span class="text-danger">(đã đủ)</span>' ?></td></tr>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar3 text-primary"></i> Lịch học dự kiến</div>
      <ul class="list-group list-group-flush">
        <?php if (!$sessions): ?><li class="list-group-item text-muted">Chưa có lịch học.</li><?php endif; ?>
        <?php foreach ($sessions as $s): ?>
          <li class="list-group-item d-flex justify-content-between small">
            <span><?= e(format_date($s['study_date'])) ?></span>
            <span><?= e(substr($s['start_time'], 0, 5)) ?> - <?= e(substr($s['end_time'], 0, 5)) ?> | <?= e($s['room_code']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm mt-3">
  <div class="card-body d-flex flex-wrap align-items-center gap-3">
    <?php if ($myStatus !== null && $myStatus !== 'cancelled'): ?>
      <div>Trạng thái đăng ký của bạn: <?= enrollment_badge($myStatus) ?></div>
      <a href="<?= e(url('modules/enrollments/my.php')) ?>" class="btn btn-outline-primary btn-sm ms-auto">Xem khóa học đã đăng ký</a>
    <?php else: ?>
      <?php if ($blocker !== null): ?><div class="text-danger-emphasis"><i class="bi bi-info-circle"></i> <?= e($blocker) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('modules/enrollments/action.php')) ?>" class="ms-auto">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="register">
        <input type="hidden" name="class_id" value="<?= (int) $class['id'] ?>">
        <input type="hidden" name="from" value="detail">
        <button type="submit" class="btn btn-primary"<?= $blocker !== null ? ' disabled' : '' ?>
                data-confirm="Đăng ký lớp <?= e($class['class_code']) ?> với học phí <?= e(format_money($class['tuition_fee'])) ?>?"><i class="bi bi-journal-plus"></i> Đăng ký lớp này</button>
      </form>
    <?php endif; ?>
    <a href="<?= e(url('modules/enrollments/register.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Quay lại</a>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php';
