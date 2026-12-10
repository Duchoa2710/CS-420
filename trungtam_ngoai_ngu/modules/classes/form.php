<?php
// 4.6 Quản lý lớp học - Tạo mới / Chỉnh sửa (form.php = tạo, form.php?id=1 = sửa). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$id      = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$existing = null;

if ($editing) {
    $stmt = db()->prepare('SELECT * FROM classes WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        set_flash('danger', 'Không tìm thấy lớp học cần sửa.');
        redirect('modules/classes/index.php');
    }
    if ($existing['status'] === 'closed') {
        set_flash('warning', 'Lớp đã đóng nên không thể chỉnh sửa.');
        redirect('modules/classes/index.php');
    }
}
$enrolled = $editing ? class_enrolled_count($id) : 0;

// Danh sách chọn: chỉ khóa học đang mở, giáo viên đang giảng dạy, phòng sẵn sàng (giữ lại giá trị cũ khi sửa)
$stmt = db()->prepare("SELECT id, course_code, name, level FROM courses WHERE status = 'open' OR id = ? ORDER BY course_code");
$stmt->execute([(int) ($existing['course_id'] ?? 0)]);
$courses = array_column($stmt->fetchAll(), null, 'id');

$stmt = db()->prepare("SELECT id, teacher_code, full_name, specialty FROM teachers WHERE status = 'active' OR id = ? ORDER BY teacher_code");
$stmt->execute([(int) ($existing['teacher_id'] ?? 0)]);
$teachers = array_column($stmt->fetchAll(), null, 'id');

$stmt = db()->prepare("SELECT id, room_code, name, capacity, is_virtual FROM classrooms WHERE status = 'available' OR id = ? ORDER BY room_code");
$stmt->execute([(int) ($existing['classroom_id'] ?? 0)]);
$rooms = array_column($stmt->fetchAll(), null, 'id');

$statuses = allowed_class_statuses($existing['status'] ?? null);

$v = [
    'class_code'   => $existing['class_code'] ?? '',
    'name'         => $existing['name'] ?? '',
    'course_id'    => (int) ($existing['course_id'] ?? 0),
    'teacher_id'   => (int) ($existing['teacher_id'] ?? 0),
    'classroom_id' => (int) ($existing['classroom_id'] ?? 0),
    'max_students' => isset($existing['max_students']) ? (string) $existing['max_students'] : '',
    'start_date'   => $existing['start_date'] ?? '',
    'end_date'     => $existing['end_date'] ?? '',
    'status'       => $existing['status'] ?? 'open',
    'delivery_mode' => $existing['delivery_mode'] ?? 'offline',
    'meeting_url'  => $existing['meeting_url'] ?? '',
    'meeting_info' => $existing['meeting_info'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['class_code']   = trim((string) ($_POST['class_code'] ?? ''));
        $v['name']         = normalize_spaces((string) ($_POST['name'] ?? ''));
        $v['course_id']    = (int) ($_POST['course_id'] ?? 0);
        $v['teacher_id']   = (int) ($_POST['teacher_id'] ?? 0);
        $v['classroom_id'] = (int) ($_POST['classroom_id'] ?? 0);
        $v['max_students'] = trim((string) ($_POST['max_students'] ?? ''));
        $v['start_date']   = trim((string) ($_POST['start_date'] ?? ''));
        $v['end_date']     = trim((string) ($_POST['end_date'] ?? ''));
        $v['status']       = (string) ($_POST['status'] ?? 'open');
        $v['delivery_mode'] = (string) ($_POST['delivery_mode'] ?? 'offline');
        $v['meeting_url']  = trim((string) ($_POST['meeting_url'] ?? ''));
        $v['meeting_info'] = trim((string) ($_POST['meeting_info'] ?? ''));

        // --- Mã & tên lớp ---
        if ($v['class_code'] === '') {
            $errors['class_code'] = 'Vui lòng nhập mã lớp.';
        } elseif (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $v['class_code'])) {
            $errors['class_code'] = 'Mã lớp gồm 3-20 ký tự: chữ không dấu, số hoặc dấu gạch ngang.';
        } elseif (db_scalar('SELECT COUNT(*) FROM classes WHERE class_code = ? AND id <> ?', [$v['class_code'], $id])) {
            $errors['class_code'] = 'Mã lớp này đã tồn tại.';
        }
        if ($v['name'] === '') {
            $errors['name'] = 'Vui lòng nhập tên lớp.';
        } elseif (mb_strlen($v['name']) > 150) {
            $errors['name'] = 'Tên lớp không được quá 150 ký tự.';
        }

        // --- Khóa học: phải tồn tại và đang mở; không đổi khóa khi lớp đã có học viên ---
        if (!isset($courses[$v['course_id']])) {
            $errors['course_id'] = 'Vui lòng chọn khóa học.';
        } elseif ($editing && $v['course_id'] !== (int) $existing['course_id'] && $enrolled > 0) {
            $errors['course_id'] = 'Không thể đổi khóa học vì lớp đã có ' . $enrolled . ' học viên đăng ký (học phí đã tính theo khóa cũ).';
        }

        // --- Giáo viên ---
        if (!isset($teachers[$v['teacher_id']])) {
            $errors['teacher_id'] = 'Vui lòng chọn giáo viên.';
        }

        // --- Sĩ số tối đa ---
        $max = 0;
        if ($v['max_students'] === '') {
            $errors['max_students'] = 'Vui lòng nhập số học viên tối đa.';
        } elseif (!preg_match('/^\d+$/', $v['max_students'])) {
            $errors['max_students'] = 'Số học viên tối đa phải là số nguyên dương.';
        } else {
            $max = (int) $v['max_students'];
            if ($max < 1 || $max > CLASS_MAX_STUDENTS) {
                $errors['max_students'] = 'Số học viên tối đa phải từ 1 đến ' . CLASS_MAX_STUDENTS . '.';
            } elseif ($editing && $max < $enrolled) {
                $errors['max_students'] = 'Lớp hiện có ' . $enrolled . ' học viên, không thể đặt sĩ số tối đa thấp hơn.';
            }
        }

        // --- Phòng học (không bắt buộc): phải sẵn sàng và đủ chỗ ---
        if ($v['classroom_id'] !== 0) {
            if (!isset($rooms[$v['classroom_id']])) {
                $errors['classroom_id'] = 'Phòng học không hợp lệ.';
            } elseif ($max > 0 && !isset($errors['max_students']) && $max > (int) $rooms[$v['classroom_id']]['capacity']) {
                $errors['classroom_id'] = 'Phòng ' . $rooms[$v['classroom_id']]['room_code'] . ' chỉ chứa ' . $rooms[$v['classroom_id']]['capacity']
                    . ' người, không đủ cho sĩ số tối đa ' . $max . '.';
            }
        }

        // --- Hình thức học: trực tiếp / online (online bắt buộc có link phòng học) ---
        if (!in_array($v['delivery_mode'], ['offline', 'online'], true)) {
            $errors['delivery_mode'] = 'Hình thức học không hợp lệ.';
        } else {
            $isOnline = $v['delivery_mode'] === 'online';
            if ($isOnline) {
                if ($v['meeting_url'] === '') {
                    $errors['meeting_url'] = 'Lớp online phải có link phòng học (Zoom, Google Meet, Teams...).';
                } elseif (!is_valid_meeting_url($v['meeting_url'])) {
                    $errors['meeting_url'] = 'Link không hợp lệ: phải bắt đầu bằng http:// hoặc https:// và tối đa 255 ký tự.';
                }
            }
            if (mb_strlen($v['meeting_info']) > 255) {
                $errors['meeting_info'] = 'Thông tin phòng học không được quá 255 ký tự.';
            }
            // Phòng chính phải cùng loại với hình thức học
            if ($v['classroom_id'] !== 0 && isset($rooms[$v['classroom_id']]) && !isset($errors['classroom_id'])) {
                $roomVirtual = (int) $rooms[$v['classroom_id']]['is_virtual'] === 1;
                if ($isOnline && !$roomVirtual) {
                    $errors['classroom_id'] = 'Lớp online chỉ dùng phòng học trực tuyến (hoặc để trống).';
                } elseif (!$isOnline && $roomVirtual) {
                    $errors['classroom_id'] = 'Lớp học trực tiếp không dùng phòng học trực tuyến.';
                }
            }
            // Đã có lịch học thì không đổi hình thức (phòng của các buổi sẽ không còn phù hợp)
            if ($editing && $v['delivery_mode'] !== $existing['delivery_mode']
                && (int) db_scalar('SELECT COUNT(*) FROM schedules WHERE class_id = ?', [$id]) > 0) {
                $errors['delivery_mode'] = 'Lớp đã có lịch học nên không thể đổi hình thức học. Hãy xóa lịch học của lớp trước.';
            }
        }

        // --- Ngày bắt đầu / kết thúc ---
        if ($v['start_date'] === '') {
            $errors['start_date'] = 'Vui lòng chọn ngày khai giảng.';
        } elseif (!is_valid_date($v['start_date'])) {
            $errors['start_date'] = 'Ngày khai giảng không hợp lệ.';
        }
        if ($v['end_date'] === '') {
            $errors['end_date'] = 'Vui lòng chọn ngày kết thúc.';
        } elseif (!is_valid_date($v['end_date'])) {
            $errors['end_date'] = 'Ngày kết thúc không hợp lệ.';
        } elseif (!isset($errors['start_date']) && $v['end_date'] < $v['start_date']) {
            $errors['end_date'] = 'Ngày kết thúc phải sau hoặc bằng ngày khai giảng.';
        }

        // --- Trạng thái: chỉ đi một chiều ---
        if (!in_array($v['status'], $statuses, true)) {
            $errors['status'] = 'Trạng thái không hợp lệ (lớp chỉ chuyển theo chiều: nhận đăng ký -> đang học -> đã đóng).';
        }

        // --- Đổi giáo viên: các buổi học sắp tới chuyển theo, không được trùng giờ dạy của giáo viên mới ---
        $teacherChanged = $editing && !isset($errors['teacher_id']) && $v['teacher_id'] !== (int) $existing['teacher_id'];
        $today = date('Y-m-d');
        if ($teacherChanged) {
            $conflicts = (int) db_scalar(
                'SELECT COUNT(*) FROM schedules s
                   JOIN schedules o ON o.teacher_id = ? AND o.class_id <> s.class_id AND o.study_date = s.study_date
                                   AND o.start_time < s.end_time AND s.start_time < o.end_time
                  WHERE s.class_id = ? AND s.study_date >= ?',
                [$v['teacher_id'], $id, $today]
            );
            if ($conflicts > 0) {
                $errors['teacher_id'] = 'Giáo viên này bị trùng giờ dạy ở ' . $conflicts . ' buổi sắp tới của lớp. Vui lòng chọn giáo viên khác.';
            }
        }

        // --- Lưu (một transaction để các bảng liên quan luôn nhất quán) ---
        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $room = $v['classroom_id'] === 0 ? null : $v['classroom_id'];
                $isOnline = $v['delivery_mode'] === 'online';
                $meetUrl  = $isOnline ? $v['meeting_url'] : null;
                $meetInfo = ($isOnline && $v['meeting_info'] !== '') ? $v['meeting_info'] : null;
                if ($editing) {
                    $pdo->prepare('UPDATE classes SET class_code = ?, name = ?, course_id = ?, teacher_id = ?, classroom_id = ?, max_students = ?, start_date = ?, end_date = ?, status = ?, delivery_mode = ?, meeting_url = ?, meeting_info = ? WHERE id = ?')
                        ->execute([$v['class_code'], $v['name'], $v['course_id'], $v['teacher_id'], $room, $max, $v['start_date'], $v['end_date'], $v['status'], $v['delivery_mode'], $meetUrl, $meetInfo, $id]);
                    $classId = $id;
                    if ($teacherChanged) {
                        $pdo->prepare('UPDATE schedules SET teacher_id = ? WHERE class_id = ? AND study_date >= ?')
                            ->execute([$v['teacher_id'], $id, $today]);
                    }
                } else {
                    $pdo->prepare('INSERT INTO classes (class_code, name, course_id, teacher_id, classroom_id, max_students, start_date, end_date, status, delivery_mode, meeting_url, meeting_info) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$v['class_code'], $v['name'], $v['course_id'], $v['teacher_id'], $room, $max, $v['start_date'], $v['end_date'], $v['status'], $v['delivery_mode'], $meetUrl, $meetInfo]);
                    $classId = (int) $pdo->lastInsertId();
                }
                if (!$editing || $v['status'] !== $existing['status']) {
                    sync_enrollments_for_status($pdo, $classId, $v['status']);
                }
                $pdo->commit();

                log_activity($editing ? 'class_update' : 'class_create',
                    ($editing ? 'Cập nhật' : 'Mở') . ' lớp ' . $v['class_code'] . ' - ' . $v['name']);
                set_flash('success', $editing ? 'Đã cập nhật lớp "' . $v['class_code'] . '".' : 'Đã tạo lớp "' . $v['class_code'] . '".');
                redirect('modules/classes/index.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $errors['general'] = 'Mã lớp đã tồn tại hoặc dữ liệu liên quan không còn hợp lệ. Vui lòng kiểm tra lại.';
                } else {
                    error_log('Lỗi lưu lớp học: ' . $e->getMessage());
                    $errors['general'] = 'Không lưu được dữ liệu. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = $editing ? 'Sửa lớp học' : 'Tạo lớp học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9 col-xl-8">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-easel text-primary"></i> <?= $editing ? 'Chỉnh sửa lớp ' . e($existing['class_code']) : 'Tạo lớp học mới' ?>
        <?php if ($editing): ?><span class="text-muted fw-normal ms-2">(hiện có <?= $enrolled ?> học viên)</span><?php endif; ?>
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
              <label class="form-label" for="class_code">Mã lớp <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('class_code') ?>" id="class_code" name="class_code" maxlength="20" value="<?= e($v['class_code']) ?>" placeholder="VD: IELTS-K02">
              <div class="invalid-feedback"><?= e($errors['class_code'] ?? '') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="name">Tên lớp <span class="text-danger">*</span></label>
              <input type="text" class="form-control<?= $inv('name') ?>" id="name" name="name" maxlength="150" value="<?= e($v['name']) ?>" placeholder="VD: IELTS 6.5 - Khóa 02">
              <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="course_id">Khóa học <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('course_id') ?>" id="course_id" name="course_id">
                <option value="0">-- Chọn khóa học --</option>
                <?php foreach ($courses as $c): ?>
                  <option value="<?= (int) $c['id'] ?>"<?= $v['course_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['course_code']) ?> - <?= e($c['name']) ?> (<?= e($c['level']) ?>)</option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['course_id'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="teacher_id">Giáo viên phụ trách <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('teacher_id') ?>" id="teacher_id" name="teacher_id">
                <option value="0">-- Chọn giáo viên --</option>
                <?php foreach ($teachers as $t): ?>
                  <option value="<?= (int) $t['id'] ?>"<?= $v['teacher_id'] === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['teacher_code']) ?> - <?= e($t['full_name']) ?> (<?= e($t['specialty']) ?>)</option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['teacher_id'] ?? '') ?></div>
            </div>

            <div class="col-md-4">
              <label class="form-label" for="max_students">Số học viên tối đa <span class="text-danger">*</span></label>
              <input type="text" inputmode="numeric" class="form-control<?= $inv('max_students') ?>" id="max_students" name="max_students" value="<?= e($v['max_students']) ?>">
              <div class="invalid-feedback"><?= e($errors['max_students'] ?? '') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="classroom_id">Phòng học chính</label>
              <select class="form-select<?= $inv('classroom_id') ?>" id="classroom_id" name="classroom_id">
                <option value="0">-- Chưa xếp phòng --</option>
                <?php foreach ($rooms as $r): ?>
                  <option value="<?= (int) $r['id'] ?>"<?= $v['classroom_id'] === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['room_code']) ?> - <?= e($r['name']) ?> (<?= (int) $r['capacity'] ?> chỗ)</option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['classroom_id'] ?? '') ?></div>
              <div class="form-text">Phòng của từng buổi học cụ thể được xếp ở mục Quản lý lịch học.</div>
            </div>

            <div class="col-12">
              <label class="form-label d-block">Hình thức học <span class="text-danger">*</span></label>
              <div class="<?= isset($errors['delivery_mode']) ? 'is-invalid' : '' ?>">
                <div class="form-check form-check-inline">
                  <input class="form-check-input" type="radio" name="delivery_mode" id="mode_offline" value="offline"<?= $v['delivery_mode'] !== 'online' ? ' checked' : '' ?>>
                  <label class="form-check-label" for="mode_offline"><i class="bi bi-geo-alt"></i> Trực tiếp tại trung tâm</label>
                </div>
                <div class="form-check form-check-inline">
                  <input class="form-check-input" type="radio" name="delivery_mode" id="mode_online" value="online"<?= $v['delivery_mode'] === 'online' ? ' checked' : '' ?>>
                  <label class="form-check-label" for="mode_online"><i class="bi bi-camera-video"></i> Học online</label>
                </div>
              </div>
              <div class="invalid-feedback"><?= e($errors['delivery_mode'] ?? '') ?></div>
            </div>
            <div class="col-12" id="onlineFields">
              <div class="row g-3 border rounded p-3 mx-0 bg-light">
                <div class="col-md-7">
                  <label class="form-label" for="meeting_url">Link phòng học online <span class="text-danger">*</span></label>
                  <input type="text" class="form-control<?= $inv('meeting_url') ?>" id="meeting_url" name="meeting_url" maxlength="255" value="<?= e($v['meeting_url']) ?>" placeholder="https://meet.google.com/xxx-xxxx-xxx">
                  <div class="invalid-feedback"><?= e($errors['meeting_url'] ?? '') ?></div>
                </div>
                <div class="col-md-5">
                  <label class="form-label" for="meeting_info">ID / mật khẩu phòng</label>
                  <input type="text" class="form-control<?= $inv('meeting_info') ?>" id="meeting_info" name="meeting_info" maxlength="255" value="<?= e($v['meeting_info']) ?>" placeholder="Không bắt buộc">
                  <div class="invalid-feedback"><?= e($errors['meeting_info'] ?? '') ?></div>
                </div>
                <div class="col-12 form-text mt-0">Lớp online dùng phòng "Phòng học trực tuyến" khi xếp lịch. Học viên đã đăng ký sẽ thấy nút <b>Vào lớp</b>.</div>
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label" for="start_date">Ngày khai giảng <span class="text-danger">*</span></label>
              <input type="date" class="form-control<?= $inv('start_date') ?>" id="start_date" name="start_date" value="<?= e($v['start_date']) ?>">
              <div class="invalid-feedback"><?= e($errors['start_date'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="end_date">Ngày kết thúc <span class="text-danger">*</span></label>
              <input type="date" class="form-control<?= $inv('end_date') ?>" id="end_date" name="end_date" value="<?= e($v['end_date']) ?>">
              <div class="invalid-feedback"><?= e($errors['end_date'] ?? '') ?></div>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="status">Trạng thái</label>
              <select class="form-select<?= $inv('status') ?>" id="status" name="status">
                <?php foreach ($statuses as $st): ?>
                  <option value="<?= e($st) ?>"<?= $v['status'] === $st ? ' selected' : '' ?>><?= e(class_status_label($st)) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div>
            </div>
          </div>
          <?php if ($editing): ?>
            <div class="form-text mt-3">
              Khi chuyển sang <b>Đang học</b> hoặc <b>Đã đóng</b>, trạng thái đăng ký của học viên trong lớp tự động được cập nhật theo.
              Nếu đổi giáo viên, các buổi học từ hôm nay trở đi sẽ chuyển sang giáo viên mới.
            </div>
          <?php endif; ?>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= $editing ? 'Lưu thay đổi' : 'Tạo lớp' ?></button>
            <a href="<?= e(url('modules/classes/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var box = document.getElementById('onlineFields');
  function sync() { box.style.display = document.getElementById('mode_online').checked ? '' : 'none'; }
  document.getElementById('mode_online').addEventListener('change', sync);
  document.getElementById('mode_offline').addEventListener('change', sync);
  sync();
})();
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
