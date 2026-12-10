<?php
// 4.3 Quản lý học viên - Xuất danh sách học viên ra CSV (theo bộ lọc đang chọn). Admin và Giáo vụ.
require_once __DIR__ . '/../../includes/bootstrap.php';
$me = require_role([ROLE_ADMIN, ROLE_ACADEMIC]);

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['active', 'inactive'], true)) {
    $status = '';
}
$like = '%' . escape_like($q) . '%';

$stmt = db()->prepare(
    "SELECT s.student_code, s.full_name, s.birth_date, s.gender, s.phone, s.email, s.address, s.status, u.username,
            (SELECT COUNT(*) FROM enrollments e WHERE e.student_id = s.id AND e.status <> 'cancelled') AS class_count
       FROM students s
       LEFT JOIN users u ON u.id = s.user_id
      WHERE (? = '' OR s.student_code LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!' OR s.phone LIKE ? ESCAPE '!')
        AND (? = '' OR s.status = ?)
      ORDER BY s.student_code ASC"
);
$stmt->execute([$q, $like, $like, $like, $status, $status]);
$rows = $stmt->fetchAll();

/** Chặn công thức Excel (=, +, -, @) trong ô văn bản; số điện thoại giữ số 0 đầu bằng dấu nháy. */
function csv_text(?string $value): string
{
    $value = (string) $value;
    return ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) ? "'" . $value : $value;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="danh_sach_hoc_vien_' . date('Ymd_His') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // BOM để Excel đọc đúng tiếng Việt

fputcsv($out, ['Mã HV', 'Họ tên', 'Ngày sinh', 'Giới tính', 'Điện thoại', 'Email', 'Địa chỉ', 'Số lớp', 'Tài khoản', 'Trạng thái']);
foreach ($rows as $s) {
    fputcsv($out, [
        $s['student_code'],
        csv_text($s['full_name']),
        format_date($s['birth_date']),
        gender_label($s['gender']),
        '="' . $s['phone'] . '"',
        csv_text($s['email']),
        csv_text($s['address']),
        $s['class_count'],
        $s['username'] ?? '',
        $s['status'] === 'active' ? 'Đang học' : 'Ngừng học',
    ]);
}
fclose($out);
log_activity('student_export', 'Xuất danh sách học viên (' . count($rows) . ' dòng)');
