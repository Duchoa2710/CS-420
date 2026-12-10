<?php
// Giáo viên xem các lớp được phân công. Chỉ Giáo viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_TEACHER]);

$teacherId = current_teacher_id();   // lấy từ tài khoản đăng nhập, không nhận từ URL

$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.status, k.start_date, k.end_date, k.max_students, k.delivery_mode, k.meeting_url,
            c.name AS course_name, r.room_code,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status <> 'cancelled') AS enrolled,
            (SELECT MIN(s.study_date) FROM schedules s WHERE s.class_id = k.id AND s.study_date >= ?) AS next_session
       FROM classes k
       JOIN courses c ON c.id = k.course_id
       LEFT JOIN classrooms r ON r.id = k.classroom_id
      WHERE k.teacher_id = ?
      ORDER BY CASE k.status WHEN 'ongoing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, k.start_date DESC, k.id DESC"
);
$stmt->execute([date('Y-m-d'), $teacherId ?? 0]);
$classes = $stmt->fetchAll();
$hasAttendance = is_file(ROOT_PATH . '/modules/attendance/index.php');   // nút Điểm danh chỉ hiện khi chức năng đã có

$pageTitle = 'Lớp được phân công';
require ROOT_PATH . '/includes/header.php';
?>
<?php if ($teacherId === null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ giáo viên nên chưa có lớp được phân công. Vui lòng liên hệ Quản trị viên.</div>
<?php endif; ?>

<?php if (!$classes && $teacherId !== null): ?>
  <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">Bạn chưa được phân công lớp nào.</div></div>
<?php endif; ?>

<div class="row g-3">
  <?php foreach ($classes as $k): $percent = min(100, (int) round((int) $k['enrolled'] * 100 / max(1, (int) $k['max_students']))); ?>
    <div class="col-md-6 col-xl-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start mb-1">
            <h6 class="mb-0"><?= e($k['class_code']) ?> - <?= e($k['name']) ?></h6>
            <?= class_status_badge($k['status']) ?>
          </div>
          <div class="text-muted small mb-2"><?= e($k['course_name']) ?></div>
          <ul class="list-unstyled small mb-3">
            <li><i class="bi bi-calendar-range text-primary"></i> <?= e(format_date($k['start_date'])) ?> - <?= e(format_date($k['end_date'])) ?></li>
            <li><i class="bi bi-door-open text-primary"></i> Hình thức: <?= delivery_badge($k['delivery_mode']) ?><?= $k['delivery_mode'] === 'online' ? '' : ' - phòng ' . ($k['room_code'] ? e($k['room_code']) : 'chưa xếp') ?></li>
            <li><i class="bi bi-calendar-event text-primary"></i> Buổi học tới: <?= $k['next_session'] ? e(format_date($k['next_session'])) . ' (' . e(weekday_label($k['next_session'])) . ')' : '<span class="text-muted">chưa có</span>' ?></li>
          </ul>
          <div class="d-flex justify-content-between small mb-1"><span>Sĩ số</span><strong><?= (int) $k['enrolled'] ?>/<?= (int) $k['max_students'] ?></strong></div>
          <div class="progress" style="height:6px"><div class="progress-bar" style="width:<?= $percent ?>%"></div></div>
        </div>
        <div class="card-footer bg-white d-flex flex-wrap gap-2">
          <?php if ($k['status'] === 'open'): ?>
            <span class="small text-muted align-self-center">Lớp chưa khai giảng</span>
          <?php else: ?>
            <a href="<?= e(url('modules/grades/class.php?id=' . (int) $k['id'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-pencil-square"></i> <?= $k['status'] === 'ongoing' ? 'Nhập điểm' : 'Xem điểm' ?></a>
            <?php if ($hasAttendance): ?>
              <a href="<?= e(url('modules/attendance/index.php?class=' . (int) $k['id'])) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-clipboard-check"></i> Điểm danh</a>
            <?php endif; ?>
          <?php endif; ?>
          <?php if (is_file(ROOT_PATH . '/modules/materials/class.php')): ?>
            <a href="<?= e(url('modules/materials/class.php?id=' . (int) $k['id'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-folder2-open"></i> Tài liệu</a>
          <?php endif; ?>
          <?php if ($k['status'] !== 'closed'): ?><?= meeting_join_button($k['delivery_mode'], $k['meeting_url']) ?><?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
