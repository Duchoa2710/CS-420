<?php
// Hàm dùng chung cho Quản lý điểm số (4.11) và Xem kết quả học tập (4.13).
//
// QUY ĐỊNH TÍNH KẾT QUẢ (ghi trong README):
//   Điểm tổng kết = 40% điểm kiểm tra + 60% điểm cuối khóa, làm tròn 1 chữ số thập phân.
//   Đạt nếu điểm tổng kết >= 5.0; chưa đủ cả hai điểm thì chưa có kết quả.
// Mọi phép tính dùng số nguyên (điểm x 100) để không bị sai số số thực.

const GRADE_WEIGHT_TEST  = 40;
const GRADE_WEIGHT_FINAL = 60;
const GRADE_PASS_TENTHS  = 50;   // 5.0 điểm = 50 phần mười

/**
 * Đọc điểm người dùng nhập. Chấp nhận "7.5" hoặc "7,5"; để trống = chưa có điểm.
 * Trả về [hợp lệ?, điểm x 100 hoặc null, thông báo lỗi hoặc null].
 */
function parse_score(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [true, null, null];
    }
    if (!preg_match('/^\d{1,2}([.,]\d{1,2})?$/', $raw)) {
        return [false, null, 'Điểm phải là số từ 0 đến 10, tối đa 2 chữ số thập phân (ví dụ 7.5).'];
    }
    $hundredths = (int) round(((float) str_replace(',', '.', $raw)) * 100);
    if ($hundredths < 0 || $hundredths > 1000) {
        return [false, null, 'Điểm phải nằm trong khoảng từ 0 đến 10.'];
    }
    return [true, $hundredths, null];
}

/** Điểm lưu trong CSDL ("7.50") hoặc null -> điểm x 100. */
function score_to_hundredths($score): ?int
{
    if ($score === null || $score === '') {
        return null;
    }
    return (int) round(((float) $score) * 100);
}

/** Điểm x 100 -> chuỗi để lưu vào cột DECIMAL ("750" -> "7.50"). */
function hundredths_to_db(?int $h): ?string
{
    return $h === null ? null : sprintf('%d.%02d', intdiv($h, 100), $h % 100);
}

/** Hiển thị điểm gọn: 7.50 -> "7,5", 8.00 -> "8", null -> "-". */
function format_score($score): string
{
    if ($score === null || $score === '') {
        return '-';
    }
    $text = number_format((float) $score, 2, ',', '');
    return rtrim(rtrim($text, '0'), ',');
}

/** Điểm tổng kết (đơn vị 0.1) từ điểm kiểm tra và điểm cuối khóa (đơn vị 0.01), hoặc null nếu thiếu điểm. */
function grade_average_tenths(?int $test, ?int $final): ?int
{
    if ($test === null || $final === null) {
        return null;
    }
    return intdiv(GRADE_WEIGHT_TEST * $test + GRADE_WEIGHT_FINAL * $final + 500, 1000);   // +500 để làm tròn
}

function grade_result(?int $averageTenths): ?string
{
    if ($averageTenths === null) {
        return null;
    }
    return $averageTenths >= GRADE_PASS_TENTHS ? 'pass' : 'fail';
}

function format_tenths(?int $tenths): string
{
    return $tenths === null ? '-' : number_format($tenths / 10, 1, ',', '');
}

function grade_result_badge(?string $result): string
{
    if ($result === 'pass') {
        return '<span class="badge bg-success-subtle text-success-emphasis">Đạt</span>';
    }
    if ($result === 'fail') {
        return '<span class="badge bg-danger-subtle text-danger-emphasis">Chưa đạt</span>';
    }
    return '<span class="badge bg-secondary-subtle text-secondary-emphasis">Chưa có kết quả</span>';
}
