<?php
// TRANG CHỦ CÔNG KHAI: giới thiệu trung tâm và các khóa học. Ai cũng xem được, không cần đăng nhập.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/public_helpers.php';

$courses  = public_open_courses();
$teachers = db()->query("SELECT full_name, specialty FROM teachers WHERE status = 'active' ORDER BY id ASC LIMIT 6")->fetchAll();
$stats = [
    ['bi-journal-bookmark', (int) count($courses), 'Khóa học đang tuyển sinh'],
    ['bi-people',           (int) db_scalar("SELECT COUNT(*) FROM students WHERE status = 'active'"), 'Học viên đang theo học'],
    ['bi-person-workspace', (int) db_scalar("SELECT COUNT(*) FROM teachers WHERE status = 'active'"), 'Giáo viên tận tâm'],
    ['bi-door-open',        (int) db_scalar("SELECT COUNT(*) FROM classes WHERE status = 'open'"), 'Lớp sắp khai giảng'],
];

$pageTitle = 'Trang chủ';
$activeNav = 'home';
require ROOT_PATH . '/includes/public_header.php';
?>
<!-- ===== Banner đầu trang ===== -->
<header class="hero">
  <div class="container py-5">
    <div class="row align-items-center g-4 py-lg-4">
      <div class="col-lg-7">
        <span class="badge rounded-pill text-bg-warning mb-3"><i class="bi bi-stars"></i> Đang nhận đăng ký khóa mới</span>
        <h1 class="display-5 fw-bold mb-3">Học ngoại ngữ đúng lộ trình,<br>tự tin giao tiếp và đạt chứng chỉ</h1>
        <p class="lead opacity-90 mb-4">Lớp nhỏ, giáo viên tận tâm, theo dõi điểm số - chuyên cần - học phí ngay trên website. Đăng ký tài khoản chỉ mất 1 phút.</p>
        <div class="d-flex flex-wrap gap-2">
          <a href="#khoa-hoc" class="btn btn-warning btn-lg fw-semibold px-4"><i class="bi bi-search"></i> Xem khóa học</a>
          <?php if (empty($_SESSION['user_id'])): ?>
            <a href="<?= e(url('register.php')) ?>" class="btn btn-outline-light btn-lg px-4"><i class="bi bi-person-plus"></i> Đăng ký học viên</a>
          <?php else: ?>
            <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-outline-light btn-lg px-4"><i class="bi bi-speedometer2"></i> Vào hệ thống</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-lg-5 d-none d-lg-block">
        <div class="hero-art text-center"><i class="bi bi-translate"></i></div>
      </div>
    </div>
  </div>
</header>

<!-- ===== Số liệu nhanh ===== -->
<section class="container stats-strip">
  <div class="row g-3">
    <?php foreach ($stats as [$icon, $num, $label]): ?>
      <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100 text-center">
          <div class="card-body py-3">
            <i class="bi <?= e($icon) ?> fs-2 text-primary"></i>
            <div class="fs-3 fw-bold lh-1 mt-1"><?= $num ?></div>
            <div class="small text-muted"><?= e($label) ?></div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ===== Danh sách khóa học ===== -->
<section id="khoa-hoc" class="container section-pad">
  <div class="text-center mb-4">
    <h2 class="fw-bold section-title">Khóa học nổi bật</h2>
    <p class="text-muted mb-0">Chọn khóa học phù hợp với mục tiêu của bạn</p>
  </div>
  <?php if (!$courses): ?>
    <div class="alert alert-info text-center">Hiện chưa có khóa học nào đang tuyển sinh. Vui lòng quay lại sau.</div>
  <?php endif; ?>
  <div class="row g-4">
    <?php foreach ($courses as $c): [$icon, $theme] = course_theme($c['name']); ?>
      <div class="col-md-6 col-xl-4">
        <div class="card course-card h-100 border-0 shadow-sm">
          <div class="course-cover <?= e($theme) ?>">
            <i class="bi <?= e($icon) ?>"></i>
            <span class="badge text-bg-light course-level"><?= e($c['level']) ?></span>
          </div>
          <div class="card-body d-flex flex-column">
            <div class="small text-muted"><?= e($c['course_code']) ?></div>
            <h5 class="card-title fw-bold"><?= e($c['name']) ?></h5>
            <p class="card-text text-muted small flex-grow-1"><?= e(mb_strimwidth((string) $c['description'], 0, 110, '…')) ?></p>
            <ul class="list-unstyled small mb-3">
              <li><i class="bi bi-clock text-primary"></i> Thời lượng: <strong><?= (int) $c['duration_hours'] ?> giờ</strong></li>
              <li><i class="bi bi-calendar-event text-primary"></i> Khai giảng gần nhất:
                <strong><?= $c['next_start'] ? e(format_date($c['next_start'])) : 'Sẽ thông báo' ?></strong></li>
              <li><i class="bi bi-door-open text-primary"></i> <?= (int) $c['open_classes'] > 0 ? (int) $c['open_classes'] . ' lớp đang nhận đăng ký' : 'Sắp mở lớp mới' ?></li>
            </ul>
            <div class="d-flex align-items-center justify-content-between">
              <div class="course-price"><?= e(format_money($c['tuition_fee'])) ?></div>
              <a href="<?= e(url('course.php?id=' . (int) $c['id'])) ?>" class="btn btn-primary btn-sm">Xem chi tiết <i class="bi bi-arrow-right"></i></a>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ===== Vì sao chọn ===== -->
<section class="why-us section-pad">
  <div class="container">
    <div class="text-center mb-4">
      <h2 class="fw-bold section-title">Vì sao chọn chúng tôi?</h2>
    </div>
    <div class="row g-4">
      <?php foreach ([
        ['bi-people-fill', 'Lớp học nhỏ', 'Sĩ số giới hạn theo từng lớp để giáo viên theo sát từng học viên.'],
        ['bi-graph-up-arrow', 'Theo dõi tiến độ', 'Xem lịch học, điểm số và kết quả học tập của bạn mọi lúc trên website.'],
        ['bi-receipt', 'Học phí minh bạch', 'Mỗi lần đóng tiền đều có biên lai; xem rõ đã đóng và còn nợ bao nhiêu.'],
        ['bi-shield-check', 'Đăng ký dễ dàng', 'Tạo tài khoản và chọn lớp ngay trên website, không cần đến trung tâm.'],
      ] as [$icon, $title, $text]): ?>
        <div class="col-sm-6 col-lg-3">
          <div class="card feature-card h-100 border-0 shadow-sm text-center">
            <div class="card-body p-4">
              <div class="why-icon mx-auto mb-3"><i class="bi <?= e($icon) ?>"></i></div>
              <h6 class="fw-bold"><?= e($title) ?></h6>
              <p class="small text-muted mb-0"><?= e($text) ?></p>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===== Giảng viên ===== -->
<?php if ($teachers): ?>
<section id="giang-vien" class="container section-pad">
  <div class="text-center mb-4">
    <h2 class="fw-bold section-title">Đội ngũ giảng viên</h2>
    <p class="text-muted mb-0">Giáo viên giàu kinh nghiệm, phụ trách từng chuyên môn</p>
  </div>
  <div class="row g-3 justify-content-center">
    <?php foreach ($teachers as $t): ?>
      <div class="col-sm-6 col-lg-4">
        <div class="card teacher-card border-0 shadow-sm h-100">
          <div class="card-body p-4 d-flex align-items-center gap-3">
            <div class="avatar-circle"><?= e(mb_strtoupper(mb_substr(trim((string) preg_replace('/^.*\s/u', '', $t['full_name'])), 0, 1))) ?></div>
            <div>
              <div class="fw-semibold"><?= e($t['full_name']) ?></div>
              <div class="small text-muted"><?= e($t['specialty']) ?></div>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ===== Quy trình đăng ký ===== -->
<section id="quy-trinh" class="container section-pad">
  <div class="text-center mb-4">
    <h2 class="fw-bold section-title">Đăng ký học chỉ 3 bước</h2>
  </div>
  <div class="row g-4">
    <?php foreach ([
      ['1', 'Tạo tài khoản', 'Điền thông tin cá nhân ở trang Đăng ký học viên.'],
      ['2', 'Chọn lớp học', 'Chọn lớp đang nhận đăng ký, hệ thống tự kiểm tra chỗ trống và trùng lịch.'],
      ['3', 'Đóng học phí', 'Đến trung tâm đóng học phí, nhận biên lai và bắt đầu học khi lớp khai giảng.'],
    ] as [$n, $title, $text]): ?>
      <div class="col-md-4">
        <div class="card step-card h-100 border-0 shadow-sm">
          <div class="card-body p-4 text-center">
            <div class="step-num"><?= e($n) ?></div>
            <h6 class="fw-bold mb-2"><?= e($title) ?></h6>
            <p class="small text-muted mb-0"><?= e($text) ?></p>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="text-center mt-4">
    <?php if (empty($_SESSION['user_id'])): ?>
      <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-lg px-5"><i class="bi bi-person-plus"></i> Đăng ký ngay</a>
      <div class="small text-muted mt-2">Đã có tài khoản? <a href="<?= e(url('login.php')) ?>">Đăng nhập</a></div>
    <?php else: ?>
      <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-primary btn-lg px-5"><i class="bi bi-speedometer2"></i> Vào hệ thống</a>
    <?php endif; ?>
  </div>
</section>
<?php require ROOT_PATH . '/includes/public_footer.php'; ?>
