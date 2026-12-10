<?php
// ============================================================
// ĐĂNG NHẬP - PHIÊN LÀM VIỆC - PHÂN QUYỀN
// ============================================================

// Mã vai trò (khớp cột roles.code trong CSDL)
const ROLE_ADMIN      = 'admin';
const ROLE_ACADEMIC   = 'academic';   // Giáo vụ
const ROLE_ACCOUNTANT = 'accountant'; // Kế toán
const ROLE_TEACHER    = 'teacher';
const ROLE_STUDENT    = 'student';

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name('TTNN_SESSION');
        session_set_cookie_params([
            'lifetime' => 0,          // hết hạn khi đóng trình duyệt
            'path'     => '/',
            'httponly' => true,       // JavaScript không đọc được cookie phiên
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/** Xóa thông tin đăng nhập khỏi phiên (dùng khi đăng xuất hoặc tài khoản bị khóa). */
function clear_login_session(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/**
 * Bắt buộc phải đăng nhập. Mỗi request đều kiểm tra lại CSDL để:
 *  - tài khoản bị khóa/xóa thì bị đăng xuất ngay,
 *  - vai trò bị đổi thì có hiệu lực ngay.
 * Trả về mảng thông tin người dùng hiện tại.
 */
function require_login(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    if (empty($_SESSION['user_id'])) {
        set_flash('warning', 'Vui lòng đăng nhập để tiếp tục.');
        redirect('login.php');
    }

    $stmt = db()->prepare(
        'SELECT u.id, u.username, u.full_name, u.status, r.code AS role, r.name AS role_name
           FROM users u JOIN roles r ON r.id = u.role_id
          WHERE u.id = ?'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        clear_login_session();
        set_flash('danger', 'Tài khoản không còn hiệu lực. Vui lòng liên hệ quản trị viên.');
        redirect('login.php');
    }

    $cached = $user;
    return $cached;
}

/** Chỉ cho phép các vai trò trong danh sách; vai trò khác sẽ nhận trang 403. */
function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        forbidden();
    }
    return $user;
}

function forbidden(): void
{
    http_response_code(403);
    $pageTitle = 'Không có quyền truy cập';
    require ROOT_PATH . '/includes/header.php';
    echo '<div class="card shadow-sm border-0"><div class="card-body text-center py-5">'
       . '<i class="bi bi-shield-lock text-danger" style="font-size:3rem"></i>'
       . '<h4 class="mt-3">Bạn không có quyền truy cập trang này</h4>'
       . '<p class="text-muted">Chức năng này không thuộc quyền hạn của vai trò hiện tại.</p>'
       . '<a class="btn btn-primary" href="' . e(url('dashboard.php')) . '"><i class="bi bi-house"></i> Về trang chủ</a>'
       . '</div></div>';
    require ROOT_PATH . '/includes/footer.php';
    exit;
}

/** Mã giáo viên (teachers.id) của tài khoản đang đăng nhập, hoặc null. */
function current_teacher_id(): ?int
{
    $user = require_login();
    $stmt = db()->prepare('SELECT id FROM teachers WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

/** Mã học viên (students.id) của tài khoản đang đăng nhập, hoặc null. */
function current_student_id(): ?int
{
    $user = require_login();
    $stmt = db()->prepare('SELECT id FROM students WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}
