<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Đã đăng nhập thì không cần vào trang này nữa
if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$errors   = [];   // lỗi theo từng trường: username, password; lỗi chung: general
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        // 1. Kiểm tra bỏ trống
        if ($username === '') {
            $errors['username'] = 'Vui lòng nhập tên đăng nhập.';
        }
        if ($password === '') {
            $errors['password'] = 'Vui lòng nhập mật khẩu.';
        }

        // 2. Kiểm tra thông tin đăng nhập
        if (!$errors) {
            $stmt = db()->prepare(
                'SELECT u.id, u.username, u.password_hash, u.full_name, u.status
                   FROM users u WHERE u.username = ? LIMIT 1'
            );
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                // Cùng một thông báo cho "sai tên" và "sai mật khẩu" để không lộ tài khoản nào tồn tại
                $errors['general'] = 'Tên đăng nhập hoặc mật khẩu không đúng.';
            } elseif ($user['status'] !== 'active') {
                // Chỉ báo "bị khóa" sau khi mật khẩu đã đúng
                $errors['general'] = 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.';
            } else {
                // 3. Đăng nhập thành công
                session_regenerate_id(true);          // chống session fixation
                unset($_SESSION['csrf_token']);
                $_SESSION['user_id'] = (int) $user['id'];

                db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
                log_activity('login', $user['full_name'] . ' đăng nhập', (int) $user['id']);
                set_flash('success', 'Xin chào ' . $user['full_name'] . '!');
                redirect('dashboard.php');
            }
        }
    }
}

$flashes = get_flashes();
$demoAccounts = [
    ['Quản trị viên', 'admin'],
    ['Giáo vụ', 'giaovu'],
    ['Kế toán', 'ketoan'],
    ['Giáo viên', 'giaovien1'],
    ['Học viên', 'hocvien1'],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Đăng nhập - <?= e(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="login-page">
<div class="login-card card shadow border-0">
  <div class="card-body p-4 p-md-5">
    <div class="text-center mb-4">
      <i class="bi bi-translate login-logo"></i>
      <h4 class="mt-2 mb-0 fw-bold"><?= e(APP_NAME) ?></h4>
      <div class="text-muted">Đăng nhập hệ thống quản lý</div>
    </div>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> py-2"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?php if (isset($errors['general'])): ?>
      <div class="alert alert-danger py-2" role="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login.php')) ?>" novalidate id="loginForm">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label for="username" class="form-label">Tên đăng nhập</label>
        <div class="input-group has-validation">
          <span class="input-group-text"><i class="bi bi-person"></i></span>
          <input type="text" class="form-control<?= isset($errors['username']) ? ' is-invalid' : '' ?>"
                 id="username" name="username" value="<?= e($username) ?>" maxlength="50"
                 autocomplete="username" placeholder="Nhập tên đăng nhập" autofocus>
          <div class="invalid-feedback"><?= e($errors['username'] ?? '') ?></div>
        </div>
      </div>
      <div class="mb-4">
        <label for="password" class="form-label">Mật khẩu</label>
        <div class="input-group has-validation">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                 id="password" name="password" maxlength="100" autocomplete="current-password" placeholder="Nhập mật khẩu">
          <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Hiện hoặc ẩn mật khẩu">
            <i class="bi bi-eye"></i>
          </button>
          <div class="invalid-feedback"><?= e($errors['password'] ?? '') ?></div>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100 py-2"><i class="bi bi-box-arrow-in-right"></i> Đăng nhập</button>
    </form>

    <div class="text-center small mt-3">
      Chưa có tài khoản? <a href="<?= e(url('register.php')) ?>">Đăng ký học viên</a>
      &middot; <a href="<?= e(url('index.php')) ?>"><i class="bi bi-house"></i> Trang chủ</a>
    </div>

    <?php if (SHOW_DEMO_ACCOUNTS): ?>
      <hr class="my-4">
      <div class="small">
        <div class="fw-semibold mb-2"><i class="bi bi-info-circle"></i> Tài khoản demo <span class="text-muted fw-normal">(mật khẩu chung: Demo@123)</span></div>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach ($demoAccounts as [$label, $name]): ?>
            <button type="button" class="btn btn-sm btn-outline-primary"
                    data-fill-username="<?= e($name) ?>" data-fill-password="Demo@123"><?= e($label) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
