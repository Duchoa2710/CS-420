<?php
// 4.2 Quản lý tài khoản - Danh sách, tìm kiếm, lọc. Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN]);

const ACCOUNTS_PER_PAGE = 10;

// ----- Đọc điều kiện tìm kiếm từ URL -----
$q      = trim((string) ($_GET['q'] ?? ''));
$roleId = (int) ($_GET['role'] ?? 0);
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['active', 'locked'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

// ----- Đếm tổng để phân trang -----
$total = (int) db_scalar(
    "SELECT COUNT(*) FROM users u
      WHERE (? = '' OR u.username LIKE ? ESCAPE '!' OR u.full_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')
        AND (? = 0 OR u.role_id = ?)
        AND (? = '' OR u.status = ?)",
    [$q, $like, $like, $like, $roleId, $roleId, $status, $status]
);
[$page, $pages, $offset] = paginate($total, ACCOUNTS_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = ACCOUNTS_PER_PAGE;

// ----- Lấy dữ liệu trang hiện tại -----
$stmt = db()->prepare(
    "SELECT u.id, u.username, u.full_name, u.email, u.status, u.last_login,
            r.code AS role_code, r.name AS role_name,
            s.student_code, s.full_name AS student_name,
            t.teacher_code, t.full_name AS teacher_name
       FROM users u
       JOIN roles r ON r.id = u.role_id
       LEFT JOIN students s ON s.user_id = u.id
       LEFT JOIN teachers t ON t.user_id = u.id
      WHERE (? = '' OR u.username LIKE ? ESCAPE '!' OR u.full_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')
        AND (? = 0 OR u.role_id = ?)
        AND (? = '' OR u.status = ?)
      ORDER BY u.id ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$q, $like, $like, $like, $roleId, $roleId, $status, $status]);
$accounts = $stmt->fetchAll();

$roles = db()->query('SELECT id, name FROM roles ORDER BY id')->fetchAll();
$query = ['q' => $q, 'role' => $roleId ?: '', 'status' => $status];   // giữ lại khi chuyển trang
$back  = http_build_query($query + ['page' => $page]);

$pageTitle = 'Quản lý tài khoản';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100"
               placeholder="Tên đăng nhập, họ tên hoặc email">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="role">Vai trò</label>
        <select class="form-select" id="role" name="role">
          <option value="0">Tất cả</option>
          <?php foreach ($roles as $r): ?>
            <option value="<?= (int) $r['id'] ?>"<?= $roleId === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Đang hoạt động</option>
          <option value="locked"<?= $status === 'locked' ? ' selected' : '' ?>>Đã khóa</option>
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/accounts/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/accounts/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Thêm tài khoản</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>#</th><th>Tên đăng nhập</th><th>Họ tên</th><th>Email</th><th>Vai trò</th>
          <th>Hồ sơ liên kết</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th><th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$accounts): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">Không tìm thấy tài khoản nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($accounts as $i => $a): $isSelf = ((int) $a['id'] === (int) $me['id']); ?>
          <tr>
            <td><?= $offset + $i + 1 ?></td>
            <td class="fw-semibold"><?= e($a['username']) ?><?= $isSelf ? ' <span class="badge bg-light text-dark border">Bạn</span>' : '' ?></td>
            <td><?= e($a['full_name']) ?></td>
            <td><?= e($a['email']) ?></td>
            <td><span class="badge <?= e(role_badge_class($a['role_code'])) ?>"><?= e($a['role_name']) ?></span></td>
            <td>
              <?php if ($a['student_code']): ?>
                <?= e($a['student_code']) ?> - <?= e($a['student_name']) ?>
              <?php elseif ($a['teacher_code']): ?>
                <?= e($a['teacher_code']) ?> - <?= e($a['teacher_name']) ?>
              <?php elseif (in_array($a['role_code'], [ROLE_STUDENT, ROLE_TEACHER], true)): ?>
                <span class="text-warning-emphasis small"><i class="bi bi-exclamation-triangle"></i> Chưa liên kết hồ sơ</span>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
            <td>
              <?= $a['status'] === 'active'
                  ? '<span class="badge bg-success-subtle text-success-emphasis">Hoạt động</span>'
                  : '<span class="badge bg-danger-subtle text-danger-emphasis">Đã khóa</span>' ?>
            </td>
            <td class="text-nowrap"><?= $a['last_login'] ? e(format_datetime($a['last_login'])) : '<span class="text-muted">Chưa đăng nhập</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/accounts/form.php?id=' . (int) $a['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <form method="post" action="<?= e(url('modules/accounts/action.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <?php if ($a['status'] === 'active'): ?>
                  <input type="hidden" name="action" value="lock">
                  <button type="submit" class="btn btn-sm btn-outline-warning" <?= $isSelf ? 'disabled title="Không thể tự khóa tài khoản của mình"' : '' ?>
                          data-confirm="Khóa tài khoản '<?= e($a['username']) ?>'? Người dùng sẽ không thể đăng nhập."><i class="bi bi-lock"></i> Khóa</button>
                <?php else: ?>
                  <input type="hidden" name="action" value="unlock">
                  <button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-unlock"></i> Mở khóa</button>
                <?php endif; ?>
              </form>
              <form method="post" action="<?= e(url('modules/accounts/action.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger" <?= $isSelf ? 'disabled title="Không thể tự xóa tài khoản của mình"' : '' ?>
                        data-confirm="Xóa vĩnh viễn tài khoản '<?= e($a['username']) ?>'? Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> tài khoản</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
