<?php
// 4.4 Quản lý giáo viên - Danh sách, tìm kiếm (mã / họ tên / điện thoại / chuyên môn). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN]);

const TEACHERS_PER_PAGE = 10;

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['active', 'inactive'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM teachers t
      WHERE (? = '' OR t.teacher_code LIKE ? ESCAPE '!' OR t.full_name LIKE ? ESCAPE '!' OR t.phone LIKE ? ESCAPE '!' OR t.specialty LIKE ? ESCAPE '!')
        AND (? = '' OR t.status = ?)",
    [$q, $like, $like, $like, $like, $status, $status]
);
[$page, $pages, $offset] = paginate($total, TEACHERS_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = TEACHERS_PER_PAGE;

$stmt = db()->prepare(
    "SELECT t.id, t.teacher_code, t.full_name, t.phone, t.email, t.specialty, t.status, u.username,
            (SELECT COUNT(*) FROM classes c WHERE c.teacher_id = t.id AND c.status <> 'closed') AS class_count
       FROM teachers t
       LEFT JOIN users u ON u.id = t.user_id
      WHERE (? = '' OR t.teacher_code LIKE ? ESCAPE '!' OR t.full_name LIKE ? ESCAPE '!' OR t.phone LIKE ? ESCAPE '!' OR t.specialty LIKE ? ESCAPE '!')
        AND (? = '' OR t.status = ?)
      ORDER BY t.teacher_code ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$q, $like, $like, $like, $like, $status, $status]);
$teachers = $stmt->fetchAll();

$query = ['q' => $q, 'status' => $status];
$back  = http_build_query($query + ['page' => $page]);

$pageTitle = 'Quản lý giáo viên';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã, họ tên, số điện thoại hoặc chuyên môn">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Đang giảng dạy</option>
          <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Ngừng giảng dạy</option>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/teachers/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/teachers/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Thêm giáo viên</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Mã GV</th><th>Họ tên</th><th>Điện thoại</th><th>Email</th><th>Chuyên môn</th>
          <th class="text-center">Lớp phụ trách</th><th>Tài khoản</th><th>Trạng thái</th><th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$teachers): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Không tìm thấy giáo viên nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($teachers as $t): ?>
          <tr>
            <td class="fw-semibold"><?= e($t['teacher_code']) ?></td>
            <td><?= e($t['full_name']) ?></td>
            <td class="text-nowrap"><?= e($t['phone']) ?></td>
            <td><?= e($t['email']) ?></td>
            <td>
              <?php foreach (array_filter(array_map('trim', explode(',', $t['specialty']))) as $sp): ?>
                <span class="badge bg-primary-subtle text-primary-emphasis"><?= e($sp) ?></span>
              <?php endforeach; ?>
            </td>
            <td class="text-center"><?= (int) $t['class_count'] ?></td>
            <td><?= $t['username'] ? e($t['username']) : '<span class="text-muted">Chưa có</span>' ?></td>
            <td><?= $t['status'] === 'active'
                    ? '<span class="badge bg-success-subtle text-success-emphasis">Đang giảng dạy</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Ngừng giảng dạy</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/teachers/form.php?id=' . (int) $t['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <form method="post" action="<?= e(url('modules/teachers/delete.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Xóa giáo viên '<?= e($t['full_name']) ?>' (<?= e($t['teacher_code']) ?>)? Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> giáo viên</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
