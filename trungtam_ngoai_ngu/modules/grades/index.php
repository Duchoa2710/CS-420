<?php
// 4.11 Quản lý điểm số - Giáo viên chọn lớp để nhập điểm. Chỉ Giáo viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../classes/_helpers.php';
$me = require_role([ROLE_TEACHER]);

$teacherId = current_teacher_id();

$stmt = db()->prepare(
    "SELECT k.id, k.class_code, k.name, k.status, c.name AS course_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = k.id AND e.status IN ('studying', 'completed')) AS student_count,
            (SELECT COUNT(*) FROM enrollments e JOIN grades g ON g.enrollment_id = e.id
              WHERE e.class_id = k.id AND e.status IN ('studying', 'completed')
                AND g.test_score IS NOT NULL AND g.final_score IS NOT NULL) AS graded_count
       FROM classes k JOIN courses c ON c.id = k.course_id
      WHERE k.teacher_id = ?
      ORDER BY CASE k.status WHEN 'ongoing' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, k.start_date DESC, k.id DESC"
);
$stmt->execute([$teacherId ?? 0]);
$classes = $stmt->fetchAll();

$pageTitle = 'Quản lý điểm số';
require ROOT_PATH . '/includes/header.php';
?>
<?php if ($teacherId === null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ giáo viên. Vui lòng liên hệ Quản trị viên.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-pencil-square text-primary"></i> Chọn lớp để nhập điểm</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Lớp</th><th>Khóa học</th><th>Trạng thái</th><th class="text-center">Học viên</th><th style="min-width:180px">Tiến độ nhập điểm</th><th class="text-end">Thao tác</th></tr></thead>
      <tbody>
        <?php if (!$classes): ?><tr><td colspan="6" class="text-center text-muted py-4">Bạn chưa được phân công lớp nào.</td></tr><?php endif; ?>
        <?php foreach ($classes as $k):
            $n = (int) $k['student_count']; $g = (int) $k['graded_count']; $pct = $n > 0 ? (int) round($g * 100 / $n) : 0; ?>
          <tr>
            <td class="fw-semibold"><?= e($k['class_code']) ?><div class="small text-muted fw-normal"><?= e($k['name']) ?></div></td>
            <td><?= e($k['course_name']) ?></td>
            <td><?= class_status_badge($k['status']) ?></td>
            <td class="text-center"><?= $n ?></td>
            <td>
              <?php if ($k['status'] === 'open'): ?><span class="small text-muted">Lớp chưa khai giảng</span>
              <?php else: ?>
                <div class="small mb-1"><?= $g ?>/<?= $n ?> học viên đã đủ 2 đầu điểm</div>
                <div class="progress" style="height:6px"><div class="progress-bar bg-success" style="width:<?= $pct ?>%"></div></div>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <?php if ($k['status'] !== 'open'): ?>
                <a href="<?= e(url('modules/grades/class.php?id=' . (int) $k['id'])) ?>" class="btn btn-sm btn-primary"><i class="bi bi-pencil-square"></i> <?= $k['status'] === 'ongoing' ? 'Nhập điểm' : 'Xem điểm' ?></a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="text-muted small mt-2">Điểm tổng kết = 40% điểm kiểm tra + 60% điểm cuối khóa; từ 5,0 trở lên là Đạt. Chỉ nhập được điểm khi lớp đang học; lớp đã đóng chỉ xem.</p>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
