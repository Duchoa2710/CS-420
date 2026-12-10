<?php
// ============================================================
// CÁC HÀM DÙNG CHUNG
// ============================================================

/** Chống XSS: luôn dùng e() khi in dữ liệu ra HTML. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Tạo đường dẫn tuyệt đối trong website, ví dụ url('login.php'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

// ----- Thông báo nhanh (flash message) hiển thị 1 lần -----
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

// ----- CSRF: chống giả mạo biểu mẫu -----
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $sent = $_POST['csrf_token'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

// ----- Định dạng hiển thị -----
function format_money($amount): string
{
    return number_format((float) $amount, 0, ',', '.') . ' đ';
}

function format_date(?string $date): string
{
    if (!$date) {
        return '';
    }
    $t = strtotime($date);
    return $t ? date('d/m/Y', $t) : '';
}

function format_datetime(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $t = strtotime($dt);
    return $t ? date('d/m/Y H:i', $t) : '';
}

/** Ghi nhật ký hoạt động (hiển thị ở Dashboard). Lỗi ghi log không làm hỏng chức năng chính. */
function log_activity(string $action, string $description, ?int $userId = null): void
{
    try {
        $userId = $userId ?? ($_SESSION['user_id'] ?? null);
        $stmt = db()->prepare(
            'INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, mb_substr($description, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        error_log('Không ghi được nhật ký: ' . $e->getMessage());
    }
}

// ----- Truy vấn nhanh -----
/** Chạy câu SQL có tham số và trả về giá trị đầu tiên (ví dụ COUNT, SUM). */
function db_scalar(string $sql, array $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

// ----- Nhãn tiếng Việt cho các giá trị enum -----
function notification_category_label(string $category): string
{
    $labels = ['general' => 'Chung', 'schedule' => 'Lịch học', 'course' => 'Khóa học', 'tuition' => 'Học phí'];
    return $labels[$category] ?? $category;
}

// ----- Tìm kiếm & phân trang -----
/** Escape ký tự đặc biệt của LIKE (% và _) để tìm đúng nội dung người dùng gõ. Dùng kèm: LIKE ? ESCAPE '!' */
function escape_like(string $s): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
}

/** Trả về [trang hiện tại, tổng số trang, vị trí bắt đầu (offset)]. Tự sửa số trang sai. */
function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = min(max(1, $page), $pages);
    return [$page, $pages, ($page - 1) * $perPage];
}

/** Vẽ thanh phân trang Bootstrap, giữ nguyên các tham số tìm kiếm trong $query. */
function render_pagination(int $page, int $pages, array $query = []): string
{
    if ($pages <= 1) {
        return '';
    }
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($query) {
        $qs = http_build_query(array_merge($query, ['page' => $p]));
        return '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '">'
             . '<a class="page-link" href="?' . e($qs) . '">' . $label . '</a></li>';
    };
    $html = '<nav aria-label="Phân trang"><ul class="pagination pagination-sm mb-0">';
    $html .= $link(max(1, $page - 1), '&laquo;', false, $page <= 1);
    for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++) {
        $html .= $link($p, (string) $p, $p === $page);
    }
    $html .= $link(min($pages, $page + 1), '&raquo;', false, $page >= $pages);
    return $html . '</ul></nav>';
}

// ----- Kiểm tra dữ liệu & nhãn hiển thị dùng chung -----
/** Chuỗi ngày dạng YYYY-MM-DD có tồn tại thật không (từ chối 2026-02-30, 'abc'...). */
function is_valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function gender_label(string $gender): string
{
    $labels = ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'];
    return $labels[$gender] ?? $gender;
}

// ----- Kiểm tra dữ liệu người (dùng cho Giáo viên; Học viên có bản riêng trong form) -----
/** Gộp nhiều khoảng trắng liền nhau thành một và cắt hai đầu. */
function normalize_spaces(string $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $s));
}

/** Họ tên hợp lệ: bắt đầu bằng chữ cái, chỉ chứa chữ cái, khoảng trắng, dấu chấm, gạch nối, nháy đơn; tối đa 100 ký tự. */
function is_valid_person_name(string $name): bool
{
    return $name !== '' && mb_strlen($name) <= 100 && preg_match('/^\p{L}[\p{L} .\'-]*$/u', $name) === 1;
}

/** Số điện thoại Việt Nam: 10 chữ số, bắt đầu bằng 0. */
function is_valid_vn_phone(string $phone): bool
{
    return preg_match('/^0\d{9}$/', $phone) === 1;
}

/**
 * Đọc số tiền người dùng gõ: chấp nhận "4500000" hoặc "4.500.000" / "4,500,000".
 * Trả về số nguyên, hoặc null nếu không hợp lệ (chữ, số âm, số thập phân, dấu cách...).
 */
function parse_money(string $input): ?int
{
    $input = trim($input);
    if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $input)) {
        $input = str_replace(['.', ','], '', $input);
    }
    if (!preg_match('/^\d{1,12}$/', $input)) {
        return null;
    }
    return (int) $input;
}

// ----- Ngày giờ hiển thị -----
/** "Thứ 2" ... "Thứ 7", "Chủ nhật" của một ngày dạng YYYY-MM-DD. */
function weekday_label(string $date): string
{
    $t = strtotime($date);
    if (!$t) {
        return '';
    }
    $n = (int) date('N', $t);   // 1 = thứ hai ... 7 = chủ nhật
    return $n === 7 ? 'Chủ nhật' : 'Thứ ' . ($n + 1);
}

/** "18:00:00" -> "18:00". */
function format_time(?string $time): string
{
    return $time ? substr($time, 0, 5) : '';
}
