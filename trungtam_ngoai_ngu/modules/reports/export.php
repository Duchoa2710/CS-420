<?php
// 4.15 Báo cáo thống kê - Xuất báo cáo ra file CSV (mở được bằng Excel). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN]);

[$from, $to, $errors] = report_read_range($_GET);
if ($errors) {
    set_flash('danger', 'Khoảng ngày không hợp lệ nên không xuất được báo cáo: ' . implode(' ', $errors));
    redirect('modules/reports/index.php');
}
$r = report_build($from, $to);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="bao_cao_thong_ke_' . date('Ymd_His') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // BOM để Excel đọc đúng tiếng Việt

fputcsv($out, ['BÁO CÁO THỐNG KÊ - ' . APP_NAME]);
fputcsv($out, ['Khoảng thời gian', report_range_text($from, $to)]);
fputcsv($out, ['Ngày xuất', date('d/m/Y H:i')]);
fputcsv($out, []);
fputcsv($out, ['Chỉ số', 'Giá trị']);
fputcsv($out, ['Học viên đang học', $r['students']]);
fputcsv($out, ['Học viên mới trong kỳ', $r['students_new']]);
fputcsv($out, ['Giáo viên', $r['teachers']]);
fputcsv($out, ['Số khóa học', $r['courses']]);
fputcsv($out, ['Lớp đang hoạt động', $r['classes_active']]);
fputcsv($out, ['Lượt đăng ký trong kỳ', $r['enrollments']]);
fputcsv($out, ['Doanh thu học phí trong kỳ (đ)', $r['revenue']]);
fputcsv($out, ['Số biên lai trong kỳ', $r['receipts']]);
fputcsv($out, ['Học phí còn phải thu (đ)', $r['outstanding']]);
fputcsv($out, []);
fputcsv($out, ['Mã khóa', 'Khóa học', 'Số học viên']);
foreach ($r['by_course'] as $c) {
    fputcsv($out, [$c['course_code'], $c['name'], $c['student_count']]);
}
fputcsv($out, []);
fputcsv($out, [$r['revenue_unit'] === 'day' ? 'Ngày' : 'Tháng', 'Số biên lai', 'Doanh thu (đ)']);
foreach ($r['revenue_series'] as $x) {
    fputcsv($out, [report_period_label($x['period']), $x['receipts'], $x['total']]);
}
fclose($out);
log_activity('report_export', 'Xuất báo cáo thống kê (' . report_range_text($from, $to) . ')');
