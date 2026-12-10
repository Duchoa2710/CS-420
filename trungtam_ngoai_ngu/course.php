<?php
// CHI TIẾT KHÓA HỌC (công khai): mô tả, học phí, các lớp đang nhận đăng ký và nút đăng ký.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/public_helpers.php';

$id = (int) ($_GET['id'] ?? 0);
$found = $id > 0 ? public_open_courses($id) : [];
if (!$found) {
    set_flash('warning', 'Không tìm thấy khóa học hoặc khóa học đang tạm dừng tuyển sinh.');
    redirect('index.php#khoa-hoc');
}
$course = $found[0];
[$icon, $theme] = course_theme($course['name']);

$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.max_students, k.start_date, k.end_date,
            t.full_name AS teacher_name, r.name AS room_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status <> 'cancelled') AS enrolled
       FROM classes k
       JOIN teachers t ON t.id = k.teacher_id
       LEFT JOIN classrooms r ON r.id = k.classroom_id
      WHERE k.course_id = ? AND k.status = 'open'
      ORDER BY k.start_date ASC, k.id ASC"
);
$stmt->execute([$id]);
$classes = $stmt->fetchAll();

// Lịch học mẫu của từng lớp (ví dụ "Thứ Bảy 09:00-11:00")
$slotStmt = db()->prepare('SELECT DISTINCT study_date, start_time, end_time FROM schedules WHERE class_id = ? ORDER BY study_date ASC LIMIT 6');
foreach ($classes as &$k) {
    $slotStmt->execute([$k['id']]);
    $slots = [];
    foreach ($slotStmt->fetchAll() as $s) {
        $label = weekday_label($s['study_date']) . ' ' . format_time($s['start_time']) . '-' . format_time($s['end_time']);
        $slots[$label] = true;
    }
    $k['slots'] = array_keys($slots);
}
unset($k);

$role = null;
if (!empty($_SESSION['user_id'])) {
    $role = db_scalar('SELECT r.code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [(int) $_SESSION['user_id']]);
}

$flashes   = get_flashes();
$pageTitle = $course['name'];
$activeNav = 'courses';
require ROOT_PATH . '/includes/public_header.php';
?>
<header class="hero hero-sm <?= e($theme) ?>-bg">
  <div class="container py-4">
    <nav aria-label="breadcrumb"><ol class="breadcrumb breadcrumb-light mb-2">
      <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
      <li class="breadcrumb-item"><a href="<?= e(url('index.php#khoa-hoc')) ?>">Khóa học</a></li>
      <li class="breadcrumb-item active" aria-current="page"><?= e($course['course_code']) ?></li>
    </ol></nav>
    <div class="d-flex align-items-center gap-3">
      <div class="hero-icon"><i class="bi <?= e($icon) ?>"></i></div>
      <div>
        <h1 class="h2 fw-bold mb-1"><?= e($course['name']) ?></h1>
        <span class="badge text-bg-light"><?= e($course['level']) ?></span>
        <span class="badge text-bg-warning"><?= e($course['course_code']) ?></span>
      </div>
    </div>
  </div>
</header>

<div class="container mt-4">
  <?php foreach ($flashes as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?> py-2"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
          <h5 class="fw-bold"><i class="bi bi-info-circle text-primary"></i> Giới thiệu khóa học</h5>
          <p class="mb-0" style="white-space: pre-line"><?= e($course['description'] !== null && $course['description'] !== '' ? $course['description'] : 'Thông tin chi tiết sẽ được cập nhật.') ?></p>
        </div>
      </div>

      <h5 class="fw-bold mb-3"><i class="bi bi-door-open text-primary"></i> Các lớp đang nhận đăng ký</h5>
      <?php if (!$classes): ?>
        <div class="alert alert-info">Khóa học này hiện chưa có lớp nào mở đăng ký. Vui lòng quay lại sau.</div>
      <?php endif; ?>
      <?php foreach ($classes as $k):
        $left = max(0, (int) $k['max_students'] - (int) $k['enrolled']); ?>
        <div class="card border-0 shadow-sm mb-3 class-card">
          <div class="card-body">
            <div class="row g-3 align-items-center">
              <div class="col-md-8">
                <div class="fw-bold"><?= e($k['name']) ?> <span class="badge text-bg-secondary"><?= e($k['class_code']) ?></span></div>
                <ul class="list-unstyled small text-muted mb-0 mt-2">
                  <li><i class="bi bi-calendar-event"></i> Khai giảng <strong><?= e(format_date($k['start_date'])) ?></strong> - kết thúc <?= e(format_date($k['end_date'])) ?></li>
                  <li><i class="bi bi-person-workspace"></i> Giáo viên: <?= e($k['teacher_name']) ?></li>
                  <?php if ($k['room_name']): ?><li><i class="bi bi-geo-alt"></i> Phòng học: <?= e($k['room_name']) ?></li><?php endif; ?>
                  <?php if ($k['slots']): ?><li><i class="bi bi-clock"></i> Lịch học: <?= e(implode('; ', $k['slots'])) ?></li><?php endif; ?>
                </ul>
              </div>
              <div class="col-md-4 text-md-end">
                <?php if ($left > 0): ?>
                  <div class="small mb-2"><span class="badge text-bg-success">Còn <?= $left ?>/<?= (int) $k['max_students'] ?> chỗ</span></div>
                  <?php if ($role === ROLE_STUDENT): ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('modules/enrollments/register.php?q=' . urlencode($k['class_code']))) ?>"><i class="bi bi-pencil-square"></i> Đăng ký lớp này</a>
                  <?php elseif ($role === null): ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('register.php?course=' . (int) $course['id'])) ?>"><i class="bi bi-pencil-square"></i> Đăng ký học</a>
                  <?php else: ?>
                    <span class="small text-muted">Chỉ tài khoản học viên mới đăng ký lớp</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge text-bg-danger">Đã đủ sĩ số</span>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="col-lg-4">
      <div class="card border-0 shadow-sm sticky-side">
        <div class="card-body">
          <div class="text-muted small">Học phí trọn khóa</div>
          <div class="course-price fs-3 mb-3"><?= e(format_money($course['tuition_fee'])) ?></div>
          <ul class="list-unstyled mb-3">
            <li class="mb-2"><i class="bi bi-clock text-primary"></i> Thời lượng: <strong><?= (int) $course['duration_hours'] ?> giờ</strong></li>
            <li class="mb-2"><i class="bi bi-bar-chart text-primary"></i> Trình độ: <strong><?= e($course['level']) ?></strong></li>
            <li class="mb-2"><i class="bi bi-calendar-event text-primary"></i> Khai giảng gần nhất: <strong><?= $course['next_start'] ? e(format_date($course['next_start'])) : 'Sẽ thông báo' ?></strong></li>
            <li><i class="bi bi-door-open text-primary"></i> <?= (int) $course['open_classes'] ?> lớp đang mở</li>
          </ul>
          <?php if ($role === null): ?>
            <a class="btn btn-warning w-100 fw-semibold mb-2" href="<?= e(url('register.php?course=' . (int) $course['id'])) ?>"><i class="bi bi-person-plus"></i> Đăng ký học ngay</a>
            <a class="btn btn-outline-primary w-100" href="<?= e(url('login.php')) ?>">Đã có tài khoản? Đăng nhập</a>
          <?php elseif ($role === ROLE_STUDENT): ?>
            <a class="btn btn-warning w-100 fw-semibold" href="<?= e(url('modules/enrollments/register.php?q=' . urlencode($course['name']))) ?>"><i class="bi bi-pencil-square"></i> Chọn lớp để đăng ký</a>
          <?php else: ?>
            <a class="btn btn-outline-primary w-100" href="<?= e(url('dashboard.php')) ?>">Vào hệ thống</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/public_footer.php'; ?>
