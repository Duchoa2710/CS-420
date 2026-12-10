<?php
// ============================================================
// KẾT NỐI CƠ SỞ DỮ LIỆU (PDO)
// Mặc định của XAMPP: user = root, mật khẩu để trống.
// ============================================================

const DB_HOST = 'localhost';
const DB_NAME = 'trungtam_ngoai_ngu';
const DB_USER = 'root';
const DB_PASS = '';

/**
 * Trả về đối tượng PDO dùng chung. Luôn dùng prepared statement khi truy vấn.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('Lỗi kết nối CSDL: ' . $e->getMessage());
            http_response_code(500);
            echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><title>Lỗi kết nối</title></head>'
               . '<body style="font-family:sans-serif;max-width:640px;margin:60px auto;line-height:1.6">'
               . '<h2>Không kết nối được cơ sở dữ liệu</h2>'
               . '<p>Vui lòng kiểm tra:</p><ol>'
               . '<li>Đã bật <b>MySQL</b> trong XAMPP Control Panel.</li>'
               . '<li>Đã import <code>database/schema.sql</code> rồi <code>database/seed.sql</code> bằng phpMyAdmin.</li>'
               . '<li>Thông tin trong <code>config/database.php</code> (user, mật khẩu, tên CSDL) đúng.</li></ol>'
               . '</body></html>';
            exit;
        }
    }
    return $pdo;
}
