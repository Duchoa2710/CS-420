<?php
// 4.7 Đăng ký khóa học - Giáo vụ theo dõi toàn bộ đăng ký. Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

const ENROLLMENTS_PER_PAGE = 10;

$q       = trim((string) ($_GET['q'] ?? ''));
$classId = (int) ($_GET['class'] ?? 0);
$status  = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['registered', 'studying', 'completed', 'cancelled'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM enrollments e
       JOIN students s ON s.id = e.student_id
       JOIN classes k ON k.id = e.class_id
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR k.class_code LIKE ? ESCAPE '!')
        AND (? = 0 OR e.class_id = ?)
        AND (? = '' OR e.status = ?)",
    [$q, $like, $like, $like, $classId, $classId, $status, $status]
);
[$page, $pages, $offset] = paginate($total, ENROLLMENTS_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = ENROLLMENTS_PER_PAGE;

$stmt = db()->prepare(
    "SELECT e.id, e.status, e.enrolled_at, s.student_code, s.full_name, s.phone,
            k.class_code, k.name AS class_name, c.course_code, tp.status AS tuition_status
       FROM enrollments e
       JOIN students s ON s.id = e.student_id
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
       LEFT JOIN tuition_payments tp ON tp.enrollment_id = e.id
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR k.class_code LIKE ? ESCAPE '!')
        AND (? = 0 OR e.class_id = ?)
        AND (? = '' OR e.status = ?)
      ORDER BY e.enrolled_at DESC, e.id DESC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$q, $like, $like, $like, $classId, $classId, $status, $status]);
$rows = $stmt->fetchAll();

$summary = array_column(db()->query('SELECT status, COUNT(*) AS n FROM enrollments GROUP BY status')->fetchAll(), 'n', 'status');
$classes = db()->query('SELECT id, class_code FROM classes ORDER BY class_code')->fetchAll();
$query = ['q' => $q, 'class' => $classId ?: '', 'status' => $status];

$pageTitle = 'Theo dõi đăng ký khóa học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row g-3 mb-3">
  <?php foreach (['registered' => ['Đã đăng ký', 'info'], 'studying' => ['Đang học', 'success'], 'completed' => ['Hoàn thành', 'primary'], 'cancelled' => ['Đã hủy', 'secondary']] as $st => [$label, $color]): ?>
    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm"><div class="card-body py-3">
        <div class="text-muted small"><?= e($label) ?></div>
        <div class="fs-4 fw-bold text-<?= e($color) ?>"><?= (int) ($summary[$st] ?? 0) ?></div>
      </div></div>
    </div>
  <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã HV, họ tên hoặc mã lớp">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="class">Lớp</label>
        <select class="form-select" id="class" name="class">
          <option value="0">Tất cả</option>
          <?php foreach ($classes as $k): ?>
            <option value="<?= (int) $k['id'] ?>"<?= $classId === (int) $k['id'] ? ' selected' : '' ?>><?= e($k['class_code']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <?php foreach (['registered' => 'Đã đăng ký', 'studying' => 'Đang học', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'] as $val => $label): ?>
            <option value="<?= e($val) ?>"<?= $status === $val ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/enrollments/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Mã HV</th><th>Học viên</th><th>Điện thoại</th><th>Lớp</th><th>Khóa học</th><th>Ngày đăng ký</th><th>Đăng ký</th><th>Học phí</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Không có đăng ký nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['student_code']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td class="text-nowrap"><?= e($r['phone']) ?></td>
            <td class="text-nowrap"><?= e($r['class_code']) ?></td>
            <td><?= e($r['course_code']) ?></td>
            <td class="text-nowrap"><?= e(format_datetime($r['enrolled_at'])) ?></td>
            <td><?= enrollment_badge($r['status']) ?></td>
            <td><?= tuition_badge($r['tuition_status']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> lượt đăng ký</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
