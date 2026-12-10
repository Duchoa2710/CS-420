<?php
// 4.14 Quản lý thông báo - Xem chi tiết một thông báo. Chỉ xem được thông báo dành cho vai trò của mình.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_login();

$n = find_visible_notification((int) ($_GET['id'] ?? 0), $me['role']);
if (!$n) {
    set_flash('danger', 'Không tìm thấy thông báo hoặc thông báo này không dành cho bạn.');
    redirect('modules/notifications/index.php');
}
$canWrite = can_write_notifications($me['role']);

$pageTitle = 'Chi tiết thông báo';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white">
        <span class="badge bg-primary-subtle text-primary-emphasis"><?= e(notification_category_label($n['category'])) ?></span>
        <?php if ($canWrite): ?><?= notification_target_badge($n['target']) ?><?php endif; ?>
      </div>
      <div class="card-body">
        <h4 class="mb-1"><?= e($n['title']) ?></h4>
        <div class="text-muted small mb-3">
          <i class="bi bi-clock"></i> <?= e(format_datetime($n['created_at'])) ?>
          &middot; <i class="bi bi-person"></i> <?= e($n['author_name'] ?? 'Không rõ') ?>
        </div>
        <div style="white-space:pre-line"><?= e($n['content']) ?></div>
      </div>
      <div class="card-footer bg-white d-flex gap-2">
        <a href="<?= e(url('modules/notifications/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Quay lại</a>
        <?php if (can_manage_notification($me, $n)): ?>
          <a href="<?= e(url('modules/notifications/form.php?id=' . (int) $n['id'])) ?>" class="btn btn-primary"><i class="bi bi-pencil"></i> Sửa</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
