<?php
// 4.2 Quản lý tài khoản - Thêm mới / Chỉnh sửa (form.php = thêm, form.php?id=5 = sửa). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN]);

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT id, username, full_name, email, role_id, status FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy tài khoản cần sửa.');
        redirect('modules/accounts/index.php');
    }
}

// Danh sách vai trò: id => [code, name]
$roles = [];
foreach (db()->query('SELECT id, code, name FROM roles ORDER BY id')->fetchAll() as $r) {
    $roles[(int) $r['id']] = $r;
}

// Hồ sơ học viên / giáo viên có thể liên kết (chưa có tài khoản, hoặc đang liên kết với chính tài khoản này)
$stmt = db()->prepare('SELECT id, student_code AS code, full_name FROM students WHERE user_id IS NULL OR user_id = ? ORDER BY student_code');
$stmt->execute([$id]);
$studentProfiles = $stmt->fetchAll();
$stmt = db()->prepare('SELECT id, teacher_code AS code, full_name FROM teachers WHERE user_id IS NULL OR user_id = ? ORDER BY teacher_code');
$stmt->execute([$id]);
$teacherProfiles = $stmt->fetchAll();

// Giá trị ban đầu của form
$v = [
    'username' => $existing['username'] ?? '',
    'full_name' => $existing['full_name'] ?? '',
    'email' => $existing['email'] ?? '',
    'role_id' => (int) ($existing['role_id'] ?? 0),
    'status' => $existing['status'] ?? 'active',
    'student_profile_id' => 0,
    'teacher_profile_id' => 0,
];
if ($editing) {
    $v['student_profile_id'] = (int) db_scalar('SELECT COALESCE(MAX(id), 0) FROM students WHERE user_id = ?', [$id]);
    $v['teacher_profile_id'] = (int) db_scalar('SELECT COALESCE(MAX(id), 0) FROM teachers WHERE user_id = ?', [$id]);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['username']  = trim((string) ($_POST['username'] ?? ''));
        $v['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
        $v['email']     = trim((string) ($_POST['email'] ?? ''));
        $v['role_id']   = (int) ($_POST['role_id'] ?? 0);
        $v['status']    = (string) ($_POST['status'] ?? 'active');
        $v['student_profile_id'] = (int) ($_POST['student_profile_id'] ?? 0);
        $v['teacher_profile_id'] = (int) ($_POST['teacher_profile_id'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['password_confirm'] ?? '');

        // --- Tên đăng nhập ---
        if ($v['username'] === '') {
            $errors['username'] = 'Vui lòng nhập tên đăng nhập.';
        } elseif (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $v['username'])) {
            $errors['username'] = 'Tên đăng nhập gồm 4-50 ký tự: chữ không dấu, số, dấu gạch dưới hoặc dấu chấm.';
        } elseif (db_scalar('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?', [$v['username'], $id])) {
            $errors['username'] = 'Tên đăng nhập này đã tồn tại.';
        }

        // --- Họ tên ---
        if ($v['full_name'] === '') {
            $errors['full_name'] = 'Vui lòng nhập họ tên.';
        } elseif (mb_strlen($v['full_name']) > 100) {
            $errors['full_name'] = 'Họ tên không được quá 100 ký tự.';
        }

        // --- Email ---
        if ($v['email'] === '') {
            $errors['email'] = 'Vui lòng nhập email.';
        } elseif (mb_strlen($v['email']) > 100 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không đúng định dạng (ví dụ: ten@gmail.com).';
        } elseif (db_scalar('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$v['email'], $id])) {
            $errors['email'] = 'Email này đã được dùng cho tài khoản khác.';
        }

        // --- Vai trò & trạng thái ---
        $roleCode = $roles[$v['role_id']]['code'] ?? null;
        if ($roleCode === null) {
            $errors['role_id'] = 'Vui lòng chọn vai trò.';
        }
        if (!in_array($v['status'], ['active', 'locked'], true)) {
            $errors['status'] = 'Trạng thái không hợp lệ.';
        }

        // --- Mật khẩu: bắt buộc khi thêm mới; khi sửa để trống = giữ nguyên ---
        if (!$editing && $password === '') {
            $errors['password'] = 'Vui lòng nhập mật khẩu.';
        } elseif ($password !== '' && (mb_strlen($password) < 6 || mb_strlen($password) > 100)) {
            $errors['password'] = 'Mật khẩu phải từ 6 đến 100 ký tự.';
        }
        if ($password !== '' && !isset($errors['password']) && $password !== $confirm) {
            $errors['password_confirm'] = 'Mật khẩu nhập lại không khớp.';
        }

        // --- Bảo vệ: không để hệ thống mất hết Admin ---
        if ($editing && $roleCode !== null && !isset($errors['status'])) {
            if ($id === (int) $me['id']) {
                if ($roleCode !== ROLE_ADMIN) {
                    $errors['role_id'] = 'Bạn không thể tự đổi vai trò của chính mình.';
                }
                if ($v['status'] !== 'active') {
                    $errors['status'] = 'Bạn không thể tự khóa tài khoản của mình.';
                }
            } elseif (($roleCode !== ROLE_ADMIN || $v['status'] !== 'active')
                      && ($roles[(int) $existing['role_id']]['code'] ?? '') === ROLE_ADMIN
                      && $existing['status'] === 'active' && is_last_active_admin($id)) {
                $errors['role_id'] = 'Đây là Admin đang hoạt động cuối cùng, không thể đổi vai trò hoặc khóa.';
            }
        }

        // --- Liên kết hồ sơ (chỉ áp dụng cho vai trò Học viên / Giáo viên) ---
        $linkTable = null; $linkId = 0;
        if ($roleCode === ROLE_STUDENT && $v['student_profile_id'] > 0) { $linkTable = 'students'; $linkId = $v['student_profile_id']; }
        if ($roleCode === ROLE_TEACHER && $v['teacher_profile_id'] > 0) { $linkTable = 'teachers'; $linkId = $v['teacher_profile_id']; }
        if ($linkTable !== null) {
            $okIds = array_column($linkTable === 'students' ? $studentProfiles : $teacherProfiles, 'id');
            if (!in_array((string) $linkId, array_map('strval', $okIds), true)) {
                $errors[$linkTable === 'students' ? 'student_profile_id' : 'teacher_profile_id'] = 'Hồ sơ được chọn không hợp lệ hoặc đã gắn với tài khoản khác.';
            }
        }

        // --- Lưu vào CSDL ---
        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                if ($editing) {
                    if ($password !== '') {
                        $pdo->prepare('UPDATE users SET username = ?, full_name = ?, email = ?, role_id = ?, status = ?, password_hash = ? WHERE id = ?')
                            ->execute([$v['username'], $v['full_name'], $v['email'], $v['role_id'], $v['status'], password_hash($password, PASSWORD_DEFAULT), $id]);
                    } else {
                        $pdo->prepare('UPDATE users SET username = ?, full_name = ?, email = ?, role_id = ?, status = ? WHERE id = ?')
                            ->execute([$v['username'], $v['full_name'], $v['email'], $v['role_id'], $v['status'], $id]);
                    }
                    $userId = $id;
                } else {
                    $pdo->prepare('INSERT INTO users (username, password_hash, full_name, email, role_id, status) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$v['username'], password_hash($password, PASSWORD_DEFAULT), $v['full_name'], $v['email'], $v['role_id'], $v['status']]);
                    $userId = (int) $pdo->lastInsertId();
                }
                // Gỡ liên kết cũ rồi gắn lại theo lựa chọn mới
                $pdo->prepare('UPDATE students SET user_id = NULL WHERE user_id = ?')->execute([$userId]);
                $pdo->prepare('UPDATE teachers SET user_id = NULL WHERE user_id = ?')->execute([$userId]);
                if ($linkTable === 'students') {
                    $pdo->prepare('UPDATE students SET user_id = ? WHERE id = ?')->execute([$userId, $linkId]);
                } elseif ($linkTable === 'teachers') {
                    $pdo->prepare('UPDATE teachers SET user_id = ? WHERE id = ?')->execute([$userId, $linkId]);
                }
                $pdo->commit();

                log_activity($editing ? 'account_update' : 'account_create',
                    ($editing ? 'Cập nhật' : 'Tạo') . ' tài khoản ' . $v['username'] . ' (' . $roles[$v['role_id']]['name'] . ')');
                set_flash('success', $editing ? 'Đã cập nhật tài khoản "' . $v['username'] . '".' : 'Đã tạo tài khoản "' . $v['username'] . '".');
                redirect('modules/accounts/index.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $errors['general'] = 'Tên đăng nhập hoặc email đã tồn tại. Vui lòng kiểm tra lại.';
                } else {
                    error_log('Lỗi lưu tài khoản: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa tài khoản' : 'Thêm tài khoản';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8 col-xl-7">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-person-gear text-primary"></i> <?= $editing ? 'Chỉnh sửa tài khoản' : 'Thêm tài khoản mới' ?>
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
            <div class="col-md-6">
              <label class="form-label" for="username">Tên đăng nhập <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('username') ?>" id="username" name="username" maxlength="50" value="<?= e($v['username']) ?>" autocomplete="off">
              <div class="invalid-feedback"><?= e($errors['username'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="full_name">Họ tên <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('full_name') ?>" id="full_name" name="full_name" maxlength="100" value="<?= e($v['full_name']) ?>">
              <div class="invalid-feedback"><?= e($errors['full_name'] ?? '') ?></div>
            </div>
            <div class="col-12">
              <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
              <input type="email" class="form-control<?= $inv('email') ?>" id="email" name="email" maxlength="100" value="<?= e($v['email']) ?>">
              <div class="invalid-feedback"><?= e($errors['email'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="role_id">Vai trò <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('role_id') ?>" id="role_id" name="role_id">
                <option value="0">-- Chọn vai trò --</option>
                <?php foreach ($roles as $r): ?>
                  <option value="<?= (int) $r['id'] ?>" data-code="<?= e($r['code']) ?>"<?= $v['role_id'] === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['role_id'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="status">Trạng thái</label>
              <select class="form-select<?= $inv('status') ?>" id="status" name="status">
                <option value="active"<?= $v['status'] === 'active' ? ' selected' : '' ?>>Đang hoạt động</option>
                <option value="locked"<?= $v['status'] === 'locked' ? ' selected' : '' ?>>Đã khóa</option>
              </select>
              <div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div>
            </div>

            <div class="col-12" id="studentProfileBox" style="display:none">
              <label class="form-label" for="student_profile_id">Liên kết với hồ sơ học viên</label>
              <select class="form-select<?= $inv('student_profile_id') ?>" id="student_profile_id" name="student_profile_id">
                <option value="0">-- Chưa liên kết --</option>
                <?php foreach ($studentProfiles as $p): ?>
                  <option value="<?= (int) $p['id'] ?>"<?= $v['student_profile_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['code']) ?> - <?= e($p['full_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['student_profile_id'] ?? '') ?></div>
              <div class="form-text">Cần liên kết để học viên xem được lịch học, đăng ký khóa học và kết quả của mình.</div>
            </div>
            <div class="col-12" id="teacherProfileBox" style="display:none">
              <label class="form-label" for="teacher_profile_id">Liên kết với hồ sơ giáo viên</label>
              <select class="form-select<?= $inv('teacher_profile_id') ?>" id="teacher_profile_id" name="teacher_profile_id">
                <option value="0">-- Chưa liên kết --</option>
                <?php foreach ($teacherProfiles as $p): ?>
                  <option value="<?= (int) $p['id'] ?>"<?= $v['teacher_profile_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['code']) ?> - <?= e($p['full_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['teacher_profile_id'] ?? '') ?></div>
              <div class="form-text">Cần liên kết để giáo viên xem được lớp được phân công, nhập điểm và chuyên cần.</div>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="password">Mật khẩu <?= $editing ? '' : '<span class="text-danger">*</span>' ?></label>
              <input type="password" class="form-control<?= $inv('password') ?>" id="password" name="password" maxlength="100" autocomplete="new-password">
              <div class="invalid-feedback"><?= e($errors['password'] ?? '') ?></div>
              <div class="form-text"><?= $editing ? 'Để trống nếu không muốn đổi mật khẩu.' : 'Từ 6 đến 100 ký tự.' ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="password_confirm">Nhập lại mật khẩu</label>
              <input type="password" class="form-control<?= $inv('password_confirm') ?>" id="password_confirm" name="password_confirm" maxlength="100" autocomplete="new-password">
              <div class="invalid-feedback"><?= e($errors['password_confirm'] ?? '') ?></div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Tạo tài khoản' ?></button>
            <a href="<?= e(url('modules/accounts/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
// Chỉ hiện ô "liên kết hồ sơ" khi chọn vai trò Học viên hoặc Giáo viên
(function () {
  var role = document.getElementById('role_id');
  function sync() {
    var code = role.options[role.selectedIndex] ? role.options[role.selectedIndex].getAttribute('data-code') : '';
    document.getElementById('studentProfileBox').style.display = code === 'student' ? '' : 'none';
    document.getElementById('teacherProfileBox').style.display = code === 'teacher' ? '' : 'none';
  }
  role.addEventListener('change', sync);
  sync();
})();
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
