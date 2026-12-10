<?php
// Tài liệu học tập - Danh sách lớp để vào xem/đăng tài liệu. Giáo viên (lớp mình dạy) và Học viên (lớp mình đã đăng ký).
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
$me = require_role([ROLE_TEACHER, ROLE_STUDENT]);

$isTeacher = $me['role'] === ROLE_TEACHER;
$ownerId = $isTeacher ? current_teacher_id() : current_student_id();   // lấy từ tài khoản đăng nhập, không nhận từ URL

if ($isTeacher) {
    $sql = "SELECT k.id, k.class_code, k.name, k.status, k.delivery_mode, c.name AS course_name,
                   (SELECT COUNT(*) FROM class_materials m WHERE m.class_id = k.id) AS material_count
              FROM classes k JOIN courses c ON c.id = k.course_id
             WHERE k.teacher_id = ?
             ORDER BY CASE k.status WHEN 'ongoing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, k.class_code";
} else {
    $sql = "SELECT k.id, k.class_code, k.name, k.status, k.delivery_mode, c.name AS course_name,
                   (SELECT COUNT(*) FROM class_materials m WHERE m.class_id = k.id) AS material_count
              FROM enrollments e
              JOIN classes k ON k.id = e.class_id
              JOIN courses c ON c.id = k.course_id
             WHERE e.student_id = ? AND e.status <> 'cancelled'
             ORDER BY CASE k.status WHEN 'ongoing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, k.class_code";
}
$stmt = db()->prepare($sql);
$stmt->execute([$ownerId ?? 0]);
$classes = $stmt->fetchAll();

$pageTitle = 'Tài liệu học tập';
require ROOT_PATH . '/includes/header.php';
?>
<?php if ($ownerId === null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ <?= $isTeacher ? 'giáo viên' : 'học viên' ?>. Vui lòng liên hệ Quản trị viên hoặc Giáo vụ.</div>
<?php endif; ?>

<?php if (!$classes && $ownerId !== null): ?>
  <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">
    <?= $isTeacher ? 'Bạn chưa được phân công lớp nào.' : 'Bạn chưa đăng ký lớp nào.' ?></div></div>
<?php endif; ?>

<div class="row g-3">
  <?php foreach ($classes as $k): ?>
    <div class="col-md-6 col-xl-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start mb-1">
            <h6 class="mb-0"><?= e($k['class_code']) ?> - <?= e($k['name']) ?></h6>
            <?= class_status_badge($k['status']) ?>
          </div>
          <div class="text-muted small mb-2"><?= e($k['course_name']) ?></div>
          <div class="mb-1"><?= delivery_badge($k['delivery_mode']) ?></div>
          <div class="small"><i class="bi bi-folder2-open text-primary"></i> <strong><?= (int) $k['material_count'] ?></strong> tài liệu</div>
        </div>
        <div class="card-footer bg-white">
          <a href="<?= e(url('modules/materials/class.php?id=' . (int) $k['id'])) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-folder2-open"></i> <?= $isTeacher ? 'Quản lý tài liệu' : 'Xem tài liệu' ?></a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
