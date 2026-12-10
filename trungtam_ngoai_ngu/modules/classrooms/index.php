<?php
// 4.9 Quản lý phòng học - Danh sách, tìm kiếm (mã / tên), lọc theo trạng thái và sức chứa. Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN]);

const CLASSROOMS_PER_PAGE = 10;

$q      = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['available', 'maintenance'], true)) {
    $status = '';
}
$minCapRaw = trim((string) ($_GET['min_cap'] ?? ''));
$minCap = preg_match('/^\d{1,4}$/', $minCapRaw) ? (int) $minCapRaw : 0;
$like  = '%' . escape_like($q) . '%';
$today = date('Y-m-d');

$total = (int) db_scalar(
    "SELECT COUNT(*) FROM classrooms r
      WHERE (? = '' OR r.room_code LIKE ? ESCAPE '!' OR r.name LIKE ? ESCAPE '!')
        AND (? = '' OR r.status = ?)
        AND r.capacity >= ?",
    [$q, $like, $like, $status, $status, $minCap]
);
[$page, $pages, $offset] = paginate($total, CLASSROOMS_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = CLASSROOMS_PER_PAGE;

$stmt = db()->prepare(
    "SELECT r.id, r.room_code, r.name, r.capacity, r.status,
            (SELECT COUNT(*) FROM classes k WHERE k.classroom_id = r.id AND k.status <> 'closed') AS class_count,
            (SELECT COUNT(*) FROM schedules s WHERE s.classroom_id = r.id AND s.study_date >= ?) AS upcoming_count
       FROM classrooms r
      WHERE (? = '' OR r.room_code LIKE ? ESCAPE '!' OR r.name LIKE ? ESCAPE '!')
        AND (? = '' OR r.status = ?)
        AND r.capacity >= ?
      ORDER BY r.room_code ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute([$today, $q, $like, $like, $status, $status, $minCap]);
$rooms = $stmt->fetchAll();

$query = ['q' => $q, 'status' => $status, 'min_cap' => $minCap ?: ''];
$back  = http_build_query($query + ['page' => $page]);

$pageTitle = 'Quản lý phòng học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Mã phòng hoặc tên phòng">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="status">Trạng thái</label>
        <select class="form-select" id="status" name="status">
          <option value="">Tất cả</option>
          <option value="available"<?= $status === 'available' ? ' selected' : '' ?>>Sẵn sàng</option>
          <option value="maintenance"<?= $status === 'maintenance' ? ' selected' : '' ?>>Đang bảo trì</option>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="min_cap">Sức chứa từ</label>
        <input type="text" inputmode="numeric" class="form-control" id="min_cap" name="min_cap" value="<?= e($minCap ?: '') ?>" placeholder="VD: 20">
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/classrooms/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/classrooms/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Thêm phòng</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Mã phòng</th><th>Tên phòng</th><th class="text-end">Sức chứa</th><th class="text-center">Lớp dùng làm phòng chính</th><th class="text-center">Buổi học sắp tới</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr>
      </thead>
      <tbody>
        <?php if (!$rooms): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Không tìm thấy phòng học nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($rooms as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['room_code']) ?></td>
            <td><?= e($r['name']) ?></td>
            <td class="text-end"><?= (int) $r['capacity'] ?> chỗ</td>
            <td class="text-center"><?= (int) $r['class_count'] ?></td>
            <td class="text-center"><?= (int) $r['upcoming_count'] ?></td>
            <td><?= $r['status'] === 'available'
                    ? '<span class="badge bg-success-subtle text-success-emphasis">Sẵn sàng</span>'
                    : '<span class="badge bg-warning-subtle text-warning-emphasis">Đang bảo trì</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/classrooms/form.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <form method="post" action="<?= e(url('modules/classrooms/delete.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Xóa phòng '<?= e($r['room_code']) ?> - <?= e($r['name']) ?>'? Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> phòng học</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
