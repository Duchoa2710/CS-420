<?php
// 4.5 Quản lý khóa học - Thêm mới / Chỉnh sửa (form.php = thêm, form.php?id=2 = sửa). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy khóa học cần sửa.');
        redirect('modules/courses/index.php');
    }
}

// Danh sách trình độ cho phép; nếu khóa học cũ có trình độ ngoài danh sách thì vẫn giữ được
$levels = course_levels();
if ($existing && !in_array($existing['level'], $levels, true)) {
    $levels[] = $existing['level'];
}

$v = [
    'course_code'    => $existing['course_code'] ?? '',
    'name'           => $existing['name'] ?? '',
    'level'          => $existing['level'] ?? '',
    'duration_hours' => isset($existing['duration_hours']) ? (string) $existing['duration_hours'] : '',
    'tuition_fee'    => isset($existing['tuition_fee']) ? (string) (int) $existing['tuition_fee'] : '',
    'description'    => $existing['description'] ?? '',
    'status'         => $existing['status'] ?? 'open',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['course_code']    = trim((string) ($_POST['course_code'] ?? ''));
        $v['name']           = normalize_spaces((string) ($_POST['name'] ?? ''));
        $v['level']          = (string) ($_POST['level'] ?? '');
        $v['duration_hours'] = trim((string) ($_POST['duration_hours'] ?? ''));
        $v['tuition_fee']    = trim((string) ($_POST['tuition_fee'] ?? ''));
        $v['description']    = trim((string) ($_POST['description'] ?? ''));
        $v['status']         = (string) ($_POST['status'] ?? 'open');

        // --- Mã khóa học ---
        if ($v['course_code'] === '') {
            $errors['course_code'] = 'Vui lòng nhập mã khóa học.';
        } elseif (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $v['course_code'])) {
            $errors['course_code'] = 'Mã khóa học gồm 3-20 ký tự: chữ không dấu, số hoặc dấu gạch ngang.';
        } elseif (db_scalar('SELECT COUNT(*) FROM courses WHERE course_code = ? AND id <> ?', [$v['course_code'], $id])) {
            $errors['course_code'] = 'Mã khóa học này đã tồn tại.';
        }

        // --- Tên khóa học ---
        if ($v['name'] === '') {
            $errors['name'] = 'Vui lòng nhập tên khóa học.';
        } elseif (mb_strlen($v['name']) > 150) {
            $errors['name'] = 'Tên khóa học không được quá 150 ký tự.';
        }

        // --- Trình độ ---
        if (!in_array($v['level'], $levels, true)) {
            $errors['level'] = 'Vui lòng chọn trình độ.';
        }

        // Tên + trình độ không được trùng với khóa học khác
        if (!isset($errors['name']) && !isset($errors['level'])
            && db_scalar('SELECT COUNT(*) FROM courses WHERE name = ? AND level = ? AND id <> ?', [$v['name'], $v['level'], $id])) {
            $errors['name'] = 'Đã có khóa học cùng tên và trình độ này.';
        }

        // --- Thời lượng (giờ): số nguyên từ 1 đến 1000 ---
        if ($v['duration_hours'] === '') {
            $errors['duration_hours'] = 'Vui lòng nhập thời lượng.';
        } elseif (!preg_match('/^\d+$/', $v['duration_hours'])) {
            $errors['duration_hours'] = 'Thời lượng phải là số nguyên dương (đơn vị: giờ).';
        } elseif ((int) $v['duration_hours'] < 1 || (int) $v['duration_hours'] > COURSE_MAX_HOURS) {
            $errors['duration_hours'] = 'Thời lượng phải từ 1 đến ' . COURSE_MAX_HOURS . ' giờ.';
        }

        // --- Học phí (VNĐ): số nguyên từ 1 đến 100.000.000 ---
        $fee = parse_money($v['tuition_fee']);
        if ($v['tuition_fee'] === '') {
            $errors['tuition_fee'] = 'Vui lòng nhập học phí.';
        } elseif ($fee === null) {
            $errors['tuition_fee'] = 'Học phí phải là số nguyên dương, không chứa chữ hoặc ký tự đặc biệt (ví dụ: 4500000).';
        } elseif ($fee < 1 || $fee > COURSE_MAX_FEE) {
            $errors['tuition_fee'] = 'Học phí phải từ 1 đ đến ' . format_money(COURSE_MAX_FEE) . '.';
        }

        // --- Mô tả (không bắt buộc) & trạng thái ---
        if (mb_strlen($v['description']) > 2000) {
            $errors['description'] = 'Mô tả không được quá 2000 ký tự.';
        }
        if (!in_array($v['status'], ['open', 'closed'], true)) {
            $errors['status'] = 'Trạng thái không hợp lệ.';
        }

        // --- Lưu ---
        if (!$errors) {
            try {
                $desc = $v['description'] === '' ? null : $v['description'];
                if ($editing) {
                    db()->prepare('UPDATE courses SET course_code = ?, name = ?, level = ?, duration_hours = ?, tuition_fee = ?, description = ?, status = ? WHERE id = ?')
                        ->execute([$v['course_code'], $v['name'], $v['level'], (int) $v['duration_hours'], $fee, $desc, $v['status'], $id]);
                } else {
                    db()->prepare('INSERT INTO courses (course_code, name, level, duration_hours, tuition_fee, description, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$v['course_code'], $v['name'], $v['level'], (int) $v['duration_hours'], $fee, $desc, $v['status']]);
                }
                log_activity($editing ? 'course_update' : 'course_create',
                    ($editing ? 'Cập nhật' : 'Thêm') . ' khóa học ' . $v['course_code'] . ' - ' . $v['name']);
                set_flash('success', $editing ? 'Đã cập nhật khóa học "' . $v['name'] . '".' : 'Đã thêm khóa học "' . $v['name'] . '".');
                redirect('modules/courses/index.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors['general'] = 'Mã khóa học đã tồn tại. Vui lòng kiểm tra lại.';
                } else {
                    error_log('Lỗi lưu khóa học: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa khóa học' : 'Thêm khóa học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-journal-bookmark text-primary"></i> <?= $editing ? 'Chỉnh sửa khóa học' : 'Thêm khóa học mới' ?>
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
              <label class="form-label" for="course_code">Mã khóa học <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('course_code') ?>" id="course_code" name="course_code" maxlength="20" value="<?= e($v['course_code']) ?>" placeholder="VD: IELTS-75">
              <div class="invalid-feedback"><?= e($errors['course_code'] ?? '') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="name">Tên khóa học <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('name') ?>" id="name" name="name" maxlength="150" value="<?= e($v['name']) ?>" placeholder="VD: IELTS 7.5">
              <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="level">Trình độ <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('level') ?>" id="level" name="level">
                <option value="">-- Chọn trình độ --</option>
                <?php foreach ($levels as $lv): ?>
                  <option value="<?= e($lv) ?>"<?= $v['level'] === $lv ? ' selected' : '' ?>><?= e($lv) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['level'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="duration_hours">Thời lượng (giờ) <span class="text-danger">*</span></label>
              <input type="text" inputmode="numeric" class="form-control<?= $inv('duration_hours') ?>" id="duration_hours" name="duration_hours" value="<?= e($v['duration_hours']) ?>">
              <div class="invalid-feedback"><?= e($errors['duration_hours'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="tuition_fee">Học phí (VNĐ) <span class="text-danger">*</span></label>
              <input type="text" inputmode="numeric" class="form-control<?= $inv('tuition_fee') ?>" id="tuition_fee" name="tuition_fee" value="<?= e($v['tuition_fee']) ?>" placeholder="VD: 4500000">
              <div class="invalid-feedback"><?= e($errors['tuition_fee'] ?? '') ?></div>
            </div>
            <div class="col-12">
              <label class="form-label" for="description">Mô tả</label>
              <textarea class="form-control<?= $inv('description') ?>" id="description" name="description" rows="3" maxlength="2000"><?= e($v['description']) ?></textarea>
              <div class="invalid-feedback"><?= e($errors['description'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="status">Trạng thái</label>
              <select class="form-select<?= $inv('status') ?>" id="status" name="status">
                <option value="open"<?= $v['status'] === 'open' ? ' selected' : '' ?>>Đang mở</option>
                <option value="closed"<?= $v['status'] === 'closed' ? ' selected' : '' ?>>Đã đóng</option>
              </select>
              <div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div>
            </div>
            <?php if ($editing): ?>
              <div class="col-md-8 d-flex align-items-end">
                <div class="form-text mb-2">Thay đổi học phí chỉ áp dụng cho các đăng ký mới. Học phí của học viên đã đăng ký được giữ nguyên.</div>
              </div>
            <?php endif; ?>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Thêm khóa học' ?></button>
            <a href="<?= e(url('modules/courses/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
