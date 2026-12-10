<?php
// Khung giao diện phía trên: <head>, thanh bên (sidebar), thanh tiêu đề (header).
// Trang con gán $pageTitle trước khi include file này.
require_once __DIR__ . '/menu.php';
$currentUser = require_login();
$pageTitle   = $pageTitle ?? APP_NAME;
$menu        = visible_menu($currentUser['role']);

// Xác định mục menu đang được chọn: ưu tiên trùng chính xác, sau đó trùng thư mục.
$script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$activePath = null;
foreach ($menu as $item) {
    if ($script === url($item['path'])) { $activePath = $item['path']; break; }
}
if ($activePath === null) {
    foreach ($menu as $item) {
        $dir = dirname(url($item['path']));
        if ($item['path'] !== 'dashboard.php' && strpos($script, $dir . '/') === 0) { $activePath = $item['path']; break; }
    }
}
$alertClass = ['success' => 'alert-success', 'danger' => 'alert-danger', 'warning' => 'alert-warning', 'info' => 'alert-info'];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/assets/css/style.css') ?>" rel="stylesheet">
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <i class="bi bi-translate"></i>
    <span><?= e(APP_NAME) ?></span>
  </div>
  <nav class="sidebar-nav">
    <?php foreach ($menu as $item): ?>
      <a href="<?= e(url($item['path'])) ?>" class="sidebar-link<?= $item['path'] === $activePath ? ' active' : '' ?>">
        <i class="bi <?= e($item['icon']) ?>"></i><span><?= e($item['label']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
</aside>

<div class="main-wrapper">
  <header class="topbar">
    <button class="btn btn-light d-lg-none" id="sidebarToggle" type="button" aria-label="Mở menu"><i class="bi bi-list"></i></button>
    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
    <div class="topbar-user ms-auto">
      <div class="text-end d-none d-sm-block">
        <div class="fw-semibold"><?= e($currentUser['full_name']) ?></div>
        <span class="badge bg-primary-subtle text-primary-emphasis"><?= e($currentUser['role_name']) ?></span>
      </div>
      <a href="<?= e(url('profile.php')) ?>" class="btn btn-outline-primary btn-sm ms-3" title="Hồ sơ cá nhân và đổi mật khẩu"><i class="bi bi-person-circle"></i><span class="d-none d-md-inline"> Hồ sơ</span></a>
      <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline-danger btn-sm ms-2"><i class="bi bi-box-arrow-right"></i><span class="d-none d-md-inline"> Đăng xuất</span></a>
    </div>
  </header>

  <main class="content">
    <?php foreach (get_flashes() as $f): ?>
      <div class="alert <?= e($alertClass[$f['type']] ?? 'alert-info') ?> alert-dismissible fade show" role="alert">
        <?= e($f['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
      </div>
    <?php endforeach; ?>
