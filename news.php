<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config.php';

$user = current_user();
$isEditor = $user && in_array($user['role'], ['editor', 'admin'], true);

// 1. Đọc bộ lọc tìm kiếm, chuyên mục, nguồn tin và chế độ "Đã lưu"
$query = trim((string)($_GET['q'] ?? ''));
$categoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT) ?: 0;
$region = (string)($_GET['region'] ?? 'all');
$region = in_array($region, ['all', 'vietnam', 'world'], true) ? $region : 'all';
$onlySaved = isset($_GET['saved']) && $_GET['saved'] === '1';

if ($onlySaved && !$user) {
    flash('Vui lòng đăng nhập để xem danh sách bài viết đã lưu.');
    redirect('login.php');
}

$categories = db_fetch_all('SELECT CategoryID, Name FROM Categories WHERE IsActive = 1 ORDER BY SortOrder, Name');

// 2. Lấy danh sách ID bài viết đã lưu của người dùng hiện tại
$savedIds = [];
if ($user) {
    $savedRows = db_fetch_all('SELECT ArticleID FROM Favorites WHERE UserID = ?', [$user['id']]);
    $savedIds = array_map(static fn(array $r): int => (int)$r['ArticleID'], $savedRows);
}

// 3. Truy vấn danh sách bài viết theo bộ lọc
$sql = 'SELECT a.ArticleID, a.Title, a.Slug, a.Summary, a.CoverImage, a.SourceName, a.PublishedAt, a.IsFeatured,
               c.Name AS CategoryName
        FROM Articles a
        JOIN Categories c ON c.CategoryID = a.CategoryID';
$params = [];

if ($onlySaved && $user) {
    $sql .= ' JOIN Favorites f ON f.ArticleID = a.ArticleID AND f.UserID = ?';
    $params[] = $user['id'];
}

$sql .= ' WHERE a.Status = ? AND a.PublishedAt <= SYSUTCDATETIME()';
$params[] = 'published';

if ($query !== '') {
    $sql .= ' AND (a.Title LIKE ? OR a.Summary LIKE ? OR a.Body LIKE ?)';
    $qLike = '%' . $query . '%';
    array_push($params, $qLike, $qLike, $qLike);
}
if ($categoryId > 0) {
    $sql .= ' AND a.CategoryID = ?';
    $params[] = $categoryId;
}
if ($region === 'vietnam') {
    $sql .= ' AND (a.SourceName LIKE ? OR a.SourceName LIKE ?)';
    array_push($params, '%Việt Nam%', '%Bộ Y tế%');
} elseif ($region === 'world') {
    $sql .= ' AND (a.SourceName LIKE ? OR a.SourceName LIKE ?)';
    array_push($params, '%WHO%', '%quốc tế%');
}

$orderBy = $onlySaved ? ' ORDER BY f.CreatedAt DESC' : ' ORDER BY a.PublishedAt DESC, a.IsFeatured DESC';
$articles = db_fetch_all($sql . $orderBy, $params);

// Giữ lại query hiện tại khi bấm nút Lưu / Bỏ lưu
$currentQuery = http_build_query(array_filter([
    'q' => $query,
    'category' => $categoryId ?: null,
    'region' => $region !== 'all' ? $region : null,
    'saved' => $onlySaved ? '1' : null,
]));
$backUrl = 'news.php' . ($currentQuery !== '' ? '?' . $currentQuery : '');

$notice = pop_flash();
$pageTitle = $onlySaved ? 'Bài viết đã lưu | HealthHub' : 'Tin tức & Kiến thức sức khỏe | HealthHub';
$activeNav = 'news';
require __DIR__ . '/partials/header.php';
?>

<main id="main" class="page-shell">
  <div class="wrap">
    <a class="back-link" href="index.php">← Quay lại trang chủ</a>

    <div class="section-head">
      <div class="page-header m-0">
        <div class="eyebrow">TIN TỨC &amp; KIẾN THỨC Y TẾ</div>
        <h1><?= $onlySaved ? 'Bài viết bạn đã lưu' : 'Đọc báo sức khỏe chính thống' ?></h1>
        <p class="section-sub">Lọc bài viết theo chuyên mục, nguồn tin trong nước / quốc tế và lưu lại để đọc sau.</p>
      </div>
      <?php if ($isEditor): ?>
        <a class="btn btn-primary" href="admin.php?tab=articles">+ Thêm bài viết</a>
      <?php endif; ?>
    </div>

    <?php if ($notice): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>

    <!-- Thanh tìm kiếm & lọc nguồn tin -->
    <form class="filter-panel" method="get" action="news.php">
      <?php if ($onlySaved): ?><input type="hidden" name="saved" value="1"><?php endif; ?>
      <div class="filter-grid">
        <label class="field">
          <span>Từ khóa bài viết</span>
          <input class="input" name="q" value="<?= e($query) ?>" placeholder="Ví dụ: dinh dưỡng, khám định kỳ, giấc ngủ...">
        </label>
        <label class="field">
          <span>Chuyên mục</span>
          <select class="select" name="category">
            <option value="0">Tất cả chuyên mục</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= (int)$cat['CategoryID'] ?>" <?= $categoryId === (int)$cat['CategoryID'] ? 'selected' : '' ?>>
                <?= e($cat['Name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Nguồn tin</span>
          <select class="select" name="region">
            <option value="all" <?= $region === 'all' ? 'selected' : '' ?>>Tất cả nguồn</option>
            <option value="vietnam" <?= $region === 'vietnam' ? 'selected' : '' ?>>Việt Nam / Bộ Y tế</option>
            <option value="world" <?= $region === 'world' ? 'selected' : '' ?>>Quốc tế (WHO)</option>
          </select>
        </label>
        <div class="field">
          <span>&nbsp;</span>
          <button type="submit" class="btn btn-primary">Lọc bài viết</button>
        </div>
        <?php if ($query !== '' || $categoryId > 0 || $region !== 'all' || $onlySaved): ?>
          <div class="field">
            <span>&nbsp;</span>
            <a class="btn btn-secondary" href="news.php">Xóa lọc</a>
          </div>
        <?php endif; ?>
      </div>
    </form>

    <!-- Chip chọn nhanh chuyên mục & xem bài đã lưu -->
    <div class="section-head mb-sm">
      <div class="tabs m-0">
        <a class="chip <?= !$onlySaved && !$categoryId ? 'is-active' : '' ?>" href="news.php?region=<?= e($region) ?>">Tất cả</a>
        <?php if ($user): ?>
          <a class="chip <?= $onlySaved ? 'is-active' : '' ?>" href="news.php?saved=1">
            ♥ Đã lưu (<?= count($savedIds) ?>)
          </a>
        <?php endif; ?>
        <?php foreach ($categories as $cat): ?>
          <a class="chip <?= !$onlySaved && $categoryId === (int)$cat['CategoryID'] ? 'is-active' : '' ?>"
             href="news.php?category=<?= (int)$cat['CategoryID'] ?>&amp;region=<?= e($region) ?>">
            <?= e($cat['Name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
      <span class="text-muted-bold"><?= count($articles) ?> bài viết</span>
    </div>

    <?php if ($articles): ?>
      <div class="cards-3">
        <?php foreach ($articles as $art): ?>
          <?php $isSaved = in_array((int)$art['ArticleID'], $savedIds, true); ?>
          <article class="article-card">
            <a class="article-thumb" href="article.php?slug=<?= urlencode($art['Slug']) ?>">
              <img src="<?= e(cover_image_or_default($art['CoverImage'] ?? '', $art['CategoryName'])) ?>" alt="<?= e($art['Title']) ?>" loading="lazy" decoding="async">
            </a>
            <div class="article-body">
              <div class="article-meta">
                <strong><?= e($art['CategoryName']) ?></strong>
                <span>·</span>
                <span><?= e($art['SourceName'] ?: 'HealthHub') ?></span>
                <span>·</span>
                <span><?= local_dt($art['PublishedAt'], 'd/m/Y') ?></span>
              </div>
              <h3><a href="article.php?slug=<?= urlencode($art['Slug']) ?>"><?= e($art['Title']) ?></a></h3>
              <p><?= e($art['Summary']) ?></p>
              <div class="article-foot">
                <a class="text-link" href="article.php?slug=<?= urlencode($art['Slug']) ?>">Đọc bài →</a>
                <?php if ($user): ?>
                  <form method="post" action="favorite.php" class="m-0">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="article_id" value="<?= (int)$art['ArticleID'] ?>">
                    <input type="hidden" name="redirect_to" value="<?= e($backUrl) ?>">
                    <button type="submit" class="save-btn <?= $isSaved ? 'is-saved' : '' ?>">
                      <?= $isSaved ? '♥ Đã lưu' : '♡ Lưu' ?>
                    </button>
                  </form>
                <?php else: ?>
                  <a class="save-btn" href="login.php" title="Đăng nhập để lưu bài viết">♡ Lưu</a>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <?= $onlySaved
            ? 'Bạn chưa lưu bài viết nào. Hãy bấm “♡ Lưu” trên các bài viết bạn quan tâm.'
            : 'Chưa có bài viết nào khớp với bộ lọc hiện tại.' ?>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
