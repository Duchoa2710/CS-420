<?php
// 4.8 Quản lý lịch học - Thêm mới / Chỉnh sửa. Admin và Giáo vụ.
// Giáo viên của buổi học luôn là giáo viên phụ trách lớp (không chọn riêng để tránh lệch dữ liệu).
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../classes/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;
$hasAttendance = false;

if ($editing) {
    $stmt = db()->prepare('SELECT s.*, k.status AS class_status FROM schedules s JOIN classes k ON k.id = s.class_id WHERE s.id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy buổi học cần sửa.');
        redirect('modules/schedules/index.php');
    }
    if ($existing['class_status'] === 'closed') {
        set_flash('warning', 'Lớp đã đóng nên không thể chỉnh sửa lịch học.');
        redirect('modules/schedules/index.php');
    }
    $hasAttendance = schedule_has_attendance((int) $existing['class_id'], $existing['study_date']);
}

// Lớp chưa đóng (giữ lại lớp hiện tại khi sửa) và phòng sẵn sàng
$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.teacher_id, k.max_students, k.start_date, k.end_date, k.delivery_mode, t.full_name AS teacher_name
       FROM classes k JOIN teachers t ON t.id = k.teacher_id
      WHERE k.status <> 'closed' OR k.id = ? ORDER BY k.class_code"
);
$stmt->execute([(int) ($existing['class_id'] ?? 0)]);
$classes = array_column($stmt->fetchAll(), null, 'id');

$stmt = db()->prepare("SELECT id, room_code, name, capacity, is_virtual FROM classrooms WHERE status = 'available' OR id = ? ORDER BY room_code");
$stmt->execute([(int) ($existing['classroom_id'] ?? 0)]);
$rooms = array_column($stmt->fetchAll(), null, 'id');

$v = [
    'class_id'     => (int) ($existing['class_id'] ?? (int) ($_GET['class'] ?? 0)),
    'classroom_id' => (int) ($existing['classroom_id'] ?? 0),
    'study_date'   => $existing['study_date'] ?? '',
    'start_time'   => isset($existing['start_time']) ? format_time($existing['start_time']) : '',
    'end_time'     => isset($existing['end_time']) ? format_time($existing['end_time']) : '',
    'note'         => $existing['note'] ?? '',
    'repeat'       => false,
    'repeat_until' => '',
];
// Khi chọn sẵn lớp qua URL (?class=1) thì gợi ý phòng chính của lớp
if (!$editing && $v['class_id'] > 0 && isset($classes[$v['class_id']])) {
    $v['classroom_id'] = (int) db_scalar('SELECT COALESCE(classroom_id, 0) FROM classes WHERE id = ?', [$v['class_id']]);
}
// Lớp online mà chưa có phòng gợi ý thì chọn sẵn phòng học trực tuyến
if (!$editing && $v['class_id'] > 0 && $v['classroom_id'] === 0 && isset($classes[$v['class_id']]) && $classes[$v['class_id']]['delivery_mode'] === 'online') {
    foreach ($rooms as $rm) {
        if ((int) $rm['is_virtual'] === 1) {
            $v['classroom_id'] = (int) $rm['id'];
            break;
        }
    }
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['class_id']     = (int) ($_POST['class_id'] ?? 0);
        $v['classroom_id'] = (int) ($_POST['classroom_id'] ?? 0);
        $v['study_date']   = trim((string) ($_POST['study_date'] ?? ''));
        $v['start_time']   = trim((string) ($_POST['start_time'] ?? ''));
        $v['end_time']     = trim((string) ($_POST['end_time'] ?? ''));
        $v['note']         = trim((string) ($_POST['note'] ?? ''));
        $v['repeat']       = !$editing && isset($_POST['repeat']);
        $v['repeat_until'] = trim((string) ($_POST['repeat_until'] ?? ''));

        // --- Lớp ---
        $class = $classes[$v['class_id']] ?? null;
        if ($class === null) {
            $errors['class_id'] = 'Vui lòng chọn lớp học.';
        }

        // --- Phòng: sẵn sàng và đủ chỗ cho sĩ số tối đa của lớp ---
        $room = $rooms[$v['classroom_id']] ?? null;
        if ($room === null) {
            $errors['classroom_id'] = 'Vui lòng chọn phòng học.';
        } elseif ($class !== null && (int) $class['max_students'] > (int) $room['capacity']) {
            $errors['classroom_id'] = 'Phòng ' . $room['room_code'] . ' chỉ chứa ' . $room['capacity'] . ' người, không đủ cho sĩ số tối đa ' . $class['max_students'] . ' của lớp.';
        } elseif ($class !== null && ($class['delivery_mode'] === 'online') !== ((int) $room['is_virtual'] === 1)) {
            $errors['classroom_id'] = $class['delivery_mode'] === 'online'
                ? 'Lớp học online phải dùng phòng học trực tuyến.'
                : 'Lớp học trực tiếp không dùng phòng học trực tuyến.';
        }

        // --- Ngày học: hợp lệ và nằm trong thời gian của lớp ---
        if ($v['study_date'] === '') {
            $errors['study_date'] = 'Vui lòng chọn ngày học.';
        } elseif (!is_valid_date($v['study_date'])) {
            $errors['study_date'] = 'Ngày học không hợp lệ.';
        } elseif ($class !== null && ($v['study_date'] < $class['start_date'] || $v['study_date'] > $class['end_date'])) {
            $errors['study_date'] = 'Ngày học phải nằm trong thời gian của lớp (' . format_date($class['start_date']) . ' - ' . format_date($class['end_date']) . ').';
        }

        // --- Giờ bắt đầu / kết thúc ---
        if ($v['start_time'] === '') {
            $errors['start_time'] = 'Vui lòng chọn giờ bắt đầu.';
        } elseif (!is_valid_time($v['start_time'])) {
            $errors['start_time'] = 'Giờ bắt đầu không hợp lệ.';
        } elseif ($v['start_time'] < SCHEDULE_MIN_TIME) {
            $errors['start_time'] = 'Giờ bắt đầu không được sớm hơn ' . SCHEDULE_MIN_TIME . '.';
        }
        if ($v['end_time'] === '') {
            $errors['end_time'] = 'Vui lòng chọn giờ kết thúc.';
        } elseif (!is_valid_time($v['end_time'])) {
            $errors['end_time'] = 'Giờ kết thúc không hợp lệ.';
        } elseif ($v['end_time'] > SCHEDULE_MAX_TIME) {
            $errors['end_time'] = 'Giờ kết thúc không được muộn hơn ' . SCHEDULE_MAX_TIME . '.';
        } elseif (!isset($errors['start_time']) && $v['end_time'] <= $v['start_time']) {
            $errors['end_time'] = 'Giờ kết thúc phải sau giờ bắt đầu.';
        }

        // --- Ghi chú ---
        if (mb_strlen($v['note']) > 255) {
            $errors['note'] = 'Ghi chú không được quá 255 ký tự.';
        }

        // --- Buổi đã điểm danh: không được đổi lớp hoặc ngày ---
        if ($editing && $hasAttendance && !isset($errors['class_id']) && !isset($errors['study_date'])
            && ($v['class_id'] !== (int) $existing['class_id'] || $v['study_date'] !== $existing['study_date'])) {
            $errors['general'] = 'Buổi học này đã có điểm danh nên không thể đổi lớp hoặc ngày học.';
        }

        // --- Danh sách ngày cần tạo (một buổi, hoặc lặp hàng tuần) ---
        $dates = [];
        if (!isset($errors['study_date'])) {
            $dates[] = $v['study_date'];
            if ($v['repeat']) {
                if ($v['repeat_until'] === '' || !is_valid_date($v['repeat_until'])) {
                    $errors['repeat_until'] = 'Vui lòng chọn ngày kết thúc lặp lại hợp lệ.';
                } elseif ($v['repeat_until'] < $v['study_date']) {
                    $errors['repeat_until'] = 'Ngày kết thúc lặp lại phải sau hoặc bằng ngày học đầu tiên.';
                } elseif ($class !== null && $v['repeat_until'] > $class['end_date']) {
                    $errors['repeat_until'] = 'Không được lặp quá ngày kết thúc của lớp (' . format_date($class['end_date']) . ').';
                } else {
                    for ($d = strtotime($v['study_date'] . ' +7 days'); $d <= strtotime($v['repeat_until']); $d = strtotime('+7 days', $d)) {
                        $dates[] = date('Y-m-d', $d);
                    }
                    if (count($dates) > SCHEDULE_MAX_REPEAT) {
                        $errors['repeat_until'] = 'Một lần chỉ tạo tối đa ' . SCHEDULE_MAX_REPEAT . ' buổi. Vui lòng chọn ngày kết thúc sớm hơn.';
                    }
                }
            }
        }

        // --- Kiểm tra trùng giờ giáo viên / phòng cho từng ngày ---
        if (!$errors) {
            // Sửa buổi cùng lớp thì giữ giáo viên cũ (không viết lại lịch sử); đổi lớp thì lấy giáo viên của lớp mới
            $teacherId = ($editing && $v['class_id'] === (int) $existing['class_id']) ? (int) $existing['teacher_id'] : (int) $class['teacher_id'];
            $problems = [];
            foreach ($dates as $date) {
                $c = schedule_conflicts($teacherId, $v['classroom_id'], $date, $v['start_time'], $v['end_time'], $editing ? $id : 0);
                if ($c) {
                    $problems[] = format_date($date) . ': ' . implode('; ', array_unique($c));
                }
            }
            if ($problems) {
                $shown = array_slice($problems, 0, 5);
                $errors['general'] = 'Trùng lịch, không thể lưu. ' . implode(' | ', $shown) . (count($problems) > 5 ? ' ... (và ' . (count($problems) - 5) . ' ngày khác)' : '');
            }
        }

        // --- Lưu (tất cả hoặc không buổi nào) ---
        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $note = $v['note'] === '' ? null : $v['note'];
                if ($editing) {
                    $pdo->prepare('UPDATE schedules SET class_id = ?, teacher_id = ?, classroom_id = ?, study_date = ?, start_time = ?, end_time = ?, note = ? WHERE id = ?')
                        ->execute([$v['class_id'], $teacherId, $v['classroom_id'], $v['study_date'], $v['start_time'] . ':00', $v['end_time'] . ':00', $note, $id]);
                } else {
                    $ins = $pdo->prepare('INSERT INTO schedules (class_id, teacher_id, classroom_id, study_date, start_time, end_time, note) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    foreach ($dates as $date) {
                        $ins->execute([$v['class_id'], $teacherId, $v['classroom_id'], $date, $v['start_time'] . ':00', $v['end_time'] . ':00', $note]);
                    }
                }
                $pdo->commit();
                $count = count($dates);
                log_activity($editing ? 'schedule_update' : 'schedule_create',
                    ($editing ? 'Sửa lịch học' : 'Thêm ' . $count . ' buổi học') . ' lớp ' . $class['class_code'] . ' ngày ' . format_date($v['study_date']));
                set_flash('success', $editing ? 'Đã cập nhật buổi học.' : 'Đã thêm ' . $count . ' buổi học cho lớp ' . $class['class_code'] . '.');
                redirect('modules/schedules/index.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Lỗi lưu lịch học: ' . $e->getMessage());
                $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa lịch học' : 'Thêm lịch học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar3 text-primary"></i> <?= $editing ? 'Chỉnh sửa buổi học' : 'Thêm lịch học mới' ?></div>
      <div class="card-body">
        <?php if ($hasAttendance): ?>
          <div class="alert alert-info py-2">Buổi học này đã có điểm danh: bạn chỉ sửa được giờ học, phòng và ghi chú (không đổi được lớp hoặc ngày).</div>
        <?php endif; ?>
        <?php if (isset($errors['general'])): ?>
          <div class="alert alert-danger"><?= e($errors['general']) ?></div>
        <?php elseif ($errors): ?>
          <div class="alert alert-danger">Vui lòng kiểm tra lại các trường báo lỗi bên dưới.</div>
        <?php endif; ?>

        <form method="post" novalidate>
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="class_id">Lớp học <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('class_id') ?>" id="class_id" name="class_id">
                <option value="0">-- Chọn lớp --</option>
                <?php foreach ($classes as $k): ?>
                  <option value="<?= (int) $k['id'] ?>"<?= $v['class_id'] === (int) $k['id'] ? ' selected' : '' ?>><?= e($k['class_code']) ?> - <?= e($k['name']) ?> (GV: <?= e($k['teacher_name']) ?>)</option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['class_id'] ?? '') ?></div>
              <div class="form-text">Giáo viên của buổi học là giáo viên phụ trách lớp.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="classroom_id">Phòng học <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('classroom_id') ?>" id="classroom_id" name="classroom_id">
                <option value="0">-- Chọn phòng --</option>
                <?php foreach ($rooms as $r): ?>
                  <option value="<?= (int) $r['id'] ?>"<?= $v['classroom_id'] === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['room_code']) ?> - <?= e($r['name']) ?> (<?= (int) $r['capacity'] ?> chỗ)</option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['classroom_id'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="study_date">Ngày học <span class="text-danger">*</span></label>
              <input type="date" class="form-control<?= $inv('study_date') ?>" id="study_date" name="study_date" value="<?= e($v['study_date']) ?>">
              <div class="invalid-feedback"><?= e($errors['study_date'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="start_time">Giờ bắt đầu <span class="text-danger">*</span></label>
              <input type="time" class="form-control<?= $inv('start_time') ?>" id="start_time" name="start_time" value="<?= e($v['start_time']) ?>">
              <div class="invalid-feedback"><?= e($errors['start_time'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="end_time">Giờ kết thúc <span class="text-danger">*</span></label>
              <input type="time" class="form-control<?= $inv('end_time') ?>" id="end_time" name="end_time" value="<?= e($v['end_time']) ?>">
              <div class="invalid-feedback"><?= e($errors['end_time'] ?? '') ?></div>
            </div>
            <div class="col-12">
              <label class="form-label" for="note">Ghi chú</label>
              <input type="text" class="form-control<?= $inv('note') ?>" id="note" name="note" maxlength="255" value="<?= e($v['note']) ?>">
              <div class="invalid-feedback"><?= e($errors['note'] ?? '') ?></div>
            </div>

            <?php if (!$editing): ?>
              <div class="col-12">
                <div class="border rounded p-3">
                  <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="repeat" name="repeat" value="1"<?= $v['repeat'] ? ' checked' : '' ?>>
                    <label class="form-check-label" for="repeat">Lặp lại hàng tuần (cùng thứ, cùng giờ, cùng phòng)</label>
                  </div>
                  <div id="repeatBox" style="display:none">
                    <label class="form-label small mb-1" for="repeat_until">Lặp lại đến ngày</label>
                    <input type="date" class="form-control<?= $inv('repeat_until') ?>" id="repeat_until" name="repeat_until" value="<?= e($v['repeat_until']) ?>">
                    <div class="invalid-feedback"><?= e($errors['repeat_until'] ?? '') ?></div>
                    <div class="form-text">Tối đa <?= SCHEDULE_MAX_REPEAT ?> buổi một lần. Nếu có một ngày bị trùng, hệ thống không tạo buổi nào và báo rõ ngày trùng.</div>
                  </div>
                </div>
              </div>
            <?php endif; ?>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Thêm lịch học' ?></button>
            <a href="<?= e(url('modules/schedules/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php if (!$editing): ?>
<script>
(function () {
  var cb = document.getElementById('repeat'), box = document.getElementById('repeatBox');
  function sync() { box.style.display = cb.checked ? '' : 'none'; }
  cb.addEventListener('change', sync); sync();
})();
</script>
<?php endif; ?>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
