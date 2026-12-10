<?php
// 4.6 Quản lý lớp học - Danh sách, tìm kiếm, lọc. Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

const CLASSES_PER_PAGE = 10;

$q        = trim((string) ($_GET['q'] ?? ''));
$courseId = (int) ($_GET['course'] ?? 0);
$status   = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['open', 'ongoing', 'closed'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM classes k
      WHERE (? = '' OR k.class_code LIKE ? ESCAPE '!' OR k.name LIKE ? ESCAPE '!')
        AND (? = 0 OR k.course_id = ?)
        AND (? = '' OR k.status = ?)",
    [$q, $like, $like, $courseId, $courseId, $status, $status]
);
[$page, $pages, $offset] = paginate($total, CLASSES_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = CLASSES_PER_PAGE;

$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.max_students, k.start_date, k.end_date, k.status, k.delivery_mode,
            c.course_code, c.name AS course_name, t.full_name AS teacher_name, r.room_code,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status <> 'cancelled') AS enrolled
       FROM classes k
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = k.teacher_id
       LEFT JOIN classrooms r ON r.id = k.classroom_id
      WHERE (? = '' OR k.class_code LIKE ? ESCAPE '!' OR k.name LIKE ? ESCAPE '!')
        AND (? = 0 OR k.course_id = ?)
        AND (? = '' OR k.status = ?)
      ORDER BY CASE k.status WHEN 'ongoing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, k.start_date DESC, k.id DESC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$q, $like, $like, $courseId, $courseId, $status, $status]);
$classes = $stmt->fetchAll();

$courses = db()->query('SELECT id, course_code, name FROM courses ORDER BY course_code')->fetchAll();
$query = ['q' => $q, 'course' => $courseId ?: '', 'status' => $status];
$back  = http_build_query($query + ['page' => $page]);

$pageTitle = 'Quản lý lớp học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã hoặc tên lớp">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="course">Khóa học</label>
        <select class="form-select" id="course" name="course">
          <option value="0">Tất cả</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?= (int) $c['id'] ?>"<?= $courseId === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['course_code']) ?> - <?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <?php foreach (['open', 'ongoing', 'closed'] as $st): ?>
            <option value="<?= e($st) ?>"<?= $status === $st ? ' selected' : '' ?>><?= e(class_status_label($st)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/classes/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/classes/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Tạo lớp</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Mã lớp</th><th>Tên lớp</th><th>Khóa học</th><th>Giáo viên</th><th>Phòng</th>
          <th class="text-center">Sĩ số</th><th>Thời gian</th><th>Trạng thái</th><th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$classes): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Không tìm thấy lớp học nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($classes as $k): $full = (int) $k['enrolled'] >= (int) $k['max_students']; ?>
          <tr>
            <td class="fw-semibold"><?= e($k['class_code']) ?></td>
            <td><?= e($k['name']) ?></td>
            <td class="text-nowrap"><?= e($k['course_code']) ?></td>
            <td><?= e($k['teacher_name']) ?></td>
            <td><?= $k['room_code'] ? e($k['room_code']) : '<span class="text-muted">-</span>' ?></td>
            <td class="text-center text-nowrap">
              <?= (int) $k['enrolled'] ?>/<?= (int) $k['max_students'] ?>
              <?php if ($full && $k['status'] !== 'closed'): ?><span class="badge bg-danger-subtle text-danger-emphasis">Đủ</span><?php endif; ?>
            </td>
            <td class="text-nowrap small"><?= e(format_date($k['start_date'])) ?> - <?= e(format_date($k['end_date'])) ?></td>
            <td><?= class_status_badge($k['status']) ?><div class="mt-1"><?= delivery_badge($k['delivery_mode']) ?></div></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/classes/students.php?id=' . (int) $k['id'])) ?>"><i class="bi bi-people"></i> Học viên</a>
              <?php if ($k['status'] !== 'closed'): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/classes/form.php?id=' . (int) $k['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
                <form method="post" action="<?= e(url('modules/classes/action.php')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                  <input type="hidden" name="action" value="close">
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-warning"
                          data-confirm="Đóng lớp '<?= e($k['class_code']) ?>'? Lớp đã đóng không thể mở lại hay chỉnh sửa, học viên trong lớp được ghi nhận là đã hoàn thành."><i class="bi bi-lock"></i> Đóng</button>
                </form>
              <?php endif; ?>
              <form method="post" action="<?= e(url('modules/classes/action.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Xóa lớp '<?= e($k['class_code']) ?>'? Toàn bộ lịch học của lớp cũng bị xóa. Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> lớp học</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
