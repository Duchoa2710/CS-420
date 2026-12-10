<?php
// 4.3 Quản lý học viên - Thêm mới / Chỉnh sửa (form.php = thêm, form.php?id=5 = sửa). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy học viên cần sửa.');
        redirect('modules/students/index.php');
    }
}

// Mã học viên gợi ý khi thêm mới: HV + số lớn nhất hiện có + 1 (ví dụ HV008)
$nextNumber = (int) db_scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(student_code, 3) AS UNSIGNED)), 0) FROM students WHERE student_code LIKE 'HV%'") + 1;
$suggestedCode = 'HV' . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);

$v = [
    'student_code' => $existing['student_code'] ?? $suggestedCode,
    'full_name'    => $existing['full_name'] ?? '',
    'birth_date'   => $existing['birth_date'] ?? '',
    'gender'       => $existing['gender'] ?? '',
    'phone'        => $existing['phone'] ?? '',
    'email'        => $existing['email'] ?? '',
    'address'      => $existing['address'] ?? '',
    'status'       => $existing['status'] ?? 'active',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['student_code'] = trim((string) ($_POST['student_code'] ?? ''));
        $v['full_name']    = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['full_name'] ?? '')));
        $v['birth_date']   = trim((string) ($_POST['birth_date'] ?? ''));
        $v['gender']       = (string) ($_POST['gender'] ?? '');
        $v['phone']        = trim((string) ($_POST['phone'] ?? ''));
        $v['email']        = trim((string) ($_POST['email'] ?? ''));
        $v['address']      = trim((string) ($_POST['address'] ?? ''));
        $v['status']       = (string) ($_POST['status'] ?? 'active');

        // --- Mã học viên ---
        if ($v['student_code'] === '') {
            $errors['student_code'] = 'Vui lòng nhập mã học viên.';
        } elseif (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $v['student_code'])) {
            $errors['student_code'] = 'Mã học viên gồm 3-20 ký tự: chữ không dấu, số hoặc dấu gạch ngang.';
        } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE student_code = ? AND id <> ?', [$v['student_code'], $id])) {
            $errors['student_code'] = 'Mã học viên này đã tồn tại.';
        }

        // --- Họ tên: chỉ chữ cái, khoảng trắng, dấu chấm, gạch nối, nháy đơn ---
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

        // --- Số điện thoại: 10 chữ số, bắt đầu bằng 0; không trùng học viên khác ---
        if ($v['phone'] === '') {
            $errors['phone'] = 'Vui lòng nhập số điện thoại.';
        } elseif (!preg_match('/^0\d{9}$/', $v['phone'])) {
            $errors['phone'] = 'Số điện thoại gồm 10 chữ số và bắt đầu bằng số 0 (ví dụ: 0905123456).';
        } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE phone = ? AND id <> ?', [$v['phone'], $id])) {
            $errors['phone'] = 'Số điện thoại này đã được dùng cho học viên khác.';
        }

        // --- Email: đúng định dạng, không trùng ---
        if ($v['email'] === '') {
            $errors['email'] = 'Vui lòng nhập email.';
        } elseif (mb_strlen($v['email']) > 100 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không đúng định dạng (ví dụ: ten@gmail.com).';
        } elseif (db_scalar('SELECT COUNT(*) FROM students WHERE email = ? AND id <> ?', [$v['email'], $id])) {
            $errors['email'] = 'Email này đã được dùng cho học viên khác.';
        }

        // --- Địa chỉ (không bắt buộc) & trạng thái ---
        if (mb_strlen($v['address']) > 255) {
            $errors['address'] = 'Địa chỉ không được quá 255 ký tự.';
        }
        if (!in_array($v['status'], ['active', 'inactive'], true)) {
            $errors['status'] = 'Trạng thái không hợp lệ.';
        }

        // --- Lưu ---
        if (!$errors) {
            try {
                $address = $v['address'] === '' ? null : $v['address'];
                if ($editing) {
                    db()->prepare('UPDATE students SET student_code = ?, full_name = ?, birth_date = ?, gender = ?, phone = ?, email = ?, address = ?, status = ? WHERE id = ?')
                        ->execute([$v['student_code'], $v['full_name'], $v['birth_date'], $v['gender'], $v['phone'], $v['email'], $address, $v['status'], $id]);
                } else {
                    db()->prepare('INSERT INTO students (student_code, full_name, birth_date, gender, phone, email, address, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$v['student_code'], $v['full_name'], $v['birth_date'], $v['gender'], $v['phone'], $v['email'], $address, $v['status']]);
                }
                log_activity($editing ? 'student_update' : 'student_create',
                    ($editing ? 'Cập nhật' : 'Thêm') . ' học viên ' . $v['student_code'] . ' - ' . $v['full_name']);
                set_flash('success', $editing ? 'Đã cập nhật học viên "' . $v['full_name'] . '".' : 'Đã thêm học viên "' . $v['full_name'] . '".');
                redirect('modules/students/index.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors['general'] = 'Mã học viên hoặc email đã tồn tại. Vui lòng kiểm tra lại.';
                } else {
                    error_log('Lỗi lưu học viên: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa học viên' : 'Thêm học viên';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-people text-primary"></i> <?= $editing ? 'Chỉnh sửa thông tin học viên' : 'Thêm học viên mới' ?>
      </div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?>
          <div class="alert alert-danger"><?= e($errors['general']) ?></div>
        <?php elseif ($errors): ?>
          <div class="alert alert-danger">Vui lòng kiểm tra lại các trường báo lỗi bên dưới.</div>
        <?php endif; ?>

        <form method="post" novalidate>
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label" for="student_code">Mã học viên <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('student_code') ?>" id="student_code" name="student_code" maxlength="20" value="<?= e($v['student_code']) ?>">
              <div class="invalid-feedback"><?= e($errors['student_code'] ?? '') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="full_name">Họ tên <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('full_name') ?>" id="full_name" name="full_name" maxlength="100" value="<?= e($v['full_name']) ?>">
              <div class="invalid-feedback"><?= e($errors['full_name'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="birth_date">Ngày sinh <span class="text-danger">*</span></label>
              <input type="date" class="form-control<?= $inv('birth_date') ?>" id="birth_date" name="birth_date" max="<?= e(date('Y-m-d')) ?>" value="<?= e($v['birth_date']) ?>">
              <div class="invalid-feedback"><?= e($errors['birth_date'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="gender">Giới tính <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('gender') ?>" id="gender" name="gender">
                <option value="">-- Chọn --</option>
                <?php foreach (['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $val => $label): ?>
                  <option value="<?= e($val) ?>"<?= $v['gender'] === $val ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['gender'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="phone">Số điện thoại <span class="text-danger">*</span></label>
              <input type="text" inputmode="numeric" class="form-control<?= $inv('phone') ?>" id="phone" name="phone" value="<?= e($v['phone']) ?>">
              <div class="invalid-feedback"><?= e($errors['phone'] ?? '') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
              <input type="email" class="form-control<?= $inv('email') ?>" id="email" name="email" maxlength="100" value="<?= e($v['email']) ?>">
              <div class="invalid-feedback"><?= e($errors['email'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="status">Trạng thái</label>
              <select class="form-select<?= $inv('status') ?>" id="status" name="status">
                <option value="active"<?= $v['status'] === 'active' ? ' selected' : '' ?>>Đang học</option>
                <option value="inactive"<?= $v['status'] === 'inactive' ? ' selected' : '' ?>>Ngừng học</option>
              </select>
              <div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div>
            </div>
            <div class="col-12">
              <label class="form-label" for="address">Địa chỉ</label>
              <input type="text" class="form-control<?= $inv('address') ?>" id="address" name="address" maxlength="255" value="<?= e($v['address']) ?>">
              <div class="invalid-feedback"><?= e($errors['address'] ?? '') ?></div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Thêm học viên' ?></button>
            <a href="<?= e(url('modules/students/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
