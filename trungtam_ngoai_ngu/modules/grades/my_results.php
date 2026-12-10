<?php
// 4.13 Xem kết quả học tập - Học viên chỉ xem kết quả CỦA MÌNH. Chỉ Học viên.
// Không nhận mã học viên từ URL/form: luôn lấy từ tài khoản đang đăng nhập => không thể xem kết quả người khác.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../enrollments/_helpers.php';
require_once __DIR__ . '/../classes/_helpers.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

$student   = get_student_profile();
$studentId = $student ? (int) $student['id'] : 0;

// Các lớp học viên đã/đang học (bỏ đăng ký đã hủy), kèm điểm nếu có
$stmt = db()->prepare(
    "SELECT e.id AS enrollment_id, e.status AS enroll_status,
            k.class_code, k.name AS class_name, k.status AS class_status, k.start_date, k.end_date,
            c.name AS course_name, t.full_name AS teacher_name,
            g.test_score, g.final_score, g.updated_at
       FROM enrollments e
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = k.teacher_id
       LEFT JOIN grades g ON g.enrollment_id = e.id
      WHERE e.student_id = ? AND e.status <> 'cancelled'
      ORDER BY k.start_date DESC, e.id DESC"
);
$stmt->execute([$studentId]);
$rows = $stmt->fetchAll();

// Tính điểm tổng kết + kết quả cho từng dòng, đồng thời đếm để hiện thẻ tổng hợp
$passed = $failed = $pending = 0;
foreach ($rows as &$r) {
    $r['avg']    = grade_average_tenths(score_to_hundredths($r['test_score']), score_to_hundredths($r['final_score']));
    $r['result'] = grade_result($r['avg']);
    if ($r['result'] === 'pass') { $passed++; }
    elseif ($r['result'] === 'fail') { $failed++; }
    else { $pending++; }
}
unset($r);

$pageTitle = 'Kết quả học tập';
require ROOT_PATH . '/includes/header.php';
?>
<?php if (!$student): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ học viên. Vui lòng liên hệ Giáo vụ hoặc Quản trị viên.</div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <?php foreach ([['Số lớp tham gia', count($rows), 'bi-journal-check', 'primary'],
                  ['Đạt', $passed, 'bi-patch-check', 'success'],
                  ['Chưa đạt', $failed, 'bi-x-octagon', 'danger'],
                  ['Chưa có kết quả', $pending, 'bi-hourglass-split', 'secondary']] as [$label, $val, $icon, $color]): ?>
    <div class="col-6 col-xl-3">
      <div class="card border-0 shadow-sm stat-card h-100">
        <div class="card-body d-flex align-items-center">
          <div class="stat-icon bg-<?= e($color) ?>-subtle text-<?= e($color) ?>"><i class="bi <?= e($icon) ?>"></i></div>
          <div class="ms-3"><div class="stat-value"><?= (int) $val ?></div><div class="text-muted small"><?= e($label) ?></div></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-award text-primary"></i> Kết quả học tập của tôi<?= $student ? ' - ' . e($student['full_name']) . ' (' . e($student['student_code']) . ')' : '' ?></div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Khóa học</th><th>Lớp</th><th>Giáo viên</th><th>Trạng thái lớp</th><th class="text-center">Điểm kiểm tra</th><th class="text-center">Điểm cuối khóa</th><th class="text-center">Điểm tổng kết</th><th>Kết quả</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Bạn chưa tham gia khóa học nào nên chưa có kết quả học tập.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['course_name']) ?></td>
            <td><?= e($r['class_code']) ?><div class="small text-muted"><?= e(format_date($r['start_date'])) ?> - <?= e(format_date($r['end_date'])) ?></div></td>
            <td><?= e($r['teacher_name']) ?></td>
            <td><?= class_status_badge($r['class_status']) ?></td>
            <td class="text-center"><?= e(format_score($r['test_score'])) ?></td>
            <td class="text-center"><?= e(format_score($r['final_score'])) ?></td>
            <td class="text-center fw-semibold"><?= e(format_tenths($r['avg'])) ?></td>
            <td>
              <?= grade_result_badge($r['result']) ?>
              <?php if ($r['result'] === null): ?>
                <div class="small text-muted">
                  <?= $r['class_status'] === 'open' ? 'Lớp chưa khai giảng' : 'Giáo viên chưa nhập đủ điểm' ?>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="text-muted small mt-2">Điểm tổng kết = 40% điểm kiểm tra + 60% điểm cuối khóa; từ 5,0 trở lên là <strong>Đạt</strong>. Kết quả tự cập nhật khi giáo viên nhập hoặc sửa điểm.</p>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
