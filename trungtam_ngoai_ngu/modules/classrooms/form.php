<?php
// 4.9 Quản lý phòng học - Thêm mới / Chỉnh sửa. Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN]);

const ROOM_MAX_CAPACITY = 500;

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT * FROM classrooms WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy phòng học cần sửa.');
        redirect('modules/classrooms/index.php');
    }
}

$v = [
    'room_code' => $existing['room_code'] ?? '',
    'name'      => $existing['name'] ?? '',
    'capacity'  => isset($existing['capacity']) ? (string) $existing['capacity'] : '',
    'status'    => $existing['status'] ?? 'available',
];
$errors = [];
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['room_code'] = trim((string) ($_POST['room_code'] ?? ''));
        $v['name']      = normalize_spaces((string) ($_POST['name'] ?? ''));
        $v['capacity']  = trim((string) ($_POST['capacity'] ?? ''));
        $v['status']    = (string) ($_POST['status'] ?? 'available');

        // --- Mã phòng ---
        if ($v['room_code'] === '') {
            $errors['room_code'] = 'Vui lòng nhập mã phòng.';
        } elseif (!preg_match('/^[A-Za-z0-9-]{2,20}$/', $v['room_code'])) {
            $errors['room_code'] = 'Mã phòng gồm 2-20 ký tự: chữ không dấu, số hoặc dấu gạch ngang.';
        } elseif (db_scalar('SELECT COUNT(*) FROM classrooms WHERE room_code = ? AND id <> ?', [$v['room_code'], $id])) {
            $errors['room_code'] = 'Mã phòng này đã tồn tại.';
        }

        // --- Tên phòng ---
        if ($v['name'] === '') {
            $errors['name'] = 'Vui lòng nhập tên phòng.';
        } elseif (mb_strlen($v['name']) > 100) {
            $errors['name'] = 'Tên phòng không được quá 100 ký tự.';
        } elseif (!preg_match('/^[\p{L}0-9 .,()\/-]+$/u', $v['name'])) {
            $errors['name'] = 'Tên phòng chỉ được chứa chữ, số, khoảng trắng và các ký tự . , ( ) / -';
        } elseif (db_scalar('SELECT COUNT(*) FROM classrooms WHERE name = ? AND id <> ?', [$v['name'], $id])) {
            $errors['name'] = 'Tên phòng này đã tồn tại.';
        }

        // --- Sức chứa ---
        $capacity = 0;
        if ($v['capacity'] === '') {
            $errors['capacity'] = 'Vui lòng nhập sức chứa.';
        } elseif (!preg_match('/^\d+$/', $v['capacity'])) {
            $errors['capacity'] = 'Sức chứa phải là số nguyên dương.';
        } else {
            $capacity = (int) $v['capacity'];
            if ($capacity < 1 || $capacity > ROOM_MAX_CAPACITY) {
                $errors['capacity'] = 'Sức chứa phải từ 1 đến ' . ROOM_MAX_CAPACITY . ' chỗ.';
            }
        }

        // --- Trạng thái ---
        if (!in_array($v['status'], ['available', 'maintenance'], true)) {
            $errors['status'] = 'Trạng thái không hợp lệ.';
        }

        // --- Khi sửa phòng đang được dùng: không làm hỏng các lớp và lịch học hiện có ---
        if ($editing) {
            // Giảm sức chứa: không được nhỏ hơn sĩ số tối đa của lớp đang dùng phòng (phòng chính hoặc có buổi học sắp tới)
            if (!isset($errors['capacity'])) {
                $stmt = db()->prepare(
                    "SELECT k.class_code, k.max_students FROM classes k
                      WHERE k.status <> 'closed'
                        AND (k.classroom_id = ? OR EXISTS (SELECT 1 FROM schedules s WHERE s.class_id = k.id AND s.classroom_id = ? AND s.study_date >= ?))
                        AND k.max_students > ?
                      ORDER BY k.max_students DESC LIMIT 1"
                );
                $stmt->execute([$id, $id, $today, $capacity]);
                $tooBig = $stmt->fetch();
                if ($tooBig) {
                    $errors['capacity'] = 'Lớp ' . $tooBig['class_code'] . ' (sĩ số tối đa ' . $tooBig['max_students'] . ') đang dùng phòng này nên sức chứa không được nhỏ hơn ' . $tooBig['max_students'] . '.';
                }
            }
            // Đưa vào bảo trì: không được còn buổi học sắp tới
            if (!isset($errors['status']) && $v['status'] === 'maintenance' && $existing['status'] !== 'maintenance') {
                $upcoming = (int) db_scalar(
                    "SELECT COUNT(*) FROM schedules s JOIN classes k ON k.id = s.class_id
                      WHERE s.classroom_id = ? AND s.study_date >= ? AND k.status <> 'closed'",
                    [$id, $today]
                );
                if ($upcoming > 0) {
                    $errors['status'] = 'Phòng còn ' . $upcoming . ' buổi học sắp tới. Hãy chuyển các buổi đó sang phòng khác ở mục Quản lý lịch học trước khi đưa phòng vào bảo trì.';
                }
            }
        }

        // --- Lưu ---
        if (!$errors) {
            try {
                if ($editing) {
                    db()->prepare('UPDATE classrooms SET room_code = ?, name = ?, capacity = ?, status = ? WHERE id = ?')
                        ->execute([$v['room_code'], $v['name'], $capacity, $v['status'], $id]);
                } else {
                    db()->prepare('INSERT INTO classrooms (room_code, name, capacity, status) VALUES (?, ?, ?, ?)')
                        ->execute([$v['room_code'], $v['name'], $capacity, $v['status']]);
                }
                log_activity($editing ? 'classroom_update' : 'classroom_create',
                    ($editing ? 'Cập nhật' : 'Thêm') . ' phòng ' . $v['room_code'] . ' - ' . $v['name']);
                set_flash('success', $editing ? 'Đã cập nhật phòng "' . $v['room_code'] . '".' : 'Đã thêm phòng "' . $v['room_code'] . '".');
                redirect('modules/classrooms/index.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors['general'] = 'Mã phòng đã tồn tại. Vui lòng kiểm tra lại.';
                } else {
                    error_log('Lỗi lưu phòng học: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa phòng học' : 'Thêm phòng học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-7 col-xl-6">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-door-open text-primary"></i> <?= $editing ? 'Chỉnh sửa phòng học' : 'Thêm phòng học mới' ?></div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?>
          <div class="alert alert-danger"><?= e($errors['general']) ?></div>
        <?php elseif ($errors): ?>
          <div class="alert alert-danger">Vui lòng kiểm tra lại các trường báo lỗi bên dưới.</div>
        <?php endif; ?>

        <form method="post" novalidate>
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-5">
              <label class="form-label" for="room_code">Mã phòng <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('room_code') ?>" id="room_code" name="room_code" maxlength="20" value="<?= e($v['room_code']) ?>" placeholder="VD: P202">
              <div class="invalid-feedback"><?= e($errors['room_code'] ?? '') ?></div>
            </div>
            <div class="col-md-7">
              <label class="form-label" for="name">Tên phòng <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('name') ?>" id="name" name="name" maxlength="100" value="<?= e($v['name']) ?>" placeholder="VD: Phòng 202">
              <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
            </div>
            <div class="col-md-5">
              <label class="form-label" for="capacity">Sức chứa (chỗ) <span class="text-danger">*</span></label>
              <input type="text" inputmode="numeric" class="form-control<?= $inv('capacity') ?>" id="capacity" name="capacity" value="<?= e($v['capacity']) ?>">
              <div class="invalid-feedback"><?= e($errors['capacity'] ?? '') ?></div>
            </div>
            <div class="col-md-7">
              <label class="form-label" for="status">Trạng thái</label>
              <select class="form-select<?= $inv('status') ?>" id="status" name="status">
                <option value="available"<?= $v['status'] === 'available' ? ' selected' : '' ?>>Sẵn sàng</option>
                <option value="maintenance"<?= $v['status'] === 'maintenance' ? ' selected' : '' ?>>Đang bảo trì</option>
              </select>
              <div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div>
              <div class="form-text">Phòng đang bảo trì không được chọn khi tạo lớp hoặc xếp lịch mới.</div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Thêm phòng' ?></button>
            <a href="<?= e(url('modules/classrooms/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
