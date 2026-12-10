<?php
// Trang chủ sau khi đăng nhập. Nội dung thay đổi theo vai trò.
// Biểu đồ đơn giản cho Admin/Giáo vụ/Kế toán; báo cáo chi tiết nằm ở chức năng Báo cáo thống kê.
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$role = $user['role'];

// ----- Các thẻ thống kê: [nhãn, giá trị, icon, màu] -----
$cards = [];
if (in_array($role, [ROLE_ADMIN, ROLE_ACADEMIC], true)) {
    $cards[] = ['Học viên đang học', (int) db_scalar("SELECT COUNT(*) FROM students WHERE status = 'active'"), 'bi-people', 'primary'];
    $cards[] = ['Giáo viên', (int) db_scalar("SELECT COUNT(*) FROM teachers WHERE status = 'active'"), 'bi-person-workspace', 'info'];
    $cards[] = ['Khóa học đang mở', (int) db_scalar("SELECT COUNT(*) FROM courses WHERE status = 'open'"), 'bi-journal-bookmark', 'success'];
    $cards[] = ['Lớp đang hoạt động', (int) db_scalar("SELECT COUNT(*) FROM classes WHERE status IN ('open','ongoing')"), 'bi-easel', 'warning'];
} elseif ($role === ROLE_ACCOUNTANT) {
    $cards[] = ['Tổng đã thu', format_money(db_scalar('SELECT COALESCE(SUM(amount_paid), 0) FROM tuition_payments')), 'bi-cash-coin', 'success'];
    $cards[] = ['Còn phải thu', format_money(db_scalar('SELECT COALESCE(SUM(amount_due - amount_paid), 0) FROM tuition_payments')), 'bi-hourglass-split', 'warning'];
    $cards[] = ['Chưa đóng đủ', (int) db_scalar("SELECT COUNT(*) FROM tuition_payments WHERE status <> 'paid'"), 'bi-exclamation-circle', 'danger'];
    $cards[] = ['Biên lai đã lập', (int) db_scalar('SELECT COUNT(*) FROM payment_receipts'), 'bi-receipt', 'primary'];
} elseif ($role === ROLE_TEACHER) {
    $tid = current_teacher_id() ?? 0;
    $cards[] = ['Lớp được phân công', (int) db_scalar("SELECT COUNT(*) FROM classes WHERE teacher_id = ? AND status <> 'closed'", [$tid]), 'bi-easel2', 'primary'];
    $cards[] = ['Buổi dạy sắp tới', (int) db_scalar('SELECT COUNT(*) FROM schedules WHERE teacher_id = ? AND study_date >= CURDATE()', [$tid]), 'bi-calendar-week', 'success'];
    $cards[] = ['Học viên đang dạy', (int) db_scalar("SELECT COUNT(*) FROM enrollments e JOIN classes c ON c.id = e.class_id WHERE c.teacher_id = ? AND e.status IN ('registered','studying')", [$tid]), 'bi-people', 'info'];
} elseif ($role === ROLE_STUDENT) {
    $sid = current_student_id() ?? 0;
    $cards[] = ['Khóa học đã đăng ký', (int) db_scalar("SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND status <> 'cancelled'", [$sid]), 'bi-journal-check', 'primary'];
    $cards[] = ['Buổi học sắp tới', (int) db_scalar("SELECT COUNT(*) FROM schedules s JOIN enrollments e ON e.class_id = s.class_id WHERE e.student_id = ? AND e.status <> 'cancelled' AND s.study_date >= CURDATE()", [$sid]), 'bi-calendar-check', 'success'];
}

// ----- Thông báo gần đây theo đối tượng được xem -----
if ($role === ROLE_TEACHER) {
    $targets = ['all', 'teacher'];
} elseif ($role === ROLE_STUDENT) {
    $targets = ['all', 'student'];
} else {
    $targets = ['all', 'teacher', 'student'];   // nhân viên thấy tất cả
}
$in = implode(',', array_fill(0, count($targets), '?'));
$stmt = db()->prepare("SELECT title, category, created_at FROM notifications WHERE target IN ($in) ORDER BY created_at DESC, id DESC LIMIT 5");
$stmt->execute($targets);
$notices = $stmt->fetchAll();

// ----- Hoạt động gần đây (chỉ Admin và Giáo vụ) -----
$logs = [];
if (in_array($role, [ROLE_ADMIN, ROLE_ACADEMIC], true)) {
    $logs = db()->query(
        'SELECT l.description, l.created_at, u.full_name
           FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
          ORDER BY l.created_at DESC, l.id DESC LIMIT 8'
    )->fetchAll();
}

// ----- Dữ liệu biểu đồ (lấy từ CSDL) -----
$chart = null;   // [tiêu đề, loại, nhãn, giá trị]
if (in_array($role, [ROLE_ADMIN, ROLE_ACADEMIC], true)) {
    $rows = db()->query(
        "SELECT c.name, COUNT(DISTINCT e.student_id) AS n
           FROM courses c
           LEFT JOIN classes k ON k.course_id = c.id
           LEFT JOIN enrollments e ON e.class_id = k.id AND e.status <> 'cancelled'
          GROUP BY c.id, c.name ORDER BY c.id"
    )->fetchAll();
    $chart = ['Số học viên theo khóa học', 'bar', array_column($rows, 'name'), array_map('intval', array_column($rows, 'n'))];
} elseif ($role === ROLE_ACCOUNTANT) {
    $paidSum = (int) db_scalar('SELECT COALESCE(SUM(amount_paid), 0) FROM tuition_payments');
    $dueSum  = (int) db_scalar('SELECT COALESCE(SUM(amount_due - amount_paid), 0) FROM tuition_payments');
    $chart = ['Học phí đã thu / còn phải thu (đ)', 'doughnut', ['Đã thu', 'Còn phải thu'], [$paidSum, $dueSum]];
}

$pageTitle = 'Tổng quan';
require __DIR__ . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-4 welcome-card">
  <div class="card-body">
    <h4 class="mb-1">Xin chào, <?= e($user['full_name']) ?>!</h4>
    <div class="text-muted">Bạn đang đăng nhập với vai trò <strong><?= e($user['role_name']) ?></strong>.</div>
  </div>
</div>

<?php if ($cards): ?>
<div class="row g-3 mb-4">
  <?php foreach ($cards as [$label, $value, $icon, $color]): ?>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="card border-0 shadow-sm stat-card h-100">
        <div class="card-body d-flex align-items-center">
          <div class="stat-icon bg-<?= e($color) ?>-subtle text-<?= e($color) ?>"><i class="bi <?= e($icon) ?>"></i></div>
          <div class="ms-3">
            <div class="stat-value"><?= e($value) ?></div>
            <div class="text-muted small"><?= e($label) ?></div>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($chart && array_sum($chart[3]) > 0): ?>
<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-bar-chart-line text-primary"></i> <?= e($chart[0]) ?></div>
  <div class="card-body"><div style="position:relative;height:260px"><canvas id="dashChart"></canvas></div></div>
</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-<?= $logs ? '6' : '12' ?>">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-bell text-primary"></i> Thông báo gần đây</div>
      <ul class="list-group list-group-flush">
        <?php if (!$notices): ?>
          <li class="list-group-item text-muted">Chưa có thông báo nào.</li>
        <?php endif; ?>
        <?php foreach ($notices as $n): ?>
          <li class="list-group-item d-flex justify-content-between align-items-start">
            <div>
              <span class="badge bg-primary-subtle text-primary-emphasis me-1"><?= e(notification_category_label($n['category'])) ?></span>
              <?= e($n['title']) ?>
            </div>
            <small class="text-muted text-nowrap ms-2"><?= e(format_date($n['created_at'])) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <?php if ($logs): ?>
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history text-primary"></i> Hoạt động gần đây</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($logs as $l): ?>
          <li class="list-group-item d-flex justify-content-between align-items-start">
            <div><?= e($l['description']) ?><?= $l['full_name'] ? ' <span class="text-muted">- ' . e($l['full_name']) . '</span>' : '' ?></div>
            <small class="text-muted text-nowrap ms-2"><?= e(format_datetime($l['created_at'])) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php if ($chart && array_sum($chart[3]) > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
  if (!window.Chart) return;   // không có Internet thì bỏ qua biểu đồ, các số liệu khác vẫn hiển thị
  var isBar = <?= json_encode($chart[1] === 'bar') ?>;
  new Chart(document.getElementById('dashChart'), {
    type: <?= json_encode($chart[1]) ?>,
    data: { labels: <?= json_encode($chart[2], JSON_UNESCAPED_UNICODE) ?>,
            datasets: [{ data: <?= json_encode($chart[3]) ?>, backgroundColor: ['#1e5bb8', '#5b95e6', '#2e9e6b', '#f0a030', '#c0504d'], borderRadius: isBar ? 4 : 0 }] },
    options: { maintainAspectRatio: false,
               plugins: { legend: { display: !isBar, position: 'bottom' } },
               scales: isBar ? { y: { beginAtZero: true, ticks: { precision: 0 } } } : {} }
  });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
