<?php
// Hàm dùng chung cho 4.15 Báo cáo thống kê. Mọi số liệu đều truy vấn từ CSDL.
//
// QUY ĐỊNH (ghi trong README):
//  - Bộ lọc "từ ngày - đến ngày" (để trống = toàn bộ thời gian) áp dụng cho:
//      + Doanh thu: tổng tiền các biên lai có ngày thu nằm trong khoảng.
//      + Lượt đăng ký / Học viên theo khóa học: đăng ký (không tính đã hủy) có ngày đăng ký trong khoảng.
//      + Học viên mới: học viên có ngày tạo hồ sơ trong khoảng.
//  - Các thẻ "tổng số" (học viên, giáo viên, khóa học, lớp đang hoạt động) là số liệu hiện tại, không phụ thuộc bộ lọc.
//  - Học viên theo khóa học: đếm số học viên khác nhau (một học viên đăng ký 2 lớp cùng khóa chỉ tính 1).

/**
 * Đọc và kiểm tra khoảng ngày từ $_GET.
 * Trả về [từ ngày|'' , đến ngày|'', danh sách lỗi].
 */
function report_read_range(array $src): array
{
    $from = is_string($src['from'] ?? null) ? trim($src['from']) : '';
    $to   = is_string($src['to'] ?? null) ? trim($src['to']) : '';
    $errors = [];
    if ($from !== '' && !is_valid_date($from)) {
        $errors['from'] = 'Ngày bắt đầu không hợp lệ.';
    }
    if ($to !== '' && !is_valid_date($to)) {
        $errors['to'] = 'Ngày kết thúc không hợp lệ.';
    }
    if (!$errors && $from !== '' && $to !== '' && $from > $to) {
        $errors['to'] = 'Ngày bắt đầu không được lớn hơn ngày kết thúc.';
    }
    if ($errors) {
        return ['', '', $errors];   // khoảng sai thì không lọc, chỉ hiện lỗi
    }
    return [$from, $to, []];
}

/** Điều kiện SQL lọc một cột DATETIME/DATE theo khoảng; trả về [chuỗi SQL, tham số]. Không có khoảng => điều kiện luôn đúng. */
function report_range_sql(string $column, string $from, string $to): array
{
    $sql = '1 = 1';
    $params = [];
    if ($from !== '') {
        $sql .= " AND $column >= ?";
        $params[] = $from . ' 00:00:00';
    }
    if ($to !== '') {
        $sql .= " AND $column < ?";
        $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    }
    return [$sql, $params];
}

/** Dựng toàn bộ số liệu báo cáo cho khoảng ngày đã chọn. */
function report_build(string $from, string $to): array
{
    $r = [];

    // --- Số liệu hiện tại (không lọc) ---
    $r['students']       = (int) db_scalar("SELECT COUNT(*) FROM students WHERE status = 'active'");
    $r['teachers']       = (int) db_scalar("SELECT COUNT(*) FROM teachers WHERE status = 'active'");
    $r['courses']        = (int) db_scalar('SELECT COUNT(*) FROM courses');
    $r['courses_open']   = (int) db_scalar("SELECT COUNT(*) FROM courses WHERE status = 'open'");
    $r['classes_active'] = (int) db_scalar("SELECT COUNT(*) FROM classes WHERE status IN ('open','ongoing')");
    $r['outstanding']    = (int) db_scalar('SELECT COALESCE(SUM(amount_due - amount_paid), 0) FROM tuition_payments');

    // --- Số liệu theo khoảng ngày ---
    [$sqlNew, $pNew] = report_range_sql('created_at', $from, $to);
    $r['students_new'] = (int) db_scalar("SELECT COUNT(*) FROM students WHERE $sqlNew", $pNew);

    [$sqlEnr, $pEnr] = report_range_sql('e.enrolled_at', $from, $to);
    $r['enrollments'] = (int) db_scalar("SELECT COUNT(*) FROM enrollments e WHERE e.status <> 'cancelled' AND $sqlEnr", $pEnr);

    [$sqlRec, $pRec] = report_range_sql('paid_at', $from, $to);
    $r['revenue']  = (int) db_scalar("SELECT COALESCE(SUM(amount), 0) FROM payment_receipts WHERE $sqlRec", $pRec);
    $r['receipts'] = (int) db_scalar("SELECT COUNT(*) FROM payment_receipts WHERE $sqlRec", $pRec);

    // --- Học viên theo khóa học (kể cả khóa chưa có học viên) ---
    $stmt = db()->prepare(
        "SELECT c.course_code, c.name, COUNT(DISTINCT e.student_id) AS student_count
           FROM courses c
           LEFT JOIN classes k ON k.course_id = c.id
           LEFT JOIN enrollments e ON e.class_id = k.id AND e.status <> 'cancelled' AND $sqlEnr
          GROUP BY c.id, c.course_code, c.name
          ORDER BY student_count DESC, c.course_code"
    );
    $stmt->execute($pEnr);
    $r['by_course'] = $stmt->fetchAll();

    // --- Doanh thu theo kỳ: theo ngày nếu khoảng chọn <= 62 ngày, ngược lại theo tháng ---
    $byDay = $from !== '' && $to !== '' && (strtotime($to) - strtotime($from)) / 86400 <= 62;
    $r['revenue_unit'] = $byDay ? 'day' : 'month';
    $fmt = $byDay ? '%Y-%m-%d' : '%Y-%m';
    $stmt = db()->prepare(
        "SELECT DATE_FORMAT(paid_at, '$fmt') AS period, SUM(amount) AS total, COUNT(*) AS receipts
           FROM payment_receipts WHERE $sqlRec
          GROUP BY period ORDER BY period"
    );
    $stmt->execute($pRec);
    $r['revenue_series'] = $stmt->fetchAll();

    // --- Lớp học theo trạng thái (hiện tại) ---
    $r['classes_by_status'] = db()->query(
        "SELECT status, COUNT(*) AS n FROM classes GROUP BY status"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    // --- Học phí theo trạng thái (hiện tại) ---
    $r['tuition_by_status'] = db()->query(
        "SELECT status, COUNT(*) AS n FROM tuition_payments GROUP BY status"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    return $r;
}

/** "2026-11" -> "11/2026"; "2026-11-05" -> "05/11/2026". */
function report_period_label(string $period): string
{
    $p = explode('-', $period);
    return count($p) === 3 ? $p[2] . '/' . $p[1] . '/' . $p[0] : ($p[1] ?? '') . '/' . $p[0];
}

function report_range_text(string $from, string $to): string
{
    if ($from === '' && $to === '') {
        return 'Toàn bộ thời gian';
    }
    return ($from !== '' ? 'Từ ' . format_date($from) . ' ' : '') . ($to !== '' ? 'đến ' . format_date($to) : '');
}
