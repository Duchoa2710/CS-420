<?php
// Thanh toán online - Bước 3: kết quả giao dịch. Chỉ chủ giao dịch xem được.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

expire_stale_online_payments();
$studentId = current_student_id();
$ref = (string) ($_GET['ref'] ?? '');

$stmt = db()->prepare(
    'SELECT o.txn_ref, o.amount, o.channel, o.status, o.created_at, o.completed_at, o.fail_reason, o.payment_id,
            r.receipt_code, r.paid_at, tp.amount_due, tp.amount_paid,
            k.class_code, k.name AS class_name
       FROM online_payments o
       JOIN tuition_payments tp ON tp.id = o.payment_id
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN classes k ON k.id = e.class_id
       LEFT JOIN payment_receipts r ON r.id = o.receipt_id
      WHERE o.txn_ref = ? AND o.student_id = ?'
);
$stmt->execute([$ref, $studentId ?? 0]);
$t = $stmt->fetch();
if (!$t) {
    set_flash('danger', 'Không tìm thấy giao dịch.');
    redirect('modules/payments/index.php');
}
if ($t['status'] === 'pending') {
    redirect('modules/payments/gateway.php?ref=' . urlencode($t['txn_ref']));
}
$remaining = (int) $t['amount_due'] - (int) $t['amount_paid'];
$icons = [
    'success'   => ['bi-check-circle-fill', 'text-success', 'Thanh toán thành công'],
    'failed'    => ['bi-x-octagon-fill', 'text-danger', 'Thanh toán thất bại'],
    'cancelled' => ['bi-slash-circle-fill', 'text-secondary', 'Giao dịch đã hủy'],
    'expired'   => ['bi-hourglass-bottom', 'text-secondary', 'Giao dịch đã hết hạn'],
    'refunded'  => ['bi-arrow-counterclockwise', 'text-info', 'Biên lai đã được hủy / hoàn'],
];
[$icon, $color, $title] = $icons[$t['status']] ?? ['bi-info-circle-fill', 'text-secondary', 'Kết quả giao dịch'];

$pageTitle = 'Kết quả thanh toán';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-7 col-xl-6">
    <div class="card border-0 shadow">
      <div class="card-body text-center p-4">
        <i class="bi <?= e($icon) ?> <?= e($color) ?>" style="font-size:3.5rem"></i>
        <h4 class="mt-2"><?= e($title) ?></h4>
        <?php if ($t['fail_reason'] && $t['status'] !== 'success'): ?><p class="text-muted"><?= e($t['fail_reason']) ?></p><?php endif; ?>
        <dl class="row text-start small mt-4">
          <dt class="col-5">Mã giao dịch</dt><dd class="col-7"><code><?= e($t['txn_ref']) ?></code></dd>
          <dt class="col-5">Lớp</dt><dd class="col-7"><?= e($t['class_code']) ?> - <?= e($t['class_name']) ?></dd>
          <dt class="col-5">Số tiền</dt><dd class="col-7 fw-semibold"><?= e(format_money($t['amount'])) ?></dd>
          <dt class="col-5">Hình thức</dt><dd class="col-7"><?= e(online_channel_label($t['channel'])) ?></dd>
          <dt class="col-5">Trạng thái</dt><dd class="col-7"><?= online_status_badge($t['status']) ?></dd>
          <dt class="col-5">Thời gian</dt><dd class="col-7"><?= e(format_datetime($t['completed_at'] ?? $t['created_at'])) ?></dd>
          <?php if ($t['receipt_code']): ?>
            <dt class="col-5">Mã biên lai</dt><dd class="col-7"><strong><?= e($t['receipt_code']) ?></strong></dd>
          <?php endif; ?>
          <dt class="col-5">Học phí còn lại</dt><dd class="col-7"><?= e(format_money($remaining)) ?></dd>
        </dl>
        <div class="d-flex flex-wrap justify-content-center gap-2 mt-3">
          <?php if ($remaining > 0 && $t['status'] !== 'success' && $t['status'] !== 'refunded'): ?>
            <a href="<?= e(url('modules/payments/checkout.php?id=' . (int) $t['payment_id'])) ?>" class="btn btn-warning"><i class="bi bi-arrow-repeat"></i> Thử thanh toán lại</a>
          <?php elseif ($remaining > 0): ?>
            <a href="<?= e(url('modules/payments/checkout.php?id=' . (int) $t['payment_id'])) ?>" class="btn btn-warning"><i class="bi bi-credit-card"></i> Đóng phần còn lại</a>
          <?php endif; ?>
          <a href="<?= e(url('modules/payments/index.php')) ?>" class="btn btn-outline-primary">Về trang thanh toán</a>
          <a href="<?= e(url('modules/enrollments/my.php')) ?>" class="btn btn-outline-secondary">Khóa học của tôi</a>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
