<?php
// 4.14 Quản lý thông báo - Thêm mới / Chỉnh sửa. Chỉ Admin, Giáo vụ, Kế toán.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role(notification_writer_roles());

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT id, title, content, category, target, created_by FROM notifications WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy thông báo cần sửa.');
        redirect('modules/notifications/index.php');
    }
    if (!can_manage_notification($me, $existing)) {
        set_flash('danger', 'Bạn chỉ được sửa thông báo do chính mình tạo.');
        redirect('modules/notifications/index.php');
    }
}

$v = [
    'title'    => $existing['title'] ?? '',
    'content'  => $existing['content'] ?? '',
    'category' => $existing['category'] ?? 'general',
    'target'   => $existing['target'] ?? 'all',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['title']    = normalize_spaces((string) ($_POST['title'] ?? ''));
        $v['content']  = trim(str_replace("\r\n", "\n", (string) ($_POST['content'] ?? '')));
        $v['category'] = (string) ($_POST['category'] ?? '');
        $v['target']   = (string) ($_POST['target'] ?? '');

        if ($v['title'] === '') {
            $errors['title'] = 'Vui lòng nhập tiêu đề thông báo.';
        } elseif (mb_strlen($v['title']) > NOTIFICATION_TITLE_MAX) {
            $errors['title'] = 'Tiêu đề không được quá ' . NOTIFICATION_TITLE_MAX . ' ký tự.';
        }
        if ($v['content'] === '') {
            $errors['content'] = 'Vui lòng nhập nội dung thông báo.';
        } elseif (mb_strlen($v['content']) > NOTIFICATION_CONTENT_MAX) {
            $errors['content'] = 'Nội dung không được quá ' . NOTIFICATION_CONTENT_MAX . ' ký tự.';
        }
        if (!in_array($v['category'], notification_categories(), true)) {
            $errors['category'] = 'Vui lòng chọn loại thông báo.';
        }
        if (!in_array($v['target'], ['all', 'teacher', 'student'], true)) {
            $errors['target'] = 'Vui lòng chọn đối tượng nhận.';
        }

        if (!$errors) {
            try {
                if ($editing) {
                    db()->prepare('UPDATE notifications SET title = ?, content = ?, category = ?, target = ? WHERE id = ?')
                        ->execute([$v['title'], $v['content'], $v['category'], $v['target'], $id]);
                } else {
                    db()->prepare('INSERT INTO notifications (title, content, category, target, created_by) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$v['title'], $v['content'], $v['category'], $v['target'], $me['id']]);
                }
                log_activity($editing ? 'notification_update' : 'notification_create',
                    ($editing ? 'Cập nhật' : 'Đăng') . ' thông báo "' . $v['title'] . '"');
                set_flash('success', $editing ? 'Đã cập nhật thông báo.' : 'Đã đăng thông báo mới.');
                redirect('modules/notifications/index.php');
            } catch (PDOException $e) {
                error_log('Lỗi lưu thông báo: ' . $e->getMessage());
                $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa thông báo' : 'Thêm thông báo';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8 col-xl-7">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-bell text-primary"></i> <?= $editing ? 'Chỉnh sửa thông báo' : 'Thêm thông báo mới' ?></div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?>
          <div class="alert alert-danger"><?= e($errors['general']) ?></div>
        <?php elseif ($errors): ?>
          <div class="alert alert-danger">Vui lòng kiểm tra lại các trường báo lỗi bên dưới.</div>
        <?php endif; ?>
        <form method="post" novalidate>
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="title">Tiêu đề <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('title') ?>" id="title" name="title" maxlength="<?= NOTIFICATION_TITLE_MAX + 50 ?>" value="<?= e($v['title']) ?>">
              <div class="invalid-feedback"><?= e($errors['title'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="category">Loại thông báo <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('category') ?>" id="category" name="category">
                <?php foreach (notification_categories() as $c): ?>
                  <option value="<?= e($c) ?>"<?= $v['category'] === $c ? ' selected' : '' ?>><?= e(notification_category_label($c)) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['category'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="target">Đối tượng nhận <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('target') ?>" id="target" name="target">
                <?php foreach (['all', 'teacher', 'student'] as $t): ?>
                  <option value="<?= e($t) ?>"<?= $v['target'] === $t ? ' selected' : '' ?>><?= e(notification_target_label($t)) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['target'] ?? '') ?></div>
            </div>
            <div class="col-12">
              <label class="form-label" for="content">Nội dung <span class="text-danger">*</span></label>
              <textarea class="form-control<?= $inv('content') ?>" id="content" name="content" rows="7"><?= e($v['content']) ?></textarea>
              <div class="invalid-feedback"><?= e($errors['content'] ?? '') ?></div>
              <div class="form-text">Tối đa <?= NOTIFICATION_CONTENT_MAX ?> ký tự.</div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Đăng thông báo' ?></button>
            <a href="<?= e(url('modules/notifications/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
