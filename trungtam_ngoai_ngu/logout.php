<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['user_id'])) {
    log_activity('logout', 'Đăng xuất', (int) $_SESSION['user_id']);
}
clear_login_session();   // xóa phiên cũ, cấp mã phiên mới
set_flash('success', 'Bạn đã đăng xuất thành công.');
redirect('login.php');
