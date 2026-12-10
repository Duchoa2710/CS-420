<?php
// ĐĂNG KÝ HỌC VIÊN (công khai): tạo hồ sơ học viên + tài khoản đăng nhập (vai trò Học viên) trong một lần.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/public_helpers.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

// Khóa học người dùng đang quan tâm (đi từ trang chi tiết khóa học)
$courseId = (int) ($_GET['course'] ?? $_POST['course'] ?? 0);
$interest = $courseId > 0 ? (public_open_courses($courseId)[0] ?? null) : null;

$v = ['full_name' => '', 'birth_date' => '', 'gender' => '', 'phone' => '', 'email' => '', 'address' => '', 'username' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        foreach ($v as $key => $_) {
            $v[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        }
        $v['full_name'] = trim(preg_replace('/\s+/u', ' ', $v['full_name']));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm  = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

        // --- Họ tên ---
        if ($v['full_name'] === '') {
            $errors['full_name'] = 'Vui lòng nhập họ tên.';
        } elseif (mb_strlen($v['full_name']) > 100) {
            $errors['full_name'] = 'Họ tên không được quá 100 ký tự.';
        } elseif (!preg_match('/^\p{L}[\p{L} .\'-]*$/u', $v['full_name'])) {
            $errors['full_name'] = 'Họ tên chỉ được chứa chữ cái và khoảng trắng (không chứa số hoặc ký tự đặc biệt).';
        }
        // --- Ngày sinh ---
        if ($v['birth_date'] === '') {
            $errors['birth_date'] = 'Vui lòng chọn ngày sinh.';
        } elseif (!is_valid_date($v['birth_date'])) {
            $errors['birth_date'] = 'Ngày sinh không hợp lệ.';
        } elseif ($v['birth_date'] > date('Y-m-d')) {
            $errors['birth_date'] = 'Ngày sinh không được ở tương lai.';
        } elseif ($v['birth_date'] > date('Y-m-d', strtotime('-5 years'))) {
            $errors['birth_date'] = 'Học viên phải từ 5 tuổi trở lên.';
        } elseif ($v['birth_date'] < date('Y-m-d', strtotime('-100 years'))) {
            $errors['birth_date'] = 'Ngày sinh không hợp lý (quá 100 tuổi).';
        }
        // --- Giới tính ---
        if (!in_array($v['gender'], ['male', 'female', 'other'], true)) {
            $errors['gender'] = 'Vui lòng chọn giới tính.';
        }
        // --- Số điện thoại ---
        if ($v['phone'] === '') {
            $errors['phone'] = 'Vui lòng nhập số điện thoại.';
        } elseif (!preg_match('/^0\d{9}$/', $v['phone'])) {
            $errors['phone'] = 'Số điện thoại gồm 10 chữ số và bắt đầu bằng số 0 (ví dụ: 0905123456).';
        } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE phone = ?', [$v['phone']])) {
            $errors['phone'] = 'Số điện thoại này đã được đăng ký. Nếu là bạn, hãy đăng nhập hoặc liên hệ trung tâm.';
        }
        // --- Email (không trùng với học viên hoặc tài khoản nào) ---
        if ($v['email'] === '') {
            $errors['email'] = 'Vui lòng nhập email.';
        } elseif (mb_strlen($v['email']) > 100 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không đúng định dạng (ví dụ: ten@gmail.com).';
        } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE email = ?', [$v['email']])
               || db_scalar('SELECT COUNT(*) FROM users WHERE email = ?', [$v['email']])) {
            $errors['email'] = 'Email này đã được sử dụng.';
        }
        // --- Địa chỉ (không bắt buộc) ---
        if (mb_strlen($v['address']) > 255) {
            $errors['address'] = 'Địa chỉ không được quá 255 ký tự.';
        }
        // --- Tên đăng nhập ---
        if ($v['username'] === '') {
            $errors['username'] = 'Vui lòng nhập tên đăng nhập.';
        } elseif (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $v['username'])) {
            $errors['username'] = 'Tên đăng nhập gồm 4-50 ký tự: chữ không dấu, số, dấu gạch dưới hoặc dấu chấm.';
        } elseif (db_scalar('SELECT COUNT(*) FROM users WHERE username = ?', [$v['username']])) {
            $errors['username'] = 'Tên đăng nhập này đã tồn tại.';
        }
        // --- Mật khẩu ---
        if ($password === '') {
            $errors['password'] = 'Vui lòng nhập mật khẩu.';
        } elseif (mb_strlen($password) < 6 || mb_strlen($password) > 100) {
            $errors['password'] = 'Mật khẩu phải từ 6 đến 100 ký tự.';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = 'Mật khẩu nhập lại không khớp.';
        }

        // --- Lưu: tài khoản + hồ sơ học viên trong một transaction ---
        if (!$errors) {
            $pdo = db();
            $roleId = (int) db_scalar("SELECT id FROM roles WHERE code = ?", [ROLE_STUDENT]);
            $newUserId = 0;
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                try {
                    $pdo->beginTransaction();
                    $next = (int) db_scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(student_code, 3) AS UNSIGNED)), 0) FROM students WHERE student_code LIKE 'HV%'") + 1;
                    $code = 'HV' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
                    $pdo->prepare('INSERT INTO users (username, password_hash, full_name, email, role_id, status) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$v['username'], password_hash($password, PASSWORD_DEFAULT), $v['full_name'], $v['email'], $roleId, 'active']);
                    $newUserId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO students (student_code, user_id, full_name, birth_date, gender, phone, email, address, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$code, $newUserId, $v['full_name'], $v['birth_date'], $v['gender'], $v['phone'], $v['email'], $v['address'] === '' ? null : $v['address'], 'active']);
                    $pdo->commit();
                    break;
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $newUserId = 0;
                    if ($e->getCode() === '23000' && $attempt < 5) {
                        // Có thể trùng mã học viên do 2 người đăng ký cùng lúc -> thử lại; nếu trùng email/tên thì báo lỗi
                        if (db_scalar('SELECT COUNT(*) FROM users WHERE username = ? OR email = ?', [$v['username'], $v['email']])) {
                            $errors['general'] = 'Tên đăng nhập hoặc email vừa được người khác sử dụng. Vui lòng thử lại.';
                            break;
                        }
                        continue;
                    }
                    error_log('Lỗi đăng ký học viên: ' . $e->getMessage());
                    $errors['general'] = 'Không thể đăng ký lúc này. Vui lòng thử lại sau.';
                    break;
                }
            }
            if ($newUserId > 0) {
                log_activity('register', 'Học viên tự đăng ký tài khoản ' . $v['username'], $newUserId);
                // Đăng ký xong thì chuyển về trang đăng nhập (không tự đăng nhập)
                set_flash('success', 'Đăng ký thành công! Hãy đăng nhập bằng tài khoản "' . $v['username'] . '" để tiếp tục.');
                redirect('login.php');
            }
        }
    }
}

$pageTitle = 'Đăng ký học viên';
require ROOT_PATH . '/includes/public_header.php';
$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$maxBirth = date('Y-m-d', strtotime('-5 years'));
?>
<div class="container py-4">
  <div class="row justify-content-center">
    <div class="col-lg-8 col-xl-7">
      <div class="card border-0 shadow">
        <div class="card-body p-4 p-md-5">
          <div class="text-center mb-4">
            <i class="bi bi-person-plus-fill login-logo"></i>
            <h3 class="fw-bold mt-1">Đăng ký học viên</h3>
            <div class="text-muted">Tạo tài khoản để xem lịch học, đăng ký khóa học và theo dõi kết quả.</div>
          </div>

          <?php if ($interest): ?>
            <div class="alert alert-primary py-2 small"><i class="bi bi-bookmark-star"></i>
              Bạn đang quan tâm khóa <strong><?= e($interest['name']) ?></strong>. Sau khi đăng ký và đăng nhập, bạn có thể chọn lớp ngay.</div>
          <?php endif; ?>
          <?php if (isset($errors['general'])): ?>
            <div class="alert alert-danger py-2" role="alert"><?= e($errors['general']) ?></div>
          <?php endif; ?>

          <form method="post" action="<?= e(url('register.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="course" value="<?= (int) $courseId ?>">

            <h6 class="text-primary fw-bold">Thông tin cá nhân</h6>
            <div class="row g-3 mb-4">
              <div class="col-12">
                <label class="form-label" for="full_name">Họ và tên <span class="text-danger">*</span></label>
                <input type="text" class="form-control<?= $inv('full_name') ?>" id="full_name" name="full_name" maxlength="100" value="<?= e($v['full_name']) ?>" autocomplete="name">
                <div class="invalid-feedback"><?= e($errors['full_name'] ?? '') ?></div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="birth_date">Ngày sinh <span class="text-danger">*</span></label>
                <input type="date" class="form-control<?= $inv('birth_date') ?>" id="birth_date" name="birth_date" max="<?= e($maxBirth) ?>" value="<?= e($v['birth_date']) ?>">
                <div class="invalid-feedback"><?= e($errors['birth_date'] ?? '') ?></div>
              </div>
              <div class="col-md-6">
                <label class="form-label d-block">Giới tính <span class="text-danger">*</span></label>
                <div class="pt-1<?= $inv('gender') ? ' is-invalid' : '' ?>">
                  <?php foreach (['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $val => $label): ?>
                    <div class="form-check form-check-inline">
                      <input class="form-check-input<?= $inv('gender') ?>" type="radio" name="gender" id="g_<?= e($val) ?>" value="<?= e($val) ?>"<?= $v['gender'] === $val ? ' checked' : '' ?>>
                      <label class="form-check-label" for="g_<?= e($val) ?>"><?= e($label) ?></label>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="invalid-feedback"><?= e($errors['gender'] ?? '') ?></div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="phone">Số điện thoại <span class="text-danger">*</span></label>
                <input type="text" inputmode="numeric" class="form-control<?= $inv('phone') ?>" id="phone" name="phone" maxlength="10" value="<?= e($v['phone']) ?>" autocomplete="tel">
                <div class="invalid-feedback"><?= e($errors['phone'] ?? '') ?></div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                <input type="email" class="form-control<?= $inv('email') ?>" id="email" name="email" maxlength="100" value="<?= e($v['email']) ?>" autocomplete="email">
                <div class="invalid-feedback"><?= e($errors['email'] ?? '') ?></div>
              </div>
              <div class="col-12">
                <label class="form-label" for="address">Địa chỉ <span class="text-muted small">(không bắt buộc)</span></label>
                <input type="text" class="form-control<?= $inv('address') ?>" id="address" name="address" maxlength="255" value="<?= e($v['address']) ?>" autocomplete="street-address">
                <div class="invalid-feedback"><?= e($errors['address'] ?? '') ?></div>
              </div>
            </div>

            <h6 class="text-primary fw-bold">Tài khoản đăng nhập</h6>
            <div class="row g-3 mb-4">
              <div class="col-12">
                <label class="form-label" for="username">Tên đăng nhập <span class="text-danger">*</span></label>
                <input type="text" class="form-control<?= $inv('username') ?>" id="username" name="username" maxlength="50" value="<?= e($v['username']) ?>" autocomplete="username">
                <div class="form-text">4-50 ký tự, không dấu (chữ, số, _ hoặc .).</div>
                <div class="invalid-feedback"><?= e($errors['username'] ?? '') ?></div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="password">Mật khẩu <span class="text-danger">*</span></label>
                <div class="input-group has-validation">
                  <input type="password" class="form-control<?= $inv('password') ?>" id="password" name="password" maxlength="100" autocomplete="new-password">
                  <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Hiện hoặc ẩn mật khẩu"><i class="bi bi-eye"></i></button>
                  <div class="invalid-feedback"><?= e($errors['password'] ?? '') ?></div>
                </div>
                <div class="form-text">Từ 6 ký tự trở lên.</div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="password_confirm">Nhập lại mật khẩu <span class="text-danger">*</span></label>
                <input type="password" class="form-control<?= $inv('password_confirm') ?>" id="password_confirm" name="password_confirm" maxlength="100" autocomplete="new-password">
                <div class="invalid-feedback"><?= e($errors['password_confirm'] ?? '') ?></div>
              </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2"><i class="bi bi-person-check"></i> Đăng ký</button>
            <div class="text-center small mt-3">Đã có tài khoản? <a href="<?= e(url('login.php')) ?>">Đăng nhập</a> &middot; <a href="<?= e(url('index.php')) ?>">Về trang chủ</a></div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/public_footer.php'; ?>
