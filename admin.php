<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config.php';

$editor = require_editor();
$error = '';
$notice = pop_flash();

// Danh sách tab quản trị hợp lệ (mỗi tab tương ứng 1 file trong thư mục admin/)
$tabs = [
    'articles' => '01. Bài viết & Danh mục',
    'symptoms' => '02. Triệu chứng & Từ khóa',
    'facilities' => '03. Cơ sở y tế',
    'appointments' => '04. Bác sĩ & Lịch hẹn',
];
if (is_admin()) {
    $tabs['users'] = '05. Tài khoản & Phân quyền';
}

$tab = (string)($_GET['tab'] ?? 'articles');
if (!array_key_exists($tab, $tabs)) {
    $tab = 'articles';
}

// Chạy module của tab đang chọn trước khi in header để lệnh redirect() hoạt động sạch
ob_start();
require __DIR__ . '/admin/' . $tab . '.php';
$tabContent = ob_get_clean();

// Thống kê tổng quan hiển thị ở đầu trang
$stats = [
    'articles' => (int)db_fetch_val("SELECT COUNT(*) FROM Articles WHERE Status = 'published'"),
    'symptoms' => (int)db_fetch_val('SELECT COUNT(*) FROM Symptoms'),
    'facilities' => (int)db_fetch_val('SELECT COUNT(*) FROM Facilities WHERE IsActive = 1'),
    'doctors' => (int)db_fetch_val('SELECT COUNT(*) FROM Doctors WHERE IsActive = 1'),
    'pending_appts' => (int)db_fetch_val("SELECT COUNT(*) FROM Appointments WHERE Status = 'pending'"),
    'users' => (int)db_fetch_val('SELECT COUNT(*) FROM Users'),
];

$pageTitle = 'Quản trị HealthHub';
$activeNav = 'admin';
require __DIR__ . '/partials/header.php';
?>

<main id="main" class="page-shell">
  <div class="wrap">
    <div class="page-header">
      <div class="eyebrow"><span class="eyebrow-dot"></span>HEALTHHUB ADMIN</div>
      <h1>Khu vực quản trị hệ thống</h1>
      <p class="section-sub">
        Đăng nhập với vai trò <strong><?= e($editor['role']) ?></strong>. Chọn từng tab bên dưới để quản lý dữ liệu gọn gàng theo chức năng.
      </p>
    </div>

    <?php if ($notice): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>

    <section class="stats-grid" aria-label="Thống kê nhanh">
      <div class="stat-card"><span>Bài đã xuất bản</span><strong><?= $stats['articles'] ?></strong></div>
      <div class="stat-card"><span>Nhóm triệu chứng</span><strong><?= $stats['symptoms'] ?></strong></div>
      <div class="stat-card"><span>Cơ sở hoạt động</span><strong><?= $stats['facilities'] ?></strong></div>
      <div class="stat-card"><span>Bác sĩ</span><strong><?= $stats['doctors'] ?></strong></div>
      <div class="stat-card"><span>Lịch chờ duyệt</span><strong><?= $stats['pending_appts'] ?></strong></div>
      <div class="stat-card"><span>Tài khoản</span><strong><?= $stats['users'] ?></strong></div>
    </section>

    <nav class="tabs" aria-label="Phân khu quản trị">
      <?php foreach ($tabs as $key => $label): ?>
        <a class="chip <?= $tab === $key ? 'is-active' : '' ?>" href="admin.php?tab=<?= e($key) ?>">
          <?= e($label) ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <?= $tabContent ?>
  </div>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
