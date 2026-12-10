<?php
// 4.10 Quản lý học phí - Hủy một biên lai nhập nhầm và tính lại số đã đóng (chỉ nhận POST). Kế toán và Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ACCOUNTANT, ROLE_ADMIN]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/tuition/index.php');
}
$receiptId = (int) ($_POST['id'] ?? 0);

$stmt = db()->prepare('SELECT r.id, r.payment_id, r.receipt_code, r.amount FROM payment_receipts r WHERE r.id = ?');
$stmt->execute([$receiptId]);
$receipt = $stmt->fetch();
if (!$receipt) {
    set_flash('danger', 'Biên lai không tồn tại hoặc đã bị hủy.');
    redirect('modules/tuition/index.php');
}
$paymentId = (int) $receipt['payment_id'];
$detailUrl = 'modules/tuition/detail.php?id=' . $paymentId;

if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($detailUrl);
}

$pdo = db();
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT amount_due FROM tuition_payments WHERE id = ? FOR UPDATE');
    $stmt->execute([$paymentId]);
    $due = (int) $stmt->fetchColumn();

    // Giao dịch online gắn với biên lai này chuyển sang "đã hoàn/hủy" (trước khi xóa biên lai)
    $pdo->prepare("UPDATE online_payments SET status = 'refunded' WHERE receipt_id = ?")->execute([$receiptId]);
    $pdo->prepare('DELETE FROM payment_receipts WHERE id = ?')->execute([$receiptId]);

    // Tính lại từ các biên lai còn lại để số liệu luôn khớp tuyệt đối
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) AS total, MAX(paid_at) AS last_paid FROM payment_receipts WHERE payment_id = ?');
    $stmt->execute([$paymentId]);
    $agg = $stmt->fetch();
    $paid = (int) $agg['total'];
    $lastDate = $agg['last_paid'] ? substr((string) $agg['last_paid'], 0, 10) : null;
    $pdo->prepare('UPDATE tuition_payments SET amount_paid = ?, status = ?, last_paid_date = ? WHERE id = ?')
        ->execute([$paid, payment_status_for($paid, $due), $lastDate, $paymentId]);
    $pdo->commit();

    log_activity('payment_void', 'Hủy biên lai ' . $receipt['receipt_code'] . ' (' . format_money($receipt['amount']) . ')');
    set_flash('success', 'Đã hủy biên lai ' . $receipt['receipt_code'] . '. Số tiền đã đóng được tính lại.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Lỗi hủy biên lai: ' . $e->getMessage());
    set_flash('danger', 'Không hủy được biên lai. Vui lòng thử lại sau.');
}
redirect($detailUrl);
