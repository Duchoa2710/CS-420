<?php
// 4.4 Quản lý giáo viên - Thêm mới / Chỉnh sửa (form.php = thêm, form.php?id=3 = sửa). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN]);

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT * FROM teachers WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy giáo viên cần sửa.');
        redirect('modules/teachers/index.php');
    }
}

// Mã giáo viên gợi ý khi thêm mới: GV + số lớn nhất hiện có + 1 (ví dụ GV004)
$nextNumber = (int) db_scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(teacher_code, 3) AS UNSIGNED)), 0) FROM teachers WHERE teacher_code LIKE 'GV%'") + 1;
$suggestedCode = 'GV' . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);

$options = teacher_specialty_options();
[$selectedSpecs, $otherSpec] = parse_specialties($existing['specialty'] ?? '');

$v = [
    'teacher_code' => $existing['teacher_code'] ?? $suggestedCode,
    'full_name'    => $existing['full_name'] ?? '',
    'phone'        => $existing['phone'] ?? '',
    'email'        => $existing['email'] ?? '',
    'status'       => $existing['status'] ?? 'active',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['teacher_code'] = trim((string) ($_POST['teacher_code'] ?? ''));
        $v['full_name']    = normalize_spaces((string) ($_POST['full_name'] ?? ''));
        $v['phone']        = trim((string) ($_POST['phone'] ?? ''));
        $v['email']        = trim((string) ($_POST['email'] ?? ''));
        $v['status']       = (string) ($_POST['status'] ?? 'active');
        $postedSpecs = $_POST['specialties'] ?? [];
        $postedSpecs = is_array($postedSpecs) ? array_map('strval', $postedSpecs) : [];
        $selectedSpecs = array_values(array_intersect($options, $postedSpecs));   // chỉ nhận mục hợp lệ
        $otherSpec = normalize_spaces((string) ($_POST['specialty_other'] ?? ''));

        // --- Mã giáo viên ---
        if ($v['teacher_code'] === '') {
            $errors['teacher_code'] = 'Vui lòng nhập mã giáo viên.';
        } elseif (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $v['teacher_code'])) {
            $errors['teacher_code'] = 'Mã giáo viên gồm 3-20 ký tự: chữ không dấu, số hoặc dấu gạch ngang.';
        } elseif (db_scalar('SELECT COUNT(*) FROM teachers WHERE teacher_code = ? AND id <> ?', [$v['teacher_code'], $id])) {
            $errors['teacher_code'] = 'Mã giáo viên này đã tồn tại.';
        }

        // --- Họ tên ---
        if ($v['full_name'] === '') {
            $errors['full_name'] = 'Vui lòng nhập họ tên.';
        } elseif (mb_strlen($v['full_name']) > 100) {
            $errors['full_name'] = 'Họ tên không được quá 100 ký tự.';
        } elseif (!is_valid_person_name($v['full_name'])) {
            $errors['full_name'] = 'Họ tên chỉ được chứa chữ cái và khoảng trắng (không chứa số hoặc ký tự đặc biệt).';
        }

        // --- Số điện thoại ---
        if ($v['phone'] === '') {
            $errors['phone'] = 'Vui lòng nhập số điện thoại.';
        } elseif (!is_valid_vn_phone($v['phone'])) {
            $errors['phone'] = 'Số điện thoại gồm 10 chữ số và bắt đầu bằng số 0 (ví dụ: 0905111222).';
        } elseif (db_scalar('SELECT COUNT(*) FROM teachers WHERE phone = ? AND id <> ?', [$v['phone'], $id])) {
            $errors['phone'] = 'Số điện thoại này đã được dùng cho giáo viên khác.';
        }

        // --- Email ---
        if ($v['email'] === '') {
            $errors['email'] = 'Vui lòng nhập email.';
        } elseif (mb_strlen($v['email']) > 100 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không đúng định dạng (ví dụ: ten@gmail.com).';
        } elseif (db_scalar('SELECT COUNT(*) FROM teachers WHERE email = ? AND id <> ?', [$v['email'], $id])) {
            $errors['email'] = 'Email này đã được dùng cho giáo viên khác.';
        }

        // --- Chuyên môn giảng dạy: chọn ít nhất 1 mục (có sẵn hoặc nhập thêm) ---
        $specialty = '';
        if ($otherSpec !== '' && !preg_match('/^[\p{L}0-9 ,.\/+&()-]+$/u', $otherSpec)) {
            $errors['specialty'] = 'Chuyên môn khác chỉ được chứa chữ, số, khoảng trắng và dấu phân cách (, . / + & ( ) -).';
        } else {
            // Gộp mục đã chọn + mục nhập thêm, bỏ trùng (không phân biệt hoa/thường)
            $all = $selectedSpecs;
            $seen = array_map('mb_strtolower', $all);
            foreach (explode(',', $otherSpec) as $part) {
                $part = normalize_spaces($part);
                if ($part !== '' && !in_array(mb_strtolower($part), $seen, true)) {
                    $all[] = $part;
                    $seen[] = mb_strtolower($part);
                }
            }
            $specialty = implode(', ', $all);
            if ($specialty === '') {
                $errors['specialty'] = 'Vui lòng chọn hoặc nhập ít nhất một chuyên môn giảng dạy.';
            } elseif (mb_strlen($specialty) > 150) {
                $errors['specialty'] = 'Tổng chuyên môn không được quá 150 ký tự.';
            }
        }

        // --- Trạng thái ---
        if (!in_array($v['status'], ['active', 'inactive'], true)) {
            $errors['status'] = 'Trạng thái không hợp lệ.';
        }

        // --- Lưu ---
        if (!$errors) {
            try {
                if ($editing) {
                    db()->prepare('UPDATE teachers SET teacher_code = ?, full_name = ?, phone = ?, email = ?, specialty = ?, status = ? WHERE id = ?')
                        ->execute([$v['teacher_code'], $v['full_name'], $v['phone'], $v['email'], $specialty, $v['status'], $id]);
                } else {
                    db()->prepare('INSERT INTO teachers (teacher_code, full_name, phone, email, specialty, status) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$v['teacher_code'], $v['full_name'], $v['phone'], $v['email'], $specialty, $v['status']]);
                }
                log_activity($editing ? 'teacher_update' : 'teacher_create',
                    ($editing ? 'Cập nhật' : 'Thêm') . ' giáo viên ' . $v['teacher_code'] . ' - ' . $v['full_name']);
                set_flash('success', $editing ? 'Đã cập nhật giáo viên "' . $v['full_name'] . '".' : 'Đã thêm giáo viên "' . $v['full_name'] . '".');
                redirect('modules/teachers/index.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors['general'] = 'Mã giáo viên hoặc email đã tồn tại. Vui lòng kiểm tra lại.';
                } else {
                    error_log('Lỗi lưu giáo viên: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa giáo viên' : 'Thêm giáo viên';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-person-workspace text-primary"></i> <?= $editing ? 'Chỉnh sửa thông tin giáo viên' : 'Thêm giáo viên mới' ?>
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
              <label class="form-label" for="teacher_code">Mã giáo viên <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('teacher_code') ?>" id="teacher_code" name="teacher_code" maxlength="20" value="<?= e($v['teacher_code']) ?>">
              <div class="invalid-feedback"><?= e($errors['teacher_code'] ?? '') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="full_name">Họ tên <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('full_name') ?>" id="full_name" name="full_name" maxlength="100" value="<?= e($v['full_name']) ?>">
              <div class="invalid-feedback"><?= e($errors['full_name'] ?? '') ?></div>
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

            <div class="col-12">
              <label class="form-label">Chuyên môn giảng dạy <span class="text-danger">*</span></label>
              <div class="border rounded p-3<?= isset($errors['specialty']) ? ' border-danger' : '' ?>">
                <div class="row g-2">
                  <?php foreach ($options as $i => $opt): ?>
                    <div class="col-6 col-md-4">
                      <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="specialties[]" id="spec<?= $i ?>" value="<?= e($opt) ?>"<?= in_array($opt, $selectedSpecs, true) ? ' checked' : '' ?>>
                        <label class="form-check-label" for="spec<?= $i ?>"><?= e($opt) ?></label>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="mt-3">
                  <label class="form-label small mb-1" for="specialty_other">Chuyên môn khác (cách nhau bằng dấu phẩy)</label>
                  <input type="text" class="form-control form-control-sm" id="specialty_other" name="specialty_other" maxlength="100" value="<?= e($otherSpec) ?>" placeholder="Ví dụ: Tiếng Pháp, Tiếng Đức">
                </div>
              </div>
              <?php if (isset($errors['specialty'])): ?>
                <div class="text-danger small mt-1"><?= e($errors['specialty']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-4">
              <label class="form-label" for="status">Trạng thái</label>
              <select class="form-select<?= $inv('status') ?>" id="status" name="status">
                <option value="active"<?= $v['status'] === 'active' ? ' selected' : '' ?>>Đang giảng dạy</option>
                <option value="inactive"<?= $v['status'] === 'inactive' ? ' selected' : '' ?>>Ngừng giảng dạy</option>
              </select>
              <div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Thêm giáo viên' ?></button>
            <a href="<?= e(url('modules/teachers/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
