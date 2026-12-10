<?php
// ============================================================
// CẤU HÌNH CHUNG CỦA WEBSITE
// ============================================================

define('APP_NAME', 'Trung tâm Ngoại ngữ');
define('ROOT_PATH', dirname(__DIR__));

// Hiện bảng "Tài khoản demo" ở trang đăng nhập (đặt false khi không cần)
define('SHOW_DEMO_ACCOUNTS', false);

date_default_timezone_set('Asia/Ho_Chi_Minh');

// Tự động xác định đường dẫn web của dự án, ví dụ "/trungtam_ngoai_ngu"
// => không cần sửa tay dù bạn đặt tên thư mục là gì trong htdocs.
$docRoot  = rtrim(str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$rootPath = str_replace('\\', '/', ROOT_PATH);
$base = ($docRoot !== '' && strpos($rootPath, $docRoot) === 0) ? substr($rootPath, strlen($docRoot)) : '';
define('BASE_URL', rtrim($base, '/'));
unset($docRoot, $rootPath, $base);
