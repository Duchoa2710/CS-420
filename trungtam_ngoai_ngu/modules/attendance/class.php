<?php
// 4.12 Quản lý chuyên cần - Điểm danh một buổi học của lớp. Chỉ Giáo viên của lớp đó.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_TEACHER]);

$teacherId = current_teacher_id();
$classId = (int) ($_GET['id'] ?? 0);
$today = date('Y-m-d');

// Chỉ lấy được lớp do CHÍNH giáo viên này phụ trách
$stmt = db()->prepare(
    'SELECT k.id, k.class_code, k.name, k.status, c.name AS course_name
       FROM classes k JOIN courses c ON c.id = k.course_id
      WHERE k.id = ? AND k.teacher_id = ?'
);
$stmt->execute([$classId, $teacherId ?? 0]);
$class = $stmt->fetch();
if (!$class) {
    set_flash('danger', 'Không tìm thấy lớp hoặc bạn không được phân công lớp này.');
    redirect('modules/attendance/index.php');
}
if ($class['status'] === 'open') {
    set_flash('warning', 'Lớp ' . $class['class_code'] . ' chưa khai giảng nên chưa điểm danh được.');
    redirect('modules/attendance/index.php');
}
$editable = $class['status'] === 'ongoing';   // lớp đã đóng: chỉ xem

// Các buổi học đã tới ngày; chỉ được điểm danh trong số này
$sessions = class_session_dates($classId, $today);
$recorded = class_recorded_counts($classId);
$validDates = array_column($sessions, 'study_date');

// Chọn ngày: lấy từ form (POST) hoặc URL; mặc định là buổi gần nhất chưa điểm danh, không có thì buổi gần nhất
$date = (string) ($_POST['date'] ?? $_GET['date'] ?? '');
if ($date === '' || !in_array($date, $validDates, true)) {
    $date = '';
    foreach ($sessions as $s) {
        if (empty($recorded[$s['study_date']])) { $date = $s['study_date']; break; }
    }
    if ($date === '' && $sessions) {
        $date = $sessions[0]['study_date'];
    }
}
$dateRequested = ($_POST['date'] ?? $_GET['date'] ?? '') !== '';

// Học viên của lớp kèm trạng thái điểm danh đã lưu của ngày được chọn
$students = [];
if ($date !== '') {
    $stmt = db()->prepare(
        "SELECT e.id AS enrollment_id, s.student_code, s.full_name, a.id AS attendance_id, a.status AS att_status, a.note
           FROM enrollments e
           JOIN students s ON s.id = e.student_id
           LEFT JOIN attendance a ON a.enrollment_id = e.id AND a.attendance_date = ?
          WHERE e.class_id = ? AND e.status IN ('studying', 'completed')
          ORDER BY s.student_code"
    );
    $stmt->execute([$date, $classId]);
    $students = $stmt->fetchAll();
}

$statusList = attendance_statuses();
$input = [];   // [mã đăng ký => ['status' => ..., 'note' => ...]] hiển thị trong form
foreach ($students as $s) {
    $input[(int) $s['enrollment_id']] = ['status' => $s['att_status'] ?? 'present', 'note' => $s['note'] ?? ''];
}
$errors = [];
$general = null;
$alreadyRecorded = $students && count(array_filter($students, fn($s) => $s['attendance_id'] !== null)) > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$editable) {
        set_flash('danger', 'Lớp đã đóng nên không thể sửa điểm danh.');
        redirect('modules/attendance/class.php?id=' . $classId);
    }
    if (!csrf_verify()) {
        $general = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } elseif ($date === '' || !$dateRequested || (string) ($_POST['date'] ?? '') !== $date) {
        $general = 'Ngày được chọn không phải buổi học của lớp hoặc chưa tới ngày học. Chỉ điểm danh được các buổi đã diễn ra đến hôm nay.';
    } else {
        $postedStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
        $postedNote   = is_array($_POST['note'] ?? null) ? $_POST['note'] : [];
        $changes = [];

        // Chỉ xử lý các mã đăng ký THUỘC lớp này; mã lạ do người dùng sửa form bị bỏ qua
        foreach ($students as $s) {
            $eid = (int) $s['enrollment_id'];
            $status = array_key_exists($eid, $postedStatus) ? (string) $postedStatus[$eid] : $input[$eid]['status'];
            $note   = array_key_exists($eid, $postedNote) ? trim((string) $postedNote[$eid]) : $input[$eid]['note'];
            $input[$eid] = ['status' => $status, 'note' => $note];

            if (!isset($statusList[$status])) {
                $errors[$eid]['status'] = 'Vui lòng chọn trạng thái hợp lệ.';
                continue;
            }
            if (mb_strlen($note) > 255) {
                $errors[$eid]['note'] = 'Ghi chú không được quá 255 ký tự.';
                continue;
            }
            if ($s['attendance_id'] === null || $s['att_status'] !== $status || (string) ($s['note'] ?? '') !== $note) {
                $changes[] = ['eid' => $eid, 'att_id' => $s['attendance_id'], 'status' => $status, 'note' => $note === '' ? null : $note];
            }
        }

        if ($errors) {
            $general = 'Có dòng không hợp lệ, chưa lưu gì cả. Vui lòng sửa các dòng báo lỗi rồi lưu lại.';
        } elseif (!$changes) {
            set_flash('info', 'Không có thay đổi nào để lưu.');
            redirect('modules/attendance/class.php?id=' . $classId . '&date=' . $date);
        } else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                foreach ($changes as $c) {
                    if ($c['att_id'] !== null) {
                        $pdo->prepare('UPDATE attendance SET status = ?, note = ?, recorded_by = ? WHERE id = ?')
                            ->execute([$c['status'], $c['note'], $me['id'], $c['att_id']]);
                    } else {
                        $pdo->prepare('INSERT INTO attendance (enrollment_id, attendance_date, status, note, recorded_by) VALUES (?, ?, ?, ?, ?)')
                            ->execute([$c['eid'], $date, $c['status'], $c['note'], $me['id']]);
                    }
                }
                $pdo->commit();
                log_activity('attendance', 'Điểm danh lớp ' . $class['class_code'] . ' ngày ' . format_date($date) . ' (' . count($changes) . ' học viên)');
                set_flash('success', 'Đã lưu điểm danh ngày ' . format_date($date) . ' cho ' . count($changes) . ' học viên.');
                redirect('modules/attendance/class.php?id=' . $classId . '&date=' . $date);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Lỗi lưu điểm danh: ' . $e->getMessage());
                $general = 'Không lưu được điểm danh. Vui lòng thử lại sau.';
            }
        }
    }
}

$pageTitle = 'Điểm danh lớp ' . $class['class_code'];
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body d-flex justify-content-between flex-wrap gap-2">
    <div>
      <h5 class="mb-1"><?= e($class['class_code']) ?> - <?= e($class['name']) ?> <?= class_status_badge($class['status']) ?></h5>
      <div class="text-muted small"><?= e($class['course_name']) ?> | <?= count($students) ?> học viên</div>
    </div>
    <div class="d-flex gap-2 align-self-start">
      <a href="<?= e(url('modules/attendance/history.php?id=' . $classId)) ?>" class="btn btn-outline-secondary"><i class="bi bi-bar-chart"></i> Lịch sử &amp; thống kê</a>
      <a href="<?= e(url('modules/attendance/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Quay lại</a>
    </div>
  </div>
</div>

<?php if (!$sessions): ?>
  <div class="alert alert-info">Lớp chưa có buổi học nào đã diễn ra (tính đến hôm nay) để điểm danh. Giáo vụ cần xếp lịch học ở mục Quản lý lịch học.</div>
<?php else: ?>
  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
      <form method="get" class="row g-2 align-items-end">
        <input type="hidden" name="id" value="<?= $classId ?>">
        <div class="col-md-6">
          <label class="form-label small mb-1" for="date">Buổi học</label>
          <select class="form-select" id="date" name="date" onchange="this.form.submit()">
            <?php foreach ($sessions as $s): $n = (int) ($recorded[$s['study_date']] ?? 0); ?>
              <option value="<?= e($s['study_date']) ?>"<?= $s['study_date'] === $date ? ' selected' : '' ?>>
                <?= e(weekday_label($s['study_date'])) ?>, <?= e(format_date($s['study_date'])) ?> (<?= e(format_time($s['start_time'])) ?>-<?= e(format_time($s['end_time'])) ?>)
                <?= $n > 0 ? '- đã điểm danh' : '- CHƯA điểm danh' ?><?= $s['study_date'] === $today ? ' - hôm nay' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <noscript><div class="col-auto"><button class="btn btn-primary" type="submit">Chọn</button></div></noscript>
      </form>
      <div class="form-text">Chỉ điểm danh được các buổi đã diễn ra đến hôm nay.</div>
    </div>
  </div>

  <?php if (!$editable): ?><div class="alert alert-info"><i class="bi bi-lock"></i> Lớp đã đóng nên điểm danh chỉ để xem, không thể chỉnh sửa.</div><?php endif; ?>
  <?php if ($editable && $students && !$alreadyRecorded): ?>
    <div class="alert alert-warning py-2"><i class="bi bi-info-circle"></i> Buổi này <strong>chưa được điểm danh</strong>. Các ô đang tạm chọn "Có mặt"; bấm "Lưu điểm danh" để ghi nhận.</div>
  <?php endif; ?>
  <?php if ($general): ?><div class="alert alert-danger"><?= e($general) ?></div><?php endif; ?>

  <form method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="date" value="<?= e($date) ?>">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Danh sách điểm danh ngày <?= e(format_date($date)) ?></span>
        <?php if ($editable && $students): ?><button type="button" class="btn btn-sm btn-outline-success" id="markAllPresent"><i class="bi bi-check-all"></i> Đánh dấu tất cả có mặt</button><?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>Mã HV</th><th>Họ tên</th><th>Trạng thái</th><th>Ghi chú</th></tr></thead>
          <tbody>
            <?php if (!$students): ?><tr><td colspan="4" class="text-center text-muted py-4">Lớp chưa có học viên đang học.</td></tr><?php endif; ?>
            <?php foreach ($students as $s): $eid = (int) $s['enrollment_id']; ?>
              <tr>
                <td class="fw-semibold"><?= e($s['student_code']) ?></td>
                <td><?= e($s['full_name']) ?></td>
                <td class="text-nowrap">
                  <?php foreach ($statusList as $code => [$label, $cls]): ?>
                    <div class="form-check form-check-inline">
                      <input class="form-check-input" type="radio" name="status[<?= $eid ?>]" id="st<?= $eid . $code ?>" value="<?= e($code) ?>"
                             <?= $input[$eid]['status'] === $code ? 'checked' : '' ?><?= $editable ? '' : ' disabled' ?>>
                      <label class="form-check-label" for="st<?= $eid . $code ?>"><?= e($label) ?></label>
                    </div>
                  <?php endforeach; ?>
                  <?php if (isset($errors[$eid]['status'])): ?><div class="text-danger small"><?= e($errors[$eid]['status']) ?></div><?php endif; ?>
                </td>
                <td style="min-width:200px">
                  <input type="text" class="form-control form-control-sm<?= isset($errors[$eid]['note']) ? ' is-invalid' : '' ?>" name="note[<?= $eid ?>]"
                         maxlength="255" value="<?= e($input[$eid]['note']) ?>" placeholder="VD: xin phép đi khám"<?= $editable ? '' : ' disabled' ?>>
                  <?php if (isset($errors[$eid]['note'])): ?><div class="invalid-feedback"><?= e($errors[$eid]['note']) ?></div><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($editable && $students): ?>
        <div class="card-footer bg-white"><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Lưu điểm danh</button></div>
      <?php endif; ?>
    </div>
  </form>
<?php endif; ?>
<script>
var markAll = document.getElementById('markAllPresent');
if (markAll) {
  markAll.addEventListener('click', function () {
    document.querySelectorAll('input[type=radio][value=present]').forEach(function (r) { r.checked = true; });
  });
}
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
