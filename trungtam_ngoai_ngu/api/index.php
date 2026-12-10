<?php
// Bộ định tuyến API: index.php?r=<đường-dẫn>  (ví dụ ?r=auth/me, ?r=students&id=5)
require_once __DIR__ . '/bootstrap.php';

$route  = trim((string) ($_GET['r'] ?? ''), '/');
$method = $_SERVER['REQUEST_METHOD'];

// "METHOD đường-dẫn" => [file route, hàm xử lý]
$routes = [
    'GET auth/me'         => ['auth', 'auth_me'],
    'POST auth/login'     => ['auth', 'auth_login'],
    'POST auth/logout'    => ['auth', 'auth_logout'],
    'POST auth/password'  => ['auth', 'auth_password'],
    'GET profile'         => ['auth', 'profile_show'],
    'GET dashboard'       => ['dashboard', 'dashboard_show'],
    'GET students'        => ['students', 'students_get'],
    'GET students/next-code' => ['students', 'students_next_code'],
    'POST students'       => ['students', 'students_create'],
    'PUT students'        => ['students', 'students_update'],
    'DELETE students'     => ['students', 'students_delete'],
];

$key = $method . ' ' . $route;
if (!isset($routes[$key])) {
    // Đường dẫn có tồn tại nhưng sai phương thức -> 405, ngược lại -> 404
    foreach (array_keys($routes) as $k) {
        if (substr($k, strpos($k, ' ') + 1) === $route) {
            json_fail('Phương thức không được hỗ trợ.', 405);
        }
    }
    json_fail('Không tìm thấy API.', 404);
}
[$file, $handler] = $routes[$key];
require __DIR__ . '/routes/' . $file . '.php';
$handler();
