<?php
// 4.9 Quản lý phòng học - Tra cứu phòng trống theo ngày, giờ và sức chứa. Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../schedules/_helpers.php';   // is_valid_time(), SCHEDULE_MIN_TIME...
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$searched = isset($_GET['date']);
$date  = trim((string) ($_GET['date'] ?? ''));
$start = trim((string) ($_GET['start'] ?? ''));
$end   = trim((string) ($_GET['end'] ?? ''));
$capRaw = trim((string) ($_GET['capacity'] ?? ''));
$errors = [];
$free = $busy = [];

if ($searched) {
    if ($date === '') {
        $errors['date'] = 'Vui lòng chọn ngày.';
    } elseif (!is_valid_date($date)) {
        $errors['date'] = 'Ngày không hợp lệ.';
    }
    if ($start === '') {
        $errors['start'] = 'Vui lòng chọn giờ bắt đầu.';
    } elseif (!is_valid_time($start)) {
        $errors['start'] = 'Giờ bắt đầu không hợp lệ.';
    }
    if ($end === '') {
        $errors['end'] = 'Vui lòng chọn giờ kết thúc.';
    } elseif (!is_valid_time($end)) {
        $errors['end'] = 'Giờ kết thúc không hợp lệ.';
    } elseif (!isset($errors['start']) && $end <= $start) {
        $errors['end'] = 'Giờ kết thúc phải sau giờ bắt đầu.';
    }
    $capacity = 0;
    if ($capRaw !== '') {
        if (!preg_match('/^\d+$/', $capRaw)) {
            $errors['capacity'] = 'Sức chứa tối thiểu phải là số nguyên không âm.';
        } else {
            $capacity = (int) $capRaw;
            if ($capacity > 500) {
                $errors['capacity'] = 'Sức chứa tối thiểu không được quá 500.';
            }
        }
    }

    if (!$errors) {
        // Phòng sẵn sàng, đủ chỗ và KHÔNG có buổi học nào chồng giờ
        $stmt = db()->prepare(
            "SELECT r.id, r.room_code, r.name, r.capacity FROM classrooms r
              WHERE r.status = 'available' AND r.is_virtual = 0 AND r.capacity >= ?
                AND NOT EXISTS (SELECT 1 FROM schedules s WHERE s.classroom_id = r.id AND s.study_date = ?
                                  AND s.start_time < ? AND ? < s.end_time)
              ORDER BY r.capacity ASC, r.room_code ASC"
        );
        $stmt->execute([$capacity, $date, $end . ':00', $start . ':00']);
        $free = $stmt->fetchAll();

        // Các phòng bị chiếm trong khoảng giờ đó (để biết vì sao không trống)
        $stmt = db()->prepare(
            "SELECT r.room_code, r.name, k.class_code, s.start_time, s.end_time
               FROM schedules s JOIN classrooms r ON r.id = s.classroom_id JOIN classes k ON k.id = s.class_id
              WHERE r.is_virtual = 0 AND s.study_date = ? AND s.start_time < ? AND ? < s.end_time
              ORDER BY r.room_code, s.start_time"
        );
        $stmt->execute([$date, $end . ':00', $start . ':00']);
        $busy = $stmt->fetchAll();
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = 'Tra cứu phòng trống';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end" novalidate>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="date">Ngày <span class="text-danger">*</span></label>
        <input type="date" class="form-control<?= $inv('date') ?>" id="date" name="date" value="<?= e($date) ?>">
        <div class="invalid-feedback"><?= e($errors['date'] ?? '') ?></div>
      </div>
      <div class="col-3 col-md-2">
        <label class="form-label small mb-1" for="start">Từ giờ <span class="text-danger">*</span></label>
        <input type="time" class="form-control<?= $inv('start') ?>" id="start" name="start" value="<?= e($start) ?>">
        <div class="invalid-feedback"><?= e($errors['start'] ?? '') ?></div>
      </div>
      <div class="col-3 col-md-2">
        <label class="form-label small mb-1" for="end">Đến giờ <span class="text-danger">*</span></label>
        <input type="time" class="form-control<?= $inv('end') ?>" id="end" name="end" value="<?= e($end) ?>">
        <div class="invalid-feedback"><?= e($errors['end'] ?? '') ?></div>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="capacity">Sức chứa tối thiểu</label>
        <input type="text" inputmode="numeric" class="form-control<?= $inv('capacity') ?>" id="capacity" name="capacity" value="<?= e($capRaw) ?>" placeholder="VD: 20">
        <div class="invalid-feedback"><?= e($errors['capacity'] ?? '') ?></div>
      </div>
      <div class="col-6 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tra cứu</button>
        <a href="<?= e(url('modules/classrooms/available.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
      </div>
    </form>
  </div>
</div>

<?php if ($searched && !$errors): ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold text-success"><i class="bi bi-check-circle"></i> Phòng trống (<?= count($free) ?>)</div>
      <ul class="list-group list-group-flush">
        <?php if (!$free): ?><li class="list-group-item text-muted">Không có phòng nào trống trong khoảng giờ này.</li><?php endif; ?>
        <?php foreach ($free as $r): ?>
          <li class="list-group-item d-flex justify-content-between">
            <span><strong><?= e($r['room_code']) ?></strong> - <?= e($r['name']) ?></span>
            <span class="text-muted"><?= (int) $r['capacity'] ?> chỗ</span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold text-danger"><i class="bi bi-x-circle"></i> Phòng đang bận trong khoảng giờ này</div>
      <ul class="list-group list-group-flush">
        <?php if (!$busy): ?><li class="list-group-item text-muted">Không có buổi học nào trong khoảng giờ này.</li><?php endif; ?>
        <?php foreach ($busy as $b): ?>
          <li class="list-group-item d-flex justify-content-between">
            <span><strong><?= e($b['room_code']) ?></strong> - lớp <?= e($b['class_code']) ?></span>
            <span class="text-muted"><?= e(format_time($b['start_time'])) ?> - <?= e(format_time($b['end_time'])) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<p class="text-muted small mt-2">Chỉ liệt kê phòng ở trạng thái "Sẵn sàng". Phòng đang bảo trì không được hiển thị.</p>
<?php endif; ?>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
