<?php
// ============================================================
// BACKEND API (JSON) - tách riêng khỏi giao diện.
// Dùng lại CSDL, hàm tiện ích và luật nghiệp vụ của hệ thống PHP hiện có.
// Phiên đăng nhập dùng cookie (HttpOnly) như bản cũ; các thao tác ghi (POST/PUT/DELETE)
// bắt buộc gửi header X-CSRF-Token (lấy từ api: auth/me).
// ============================================================
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/menu.php';

// Nguồn (origin) frontend được phép gọi API khi frontend chạy ở địa chỉ KHÁC backend (ví dụ VS Code Live Server).
// Khi để frontend cùng máy chủ (http://localhost/trungtam_ngoai_ngu/frontend/) thì không cần cấu hình gì.
const API_ALLOWED_ORIGINS = [
    'http://localhost:5500', 'http://127.0.0.1:5500',
    'http://localhost:3000', 'http://127.0.0.1:3000',
    'http://localhost:8080', 'http://127.0.0.1:8080',
];

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, API_ALLOWED_ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Mọi lỗi không lường trước đều trả JSON 500 (không lộ chi tiết nội bộ)
set_exception_handler(function (Throwable $e): void {
    error_log('API lỗi: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo json_encode(['ok' => false, 'message' => 'Lỗi hệ thống. Vui lòng thử lại sau.'], JSON_UNESCAPED_UNICODE);
    exit;
});

/** Trả JSON thành công và kết thúc. */
function json_ok($data = null, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

/** Trả JSON lỗi (kèm lỗi theo từng trường nếu có) và kết thúc. */
function json_fail(string $message, int $status = 400, array $errors = []): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'message' => $message, 'errors' => (object) $errors], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Dữ liệu gửi lên: JSON body (ưu tiên) hoặc form. */
function api_body(): array
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    $raw = file_get_contents('php://input');
    $decoded = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
    $body = is_array($decoded) ? $decoded : $_POST;
    return $body;
}

/** Lấy một giá trị chuỗi từ body, ép về chuỗi (chặn mảng/đối tượng lạ). */
function body_str(array $body, string $key): string
{
    return isset($body[$key]) && is_scalar($body[$key]) ? (string) $body[$key] : '';
}

/** Các thao tác ghi bắt buộc có CSRF token hợp lệ trong header. */
function api_require_csrf(): void
{
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        return;
    }
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || $sent === '' || !hash_equals(csrf_token(), $sent)) {
        json_fail('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 419);
    }
}

/** Người dùng đang đăng nhập (kiểm tra lại CSDL mỗi lần: khóa tài khoản/đổi vai trò có hiệu lực ngay). */
function api_user(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    if (empty($_SESSION['user_id'])) {
        json_fail('Vui lòng đăng nhập để tiếp tục.', 401);
    }
    $stmt = db()->prepare(
        'SELECT u.id, u.username, u.full_name, u.email, u.status, r.code AS role, r.name AS role_name
           FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active') {
        clear_login_session();
        json_fail('Tài khoản không còn hiệu lực. Vui lòng liên hệ quản trị viên.', 401);
    }
    api_require_csrf();
    $cached = $user;
    return $cached;
}

/** Chỉ cho phép các vai trò trong danh sách (403 nếu không đủ quyền). */
function api_role(array $roles): array
{
    $user = api_user();
    if (!in_array($user['role'], $roles, true)) {
        json_fail('Bạn không có quyền thực hiện chức năng này.', 403);
    }
    return $user;
}

/** Tham số số nguyên dương trên URL (?id=5). */
function query_id(string $key = 'id'): int
{
    return max(0, (int) ($_GET[$key] ?? 0));
}
