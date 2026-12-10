<?php
// Hàm dùng chung cho module Quản lý học phí.

/** Trạng thái học phí tự tính từ số tiền: không cho nhập tay để không bao giờ lệch với số tiền thật. */
function payment_status_for(int $paid, int $due): string
{
    if ($paid >= $due) {
        return 'paid';
    }
    return $paid > 0 ? 'partial' : 'unpaid';
}

function payment_method_label(string $method): string
{
    $labels = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'online' => 'Thanh toán online'];
    return $labels[$method] ?? $method;
}

/** Thông tin một dòng học phí (kèm học viên, lớp, khóa học), hoặc null nếu không tồn tại. */
function get_payment_info(int $paymentId): ?array
{
    $stmt = db()->prepare(
        'SELECT tp.id, tp.amount_due, tp.amount_paid, tp.status, tp.last_paid_date,
                e.id AS enrollment_id, e.status AS enroll_status, e.enrolled_at,
                s.student_code, s.full_name, s.phone,
                k.class_code, k.name AS class_name, c.course_code, c.name AS course_name
           FROM tuition_payments tp
           JOIN enrollments e ON e.id = tp.enrollment_id
           JOIN students s ON s.id = e.student_id
           JOIN classes k ON k.id = e.class_id
           JOIN courses c ON c.id = k.course_id
          WHERE tp.id = ?'
    );
    $stmt->execute([$paymentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Mã biên lai kế tiếp trong năm hiện tại, dạng BL2026-0006. */
function next_receipt_code(PDO $pdo): string
{
    $prefix = 'BL' . date('Y') . '-';
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(receipt_code, 8) AS UNSIGNED)), 0) FROM payment_receipts WHERE receipt_code LIKE ?');
    $stmt->execute([$prefix . '%']);
    return $prefix . str_pad((string) ((int) $stmt->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
}

/** Đọc số tiền thành chữ tiếng Việt, ví dụ 4500000 -> "bốn triệu năm trăm nghìn". */
function vn_number_words(int $n): string
{
    if ($n === 0) {
        return 'không';
    }
    if ($n < 0 || $n >= 1000000000000) {
        return number_format($n, 0, ',', '.');
    }
    $digits = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];
    $scales = ['', 'nghìn', 'triệu', 'tỷ'];
    $groups = [];                       // các nhóm 3 chữ số, từ hàng đơn vị trở lên
    while ($n > 0) {
        $groups[] = $n % 1000;
        $n = intdiv($n, 1000);
    }
    $count = count($groups);
    $parts = [];
    for ($i = $count - 1; $i >= 0; $i--) {
        $g = $groups[$i];
        if ($g === 0) {
            continue;
        }
        $hundreds = intdiv($g, 100);
        $tens = intdiv($g % 100, 10);
        $ones = $g % 10;
        $needHundred = $hundreds > 0 || $i < $count - 1;   // nhóm không đứng đầu thì đọc đủ "không trăm"
        $words = [];
        if ($needHundred) {
            $words[] = $digits[$hundreds] . ' trăm';
        }
        if ($tens === 0) {
            if ($ones > 0) {
                if ($needHundred) {
                    $words[] = 'lẻ';
                }
                $words[] = $digits[$ones];
            }
        } elseif ($tens === 1) {
            $words[] = 'mười';
            if ($ones === 5) {
                $words[] = 'lăm';
            } elseif ($ones > 0) {
                $words[] = $digits[$ones];
            }
        } else {
            $words[] = $digits[$tens] . ' mươi';
            if ($ones === 1) {
                $words[] = 'mốt';
            } elseif ($ones === 5) {
                $words[] = 'lăm';
            } elseif ($ones > 0) {
                $words[] = $digits[$ones];
            }
        }
        $parts[] = implode(' ', $words) . ($scales[$i] !== '' ? ' ' . $scales[$i] : '');
    }
    return implode(' ', $parts);
}

/** "Bốn triệu năm trăm nghìn đồng" (viết hoa chữ đầu). */
function vn_money_words(int $amount): string
{
    $text = vn_number_words($amount) . ' đồng';
    return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
}
