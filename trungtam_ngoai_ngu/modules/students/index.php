<?php
// 4.3 Quản lý học viên - Danh sách, tìm kiếm (mã / họ tên / số điện thoại). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

const STUDENTS_PER_PAGE = 10;

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['active', 'inactive'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM students s
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR s.phone LIKE ? ESCAPE '!')
        AND (? = '' OR s.status = ?)",
    [$q, $like, $like, $like, $status, $status]
);
[$page, $pages, $offset] = paginate($total, STUDENTS_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = STUDENTS_PER_PAGE;

$stmt = db()->prepare(
    "SELECT s.id, s.student_code, s.full_name, s.birth_date, s.gender, s.phone, s.email, s.status, u.username,
            (SELECT COUNT(*) FROM enrollments e WHERE e.student_id = s.id AND e.status <> 'cancelled') AS class_count
       FROM students s
       LEFT JOIN users u ON u.id = s.user_id
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR s.phone LIKE ? ESCAPE '!')
        AND (? = '' OR s.status = ?)
      ORDER BY s.student_code ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$q, $like, $like, $like, $status, $status]);
$students = $stmt->fetchAll();

$query = ['q' => $q, 'status' => $status];
$back  = http_build_query($query + ['page' => $page]);

$pageTitle = 'Quản lý học viên';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã học viên, họ tên hoặc số điện thoại">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Đang học</option>
          <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Ngừng học</option>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/students/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/students/export.php?' . http_build_query($query))) ?>" class="btn btn-outline-success ms-auto" title="Xuất danh sách theo bộ lọc hiện tại"><i class="bi bi-file-earmark-spreadsheet"></i> Xuất CSV</a>
        <a href="<?= e(url('modules/students/form.php')) ?>" class="btn btn-success"><i class="bi bi-plus-lg"></i> Thêm học viên</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Mã HV</th><th>Họ tên</th><th>Ngày sinh</th><th>Giới tính</th><th>Điện thoại</th><th>Email</th>
          <th class="text-center">Số lớp</th><th>Tài khoản</th><th>Trạng thái</th><th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$students): ?>
          <tr><td colspan="10" class="text-center text-muted py-4">Không tìm thấy học viên nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($students as $s): ?>
          <tr>
            <td class="fw-semibold"><?= e($s['student_code']) ?></td>
            <td><?= e($s['full_name']) ?></td>
            <td class="text-nowrap"><?= e(format_date($s['birth_date'])) ?></td>
            <td><?= e(gender_label($s['gender'])) ?></td>
            <td class="text-nowrap"><?= e($s['phone']) ?></td>
            <td><?= e($s['email']) ?></td>
            <td class="text-center"><?= (int) $s['class_count'] ?></td>
            <td><?= $s['username'] ? e($s['username']) : '<span class="text-muted">Chưa có</span>' ?></td>
            <td><?= $s['status'] === 'active'
                    ? '<span class="badge bg-success-subtle text-success-emphasis">Đang học</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Ngừng học</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/students/form.php?id=' . (int) $s['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <form method="post" action="<?= e(url('modules/students/delete.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Xóa học viên '<?= e($s['full_name']) ?>' (<?= e($s['student_code']) ?>)? Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> học viên</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
