<?php
// Thanh toán online - Bước 2: trang CỔNG THANH TOÁN GIẢ LẬP. Học viên bấm "Thanh toán thành công" / "Thất bại" / "Hủy" để mô phỏng.
// Chỉ chủ giao dịch mới vào được (kiểm tra student_id từ tài khoản đăng nhập).
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

expire_stale_online_payments();
$studentId = current_student_id();
$ref = (string) ($_GET['ref'] ?? $_POST['ref'] ?? '');

$stmt = db()->prepare(
    'SELECT o.id, o.txn_ref, o.amount, o.channel, o.status, o.created_at, k.class_code, k.name AS class_name
       FROM online_payments o
       JOIN tuition_payments tp ON tp.id = o.payment_id
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN classes k ON k.id = e.class_id
      WHERE o.txn_ref = ? AND o.student_id = ?'
);
$stmt->execute([$ref, $studentId ?? 0]);
$txn = $stmt->fetch();
if (!$txn) {
    set_flash('danger', 'Không tìm thấy giao dịch.');
    redirect('modules/payments/index.php');
}
$resultUrl = 'modules/payments/result.php?ref=' . urlencode($txn['txn_ref']);
if ($txn['status'] !== 'pending') {
    redirect($resultUrl);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
        redirect('modules/payments/gateway.php?ref=' . urlencode($txn['txn_ref']));
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'pay') {
        [$ok, $info] = online_payment_confirm($txn['txn_ref'], (int) $studentId);
        set_flash($ok ? 'success' : 'danger', $ok ? 'Thanh toán thành công. Biên lai ' . $info . '.' : $info);
        redirect($resultUrl);
    }
    if ($action === 'fail' || $action === 'cancel') {
        $status = $action === 'fail' ? 'failed' : 'cancelled';
        $reason = $action === 'fail' ? 'Giao dịch bị từ chối (mô phỏng của cổng giả lập).' : 'Người dùng hủy giao dịch.';
        // Chỉ đổi khi vẫn đang chờ (tránh ghi đè giao dịch đã thành công)
        db()->prepare("UPDATE online_payments SET status = ?, fail_reason = ?, completed_at = ? WHERE id = ? AND status = 'pending'")
            ->execute([$status, $reason, date('Y-m-d H:i:s'), $txn['id']]);
        log_activity('online_payment_' . $status, 'Giao dịch ' . $txn['txn_ref'] . ($action === 'fail' ? ' thất bại (mô phỏng)' : ' bị hủy'));
        set_flash('warning', $action === 'fail' ? 'Giao dịch thất bại. Bạn có thể thử lại.' : 'Đã hủy giao dịch.');
        redirect($resultUrl);
    }
    set_flash('danger', 'Thao tác không hợp lệ.');
    redirect('modules/payments/gateway.php?ref=' . urlencode($txn['txn_ref']));
}

$expiresAt = strtotime($txn['created_at']) + ONLINE_PAYMENT_TTL_MIN * 60;
$secondsLeft = max(0, $expiresAt - time());
$formAction = url('modules/payments/gateway.php?ref=' . urlencode($txn['txn_ref']));
$channelIcon = online_channels()[$txn['channel']][1] ?? 'bi-credit-card';

$pageTitle = 'Cổng thanh toán (giả lập)';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-7 col-xl-6">
    <div class="card border-0 shadow">
      <div class="card-header text-white" style="background:linear-gradient(90deg,var(--brand-dark),var(--brand))">
        <div class="d-flex justify-content-between align-items-center">
          <span class="fw-semibold"><i class="bi bi-shield-lock"></i> Cổng thanh toán giả lập</span>
          <span class="badge bg-warning text-dark">DEMO</span>
        </div>
      </div>
      <div class="card-body">
        <div class="text-center mb-3">
          <div class="text-muted small">Số tiền thanh toán</div>
          <div class="display-6 fw-bold text-danger"><?= e(format_money($txn['amount'])) ?></div>
          <div class="small text-muted">Hết hạn sau <strong id="countdown" data-left="<?= (int) $secondsLeft ?>">--:--</strong></div>
        </div>

        <dl class="row small mb-3">
          <dt class="col-5">Mã giao dịch</dt><dd class="col-7"><code><?= e($txn['txn_ref']) ?></code></dd>
          <dt class="col-5">Nội dung</dt><dd class="col-7">Học phí lớp <?= e($txn['class_code']) ?></dd>
          <dt class="col-5">Hình thức</dt><dd class="col-7"><i class="bi <?= e($channelIcon) ?>"></i> <?= e(online_channel_label($txn['channel'])) ?></dd>
        </dl>

        <?php if ($txn['channel'] === 'qr'): ?>
          <div class="text-center mb-3">
            <?= fake_qr_svg($txn['txn_ref']) ?>
            <div class="small text-muted mt-1">Mã QR minh họa (không quét được). Bấm nút bên dưới để mô phỏng đã chuyển khoản.</div>
          </div>
        <?php elseif ($txn['channel'] === 'wallet'): ?>
          <div class="alert alert-light border text-center small"><i class="bi bi-wallet2 fs-3 d-block"></i>
            Mô phỏng: mở ứng dụng ví điện tử và xác nhận thanh toán. Không cần đăng nhập ví thật.</div>
        <?php else: ?>
          <div class="alert alert-light border text-center small"><i class="bi bi-credit-card-2-front fs-3 d-block"></i>
            Mô phỏng thanh toán bằng thẻ. <strong>Không nhập số thẻ thật</strong> vào hệ thống này.</div>
        <?php endif; ?>

        <form method="post" action="<?= e($formAction) ?>" class="d-grid gap-2">
          <?= csrf_field() ?>
          <input type="hidden" name="ref" value="<?= e($txn['txn_ref']) ?>">
          <button type="submit" name="action" value="pay" class="btn btn-success btn-lg"><i class="bi bi-check-circle"></i> Thanh toán thành công (mô phỏng)</button>
          <div class="d-flex gap-2">
            <button type="submit" name="action" value="fail" class="btn btn-outline-danger flex-fill"><i class="bi bi-x-octagon"></i> Mô phỏng thất bại</button>
            <button type="submit" name="action" value="cancel" class="btn btn-outline-secondary flex-fill"><i class="bi bi-x-circle"></i> Hủy giao dịch</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var el = document.getElementById('countdown');
  var left = parseInt(el.getAttribute('data-left'), 10) || 0;
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    el.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
    if (left <= 0) { window.location.reload(); return; }
    left--;
    setTimeout(tick, 1000);
  }
  tick();
})();
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
