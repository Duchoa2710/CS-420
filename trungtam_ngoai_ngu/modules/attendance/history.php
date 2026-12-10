<?php
// 4.12 Quản lý chuyên cần - Lịch sử điểm danh và thống kê số buổi tham gia / vắng của từng học viên. Chỉ Giáo viên của lớp.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_TEACHER]);

$teacherId = current_teacher_id();
$classId = (int) ($_GET['id'] ?? 0);
$today = date('Y-m-d');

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
    set_flash('warning', 'Lớp ' . $class['class_code'] . ' chưa khai giảng nên chưa có dữ liệu chuyên cần.');
    redirect('modules/attendance/index.php');
}

// Thống kê từng học viên
$stmt = db()->prepare(
    "SELECT e.id AS enrollment_id, s.student_code, s.full_name,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_n,
            SUM(CASE WHEN a.status = 'late'    THEN 1 ELSE 0 END) AS late_n,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) AS excused_n,
            SUM(CASE WHEN a.status = 'absent'  THEN 1 ELSE 0 END) AS absent_n,
            COUNT(a.id) AS recorded_n
       FROM enrollments e
       JOIN students s ON s.id = e.student_id
       LEFT JOIN attendance a ON a.enrollment_id = e.id
      WHERE e.class_id = ? AND e.status IN ('studying', 'completed')
      GROUP BY e.id, s.student_code, s.full_name
      ORDER BY s.student_code"
);
$stmt->execute([$classId]);
$stats = $stmt->fetchAll();

// Thống kê từng buổi học
$sessions = class_session_dates($classId, $today);
$stmt = db()->prepare(
    "SELECT a.attendance_date,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_n,
            SUM(CASE WHEN a.status = 'late'    THEN 1 ELSE 0 END) AS late_n,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) AS excused_n,
            SUM(CASE WHEN a.status = 'absent'  THEN 1 ELSE 0 END) AS absent_n,
            COUNT(*) AS recorded_n
       FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id
      WHERE e.class_id = ?
      GROUP BY a.attendance_date"
);
$stmt->execute([$classId]);
$perDate = [];
foreach ($stmt->fetchAll() as $row) {
    $perDate[$row['attendance_date']] = $row;
}
$editable = $class['status'] === 'ongoing';

$pageTitle = 'Chuyên cần lớp ' . $class['class_code'];
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body d-flex justify-content-between flex-wrap gap-2">
    <div>
      <h5 class="mb-1"><?= e($class['class_code']) ?> - <?= e($class['name']) ?> <?= class_status_badge($class['status']) ?></h5>
      <div class="text-muted small"><?= e($class['course_name']) ?> | <?= count($sessions) ?> buổi đã học, <?= count($perDate) ?> buổi đã điểm danh</div>
    </div>
    <div class="d-flex gap-2 align-self-start">
      <a href="<?= e(url('modules/attendance/class.php?id=' . $classId)) ?>" class="btn btn-primary"><i class="bi bi-clipboard-check"></i> <?= $editable ? 'Điểm danh' : 'Xem điểm danh' ?></a>
      <a href="<?= e(url('modules/attendance/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Quay lại</a>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-people text-primary"></i> Thống kê theo học viên</div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Mã HV</th><th>Họ tên</th><th class="text-center">Có mặt</th><th class="text-center">Đi muộn</th><th class="text-center">Có phép</th><th class="text-center">Vắng</th><th class="text-center">Số buổi đã điểm danh</th><th class="text-center">Tỷ lệ tham dự</th></tr></thead>
      <tbody>
        <?php if (!$stats): ?><tr><td colspan="8" class="text-center text-muted py-4">Lớp chưa có học viên đang học.</td></tr><?php endif; ?>
        <?php foreach ($stats as $s):
            $p = (int) $s['present_n']; $l = (int) $s['late_n']; $x = (int) $s['excused_n']; $a = (int) $s['absent_n']; $n = (int) $s['recorded_n'];
            $rate = attendance_rate($p, $l, $n); $low = $rate !== null && $rate < 80; ?>
          <tr<?= $low ? ' class="table-danger"' : '' ?>>
            <td class="fw-semibold"><?= e($s['student_code']) ?></td>
            <td><?= e($s['full_name']) ?></td>
            <td class="text-center"><?= $p ?></td>
            <td class="text-center"><?= $l ?></td>
            <td class="text-center"><?= $x ?></td>
            <td class="text-center fw-semibold <?= $a > 0 ? 'text-danger' : '' ?>"><?= $a ?></td>
            <td class="text-center"><?= $n ?></td>
            <td class="text-center"><?= $rate === null ? '<span class="text-muted">-</span>' : '<strong>' . $rate . '%</strong>' ?><?= $low ? ' <i class="bi bi-exclamation-triangle text-danger" title="Dưới 80%"></i>' : '' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white small text-muted">Tỷ lệ tham dự = (có mặt + đi muộn) / số buổi đã điểm danh. Dòng tô đỏ: dưới 80%.</div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar-check text-primary"></i> Lịch sử theo buổi học</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Ngày</th><th>Giờ học</th><th class="text-center">Có mặt</th><th class="text-center">Đi muộn</th><th class="text-center">Có phép</th><th class="text-center">Vắng</th><th>Tình trạng</th><th class="text-end">Thao tác</th></tr></thead>
      <tbody>
        <?php if (!$sessions): ?><tr><td colspan="8" class="text-center text-muted py-4">Lớp chưa có buổi học nào đã diễn ra.</td></tr><?php endif; ?>
        <?php foreach ($sessions as $s): $d = $perDate[$s['study_date']] ?? null; ?>
          <tr>
            <td class="fw-semibold text-nowrap"><?= e(weekday_label($s['study_date'])) ?>, <?= e(format_date($s['study_date'])) ?></td>
            <td class="text-nowrap"><?= e(format_time($s['start_time'])) ?> - <?= e(format_time($s['end_time'])) ?></td>
            <td class="text-center"><?= $d ? (int) $d['present_n'] : '-' ?></td>
            <td class="text-center"><?= $d ? (int) $d['late_n'] : '-' ?></td>
            <td class="text-center"><?= $d ? (int) $d['excused_n'] : '-' ?></td>
            <td class="text-center"><?= $d ? (int) $d['absent_n'] : '-' ?></td>
            <td><?= $d ? '<span class="badge bg-success-subtle text-success-emphasis">Đã điểm danh</span>' : '<span class="badge bg-warning-subtle text-warning-emphasis">Chưa điểm danh</span>' ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/attendance/class.php?id=' . $classId . '&date=' . $s['study_date'])) ?>"><i class="bi bi-<?= $editable ? 'pencil' : 'eye' ?>"></i> <?= $editable ? ($d ? 'Sửa' : 'Điểm danh') : 'Xem' ?></a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
