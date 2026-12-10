<?php
// Thanh toán online - Học viên xem các khoản học phí còn nợ, bấm thanh toán và xem lịch sử giao dịch. Chỉ Học viên.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

expire_stale_online_payments();
$studentId = current_student_id();   // lấy từ tài khoản đăng nhập, không nhận từ URL

$stmt = db()->prepare(
    "SELECT tp.id AS payment_id, tp.amount_due, tp.amount_paid, tp.status AS tuition_status,
            k.class_code, k.name AS class_name, c.name AS course_name
       FROM enrollments e
       JOIN tuition_payments tp ON tp.enrollment_id = e.id
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
      WHERE e.student_id = ? AND e.status <> 'cancelled' AND tp.amount_paid < tp.amount_due
      ORDER BY e.enrolled_at DESC, e.id DESC"
);
$stmt->execute([$studentId ?? 0]);
$debts = $stmt->fetchAll();

$stmt = db()->prepare(
    "SELECT o.txn_ref, o.amount, o.channel, o.status, o.created_at, o.fail_reason, r.receipt_code, k.class_code
       FROM online_payments o
       JOIN tuition_payments tp ON tp.id = o.payment_id
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN classes k ON k.id = e.class_id
       LEFT JOIN payment_receipts r ON r.id = o.receipt_id
      WHERE o.student_id = ?
      ORDER BY o.created_at DESC, o.id DESC LIMIT 20"
);
$stmt->execute([$studentId ?? 0]);
$history = $stmt->fetchAll();

$pageTitle = 'Học phí';
require ROOT_PATH . '/includes/header.php';
?>
<?php if ($studentId === null): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i>
    Tài khoản của bạn chưa được liên kết với hồ sơ học viên. Vui lòng liên hệ Giáo vụ hoặc Quản trị viên.</div>
<?php endif; ?>
<div class="alert alert-info py-2 small"><i class="bi bi-info-circle"></i>
  Đây là <strong>cổng thanh toán giả lập</strong> dùng cho demo: không có tiền thật được chuyển và không cần nhập thông tin thẻ.</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-cash-coin text-primary"></i> Học phí cần thanh toán</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Lớp</th><th>Khóa học</th><th class="text-end">Phải đóng</th><th class="text-end">Đã đóng</th><th class="text-end">Còn lại</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
      <tbody>
        <?php if (!$debts): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Bạn không còn khoản học phí nào cần thanh toán.</td></tr>
        <?php endif; ?>
        <?php foreach ($debts as $d): ?>
          <tr>
            <td class="fw-semibold"><?= e($d['class_code']) ?><div class="small text-muted fw-normal"><?= e($d['class_name']) ?></div></td>
            <td><?= e($d['course_name']) ?></td>
            <td class="text-end"><?= e(format_money($d['amount_due'])) ?></td>
            <td class="text-end text-success"><?= e(format_money($d['amount_paid'])) ?></td>
            <td class="text-end fw-semibold text-danger"><?= e(format_money((float) $d['amount_due'] - (float) $d['amount_paid'])) ?></td>
            <td><?= tuition_badge($d['tuition_status']) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-warning" href="<?= e(url('modules/payments/checkout.php?id=' . (int) $d['payment_id'])) ?>"><i class="bi bi-credit-card"></i> Thanh toán</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history text-primary"></i> Lịch sử giao dịch online (20 gần nhất)</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Thời gian</th><th>Mã giao dịch</th><th>Lớp</th><th>Hình thức</th><th class="text-end">Số tiền</th><th>Trạng thái</th><th>Biên lai</th><th></th></tr></thead>
      <tbody>
        <?php if (!$history): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Chưa có giao dịch nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($history as $h): ?>
          <tr>
            <td class="text-nowrap"><?= e(format_datetime($h['created_at'])) ?></td>
            <td class="text-nowrap"><code><?= e($h['txn_ref']) ?></code></td>
            <td><?= e($h['class_code']) ?></td>
            <td class="small"><?= e(online_channel_label($h['channel'])) ?></td>
            <td class="text-end"><?= e(format_money($h['amount'])) ?></td>
            <td><?= online_status_badge($h['status']) ?><?php if ($h['fail_reason'] && in_array($h['status'], ['failed', 'expired'], true)): ?><div class="small text-muted"><?= e($h['fail_reason']) ?></div><?php endif; ?></td>
            <td><?= $h['receipt_code'] ? e($h['receipt_code']) : '<span class="text-muted">-</span>' ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/payments/' . ($h['status'] === 'pending' ? 'gateway.php' : 'result.php') . '?ref=' . urlencode($h['txn_ref']))) ?>"><?= $h['status'] === 'pending' ? 'Tiếp tục' : 'Chi tiết' ?></a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
