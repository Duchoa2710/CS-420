<?php
// HỒ SƠ CÁ NHÂN & ĐỔI MẬT KHẨU - mọi vai trò đã đăng nhập đều dùng được (chỉ sửa được tài khoản của chính mình).
require_once __DIR__ . '/includes/bootstrap.php';
$me = require_login();

$stmt = db()->prepare('SELECT username, full_name, email, last_login, created_at, password_hash FROM users WHERE id = ?');
$stmt->execute([$me['id']]);
$account = $stmt->fetch();

// Thông tin hồ sơ gắn với tài khoản (nếu có)
$extra = null;
if ($me['role'] === ROLE_STUDENT) {
    $stmt = db()->prepare('SELECT student_code AS code, phone, birth_date, address FROM students WHERE user_id = ?');
    $stmt->execute([$me['id']]);
    $extra = $stmt->fetch() ?: null;
} elseif ($me['role'] === ROLE_TEACHER) {
    $stmt = db()->prepare('SELECT teacher_code AS code, phone, specialty FROM teachers WHERE user_id = ?');
    $stmt->execute([$me['id']]);
    $extra = $stmt->fetch() ?: null;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $new     = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if ($current === '') {
            $errors['current_password'] = 'Vui lòng nhập mật khẩu hiện tại.';
        } elseif (!password_verify($current, $account['password_hash'])) {
            $errors['current_password'] = 'Mật khẩu hiện tại không đúng.';
        }
        if ($new === '') {
            $errors['new_password'] = 'Vui lòng nhập mật khẩu mới.';
        } elseif (mb_strlen($new) < 6 || mb_strlen($new) > 100) {
            $errors['new_password'] = 'Mật khẩu mới phải từ 6 đến 100 ký tự.';
        } elseif ($new === $current) {
            $errors['new_password'] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        }
        if (!isset($errors['new_password']) && $new !== '' && $new !== $confirm) {
            $errors['confirm_password'] = 'Mật khẩu nhập lại không khớp.';
        }

        if (!$errors) {
            try {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
                session_regenerate_id(true);   // đổi mã phiên sau khi đổi mật khẩu
                log_activity('password_change', $me['full_name'] . ' đổi mật khẩu');
                set_flash('success', 'Đổi mật khẩu thành công.');
                redirect('profile.php');
            } catch (PDOException $e) {
                error_log('Lỗi đổi mật khẩu: ' . $e->getMessage());
                $errors['general'] = 'Không đổi được mật khẩu. Vui lòng thử lại sau.';
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = 'Hồ sơ cá nhân';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body">
        <div class="d-flex align-items-center gap-3 mb-3">
          <div class="avatar-circle" style="width:64px;height:64px;font-size:1.6rem">
            <?= e(mb_strtoupper(mb_substr($account['full_name'], 0, 1))) ?>
          </div>
          <div>
            <h5 class="mb-1"><?= e($account['full_name']) ?></h5>
            <span class="badge bg-primary-subtle text-primary-emphasis"><?= e($me['role_name']) ?></span>
          </div>
        </div>
        <dl class="row mb-0 profile-list">
          <dt class="col-5">Tên đăng nhập</dt><dd class="col-7"><?= e($account['username']) ?></dd>
          <dt class="col-5">Email</dt><dd class="col-7 text-break"><?= e($account['email']) ?></dd>
          <?php if ($extra): ?>
            <dt class="col-5"><?= $me['role'] === ROLE_STUDENT ? 'Mã học viên' : 'Mã giáo viên' ?></dt><dd class="col-7"><?= e($extra['code']) ?></dd>
            <dt class="col-5">Điện thoại</dt><dd class="col-7"><?= e($extra['phone']) ?></dd>
            <?php if ($me['role'] === ROLE_STUDENT): ?>
              <dt class="col-5">Ngày sinh</dt><dd class="col-7"><?= e(format_date($extra['birth_date'])) ?></dd>
              <?php if ($extra['address']): ?><dt class="col-5">Địa chỉ</dt><dd class="col-7"><?= e($extra['address']) ?></dd><?php endif; ?>
            <?php else: ?>
              <dt class="col-5">Chuyên môn</dt><dd class="col-7"><?= e($extra['specialty']) ?></dd>
            <?php endif; ?>
          <?php endif; ?>
          <dt class="col-5">Đăng nhập gần nhất</dt><dd class="col-7"><?= $account['last_login'] ? e(format_datetime($account['last_login'])) : '<span class="text-muted">Chưa có</span>' ?></dd>
          <dt class="col-5">Ngày tạo tài khoản</dt><dd class="col-7"><?= e(format_date($account['created_at'])) ?></dd>
        </dl>
        <p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> Muốn đổi họ tên, email hoặc số điện thoại, vui lòng liên hệ Giáo vụ / Quản trị viên.</p>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-key text-primary"></i> Đổi mật khẩu</div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?>
          <div class="alert alert-danger"><?= e($errors['general']) ?></div>
        <?php endif; ?>
        <form method="post" action="<?= e(url('profile.php')) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="current_password">Mật khẩu hiện tại <span class="text-danger">*</span></label>
            <div class="input-group has-validation">
              <input type="password" class="form-control<?= $inv('current_password') ?>" id="current_password" name="current_password" maxlength="100" autocomplete="current-password">
              <button class="btn btn-outline-secondary" type="button" data-toggle-password="current_password" aria-label="Hiện hoặc ẩn mật khẩu"><i class="bi bi-eye"></i></button>
              <div class="invalid-feedback"><?= e($errors['current_password'] ?? '') ?></div>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="new_password">Mật khẩu mới <span class="text-danger">*</span></label>
            <div class="input-group has-validation">
              <input type="password" class="form-control<?= $inv('new_password') ?>" id="new_password" name="new_password" maxlength="100" autocomplete="new-password">
              <button class="btn btn-outline-secondary" type="button" data-toggle-password="new_password" aria-label="Hiện hoặc ẩn mật khẩu"><i class="bi bi-eye"></i></button>
              <div class="invalid-feedback"><?= e($errors['new_password'] ?? '') ?></div>
            </div>
            <div class="form-text">Từ 6 đến 100 ký tự, khác mật khẩu hiện tại.</div>
          </div>
          <div class="mb-4">
            <label class="form-label" for="confirm_password">Nhập lại mật khẩu mới <span class="text-danger">*</span></label>
            <input type="password" class="form-control<?= $inv('confirm_password') ?>" id="confirm_password" name="confirm_password" maxlength="100" autocomplete="new-password">
            <div class="invalid-feedback"><?= e($errors['confirm_password'] ?? '') ?></div>
          </div>
          <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Đổi mật khẩu</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
