<?php
// 4.2 Quản lý tài khoản - Xử lý Khóa / Mở khóa / Xóa (chỉ nhận POST từ trang danh sách). Chỉ Admin.
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/_helpers.php';
$me = require_role([ROLE_ADMIN]);

// Quay lại đúng trang danh sách (giữ bộ lọc). Chỉ giữ ký tự hợp lệ của chuỗi truy vấn.
$back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', (string) ($_POST['back'] ?? ''));
$listUrl = 'modules/accounts/index.php' . ($back !== '' ? '?' . $back : '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($listUrl);
}
if (!csrf_verify()) {
    set_flash('danger', 'Phiên làm việc đã hết hạn. Vui lòng thử lại.');
    redirect($listUrl);
}

$id     = (int) ($_POST['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

$stmt = db()->prepare('SELECT u.id, u.username, u.status, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
$stmt->execute([$id]);
$target = $stmt->fetch();
if (!$target) {
    set_flash('danger', 'Tài khoản không tồn tại hoặc đã bị xóa.');
    redirect($listUrl);
}

$isSelf = ($id === (int) $me['id']);
$isLastAdmin = ($target['role'] === ROLE_ADMIN && $target['status'] === 'active' && is_last_active_admin($id));

if ($action === 'lock') {
    if ($isSelf) {
        set_flash('danger', 'Bạn không thể tự khóa tài khoản của mình.');
    } elseif ($isLastAdmin) {
        set_flash('danger', 'Đây là Admin đang hoạt động cuối cùng, không thể khóa.');
    } else {
        db()->prepare("UPDATE users SET status = 'locked' WHERE id = ?")->execute([$id]);
        log_activity('account_lock', 'Khóa tài khoản ' . $target['username']);
        set_flash('success', 'Đã khóa tài khoản "' . $target['username'] . '".');
    }
} elseif ($action === 'unlock') {
    db()->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$id]);
    log_activity('account_unlock', 'Mở khóa tài khoản ' . $target['username']);
    set_flash('success', 'Đã mở khóa tài khoản "' . $target['username'] . '".');
} elseif ($action === 'delete') {
    if ($isSelf) {
        set_flash('danger', 'Bạn không thể tự xóa tài khoản của mình.');
    } elseif ($isLastAdmin) {
        set_flash('danger', 'Đây là Admin đang hoạt động cuối cùng, không thể xóa.');
    } else {
        try {
            // Hồ sơ học viên/giáo viên đang liên kết sẽ tự động được gỡ liên kết (ON DELETE SET NULL)
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            log_activity('account_delete', 'Xóa tài khoản ' . $target['username']);
            set_flash('success', 'Đã xóa tài khoản "' . $target['username'] . '".');
        } catch (PDOException $e) {
            error_log('Lỗi xóa tài khoản: ' . $e->getMessage());
            set_flash('danger', 'Không thể xóa tài khoản này vì đang được sử dụng. Hãy dùng chức năng Khóa.');
        }
    }
} else {
    set_flash('danger', 'Thao tác không hợp lệ.');
}
redirect($listUrl);
