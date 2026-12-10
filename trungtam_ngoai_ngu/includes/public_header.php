<?php
// Khung đầu trang CÔNG KHAI (trang giới thiệu, chi tiết khóa học, đăng ký). Không cần đăng nhập.
// Biến dùng: $pageTitle (tiêu đề), $activeNav ('home' | 'courses' | '').
$loggedIn  = !empty($_SESSION['user_id']);
$activeNav = $activeNav ?? '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? APP_NAME) ?> - <?= e(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="public-page">
<nav class="navbar navbar-expand-lg public-nav sticky-top">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(url('index.php')) ?>">
      <i class="bi bi-translate fs-3"></i> <?= e(APP_NAME) ?>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav" aria-controls="publicNav" aria-expanded="false" aria-label="Mở menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="publicNav">
      <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
        <li class="nav-item"><a class="nav-link<?= $activeNav === 'home' ? ' active' : '' ?>" href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
        <li class="nav-item"><a class="nav-link<?= $activeNav === 'courses' ? ' active' : '' ?>" href="<?= e(url('index.php')) ?>#khoa-hoc">Khóa học</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#giang-vien">Giảng viên</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#quy-trinh">Cách đăng ký</a></li>
        <?php if ($loggedIn): ?>
          <li class="nav-item ms-lg-2"><a class="btn btn-light btn-sm px-3" href="<?= e(url('dashboard.php')) ?>"><i class="bi bi-speedometer2"></i> Vào hệ thống</a></li>
        <?php else: ?>
          <li class="nav-item ms-lg-2"><a class="btn btn-outline-light btn-sm px-3" href="<?= e(url('login.php')) ?>"><i class="bi bi-box-arrow-in-right"></i> Đăng nhập</a></li>
          <li class="nav-item"><a class="btn btn-warning btn-sm px-3 fw-semibold" href="<?= e(url('register.php')) ?>"><i class="bi bi-person-plus"></i> Đăng ký</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
