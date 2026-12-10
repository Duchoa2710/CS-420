<?php
// 4.7 Đăng ký khóa học - Học viên xem các lớp đang nhận đăng ký và đăng ký. Chỉ Học viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

$student   = get_student_profile();
$studentId = $student ? (int) $student['id'] : 0;

$q     = trim((string) ($_GET['q'] ?? ''));
$level = trim((string) ($_GET['level'] ?? ''));
$like  = '%' . escape_like($q) . '%';

$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.max_students, k.start_date, k.end_date,
            c.course_code, c.name AS course_name, c.level, c.duration_hours, c.tuition_fee, c.description,
            t.full_name AS teacher_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status <> 'cancelled') AS enrolled
       FROM classes k
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = k.teacher_id
      WHERE k.status = 'open' AND c.status = 'open'
        AND (? = '' OR c.name LIKE ? ESCAPE '!' OR k.class_code LIKE ? ESCAPE '!' OR k.name LIKE ? ESCAPE '!')
        AND (? = '' OR c.level = ?)
      ORDER BY k.start_date ASC, k.id ASC
      LIMIT 30"
);
$stmt->execute([$q, $like, $like, $like, $level, $level]);
$classes = $stmt->fetchAll();
$levels = db()->query("SELECT DISTINCT level FROM courses WHERE status = 'open' ORDER BY level")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Đăng ký khóa học';
require ROOT_PATH . '/includes/header.php';
?>
<?php if (!$student): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ học viên nên chưa thể đăng ký. Vui lòng liên hệ Giáo vụ hoặc Quản trị viên.</div>
<?php elseif ($student['status'] !== 'active'): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Hồ sơ của bạn đang ở trạng thái "Ngừng học" nên chưa thể đăng ký. Vui lòng liên hệ Giáo vụ.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label small mb-1" for="q">Tìm khóa học / lớp</label>
        <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Tên khóa học, mã lớp hoặc tên lớp">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="level">Trình độ</label>
        <select class="form-select" id="level" name="level">
          <option value="">Tất cả</option>
          <?php foreach ($levels as $lv): ?>
            <option value="<?= e($lv) ?>"<?= $level === $lv ? ' selected' : '' ?>><?= e($lv) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Tìm kiếm</button>
        <a href="<?= e(url('modules/enrollments/register.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise"></i> Làm mới</a>
      </div>
    </form>
  </div>
</div>

<?php if (!$classes): ?>
  <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">Hiện chưa có lớp nào phù hợp đang nhận đăng ký.</div></div>
<?php endif; ?>

<div class="row g-3">
  <?php foreach ($classes as $k):
      $left   = (int) $k['max_students'] - (int) $k['enrolled'];
      $percent = min(100, (int) round((int) $k['enrolled'] * 100 / max(1, (int) $k['max_students'])));
      $blocker = $student && $student['status'] === 'active' ? register_blocker($studentId, (int) $k['id']) : 'Bạn chưa thể đăng ký (xem thông báo phía trên).';
  ?>
    <div class="col-md-6 col-xl-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <h6 class="mb-1"><?= e($k['course_name']) ?></h6>
            <span class="badge bg-primary-subtle text-primary-emphasis"><?= e($k['level']) ?></span>
          </div>
          <div class="text-muted small mb-2"><?= e($k['class_code']) ?> - <?= e($k['name']) ?></div>
          <ul class="list-unstyled small mb-3">
            <li><i class="bi bi-person-workspace text-primary"></i> Giáo viên: <?= e($k['teacher_name']) ?></li>
            <li><i class="bi bi-calendar-event text-primary"></i> Khai giảng: <?= e(format_date($k['start_date'])) ?> (kết thúc <?= e(format_date($k['end_date'])) ?>)</li>
            <li><i class="bi bi-clock text-primary"></i> Thời lượng: <?= (int) $k['duration_hours'] ?> giờ</li>
            <li><i class="bi bi-cash-coin text-primary"></i> Học phí: <strong><?= e(format_money($k['tuition_fee'])) ?></strong></li>
          </ul>
          <div class="d-flex justify-content-between small mb-1">
            <span>Sĩ số</span>
            <strong class="<?= $left <= 0 ? 'text-danger' : '' ?>"><?= (int) $k['enrolled'] ?>/<?= (int) $k['max_students'] ?> <?= $left > 0 ? '(còn ' . $left . ' chỗ)' : '(đã đủ)' ?></strong>
          </div>
          <div class="progress" style="height:6px"><div class="progress-bar<?= $left <= 0 ? ' bg-danger' : '' ?>" style="width:<?= $percent ?>%"></div></div>
          <?php if ($blocker !== null): ?>
            <div class="small text-danger-emphasis mt-2"><i class="bi bi-info-circle"></i> <?= e($blocker) ?></div>
          <?php endif; ?>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
          <a href="<?= e(url('modules/enrollments/detail.php?id=' . (int) $k['id'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-info-circle"></i> Chi tiết</a>
          <form method="post" action="<?= e(url('modules/enrollments/action.php')) ?>" class="ms-auto">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register">
            <input type="hidden" name="class_id" value="<?= (int) $k['id'] ?>">
            <input type="hidden" name="from" value="register">
            <button type="submit" class="btn btn-primary btn-sm"<?= $blocker !== null ? ' disabled' : '' ?>
                    data-confirm="Đăng ký lớp <?= e($k['class_code']) ?> - <?= e($k['course_name']) ?> với học phí <?= e(format_money($k['tuition_fee'])) ?>?"><i class="bi bi-journal-plus"></i> Đăng ký</button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
