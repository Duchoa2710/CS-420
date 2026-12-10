<?php
// Hàm dùng chung cho module Thanh toán online.
//
// LƯU Ý: đây là CỔNG THANH TOÁN GIẢ LẬP dùng cho demo/đồ án. Không có tiền thật được chuyển và hệ thống
// KHÔNG thu thập số thẻ. Luồng xử lý (tạo giao dịch -> trang cổng thanh toán -> xác nhận -> lập biên lai)
// được tách rõ để sau này có thể thay bằng cổng thật (VNPay, MoMo, ZaloPay...) mà không đổi phần học phí.
require_once __DIR__ . '/../enrollments/_helpers.php';   // tuition_badge(), get_student_profile()
require_once __DIR__ . '/../tuition/_helpers.php';       // next_receipt_code(), payment_status_for()

const ONLINE_PAYMENT_TTL_MIN = 15;       // giao dịch chờ thanh toán tối đa 15 phút
const ONLINE_PAYMENT_MIN_AMOUNT = 10000; // số tiền tối thiểu mỗi lần (trừ khi đóng nốt phần còn lại nhỏ hơn)

function online_channels(): array
{
    return [
        'qr'     => ['Quét mã QR ngân hàng', 'bi-qr-code'],
        'wallet' => ['Ví điện tử',           'bi-wallet2'],
        'card'   => ['Thẻ ATM / Visa / Mastercard', 'bi-credit-card-2-front'],
    ];
}

function online_channel_label(string $channel): string
{
    return online_channels()[$channel][0] ?? $channel;
}

function online_status_badge(string $status): string
{
    $map = [
        'pending'   => ['Chờ thanh toán', 'bg-warning-subtle text-warning-emphasis'],
        'success'   => ['Thành công',     'bg-success-subtle text-success-emphasis'],
        'failed'    => ['Thất bại',       'bg-danger-subtle text-danger-emphasis'],
        'cancelled' => ['Đã hủy',         'bg-secondary-subtle text-secondary-emphasis'],
        'expired'   => ['Hết hạn',        'bg-secondary-subtle text-secondary-emphasis'],
        'refunded'  => ['Đã hoàn / hủy biên lai', 'bg-info-subtle text-info-emphasis'],
    ];
    [$label, $cls] = $map[$status] ?? [$status, 'bg-light text-dark'];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

/** Đánh dấu "hết hạn" các giao dịch chờ thanh toán quá thời gian cho phép. */
function expire_stale_online_payments(): void
{
    try {
        $now = date('Y-m-d H:i:s');
        db()->prepare("UPDATE online_payments SET status = 'expired', completed_at = ?, fail_reason = 'Hết thời gian thanh toán' WHERE status = 'pending' AND created_at < ?")
            ->execute([$now, date('Y-m-d H:i:s', time() - ONLINE_PAYMENT_TTL_MIN * 60)]);
    } catch (PDOException $e) {
        error_log('Lỗi cập nhật giao dịch hết hạn: ' . $e->getMessage());
    }
}

/** Tạo mã giao dịch dạng TT20261205-A1B2C3. */
function new_txn_ref(): string
{
    return 'TT' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/**
 * Xác nhận thanh toán thành công cho một giao dịch đang chờ: lập biên lai + cộng vào học phí, trong MỘT transaction.
 * Trả về [true, mã biên lai] hoặc [false, lý do].
 */
function online_payment_confirm(string $ref, int $studentId): array
{
    $pdo = db();
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM online_payments WHERE txn_ref = ? AND student_id = ? FOR UPDATE');
            $stmt->execute([$ref, $studentId]);
            $txn = $stmt->fetch();
            if (!$txn) {
                $pdo->rollBack();
                return [false, 'Giao dịch không tồn tại.'];
            }
            if ($txn['status'] !== 'pending') {
                $pdo->rollBack();
                return [false, 'Giao dịch này đã được xử lý trước đó.'];
            }
            $now = date('Y-m-d H:i:s');
            if (strtotime($txn['created_at']) < time() - ONLINE_PAYMENT_TTL_MIN * 60) {
                $pdo->prepare("UPDATE online_payments SET status = 'expired', completed_at = ?, fail_reason = 'Hết thời gian thanh toán' WHERE id = ?")
                    ->execute([$now, $txn['id']]);
                $pdo->commit();
                return [false, 'Giao dịch đã hết hạn. Vui lòng tạo giao dịch mới.'];
            }
            // Khóa dòng học phí rồi kiểm tra lại số còn nợ (có thể kế toán vừa thu trực tiếp)
            $stmt = $pdo->prepare('SELECT amount_due, amount_paid FROM tuition_payments WHERE id = ? FOR UPDATE');
            $stmt->execute([$txn['payment_id']]);
            $tp = $stmt->fetch();
            $remaining = $tp ? (int) $tp['amount_due'] - (int) $tp['amount_paid'] : 0;
            if (!$tp || (int) $txn['amount'] > $remaining) {
                $reason = 'Số tiền vượt quá số còn phải đóng (còn ' . format_money($remaining) . ').';
                $pdo->prepare("UPDATE online_payments SET status = 'failed', completed_at = ?, fail_reason = ? WHERE id = ?")
                    ->execute([$now, $reason, $txn['id']]);
                $pdo->commit();
                return [false, $reason];
            }
            $amount = (int) $txn['amount'];
            $code = next_receipt_code($pdo);
            $note = 'Thanh toán online - mã giao dịch ' . $txn['txn_ref'] . ' (' . online_channel_label($txn['channel']) . ')';
            $pdo->prepare('INSERT INTO payment_receipts (payment_id, receipt_code, amount, paid_at, method, note, received_by) VALUES (?, ?, ?, ?, ?, ?, NULL)')
                ->execute([$txn['payment_id'], $code, $amount, $now, 'online', $note]);
            $receiptId = (int) $pdo->lastInsertId();
            $newPaid = (int) $tp['amount_paid'] + $amount;
            $pdo->prepare('UPDATE tuition_payments SET amount_paid = ?, status = ?, last_paid_date = ? WHERE id = ?')
                ->execute([$newPaid, payment_status_for($newPaid, (int) $tp['amount_due']), substr($now, 0, 10), $txn['payment_id']]);
            $pdo->prepare("UPDATE online_payments SET status = 'success', receipt_id = ?, completed_at = ?, fail_reason = NULL WHERE id = ?")
                ->execute([$receiptId, $now, $txn['id']]);
            $pdo->commit();
            log_activity('online_payment', 'Thanh toán online ' . format_money($amount) . ' - giao dịch ' . $txn['txn_ref'] . ' - biên lai ' . $code);
            return [true, $code];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000' && $attempt < 5) {
                continue;   // trùng mã biên lai do 2 giao dịch cùng lúc -> lấy mã mới và thử lại
            }
            error_log('Lỗi xác nhận thanh toán online: ' . $e->getMessage());
            return [false, 'Không xử lý được giao dịch. Vui lòng thử lại sau.'];
        }
    }
    return [false, 'Không xử lý được giao dịch. Vui lòng thử lại sau.'];
}

/** Mã QR MINH HỌA (ô vuông ngẫu nhiên theo mã giao dịch) - không quét được, chỉ để demo giao diện. */
function fake_qr_svg(string $seed, int $size = 190): string
{
    $n = 25;
    $hash = hash('sha256', $seed) . hash('sha256', strrev($seed)) . hash('sha256', $seed . 'x');
    $bits = '';
    foreach (str_split($hash) as $ch) {
        $bits .= str_pad(base_convert($ch, 16, 2), 4, '0', STR_PAD_LEFT);
    }
    $finder = function (int $x, int $y) use ($n): bool {
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$fx, $fy]) {
            if ($x >= $fx - 1 && $x <= $fx + 7 && $y >= $fy - 1 && $y <= $fy + 7) {
                return true;
            }
        }
        return false;
    };
    $rects = '';
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($finder($x, $y)) {
                continue;
            }
            if ($bits[($y * $n + $x) % strlen($bits)] === '1') {
                $rects .= '<rect x="' . $x . '" y="' . $y . '" width="1" height="1"/>';
            }
        }
    }
    foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$fx, $fy]) {
        $rects .= '<rect x="' . $fx . '" y="' . $fy . '" width="7" height="7"/>'
                . '<rect x="' . ($fx + 1) . '" y="' . ($fy + 1) . '" width="5" height="5" fill="#fff"/>'
                . '<rect x="' . ($fx + 2) . '" y="' . ($fy + 2) . '" width="3" height="3"/>';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-1 -1 ' . ($n + 2) . ' ' . ($n + 2) . '" width="' . $size . '" height="' . $size . '" role="img" aria-label="Mã QR minh họa" style="background:#fff">'
         . '<g fill="#14407f">' . $rects . '</g></svg>';
}
