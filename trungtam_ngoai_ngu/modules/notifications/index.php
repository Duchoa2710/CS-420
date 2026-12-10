<?php
// 4.14 Quản lý thông báo - Danh sách thông báo (mọi vai trò xem được phần dành cho mình).
// Admin, Giáo vụ, Kế toán có thêm nút Thêm/Sửa/Xóa.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_login();
$canWrite = can_write_notifications($me['role']);

const NOTIFICATIONS_PER_PAGE = 8;

$q        = trim((string) ($_GET['q'] ?? ''));
$category = (string) ($_GET['category'] ?? '');
if (!in_array($category, notification_categories(), true)) {
    $category = '';
}
$visible = notification_visible_targets($me['role']);
$target  = (string) ($_GET['target'] ?? '');
if (!in_array($target, $visible, true) || !$canWrite) {   // chỉ nhân viên mới có bộ lọc "đối tượng nhận"
    $target = '';
}
$like = '%' . escape_like($q) . '%';

$targets = $target !== '' ? [$target] : $visible;
$in = implode(',', array_fill(0, count($targets), '?'));
$where = "n.target IN ($in)
          AND (? = '' OR n.title LIKE ? ESCAPE '!' OR n.content LIKE ? ESCAPE '!')
          AND (? = '' OR n.category = ?)";
$params = array_merge($targets, [$q, $like, $like, $category, $category]);

$total = (int) db_scalar("SELECT COUNT(*) FROM notifications n WHERE $where", $params);
[$page, $pages, $offset] = paginate($total, NOTIFICATIONS_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = NOTIFICATIONS_PER_PAGE;

$stmt = db()->prepare(
    "SELECT n.id, n.title, n.content, n.category, n.target, n.created_by, n.created_at, u.full_name AS author_name
       FROM notifications n LEFT JOIN users u ON u.id = n.created_by
      WHERE $where
      ORDER BY n.created_at DESC, n.id DESC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$notices = $stmt->fetchAll();

$query = ['q' => $q, 'category' => $category, 'target' => $target];

$pageTitle = 'Thông báo';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="q">Tìm kiếm</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Tiêu đề hoặc nội dung">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="category">Loại</label>
        <select class="form-select" id="category" name="category">
          <option value="">Tất cả</option>
          <?php foreach (notification_categories() as $c): ?>
            <option value="<?= e($c) ?>"<?= $category === $c ? ' selected' : '' ?>><?= e(notification_category_label($c)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($canWrite): ?>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="target">Đối tượng nhận</label>
        <select class="form-select" id="target" name="target">
          <option value="">Tất cả</option>
          <?php foreach ($visible as $t): ?>
            <option value="<?= e($t) ?>"<?= $target === $t ? ' selected' : '' ?>><?= e(notification_target_label($t)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="col-12 col-md d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/notifications/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <?php if ($canWrite): ?>
          <a href="<?= e(url('modules/notifications/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Thêm thông báo</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="list-group list-group-flush">
    <?php if (!$notices): ?>
      <div class="list-group-item text-center text-muted py-4">Không có thông báo nào phù hợp.</div>
    <?php endif; ?>
    <?php foreach ($notices as $n):
        $manage = can_manage_notification($me, $n);
        $preview = mb_strlen($n['content']) > 160 ? mb_substr($n['content'], 0, 160) . '...' : $n['content'];
    ?>
      <div class="list-group-item py-3">
        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
          <div>
            <span class="badge bg-primary-subtle text-primary-emphasis me-1"><?= e(notification_category_label($n['category'])) ?></span>
            <?php if ($canWrite): ?><?= notification_target_badge($n['target']) ?><?php endif; ?>
            <?php if (notification_is_new($n['created_at'])): ?><span class="badge bg-danger">Mới</span><?php endif; ?>
            <a class="fw-semibold text-decoration-none ms-1" href="<?= e(url('modules/notifications/view.php?id=' . (int) $n['id'])) ?>"><?= e($n['title']) ?></a>
          </div>
          <small class="text-muted text-nowrap"><?= e(format_datetime($n['created_at'])) ?></small>
        </div>
        <div class="text-muted mt-1" style="white-space:pre-line"><?= e($preview) ?></div>
        <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
          <small class="text-muted"><i class="bi bi-person"></i> <?= e($n['author_name'] ?? 'Không rõ') ?></small>
          <div>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/notifications/view.php?id=' . (int) $n['id'])) ?>"><i class="bi bi-eye"></i> Xem</a>
            <?php if ($manage): ?>
              <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/notifications/form.php?id=' . (int) $n['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <form method="post" action="<?= e(url('modules/notifications/delete.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Xóa thông báo '<?= e($n['title']) ?>'? Thao tác này không thể hoàn tác."><i class="bi bi-trash"></i> Xóa</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> thông báo</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
