<?php
// 4.10 Quản lý học phí - Xem và in biên lai (trang riêng, không có thanh bên để in cho gọn). Kế toán và Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ACCOUNTANT, ROLE_ADMIN]);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare(
    'SELECT r.id, r.payment_id, r.receipt_code, r.amount, r.paid_at, r.method, r.note, u.full_name AS received_name,
            tp.amount_due, s.student_code, s.full_name, s.phone,
            k.class_code, k.name AS class_name, c.name AS course_name
       FROM payment_receipts r
       JOIN tuition_payments tp ON tp.id = r.payment_id
       JOIN enrollments e ON e.id = tp.enrollment_id
       JOIN students s ON s.id = e.student_id
       JOIN classes k ON k.id = e.class_id
       JOIN courses c ON c.id = k.course_id
       LEFT JOIN users u ON u.id = r.received_by
      WHERE r.id = ?'
);
$stmt->execute([$id]);
$r = $stmt->fetch();
if (!$r) {
    set_flash('danger', 'Không tìm thấy biên lai.');
    redirect('modules/tuition/index.php');
}
// Đã thu lũy kế đến hết biên lai này, và số còn lại sau biên lai này
$cumulative = (int) db_scalar('SELECT COALESCE(SUM(amount), 0) FROM payment_receipts WHERE payment_id = ? AND id <= ?', [$r['payment_id'], $id]);
$left = (int) $r['amount_due'] - $cumulative;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Biên lai <?= e($r['receipt_code']) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body { background: #f3f6fb; }
    .receipt { max-width: 720px; margin: 24px auto; background: #fff; border: 1px solid #dee2e6; border-radius: .5rem; padding: 2rem; }
    .receipt h2 { letter-spacing: .05em; }
    .sign-box { height: 90px; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .receipt { border: 0; margin: 0; max-width: 100%; padding: 0; }
    }
  </style>
</head>
<body>
<div class="no-print text-center my-3">
  <button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> In biên lai</button>
  <a class="btn btn-outline-secondary" href="<?= e(url('modules/tuition/detail.php?id=' . (int) $r['payment_id'])) ?>"><i class="bi bi-arrow-left"></i> Quay lại</a>
</div>

<div class="receipt">
  <div class="text-center mb-3">
    <div class="fw-bold text-uppercase"><?= e(APP_NAME) ?></div>
    <h2 class="fw-bold mt-2 mb-0">BIÊN LAI THU HỌC PHÍ</h2>
    <div class="text-muted">Số: <strong><?= e($r['receipt_code']) ?></strong> &nbsp;|&nbsp; Ngày: <?= e(format_date($r['paid_at'])) ?></div>
  </div>

  <table class="table table-borderless table-sm mb-3">
    <tr><td class="w-25 text-muted">Học viên</td><td><strong><?= e($r['full_name']) ?></strong> (<?= e($r['student_code']) ?>)</td></tr>
    <tr><td class="text-muted">Điện thoại</td><td><?= e($r['phone']) ?></td></tr>
    <tr><td class="text-muted">Lớp</td><td><?= e($r['class_code']) ?> - <?= e($r['class_name']) ?></td></tr>
    <tr><td class="text-muted">Khóa học</td><td><?= e($r['course_name']) ?></td></tr>
    <tr><td class="text-muted">Hình thức</td><td><?= e(payment_method_label($r['method'])) ?></td></tr>
    <?php if ($r['note']): ?><tr><td class="text-muted">Ghi chú</td><td><?= e($r['note']) ?></td></tr><?php endif; ?>
  </table>

  <div class="border rounded p-3 mb-3 bg-light">
    <div class="d-flex justify-content-between"><span>Số tiền thu</span><strong class="fs-5"><?= e(format_money($r['amount'])) ?></strong></div>
    <div class="small fst-italic mt-1">Bằng chữ: <?= e(vn_money_words((int) $r['amount'])) ?>.</div>
  </div>

  <table class="table table-sm mb-4">
    <tr><td class="text-muted">Tổng học phí phải đóng</td><td class="text-end"><?= e(format_money($r['amount_due'])) ?></td></tr>
    <tr><td class="text-muted">Đã đóng (tính đến biên lai này)</td><td class="text-end"><?= e(format_money($cumulative)) ?></td></tr>
    <tr><td class="text-muted">Còn lại</td><td class="text-end fw-semibold"><?= e(format_money($left)) ?></td></tr>
  </table>

  <div class="row text-center">
    <div class="col-6"><div class="fw-semibold">Người nộp tiền</div><div class="small text-muted">(Ký, ghi rõ họ tên)</div><div class="sign-box"></div></div>
    <div class="col-6"><div class="fw-semibold">Người thu tiền</div><div class="small text-muted">(Ký, ghi rõ họ tên)</div><div class="sign-box"></div>
      <div><?= e($r['received_name'] ?? '') ?></div></div>
  </div>
  <div class="text-center small text-muted mt-3">Biên lai được lập trên hệ thống quản lý trung tâm, in lúc <?= e(date('H:i d/m/Y')) ?>.</div>
</div>
</body>
</html>
