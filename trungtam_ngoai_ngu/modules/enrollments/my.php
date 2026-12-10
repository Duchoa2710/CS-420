<?php
// 4.7 Đăng ký khóa học - Học viên xem các khóa đã đăng ký và hủy đăng ký. Chỉ Học viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/../classes/_helpers.php';
$me = require_role([ROLE_STUDENT]);

$student   = get_student_profile();
$studentId = $student ? (int) $student['id'] : 0;

// Chỉ lấy đăng ký của CHÍNH học viên này (không bao giờ nhận mã học viên từ URL/form)
$stmt = db()->prepare(
    'SELECT e.id, e.status, e.enrolled_at,
            k.id AS class_id, k.class_code, k.name AS class_name, k.status AS class_status, k.start_date, k.end_date,
            c.name AS course_name, t.full_name AS teacher_name,
            k.delivery_mode, k.meeting_url,
            tp.id AS payment_id, tp.amount_due, tp.amount_paid, tp.status AS tuition_status
       FROM enrollments e
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
       JOIN teachers t ON t.id = k.teacher_id
       LEFT JOIN tuition_payments tp ON tp.enrollment_id = e.id
      WHERE e.student_id = ?
      ORDER BY e.enrolled_at DESC, e.id DESC'
);
$stmt->execute([$studentId]);
$rows = $stmt->fetchAll();

$pageTitle = 'Khóa học đã đăng ký';
require ROOT_PATH . '/includes/header.php';
?>
<?php if (!$student): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ học viên. Vui lòng liên hệ Giáo vụ hoặc Quản trị viên.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-journal-check text-primary"></i> Danh sách đăng ký của tôi</span>
    <a href="<?= e(url('modules/enrollments/register.php')) ?>" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Đăng ký khóa mới</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Lớp</th><th>Khóa học</th><th>Giáo viên</th><th>Thời gian</th><th>Ngày đăng ký</th><th>Đăng ký</th><th>Học phí</th><th class="text-end">Thao tác</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Bạn chưa đăng ký khóa học nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r):
            $paid = (float) ($r['amount_paid'] ?? 0) > 0;
            $canCancel = $r['status'] === 'registered' && $r['class_status'] === 'open' && !$paid;
            $why = '';
            if ($r['status'] === 'registered' && !$canCancel) {
                $why = $r['class_status'] !== 'open' ? 'Lớp đã khai giảng, không thể hủy' : 'Đã đóng học phí, liên hệ kế toán/giáo vụ để hủy';
            }
        ?>
          <tr<?= $r['status'] === 'cancelled' ? ' class="text-muted"' : '' ?>>
            <td class="fw-semibold"><?= e($r['class_code']) ?><div class="small text-muted fw-normal"><?= e($r['class_name']) ?></div><div class="mt-1"><?= delivery_badge($r['delivery_mode']) ?></div></td>
            <td><?= e($r['course_name']) ?></td>
            <td><?= e($r['teacher_name']) ?></td>
            <td class="text-nowrap small"><?= e(format_date($r['start_date'])) ?> - <?= e(format_date($r['end_date'])) ?></td>
            <td class="text-nowrap"><?= e(format_datetime($r['enrolled_at'])) ?></td>
            <td><?= enrollment_badge($r['status']) ?></td>
            <td class="text-nowrap">
              <?php if ($r['amount_due'] !== null): ?>
                <?= tuition_badge($r['tuition_status']) ?>
                <div class="small text-muted"><?= e(format_money($r['amount_paid'])) ?> / <?= e(format_money($r['amount_due'])) ?></div>
              <?php else: ?><span class="text-muted">-</span><?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/enrollments/detail.php?id=' . (int) $r['class_id'])) ?>"><i class="bi bi-info-circle"></i> Chi tiết</a>
              <?php if (in_array($r['status'], ['registered', 'studying'], true) && $r['class_status'] !== 'closed'): ?><?= meeting_join_button($r['delivery_mode'], $r['meeting_url']) ?><?php endif; ?>
              <?php if ($r['payment_id'] !== null && $r['status'] !== 'cancelled' && (float) $r['amount_due'] - (float) $r['amount_paid'] > 0 && is_file(ROOT_PATH . '/modules/payments/checkout.php')): ?>
                <a class="btn btn-sm btn-warning" href="<?= e(url('modules/payments/checkout.php?id=' . (int) $r['payment_id'])) ?>"><i class="bi bi-credit-card"></i> Thanh toán</a>
              <?php endif; ?>
              <?php if ($canCancel): ?>
                <form method="post" action="<?= e(url('modules/enrollments/action.php')) ?>" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="enrollment_id" value="<?= (int) $r['id'] ?>">
                  <input type="hidden" name="from" value="my">
                  <button type="submit" class="btn btn-sm btn-outline-danger"
                          data-confirm="Hủy đăng ký lớp <?= e($r['class_code']) ?>? Bạn có thể đăng ký lại nếu lớp còn chỗ."><i class="bi bi-x-circle"></i> Hủy đăng ký</button>
                </form>
              <?php elseif ($why !== ''): ?>
                <span class="small text-muted d-block mt-1"><?= e($why) ?></span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
