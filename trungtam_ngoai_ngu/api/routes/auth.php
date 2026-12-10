<?php
// Xác thực: đăng nhập, đăng xuất, thông tin phiên, đổi mật khẩu, hồ sơ cá nhân.

/** Các trang đã có bản giao diện mới (SPA); mục menu khác sẽ mở sang trang PHP cũ cho đến khi được chuyển đổi. */
const SPA_ROUTES = [
    'dashboard.php'                  => 'dashboard',
    'modules/students/index.php'     => 'students',
];

function user_payload(array $user): array
{
    return [
        'id' => (int) $user['id'], 'username' => $user['username'], 'full_name' => $user['full_name'],
        'email' => $user['email'] ?? null, 'role' => $user['role'], 'role_name' => $user['role_name'],
    ];
}

function menu_payload(string $role): array
{
    $out = [];
    foreach (visible_menu($role) as $item) {
        $spa = SPA_ROUTES[$item['path']] ?? null;
        $out[] = [
            'label' => $item['label'], 'icon' => $item['icon'],
            'route' => $spa,                                   // null = chưa có giao diện mới
            'legacy_url' => url($item['path']),                // trang PHP cũ (dùng chung phiên đăng nhập)
        ];
    }
    return $out;
}

/** Thông tin phiên hiện tại; chưa đăng nhập vẫn trả 200 (authenticated=false) để frontend hiện form đăng nhập. */
function auth_me(): void
{
    $authenticated = !empty($_SESSION['user_id']);
    $user = null;
    if ($authenticated) {
        $row = db()->prepare('SELECT u.id, u.username, u.full_name, u.email, u.status, r.code AS role, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
        $row->execute([(int) $_SESSION['user_id']]);
        $found = $row->fetch();
        if ($found && $found['status'] === 'active') {
            $user = $found;
        } else {
            clear_login_session();
            $authenticated = false;
        }
    }
    json_ok([
        'authenticated' => $authenticated,
        'csrf'          => csrf_token(),
        'user'          => $user ? user_payload($user) : null,
        'menu'          => $user ? menu_payload($user['role']) : [],
        'app_name'      => APP_NAME,
    ]);
}

function auth_login(): void
{
    api_require_csrf();
    $body = api_body();
    $username = trim(body_str($body, 'username'));
    $password = body_str($body, 'password');

    $errors = [];
    if ($username === '') {
        $errors['username'] = 'Vui lòng nhập tên đăng nhập.';
    }
    if ($password === '') {
        $errors['password'] = 'Vui lòng nhập mật khẩu.';
    }
    if ($errors) {
        json_fail('Vui lòng nhập đầy đủ thông tin.', 422, $errors);
    }

    $stmt = db()->prepare('SELECT u.id, u.username, u.password_hash, u.full_name, u.status FROM users u WHERE u.username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_fail('Tên đăng nhập hoặc mật khẩu không đúng.', 401);   // cùng thông báo cho sai tên/sai mật khẩu
    }
    if ($user['status'] !== 'active') {
        json_fail('Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.', 403);
    }
    session_regenerate_id(true);       // chống session fixation
    unset($_SESSION['csrf_token']);
    $_SESSION['user_id'] = (int) $user['id'];
    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
    log_activity('login', $user['full_name'] . ' đăng nhập', (int) $user['id']);
    auth_me();   // trả luôn thông tin phiên + CSRF token mới
}

function auth_logout(): void
{
    api_require_csrf();
    if (!empty($_SESSION['user_id'])) {
        $name = api_user()['full_name'];
        log_activity('logout', $name . ' đăng xuất');
    }
    clear_login_session();
    json_ok(['csrf' => csrf_token()]);
}

function auth_password(): void
{
    $me = api_user();
    $body = api_body();
    $current = body_str($body, 'current_password');
    $new     = body_str($body, 'new_password');
    $confirm = body_str($body, 'confirm_password');

    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$me['id']]);
    $hash = (string) $stmt->fetchColumn();

    $errors = [];
    if ($current === '') {
        $errors['current_password'] = 'Vui lòng nhập mật khẩu hiện tại.';
    } elseif (!password_verify($current, $hash)) {
        $errors['current_password'] = 'Mật khẩu hiện tại không đúng.';
    }
    if ($new === '') {
        $errors['new_password'] = 'Vui lòng nhập mật khẩu mới.';
    } elseif (mb_strlen($new) < 6 || mb_strlen($new) > 100) {
        $errors['new_password'] = 'Mật khẩu mới phải từ 6 đến 100 ký tự.';
    } elseif ($new === $current) {
        $errors['new_password'] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
    }
    if (!isset($errors['new_password']) && $new !== '' && $new !== $confirm) {
        $errors['confirm_password'] = 'Mật khẩu nhập lại không khớp.';
    }
    if ($errors) {
        json_fail('Vui lòng kiểm tra lại thông tin.', 422, $errors);
    }
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    log_activity('password_change', $me['full_name'] . ' đổi mật khẩu');
    json_ok(['message' => 'Đổi mật khẩu thành công.', 'csrf' => csrf_token()]);
}

function profile_show(): void
{
    $me = api_user();
    $stmt = db()->prepare('SELECT last_login, created_at FROM users WHERE id = ?');
    $stmt->execute([$me['id']]);
    $acc = $stmt->fetch();
    $extra = null;
    if ($me['role'] === ROLE_STUDENT) {
        $s = db()->prepare('SELECT student_code AS code, phone, birth_date, address FROM students WHERE user_id = ?');
        $s->execute([$me['id']]);
        $extra = $s->fetch() ?: null;
    } elseif ($me['role'] === ROLE_TEACHER) {
        $s = db()->prepare('SELECT teacher_code AS code, phone, specialty FROM teachers WHERE user_id = ?');
        $s->execute([$me['id']]);
        $extra = $s->fetch() ?: null;
    }
    if ($extra && !empty($extra['birth_date'])) {
        $extra['birth_date'] = format_date($extra['birth_date']);
    }
    json_ok([
        'user' => user_payload($me),
        'last_login' => $acc['last_login'] ? format_datetime($acc['last_login']) : null,
        'created_at' => format_date($acc['created_at']),
        'extra' => $extra,
    ]);
}
