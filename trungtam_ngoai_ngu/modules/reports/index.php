<?php
// 4.15 Báo cáo thống kê - Thẻ tổng quan, biểu đồ, lọc theo khoảng thời gian. Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN]);

[$from, $to, $errors] = report_read_range($_GET);
$r = report_build($from, $to);
// Giữ lại giá trị người dùng đã gõ trong ô ngày (kể cả khi sai) để họ sửa
$fromShow = is_string($_GET['from'] ?? null) ? $_GET['from'] : '';
$toShow   = is_string($_GET['to'] ?? null) ? $_GET['to'] : '';

$exportQuery = http_build_query(['from' => $from, 'to' => $to]);
$hasRevenue  = $r['revenue_series'] !== [];
$hasCourse   = array_sum(array_column($r['by_course'], 'student_count')) > 0;

// Dữ liệu cho biểu đồ
$revLabels = array_map(fn($x) => report_period_label($x['period']), $r['revenue_series']);
$revValues = array_map(fn($x) => (int) $x['total'], $r['revenue_series']);
$crsLabels = array_column($r['by_course'], 'name');
$crsValues = array_map('intval', array_column($r['by_course'], 'student_count'));

$cards = [
    ['Học viên đang học',     $r['students'],                    'bi-people',           'primary',   $r['students_new'] . ' học viên mới trong kỳ'],
    ['Giáo viên',             $r['teachers'],                    'bi-person-workspace', 'info',      ''],
    ['Khóa học',              $r['courses'],                     'bi-journal-bookmark', 'success',   $r['courses_open'] . ' khóa đang mở'],
    ['Lớp đang hoạt động',    $r['classes_active'],              'bi-easel',            'warning',   'Đang nhận đăng ký hoặc đang học'],
    ['Doanh thu học phí',     format_money($r['revenue']),       'bi-cash-coin',        'success',   $r['receipts'] . ' biên lai trong kỳ'],
    ['Lượt đăng ký trong kỳ', $r['enrollments'],                 'bi-card-checklist',   'primary',   'Không tính đăng ký đã hủy'],
    ['Học phí còn phải thu',  format_money($r['outstanding']),   'bi-hourglass-split',  'danger',    'Số liệu hiện tại, toàn hệ thống'],
];

$pageTitle = 'Báo cáo thống kê';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end" id="reportForm">
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="from">Từ ngày</label>
        <input type="date" class="form-control<?= isset($errors['from']) ? ' is-invalid' : '' ?>" id="from" name="from" value="<?= e($fromShow) ?>">
        <div class="invalid-feedback"><?= e($errors['from'] ?? '') ?></div>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="to">Đến ngày</label>
        <input type="date" class="form-control<?= isset($errors['to']) ? ' is-invalid' : '' ?>" id="to" name="to" value="<?= e($toShow) ?>">
        <div class="invalid-feedback"><?= e($errors['to'] ?? '') ?></div>
      </div>
      <div class="col-12 col-md-6 d-flex gap-2 flex-wrap">
        <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Xem báo cáo</button>
        <a href="<?= e(url('modules/reports/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/reports/export.php?' . $exportQuery)) ?>" class="btn btn-success ms-md-auto"><i class="bi bi-download"></i> Xuất CSV</a>
      </div>
    </form>
    <div class="small text-muted mt-2"><i class="bi bi-calendar-range"></i> Đang xem: <strong><?= e(report_range_text($from, $to)) ?></strong>
      <?php if ($errors): ?> <span class="text-danger">(khoảng ngày không hợp lệ nên chưa áp dụng bộ lọc)</span><?php endif; ?></div>
  </div>
</div>

<div class="row g-3 mb-3">
  <?php foreach ($cards as [$label, $value, $icon, $color, $sub]): ?>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="card border-0 shadow-sm stat-card h-100">
        <div class="card-body d-flex align-items-center">
          <div class="stat-icon bg-<?= e($color) ?>-subtle text-<?= e($color) ?>"><i class="bi <?= e($icon) ?>"></i></div>
          <div class="ms-3">
            <div class="stat-value"><?= e($value) ?></div>
            <div class="text-muted small"><?= e($label) ?></div>
            <?php if ($sub !== ''): ?><div class="text-muted" style="font-size:.75rem"><?= e($sub) ?></div><?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-bar-chart-line text-primary"></i> Doanh thu học phí theo <?= $r['revenue_unit'] === 'day' ? 'ngày' : 'tháng' ?></div>
      <div class="card-body">
        <?php if ($hasRevenue): ?>
          <div style="position:relative;height:280px"><canvas id="revenueChart"></canvas></div>
        <?php else: ?>
          <div class="text-center text-muted py-5">Không có khoản thu nào trong khoảng thời gian đã chọn.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-pie-chart text-primary"></i> Số học viên theo khóa học</div>
      <div class="card-body">
        <?php if ($hasCourse): ?>
          <div style="position:relative;height:280px"><canvas id="courseChart"></canvas></div>
        <?php else: ?>
          <div class="text-center text-muted py-5">Không có học viên đăng ký trong khoảng thời gian đã chọn.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-table text-primary"></i> Chi tiết học viên theo khóa học</div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead><tr><th>Mã khóa</th><th>Khóa học</th><th class="text-end">Số học viên</th></tr></thead>
          <tbody>
            <?php if (!$r['by_course']): ?><tr><td colspan="3" class="text-center text-muted py-3">Chưa có khóa học nào.</td></tr><?php endif; ?>
            <?php foreach ($r['by_course'] as $c): ?>
              <tr><td class="fw-semibold"><?= e($c['course_code']) ?></td><td><?= e($c['name']) ?></td><td class="text-end"><?= (int) $c['student_count'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr class="fw-semibold"><td colspan="2">Tổng lượt (một học viên học 2 khóa được tính ở cả hai khóa)</td><td class="text-end"><?= array_sum($crsValues) ?></td></tr></tfoot>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-easel text-primary"></i> Lớp học theo trạng thái (hiện tại)</div>
      <ul class="list-group list-group-flush">
        <?php foreach (['open', 'ongoing', 'closed'] as $s): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center"><?= class_status_badge($s) ?><strong><?= (int) ($r['classes_by_status'][$s] ?? 0) ?></strong></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-cash-stack text-primary"></i> Tình trạng học phí (hiện tại)</div>
      <ul class="list-group list-group-flush">
        <?php foreach (['paid' => 'Đã đóng đủ', 'partial' => 'Đóng một phần', 'unpaid' => 'Chưa đóng'] as $s => $label): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center"><?= e($label) ?><strong><?= (int) ($r['tuition_by_status'][$s] ?? 0) ?></strong></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
  if (!window.Chart) return;   // không có Internet: bảng số liệu bên dưới vẫn đầy đủ
  var blue = '#1e5bb8', palette = ['#1e5bb8', '#5b95e6', '#2e9e6b', '#f0a030', '#c0504d', '#7a5fb5', '#8a97a8'];
  var rev = document.getElementById('revenueChart');
  if (rev) new Chart(rev, {
    type: 'bar',
    data: { labels: <?= json_encode($revLabels, JSON_UNESCAPED_UNICODE) ?>, datasets: [{ label: 'Doanh thu (đ)', data: <?= json_encode($revValues) ?>, backgroundColor: blue, borderRadius: 4 }] },
    options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return c.parsed.y.toLocaleString('vi-VN') + ' đ'; } } } },
               scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return v.toLocaleString('vi-VN'); } } } } }
  });
  var crs = document.getElementById('courseChart');
  if (crs) new Chart(crs, {
    type: 'doughnut',
    data: { labels: <?= json_encode($crsLabels, JSON_UNESCAPED_UNICODE) ?>, datasets: [{ data: <?= json_encode($crsValues) ?>, backgroundColor: palette }] },
    options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
  });
})();
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
