<?php
// 4.5 Quản lý khóa học - Danh sách, tìm kiếm (mã / tên), lọc theo trình độ và trạng thái. Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

const COURSES_PER_PAGE = 10;

$q      = trim((string) ($_GET['q'] ?? ''));
$level  = trim((string) ($_GET['level'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['open', 'closed'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM courses c
      WHERE (? = '' OR c.course_code LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!')
        AND (? = '' OR c.level = ?)
        AND (? = '' OR c.status = ?)",
    [$q, $like, $like, $level, $level, $status, $status]
);
[$page, $pages, $offset] = paginate($total, COURSES_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = COURSES_PER_PAGE;

$stmt = db()->prepare(
    "SELECT c.id, c.course_code, c.name, c.level, c.duration_hours, c.tuition_fee, c.status,
            (SELECT COUNT(*) FROM classes k WHERE k.course_id = c.id AND k.status <> 'closed') AS class_count,
            (SELECT COUNT(*) FROM enrollments e JOIN classes k ON k.id = e.class_id
              WHERE k.course_id = c.id AND e.status <> 'cancelled') AS student_count
       FROM courses c
      WHERE (? = '' OR c.course_code LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!')
        AND (? = '' OR c.level = ?)
        AND (? = '' OR c.status = ?)
      ORDER BY c.course_code ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$q, $like, $like, $level, $level, $status, $status]);
$courses = $stmt->fetchAll();

$levels = db()->query('SELECT DISTINCT level FROM courses ORDER BY level')->fetchAll(PDO::FETCH_COLUMN);
$query = ['q' => $q, 'level' => $level, 'status' => $status];
$back  = http_build_query($query + ['page' => $page]);

$pageTitle = 'Quản lý khóa học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã hoặc tên khóa học">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="level">Trình độ</label>
        <select class="form-select" id="level" name="level">
          <option value="">Tất cả</option>
          <?php foreach ($levels as $lv): ?>
            <option value="<?= e($lv) ?>"<?= $level === $lv ? ' selected' : '' ?>><?= e($lv) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <option value="open"<?= $status === 'open' ? ' selected' : '' ?>>Đang mở</option>
          <option value="closed"<?= $status === 'closed' ? ' selected' : '' ?>>Đã đóng</option>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/courses/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/courses/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Thêm khóa học</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Mã</th><th>Tên khóa học</th><th>Trình độ</th><th class="text-end">Thời lượng</th><th class="text-end">Học phí</th>
          <th class="text-center">Lớp đang mở</th><th class="text-center">Học viên</th><th>Trạng thái</th><th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$courses): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Không tìm thấy khóa học nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($courses as $c): ?>
          <tr>
            <td class="fw-semibold"><?= e($c['course_code']) ?></td>
            <td><?= e($c['name']) ?></td>
            <td><?= e($c['level']) ?></td>
            <td class="text-end text-nowrap"><?= (int) $c['duration_hours'] ?> giờ</td>
            <td class="text-end text-nowrap"><?= e(format_money($c['tuition_fee'])) ?></td>
            <td class="text-center"><?= (int) $c['class_count'] ?></td>
            <td class="text-center"><?= (int) $c['student_count'] ?></td>
            <td><?= $c['status'] === 'open'
                    ? '<span class="badge bg-success-subtle text-success-emphasis">Đang mở</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Đã đóng</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/courses/form.php?id=' . (int) $c['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <form method="post" action="<?= e(url('modules/courses/delete.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Xóa khóa học '<?= e($c['name']) ?>' (<?= e($c['course_code']) ?>)? Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> khóa học</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
