<?php
// 4.8 Quản lý lịch học - Danh sách và lọc. Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

const SCHEDULES_PER_PAGE = 15;

$classId   = (int) ($_GET['class'] ?? 0);
$teacherId = (int) ($_GET['teacher'] ?? 0);
$roomId    = (int) ($_GET['room'] ?? 0);
$when      = (string) ($_GET['when'] ?? '');
if (!in_array($when, ['upcoming', 'week', 'past'], true)) {
    $when = '';
}
$from = trim((string) ($_GET['from'] ?? ''));
$to   = trim((string) ($_GET['to'] ?? ''));
$from = is_valid_date($from) ? $from : '';
$to   = is_valid_date($to) ? $to : '';
[$wFrom, $wTo] = schedule_period_range($when);
if ($from === '') { $from = $wFrom; }
if ($to === '')   { $to = $wTo; }

$params = [$classId, $classId, $teacherId, $teacherId, $roomId, $roomId, $from, $from, $to, $to];
$total = (int) db_scalar(
    "SELECT COUNT(*) FROM schedules s
      WHERE (? = 0 OR s.class_id = ?) AND (? = 0 OR s.teacher_id = ?) AND (? = 0 OR s.classroom_id = ?)
        AND (? = '' OR s.study_date >= ?) AND (? = '' OR s.study_date <= ?)",
    $params
);
[$page, $pages, $offset] = paginate($total, SCHEDULES_PER_PAGE, (int) ($_GET['page'] ?? 1));
$perPage = SCHEDULES_PER_PAGE;

$stmt = db()->prepare(
    "SELECT s.id, s.study_date, s.start_time, s.end_time, s.note, s.class_id,
            k.class_code, k.status AS class_status, t.full_name AS teacher_name, r.room_code,
            (SELECT COUNT(*) FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id
              WHERE e.class_id = s.class_id AND a.attendance_date = s.study_date) AS att_count
       FROM schedules s
       JOIN classes k ON k.id = s.class_id
       JOIN teachers t ON t.id = s.teacher_id
       JOIN classrooms r ON r.id = s.classroom_id
      WHERE (? = 0 OR s.class_id = ?) AND (? = 0 OR s.teacher_id = ?) AND (? = 0 OR s.classroom_id = ?)
        AND (? = '' OR s.study_date >= ?) AND (? = '' OR s.study_date <= ?)
      ORDER BY s.study_date ASC, s.start_time ASC, s.id ASC
      LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$classes  = db()->query('SELECT id, class_code FROM classes ORDER BY class_code')->fetchAll();
$teachers = db()->query('SELECT id, teacher_code, full_name FROM teachers ORDER BY teacher_code')->fetchAll();
$rooms    = db()->query('SELECT id, room_code FROM classrooms ORDER BY room_code')->fetchAll();
$query = ['class' => $classId ?: '', 'teacher' => $teacherId ?: '', 'room' => $roomId ?: '', 'when' => $when, 'from' => $from, 'to' => $to];
$back  = http_build_query($query + ['page' => $page]);
$today = date('Y-m-d');

$pageTitle = 'Quản lý lịch học';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="class">Lớp</label>
        <select class="form-select" id="class" name="class">
          <option value="0">Tất cả</option>
          <?php foreach ($classes as $k): ?><option value="<?= (int) $k['id'] ?>"<?= $classId === (int) $k['id'] ? ' selected' : '' ?>><?= e($k['class_code']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="teacher">Giáo viên</label>
        <select class="form-select" id="teacher" name="teacher">
          <option value="0">Tất cả</option>
          <?php foreach ($teachers as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $teacherId === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['teacher_code']) ?> - <?= e($t['full_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="room">Phòng</label>
        <select class="form-select" id="room" name="room">
          <option value="0">Tất cả</option>
          <?php foreach ($rooms as $r): ?><option value="<?= (int) $r['id'] ?>"<?= $roomId === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['room_code']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="when">Thời gian</label>
        <select class="form-select" id="when" name="when">
          <option value="">Tất cả</option>
          <option value="upcoming"<?= $when === 'upcoming' ? ' selected' : '' ?>>Sắp tới</option>
          <option value="week"<?= $when === 'week' ? ' selected' : '' ?>>Tuần này</option>
          <option value="past"<?= $when === 'past' ? ' selected' : '' ?>>Đã qua</option>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="from">Từ ngày</label>
        <input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="to">Đến ngày</label>
        <input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>">
      </div>
      <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Lọc</button>
        <a href="<?= e(url('modules/schedules/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
        <a href="<?= e(url('modules/schedules/form.php')) ?>" class="btn btn-success ms-auto"><i class="bi bi-plus-lg"></i> Thêm lịch học</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Ngày</th><th>Thứ</th><th>Giờ học</th><th>Lớp</th><th>Giáo viên</th><th>Phòng</th><th>Ghi chú</th><th class="text-end">Thao tác</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Không có lịch học nào phù hợp.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $s):
            $locked = $s['class_status'] === 'closed' || (int) $s['att_count'] > 0; ?>
          <tr<?= $s['study_date'] === $today ? ' class="table-warning"' : '' ?>>
            <td class="text-nowrap fw-semibold"><?= e(format_date($s['study_date'])) ?></td>
            <td><?= e(weekday_label($s['study_date'])) ?></td>
            <td class="text-nowrap"><?= e(format_time($s['start_time'])) ?> - <?= e(format_time($s['end_time'])) ?></td>
            <td><?= e($s['class_code']) ?></td>
            <td><?= e($s['teacher_name']) ?></td>
            <td><?= e($s['room_code']) ?></td>
            <td class="small text-muted"><?= e($s['note'] ?? '') ?></td>
            <td class="text-end text-nowrap">
              <?php if ($s['class_status'] !== 'closed'): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/schedules/form.php?id=' . (int) $s['id'])) ?>"><i class="bi bi-pencil"></i> Sửa</a>
              <?php endif; ?>
              <?php if ($locked): ?>
                <span class="badge bg-secondary-subtle text-secondary-emphasis" title="<?= $s['class_status'] === 'closed' ? 'Lớp đã đóng' : 'Buổi học đã có điểm danh' ?>"><i class="bi bi-lock"></i> Đã khóa</span>
              <?php else: ?>
                <form method="post" action="<?= e(url('modules/schedules/delete.php')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <input type="hidden" name="back" value="<?= e($back) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger"
                          data-confirm="Xóa buổi học lớp <?= e($s['class_code']) ?> ngày <?= e(format_date($s['study_date'])) ?> (<?= e(format_time($s['start_time'])) ?>)?"><i class="bi bi-trash"></i> Xóa</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted">Tổng số: <strong><?= $total ?></strong> buổi học</small>
    <?= render_pagination($page, $pages, $query) ?>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
