<?php
// Thanh toán online - Bước 1: chọn số tiền và hình thức thanh toán cho một khoản học phí. Chỉ Học viên (chỉ khoản của chính mình).
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_STUDENT]);

expire_stale_online_payments();
$student = get_student_profile();
$paymentId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if (!$student) {
    set_flash('danger', 'Tài khoản của bạn chưa liên kết với hồ sơ học viên. Vui lòng liên hệ Giáo vụ.');
    redirect('modules/payments/index.php');
}
// Điều kiện "e.student_id = ?" đảm bảo học viên chỉ thanh toán được học phí của CHÍNH mình
$stmt = db()->prepare(
    'SELECT tp.id, tp.amount_due, tp.amount_paid, e.status AS enroll_status,
            k.class_code, k.name AS class_name, c.name AS course_name
       FROM tuition_payments tp
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
      WHERE tp.id = ? AND e.student_id = ?'
);
$stmt->execute([$paymentId, (int) $student['id']]);
$info = $stmt->fetch();
if (!$info || $info['enroll_status'] === 'cancelled') {
    set_flash('danger', 'Không tìm thấy khoản học phí cần thanh toán.');
    redirect('modules/payments/index.php');
}
$remaining = (int) $info['amount_due'] - (int) $info['amount_paid'];
if ($remaining <= 0) {
    set_flash('info', 'Khoản học phí này đã được đóng đủ.');
    redirect('modules/payments/index.php');
}
if ($student['status'] !== 'active') {
    set_flash('danger', 'Hồ sơ của bạn đang ở trạng thái "Ngừng học" nên không thể thanh toán online.');
    redirect('modules/payments/index.php');
}

// Đang có giao dịch chờ thanh toán cho khoản này thì quay lại giao dịch đó (tránh tạo nhiều giao dịch trùng)
$stmt = db()->prepare("SELECT txn_ref FROM online_payments WHERE payment_id = ? AND student_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
$stmt->execute([$paymentId, (int) $student['id']]);
$pendingRef = $stmt->fetchColumn();
if ($pendingRef !== false && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('info', 'Bạn đang có một giao dịch chờ thanh toán cho khoản này. Hãy hoàn tất hoặc hủy giao dịch đó.');
    redirect('modules/payments/gateway.php?ref=' . urlencode((string) $pendingRef));
}

$minAmount = min(ONLINE_PAYMENT_MIN_AMOUNT, $remaining);
$v = ['amount' => (string) $remaining, 'channel' => 'qr'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } elseif ($pendingRef !== false) {
        $errors['general'] = 'Bạn đang có một giao dịch chờ thanh toán cho khoản này. Vui lòng hoàn tất hoặc hủy giao dịch đó trước.';
    } else {
        $v['amount']  = trim((string) ($_POST['amount'] ?? ''));
        $v['channel'] = (string) ($_POST['channel'] ?? '');

        $amount = parse_money($v['amount']);
        if ($v['amount'] === '') {
            $errors['amount'] = 'Vui lòng nhập số tiền thanh toán.';
        } elseif ($amount === null) {
            $errors['amount'] = 'Số tiền phải là số nguyên dương, không chứa chữ hoặc ký tự đặc biệt (ví dụ: 1500000).';
        } elseif ($amount > $remaining) {
            $errors['amount'] = 'Số tiền vượt quá số còn phải đóng (' . format_money($remaining) . ').';
        } elseif ($amount < $minAmount) {
            $errors['amount'] = 'Số tiền thanh toán tối thiểu là ' . format_money($minAmount) . '.';
        }
        if (!isset(online_channels()[$v['channel']])) {
            $errors['channel'] = 'Vui lòng chọn hình thức thanh toán.';
        }

        if (!$errors) {
            $now = date('Y-m-d H:i:s');
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $ref = new_txn_ref();
                try {
                    db()->prepare('INSERT INTO online_payments (txn_ref, payment_id, student_id, amount, channel, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$ref, $paymentId, (int) $student['id'], $amount, $v['channel'], 'pending', $now]);
                    log_activity('online_payment_start', 'Tạo giao dịch thanh toán online ' . $ref . ' - ' . format_money($amount));
                    redirect('modules/payments/gateway.php?ref=' . urlencode($ref));
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000' && $attempt < 5) {
                        continue;   // trùng mã giao dịch (hiếm) -> tạo mã khác
                    }
                    error_log('Lỗi tạo giao dịch online: ' . $e->getMessage());
                    $errors['general'] = 'Không tạo được giao dịch. Vui lòng thử lại sau.';
                    break;
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = 'Thanh toán học phí online';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8 col-xl-7">
    <div class="alert alert-info py-2 small"><i class="bi bi-info-circle"></i>
      Cổng thanh toán <strong>giả lập</strong> dùng cho demo: không có tiền thật được chuyển, không cần nhập thông tin thẻ.</div>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-body">
        <h6 class="mb-1"><?= e($info['class_code']) ?> - <?= e($info['class_name']) ?></h6>
        <div class="text-muted small mb-3"><?= e($info['course_name']) ?></div>
        <div class="row text-center g-2">
          <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Phải đóng</div><div class="fw-bold"><?= e(format_money($info['amount_due'])) ?></div></div></div>
          <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Đã đóng</div><div class="fw-bold text-success"><?= e(format_money($info['amount_paid'])) ?></div></div></div>
          <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Còn lại</div><div class="fw-bold text-danger"><?= e(format_money($remaining)) ?></div></div></div>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-credit-card text-primary"></i> Thông tin thanh toán</div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?= e($errors['general']) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('modules/payments/checkout.php?id=' . $paymentId)) ?>" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $paymentId ?>">
          <div class="mb-3">
            <label class="form-label" for="amount">Số tiền thanh toán (VNĐ) <span class="text-danger">*</span></label>
            <div class="input-group has-validation">
              <input type="text" inputmode="numeric" class="form-control<?= $inv('amount') ?>" id="amount" name="amount" value="<?= e($v['amount']) ?>">
              <button type="button" class="btn btn-outline-secondary" id="fillAll" data-amount="<?= (int) $remaining ?>">Đóng đủ</button>
              <div class="invalid-feedback"><?= e($errors['amount'] ?? '') ?></div>
            </div>
            <div class="form-text">Có thể đóng nhiều lần, mỗi lần tối thiểu <?= e(format_money($minAmount)) ?>.</div>
          </div>
          <div class="mb-4">
            <label class="form-label d-block">Hình thức thanh toán <span class="text-danger">*</span></label>
            <div class="<?= isset($errors['channel']) ? 'is-invalid' : '' ?>">
              <?php foreach (online_channels() as $code => [$label, $icon]): ?>
                <div class="form-check mb-2">
                  <input class="form-check-input" type="radio" name="channel" id="ch_<?= e($code) ?>" value="<?= e($code) ?>"<?= $v['channel'] === $code ? ' checked' : '' ?>>
                  <label class="form-check-label" for="ch_<?= e($code) ?>"><i class="bi <?= e($icon) ?> text-primary"></i> <?= e($label) ?></label>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="invalid-feedback"><?= e($errors['channel'] ?? '') ?></div>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-warning"><i class="bi bi-lock"></i> Tiếp tục thanh toán</button>
            <a href="<?= e(url('modules/payments/index.php')) ?>" class="btn btn-outline-secondary">Quay lại</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
document.getElementById('fillAll').addEventListener('click', function () {
  document.getElementById('amount').value = this.getAttribute('data-amount');
});
</script>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
