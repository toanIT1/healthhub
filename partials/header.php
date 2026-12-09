<?php
$pageTitle = $pageTitle ?? 'HealthHub | Cổng thông tin sức khỏe & Đặt lịch khám';
$pageDescription = $pageDescription ?? 'Tra cứu triệu chứng, đọc kiến thức y tế chính thống, tìm cơ sở khám và đặt lịch hẹn dễ dàng cho mọi lứa tuổi.';
$activeNav = $activeNav ?? '';
$user = current_user();
$isEditor = $user && in_array($user['role'], ['editor', 'admin'], true);
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="<?= e($pageDescription) ?>">
  <meta name="theme-color" content="#f7f9fa">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap&subset=vietnamese" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: '20261121' ?>">
</head>
<body>
<a class="skip-link" href="#main">Chuyển tới nội dung chính</a>

<header class="topbar" id="top">
  <div class="wrap topbar-inner">
    <a class="brand" href="index.php" aria-label="Trang chủ HealthHub">
      <span class="brand-mark" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round">
          <path d="M12 5v14M5 12h14"/>
        </svg>
      </span>
      <span class="brand-text">
        <strong>health<span class="brand-accent">hub</span></strong>
      </span>
    </a>

    <nav class="nav-links" aria-label="Điều hướng chính">
      <a href="index.php" <?= $activeNav === 'home' ? 'aria-current="page"' : '' ?>>Trang chủ</a>
      <a href="news.php" <?= $activeNav === 'news' ? 'aria-current="page"' : '' ?>>Tin tức</a>
      <a href="index.php#symptom-search" <?= $activeNav === 'symptoms' ? 'aria-current="page"' : '' ?>>Tra cứu</a>
      <a href="facilities.php" <?= $activeNav === 'facilities' ? 'aria-current="page"' : '' ?>>Cơ sở &amp; Bác sĩ</a>
      <a href="appointments.php" <?= $activeNav === 'appointments' ? 'aria-current="page"' : '' ?>>Đặt lịch</a>
      <?php if ($user): ?>
        <a href="profile.php" <?= $activeNav === 'profile' ? 'aria-current="page"' : '' ?>>Hồ sơ</a>
      <?php endif; ?>
      <div class="mobile-nav-extras">
        <?php if ($user): ?>
          <?php if ($isEditor): ?>
            <a class="btn btn-secondary btn-sm" href="admin.php">Quản trị</a>
          <?php endif; ?>
          <a class="btn btn-secondary btn-sm" href="logout.php">Đăng xuất</a>
        <?php else: ?>
          <a class="btn btn-secondary btn-sm" href="login.php">Đăng nhập</a>
          <a class="btn btn-primary btn-sm" href="register.php">Tạo tài khoản</a>
        <?php endif; ?>
      </div>
    </nav>

    <div class="header-actions">
      <?php if ($user): ?>
        <?php if ($isEditor): ?>
          <a class="btn btn-secondary btn-sm" href="admin.php" <?= $activeNav === 'admin' ? 'aria-current="page"' : '' ?>>Quản trị</a>
        <?php endif; ?>
        <details class="user-menu">
          <summary class="user-menu-trigger">
            <span><?= e($user['name']) ?></span>
            <span aria-hidden="true">▾</span>
          </summary>
          <div class="user-menu-list">
            <a href="profile.php">Hồ sơ cá nhân</a>
            <a href="appointments.php#my-appointments">Lịch hẹn của tôi</a>
            <a href="news.php?saved=1">Bài viết đã lưu</a>
            <hr class="user-menu-sep">
            <a class="user-menu-danger" href="logout.php">Đăng xuất</a>
          </div>
        </details>
      <?php else: ?>
        <a class="btn btn-secondary btn-sm" href="login.php">Đăng nhập</a>
        <a class="btn btn-primary btn-sm" href="register.php">Tạo tài khoản</a>
      <?php endif; ?>

      <button type="button" class="menu-toggle" aria-expanded="false" aria-label="Mở menu điều hướng">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
          <path d="M4 7h16M4 12h16M4 17h16"/>
        </svg>
      </button>
    </div>
  </div>
</header>
