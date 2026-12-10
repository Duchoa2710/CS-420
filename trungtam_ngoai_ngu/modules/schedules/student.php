<?php
// 4.8 Quản lý lịch học - Học viên xem lịch học cá nhân (các lớp đã đăng ký). Chỉ Học viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../classes/_helpers.php';
$me = require_role([ROLE_STUDENT]);

const STUDENT_SCHEDULES_PER_PAGE = 15;

$studentId = current_student_id();   // lấy từ tài khoản đăng nhập, không nhận từ URL
$when = (string) ($_GET['when'] ?? 'upcoming');
if (!in_array($when, ['upcoming', 'week', 'past', 'all'], true)) {
    $when = 'upcoming';
}
[$from, $to] = schedule_period_range($when);
$params = [$studentId ?? 0, $from, $from, $to, $to];

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM schedules s
       JOIN enrollments e ON e.class_id = s.class_id AND e.student_id = ? AND e.status <> 'cancelled'
      WHERE (? = '' OR s.study_date >= ?) AND (? = '' OR s.study_date <= ?)",
    $params
);
[$page, $pages, $offset] = paginate($total, STUDENT_SCHEDULES_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = STUDENT_SCHEDULES_PER_PAGE;

$stmt = db()->prepare(
    "SELECT s.study_date, s.start_time, s.end_time, s.note, k.class_code, k.name AS class_name,
            c.name AS course_name, t.full_name AS teacher_name, r.room_code, r.name AS room_name,
            k.delivery_mode, k.meeting_url, k.meeting_info
       FROM schedules s
       JOIN enrollments e ON e.class_id = s.class_id AND e.student_id = ? AND e.status <> 'cancelled'
       JOIN classes k ON k.id = s.class_id
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = s.teacher_id
       JOIN classrooms r ON r.id = s.classroom_id
      WHERE (? = '' OR s.study_date >= ?) AND (? = '' OR s.study_date <= ?)
      ORDER BY s.study_date ASC, s.start_time ASC, s.id ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$today = date('Y-m-d');

$pageTitle = 'Lịch học của tôi';
require ROOT_PATH . '/includes/header.php';
?>
<?php if ($studentId === null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ học viên nên chưa có lịch học. Vui lòng liên hệ Giáo vụ hoặc Quản trị viên.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="d-flex flex-wrap gap-2 align-items-end">
      <div>
        <label class="form-label small mb-1" for="when">Hiển thị</label>
        <select class="form-select" id="when" name="when" onchange="this.form.submit()">
          <?php foreach (['upcoming' => 'Sắp tới (từ hôm nay)', 'week' => 'Tuần này', 'past' => 'Đã qua', 'all' => 'Tất cả'] as $val => $label): ?>
            <option value="<?= e($val) ?>"<?= $when === $val ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <noscript><button class="btn btn-primary" type="submit">Lọc</button></noscript>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Ngày</th><th>Thứ</th><th>Giờ học</th><th>Lớp</th><th>Khóa học</th><th>Giáo viên</th><th>Phòng</th><th>Ghi chú</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Không có buổi học nào trong khoảng thời gian này.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $s): ?>
          <tr<?= $s['study_date'] === $today ? ' class="table-warning"' : '' ?>>
            <td class="text-nowrap fw-semibold"><?= e(format_date($s['study_date'])) ?><?= $s['study_date'] === $today ? ' <span class="badge bg-warning text-dark">Hôm nay</span>' : '' ?></td>
            <td><?= e(weekday_label($s['study_date'])) ?></td>
            <td class="text-nowrap"><?= e(format_time($s['start_time'])) ?> - <?= e(format_time($s['end_time'])) ?></td>
            <td><?= e($s['class_code']) ?><div class="small text-muted"><?= e($s['class_name']) ?></div></td>
            <td><?= e($s['course_name']) ?></td>
            <td><?= e($s['teacher_name']) ?></td>
            <td>
              <?php if ($s['delivery_mode'] === 'online'): ?>
                <?= delivery_badge('online') ?>
                <?php if ($s['study_date'] >= $today): ?><div class="mt-1"><?= meeting_join_button('online', $s['meeting_url']) ?></div><?php endif; ?>
                <?php if ($s['meeting_info']): ?><div class="small text-muted"><?= e($s['meeting_info']) ?></div><?php endif; ?>
              <?php else: ?>
                <?= e($s['room_code']) ?><div class="small text-muted"><?= e($s['room_name']) ?></div>
              <?php endif; ?>
            </td>
            <td class="small text-muted"><?= e($s['note'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> buổi học</small>
    <?= render_pagination($page, $pages, ['when' => $when]) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
