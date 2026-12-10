<?php
// 4.10 Quản lý học phí - Ghi nhận một lần thanh toán và lập biên lai. Kế toán và Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../enrollments/_helpers.php';   // tuition_badge()
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ACCOUNTANT, ROLE_ADMIN]);

$id = (int) ($_GET['id'] ?? 0);
$info = get_payment_info($id);
if (!$info) {
    set_flash('danger', 'Không tìm thấy khoản học phí.');
    redirect('modules/tuition/index.php');
}
$remaining = (int) $info['amount_due'] - (int) $info['amount_paid'];
if ($remaining <= 0) {
    set_flash('info', 'Khoản học phí này đã được đóng đủ.');
    redirect('modules/tuition/detail.php?id=' . $id);
}

$today = date('Y-m-d');
$minDate = substr((string) $info['enrolled_at'], 0, 10);
$v = ['amount' => '', 'paid_date' => $today, 'method' => 'cash', 'note' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        $v['amount']    = trim((string) ($_POST['amount'] ?? ''));
        $v['paid_date'] = trim((string) ($_POST['paid_date'] ?? ''));
        $v['method']    = (string) ($_POST['method'] ?? '');
        $v['note']      = trim((string) ($_POST['note'] ?? ''));

        // --- Số tiền: số nguyên dương, không vượt số còn phải đóng ---
        $amount = parse_money($v['amount']);
        if ($v['amount'] === '') {
            $errors['amount'] = 'Vui lòng nhập số tiền thu.';
        } elseif ($amount === null) {
            $errors['amount'] = 'Số tiền phải là số nguyên dương, không chứa chữ hoặc ký tự đặc biệt (ví dụ: 1500000).';
        } elseif ($amount < 1) {
            $errors['amount'] = 'Số tiền phải lớn hơn 0.';
        } elseif ($amount > $remaining) {
            $errors['amount'] = 'Số tiền vượt quá số còn phải đóng (' . format_money($remaining) . ').';
        }

        // --- Ngày thanh toán: hợp lệ, không ở tương lai, không trước ngày đăng ký ---
        if ($v['paid_date'] === '') {
            $errors['paid_date'] = 'Vui lòng chọn ngày thanh toán.';
        } elseif (!is_valid_date($v['paid_date'])) {
            $errors['paid_date'] = 'Ngày thanh toán không hợp lệ.';
        } elseif ($v['paid_date'] > $today) {
            $errors['paid_date'] = 'Ngày thanh toán không được ở tương lai.';
        } elseif ($v['paid_date'] < $minDate) {
            $errors['paid_date'] = 'Ngày thanh toán không được trước ngày đăng ký (' . format_date($minDate) . ').';
        }

        if (!in_array($v['method'], ['cash', 'transfer'], true)) {
            $errors['method'] = 'Vui lòng chọn hình thức thanh toán.';
        }
        if (mb_strlen($v['note']) > 255) {
            $errors['note'] = 'Ghi chú không được quá 255 ký tự.';
        }

        // --- Lưu: biên lai + cập nhật học phí trong một transaction ---
        if (!$errors) {
            $pdo = db();
            $paidAt = $v['paid_date'] . ' ' . date('H:i:s');
            $note = $v['note'] === '' ? null : $v['note'];
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                try {
                    $pdo->beginTransaction();
                    // Khóa dòng học phí rồi kiểm tra lại số còn nợ (phòng trường hợp có người vừa thu cùng lúc)
                    $stmt = $pdo->prepare('SELECT amount_due, amount_paid FROM tuition_payments WHERE id = ? FOR UPDATE');
                    $stmt->execute([$id]);
                    $row = $stmt->fetch();
                    $nowRemaining = (int) $row['amount_due'] - (int) $row['amount_paid'];
                    if ($amount > $nowRemaining) {
                        $pdo->rollBack();
                        $errors['amount'] = 'Số tiền vượt quá số còn phải đóng (' . format_money($nowRemaining) . '). Có thể vừa có khoản thu khác, vui lòng tải lại trang.';
                        break;
                    }
                    $code = next_receipt_code($pdo);
                    $pdo->prepare('INSERT INTO payment_receipts (payment_id, receipt_code, amount, paid_at, method, note, received_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$id, $code, $amount, $paidAt, $v['method'], $note, $me['id']]);
                    $receiptId = (int) $pdo->lastInsertId();
                    $newPaid = (int) $row['amount_paid'] + $amount;
                    $pdo->prepare('UPDATE tuition_payments SET amount_paid = ?, status = ?, last_paid_date = ? WHERE id = ?')
                        ->execute([$newPaid, payment_status_for($newPaid, (int) $row['amount_due']), $v['paid_date'], $id]);
                    $pdo->commit();

                    log_activity('payment', 'Thu học phí ' . format_money($amount) . ' - ' . $info['student_code'] . ' - biên lai ' . $code);
                    set_flash('success', 'Đã ghi nhận thu ' . format_money($amount) . ' (biên lai ' . $code . ').');
                    redirect('modules/tuition/detail.php?id=' . $id);
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($e->getCode() === '23000' && $attempt < 5) {
                        continue;   // trùng mã biên lai do 2 người thu cùng lúc -> lấy mã mới và thử lại
                    }
                    error_log('Lỗi ghi nhận học phí: ' . $e->getMessage());
                    $errors['general'] = 'Không ghi nhận được thanh toán. Vui lòng thử lại sau.';
                    break;
                }
            }
        }
    }
}

$inv = function (string $key) use ($errors): string { return isset($errors[$key]) ? ' is-invalid' : ''; };
$pageTitle = 'Thu học phí';
require ROOT_PATH . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8 col-xl-7">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-body">
        <h6 class="mb-2"><?= e($info['student_code']) ?> - <?= e($info['full_name']) ?></h6>
        <div class="text-muted small mb-3">Lớp <?= e($info['class_code']) ?> - <?= e($info['course_name']) ?> | Đăng ký ngày <?= e(format_date($info['enrolled_at'])) ?></div>
        <div class="row text-center g-2">
          <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Phải đóng</div><div class="fw-bold"><?= e(format_money($info['amount_due'])) ?></div></div></div>
          <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Đã đóng</div><div class="fw-bold text-success"><?= e(format_money($info['amount_paid'])) ?></div></div></div>
          <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Còn lại</div><div class="fw-bold text-danger"><?= e(format_money($remaining)) ?></div></div></div>
        </div>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-cash-coin text-primary"></i> Ghi nhận thanh toán</div>
      <div class="card-body">
        <?php if (isset($errors['general'])): ?>
          <div class="alert alert-danger"><?= e($errors['general']) ?></div>
        <?php elseif ($errors): ?>
          <div class="alert alert-danger">Vui lòng kiểm tra lại các trường báo lỗi bên dưới.</div>
        <?php endif; ?>
        <form method="post" novalidate>
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="amount">Số tiền thu (VNĐ) <span class="text-danger">*</span></label>
              <div class="input-group has-validation">
                <input type="text" inputmode="numeric" class="form-control<?= $inv('amount') ?>" id="amount" name="amount" value="<?= e($v['amount']) ?>" placeholder="VD: 1500000">
                <button type="button" class="btn btn-outline-secondary" id="fillAll" data-amount="<?= (int) $remaining ?>">Thu đủ</button>
                <div class="invalid-feedback"><?= e($errors['amount'] ?? '') ?></div>
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="paid_date">Ngày thanh toán <span class="text-danger">*</span></label>
              <input type="date" class="form-control<?= $inv('paid_date') ?>" id="paid_date" name="paid_date" min="<?= e($minDate) ?>" max="<?= e($today) ?>" value="<?= e($v['paid_date']) ?>">
              <div class="invalid-feedback"><?= e($errors['paid_date'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="method">Hình thức <span class="text-danger">*</span></label>
              <select class="form-select<?= $inv('method') ?>" id="method" name="method">
                <option value="cash"<?= $v['method'] === 'cash' ? ' selected' : '' ?>>Tiền mặt</option>
                <option value="transfer"<?= $v['method'] === 'transfer' ? ' selected' : '' ?>>Chuyển khoản</option>
              </select>
              <div class="invalid-feedback"><?= e($errors['method'] ?? '') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="note">Ghi chú</label>
              <input type="text" class="form-control<?= $inv('note') ?>" id="note" name="note" maxlength="255" value="<?= e($v['note']) ?>">
              <div class="invalid-feedback"><?= e($errors['note'] ?? '') ?></div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Ghi nhận và lập biên lai</button>
            <a href="<?= e(url('modules/tuition/index.php')) ?>" class="btn btn-outline-secondary">Hủy</a>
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
