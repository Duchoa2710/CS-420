<?php
// 4.10 Quản lý học phí - Chi tiết một khoản học phí và các biên lai. Kế toán và Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../enrollments/_helpers.php';   // tuition_badge(), enrollment_badge()
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ACCOUNTANT, ROLE_ADMIN]);

$id = (int) ($_GET['id'] ?? 0);
$info = get_payment_info($id);
if (!$info) {
    set_flash('danger', 'Không tìm thấy khoản học phí.');
    redirect('modules/tuition/index.php');
}
$remaining = (int) $info['amount_due'] - (int) $info['amount_paid'];

$stmt = db()->prepare(
    'SELECT r.id, r.receipt_code, r.amount, r.paid_at, r.method, r.note, u.full_name AS received_name
       FROM payment_receipts r LEFT JOIN users u ON u.id = r.received_by
      WHERE r.payment_id = ? ORDER BY r.paid_at ASC, r.id ASC'
);
$stmt->execute([$id]);
$receipts = $stmt->fetchAll();

$pageTitle = 'Chi tiết học phí';
require ROOT_PATH . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2">
      <div>
        <h5 class="mb-1"><?= e($info['student_code']) ?> - <?= e($info['full_name']) ?> <?= tuition_badge($info['status']) ?></h5>
        <div class="text-muted small">
          Lớp <?= e($info['class_code']) ?> - <?= e($info['class_name']) ?> | Khóa <?= e($info['course_code']) ?> - <?= e($info['course_name']) ?> |
          Đăng ký ngày <?= e(format_date($info['enrolled_at'])) ?> | Đăng ký: <?= enrollment_badge($info['enroll_status']) ?>
        </div>
      </div>
      <div class="d-flex gap-2 align-self-start">
        <?php if ($remaining > 0): ?>
          <a href="<?= e(url('modules/tuition/pay.php?id=' . $id)) ?>" class="btn btn-success"><i class="bi bi-cash-coin"></i> Thu tiền</a>
        <?php endif; ?>
        <a href="<?= e(url('modules/tuition/index.php')) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Quay lại</a>
      </div>
    </div>
    <div class="row text-center g-2 mt-2">
      <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Phải đóng</div><div class="fw-bold"><?= e(format_money($info['amount_due'])) ?></div></div></div>
      <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Đã đóng</div><div class="fw-bold text-success"><?= e(format_money($info['amount_paid'])) ?></div></div></div>
      <div class="col-4"><div class="border rounded p-2"><div class="small text-muted">Còn lại</div><div class="fw-bold <?= $remaining > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($remaining)) ?></div></div></div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-receipt text-primary"></i> Các lần thanh toán và biên lai</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Mã biên lai</th><th>Ngày thanh toán</th><th class="text-end">Số tiền</th><th>Hình thức</th><th>Người thu</th><th>Ghi chú</th><th class="text-end">Thao tác</th></tr></thead>
      <tbody>
        <?php if (!$receipts): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">Chưa có lần thanh toán nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($receipts as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['receipt_code']) ?></td>
            <td class="text-nowrap"><?= e(format_datetime($r['paid_at'])) ?></td>
            <td class="text-end text-nowrap"><?= e(format_money($r['amount'])) ?></td>
            <td><?= e(payment_method_label($r['method'])) ?></td>
            <td><?= $r['received_name'] ? e($r['received_name']) : '<span class="text-muted">-</span>' ?></td>
            <td class="small text-muted"><?= e($r['note'] ?? '') ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= e(url('modules/tuition/receipt.php?id=' . (int) $r['id'])) ?>"><i class="bi bi-printer"></i> Xem / In</a>
              <form method="post" action="<?= e(url('modules/tuition/void.php')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        data-confirm="Hủy biên lai <?= e($r['receipt_code']) ?> (<?= e(format_money($r['amount'])) ?>)? Số tiền đã đóng của học viên sẽ được tính lại. Chỉ dùng khi nhập nhầm."><i class="bi bi-x-circle"></i> Hủy</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
