<?php
// Module quản trị 01: Bài viết & Danh mục
$editArticle = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId) {
    $editArticle = db_fetch_one('SELECT * FROM Articles WHERE ArticleID = ?', [$editId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_article') {
            $id = filter_input(INPUT_POST, 'article_id', FILTER_VALIDATE_INT) ?: 0;
            $title = trim((string)($_POST['title'] ?? ''));
            $summary = trim((string)($_POST['summary'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            $categoryId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
            $status = in_array($_POST['status'] ?? '', ['draft', 'published', 'archived'], true) ? $_POST['status'] : 'draft';
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

            if ($title === '' || $summary === '' || $body === '' || !$categoryId) {
                throw new RuntimeException('Nhập đầy đủ tiêu đề, mô tả, nội dung và danh mục.');
            }

            $coverImage = trim((string)($_POST['cover_image'] ?? '')) ?: null;
            $sourceName = trim((string)($_POST['source_name'] ?? '')) ?: null;
            $sourceUrl = trim((string)($_POST['source_url'] ?? '')) ?: null;
            $reviewedBy = trim((string)($_POST['reviewed_by'] ?? '')) ?: null;
            $publishedAt = $status === 'published' ? gmdate('Y-m-d H:i:s') : null;

            if ($id) {
                db_exec(
                    "UPDATE Articles
                     SET CategoryID = ?, Title = ?, Summary = ?, Body = ?, CoverImage = ?, SourceName = ?, SourceUrl = ?, ReviewedBy = ?,
                         Status = ?, IsFeatured = ?,
                         PublishedAt = CASE WHEN ? = 'published' THEN COALESCE(PublishedAt, ?) ELSE NULL END,
                         UpdatedAt = SYSUTCDATETIME()
                     WHERE ArticleID = ?",
                    [$categoryId, $title, $summary, $body, $coverImage, $sourceName, $sourceUrl, $reviewedBy, $status, $isFeatured, $status, $publishedAt, $id]
                );
            } else {
                $slugInput = trim((string)($_POST['slug'] ?? ''));
                $slug = create_slug($slugInput !== '' ? $slugInput : $title) . '-' . bin2hex(random_bytes(3));
                db_exec(
                    'INSERT INTO Articles (CategoryID, AuthorID, Title, Slug, Summary, Body, CoverImage, SourceName, SourceUrl, ReviewedBy, Status, IsFeatured, PublishedAt)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$categoryId, $editor['id'], $title, $slug, $summary, $body, $coverImage, $sourceName, $sourceUrl, $reviewedBy, $status, $isFeatured, $publishedAt]
                );
            }
            flash('Đã lưu bài viết.');
            redirect('admin.php?tab=articles');
        }

        if ($action === 'delete_article') {
            $articleId = filter_input(INPUT_POST, 'article_id', FILTER_VALIDATE_INT);
            if ($articleId) {
                db_exec('DELETE FROM Articles WHERE ArticleID = ?', [$articleId]);
                flash('Đã xóa bài viết.');
            }
            redirect('admin.php?tab=articles');
        }

        if ($action === 'save_category') {
            $catName = trim((string)($_POST['category_name'] ?? ''));
            $sortOrder = filter_input(INPUT_POST, 'sort_order', FILTER_VALIDATE_INT) ?: 0;
            if ($catName === '') {
                throw new RuntimeException('Tên danh mục không được để trống.');
            }
            $slug = create_slug($catName) . '-' . bin2hex(random_bytes(2));
            db_exec('INSERT INTO Categories (Name, Slug, SortOrder) VALUES (?, ?, ?)', [$catName, $slug, $sortOrder]);
            flash('Đã thêm danh mục mới.');
            redirect('admin.php?tab=articles#categories');
        }

        if ($action === 'toggle_category') {
            $catId = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
            if ($catId) {
                db_exec('UPDATE Categories SET IsActive = CASE WHEN IsActive = 1 THEN 0 ELSE 1 END WHERE CategoryID = ?', [$catId]);
                flash('Đã cập nhật trạng thái danh mục.');
            }
            redirect('admin.php?tab=articles#categories');
        }
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$categories = db_fetch_all('SELECT CategoryID, Name, SortOrder, IsActive FROM Categories ORDER BY SortOrder, Name');
$articles = db_fetch_all(
    'SELECT TOP 30 a.ArticleID, a.Title, a.Status, a.IsFeatured, a.UpdatedAt, c.Name AS CategoryName
     FROM Articles a
     JOIN Categories c ON c.CategoryID = a.CategoryID
     ORDER BY a.UpdatedAt DESC'
);
?>

<section class="panel" id="articles">
  <div class="panel-head">
    <div>
      <div class="eyebrow">01 · BIÊN TẬP NỘI DUNG</div>
      <h2><?= $editArticle ? 'Chỉnh sửa bài viết' : 'Thêm bài viết sức khỏe mới' ?></h2>
    </div>
  </div>

  <form method="post" class="admin-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="save_article">
    <input type="hidden" name="article_id" value="<?= (int)($editArticle['ArticleID'] ?? 0) ?>">

    <div class="form-grid-2">
      <label class="field">
        <span>Tiêu đề</span>
        <input class="input" name="title" maxlength="220" required value="<?= e($editArticle['Title'] ?? '') ?>">
      </label>
      <label class="field">
        <span>Slug URL</span>
        <input class="input" name="slug" maxlength="200" placeholder="<?= e($editArticle['Slug'] ?? 'Tự tạo từ tiêu đề') ?>" <?= $editArticle ? 'disabled' : '' ?>>
      </label>
      <label class="field wide-field">
        <span>Mô tả ngắn</span>
        <textarea class="textarea" name="summary" rows="2" maxlength="500" required><?= e($editArticle['Summary'] ?? '') ?></textarea>
      </label>
      <label class="field wide-field">
        <span>Nội dung bài viết</span>
        <textarea class="textarea" name="body" rows="6" required><?= e($editArticle['Body'] ?? '') ?></textarea>
      </label>
      <label class="field">
        <span>Danh mục</span>
        <select class="select" name="category_id" required>
          <option value="">Chọn danh mục</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['CategoryID'] ?>" <?= (int)($editArticle['CategoryID'] ?? 0) === (int)$cat['CategoryID'] ? 'selected' : '' ?>>
              <?= e($cat['Name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">
        <span>Trạng thái</span>
        <select class="select" name="status">
          <option value="draft" <?= ($editArticle['Status'] ?? '') === 'draft' ? 'selected' : '' ?>>Bản nháp</option>
          <option value="published" <?= ($editArticle['Status'] ?? '') === 'published' ? 'selected' : '' ?>>Xuất bản</option>
          <option value="archived" <?= ($editArticle['Status'] ?? '') === 'archived' ? 'selected' : '' ?>>Lưu trữ</option>
        </select>
      </label>
      <label class="field">
        <span>Ảnh bìa (đường dẫn hoặc URL)</span>
        <input class="input" name="cover_image" value="<?= e($editArticle['CoverImage'] ?? '') ?>" placeholder="assets/img/photo-f51439323.webp">
      </label>
      <label class="field">
        <span>Nguồn tham khảo</span>
        <input class="input" name="source_name" value="<?= e($editArticle['SourceName'] ?? '') ?>" placeholder="Ví dụ: Bộ Y tế, WHO">
      </label>
      <label class="field">
        <span>Liên kết nguồn</span>
        <input class="input" name="source_url" type="url" value="<?= e($editArticle['SourceUrl'] ?? '') ?>" placeholder="https://...">
      </label>
      <label class="field">
        <span>Người rà soát chuyên môn</span>
        <input class="input" name="reviewed_by" value="<?= e($editArticle['ReviewedBy'] ?? '') ?>">
      </label>
      <label class="check-inline wide-field">
        <input type="checkbox" name="is_featured" value="1" <?= !empty($editArticle['IsFeatured']) ? 'checked' : '' ?>>
        Đánh dấu là bài viết nổi bật
      </label>
    </div>

    <div class="btn-row mt-sm">
      <button type="submit" class="btn btn-primary">Lưu bài viết</button>
      <?php if ($editArticle): ?><a class="btn btn-secondary" href="admin.php?tab=articles">Hủy sửa</a><?php endif; ?>
    </div>
  </form>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Tiêu đề</th><th>Danh mục</th><th>Trạng thái</th><th>Cập nhật</th><th>Thao tác</th></tr>
      </thead>
      <tbody>
        <?php foreach ($articles as $art): ?>
          <tr>
            <td>
              <strong><?= e($art['Title']) ?></strong>
              <?= $art['IsFeatured'] ? '<span class="pill pill-done ml-xs">Nổi bật</span>' : '' ?>
            </td>
            <td><?= e($art['CategoryName']) ?></td>
            <td><span class="pill <?= $art['Status'] === 'published' ? 'pill-ok' : 'pill-wait' ?>"><?= e($art['Status']) ?></span></td>
            <td><?= local_dt($art['UpdatedAt'], 'd/m/Y') ?></td>
            <td class="btn-row">
              <a class="btn btn-secondary btn-sm" href="admin.php?tab=articles&amp;edit=<?= (int)$art['ArticleID'] ?>">Sửa</a>
              <form method="post" class="m-0" onsubmit="return confirm('Xóa bài viết này?');">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete_article">
                <input type="hidden" name="article_id" value="<?= (int)$art['ArticleID'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel" id="categories">
  <div class="panel-head">
    <div>
      <div class="eyebrow">01B · DANH MỤC BÀI VIẾT</div>
      <h2>Quản lý chuyên mục</h2>
    </div>
  </div>
  <form method="post" class="admin-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="save_category">
    <div class="form-grid-2">
      <label class="field"><span>Tên danh mục</span><input class="input" name="category_name" required></label>
      <label class="field"><span>Thứ tự hiển thị</span><input class="input" type="number" name="sort_order" value="0"></label>
    </div>
    <button type="submit" class="btn btn-primary mt-sm">Thêm danh mục</button>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Tên danh mục</th><th>Thứ tự</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
      <tbody>
        <?php foreach ($categories as $cat): ?>
          <tr>
            <td><?= e($cat['Name']) ?></td>
            <td><?= (int)$cat['SortOrder'] ?></td>
            <td><span class="pill <?= $cat['IsActive'] ? 'pill-ok' : 'pill-off' ?>"><?= $cat['IsActive'] ? 'Đang bật' : 'Đang ẩn' ?></span></td>
            <td>
              <form method="post" class="m-0">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle_category">
                <input type="hidden" name="category_id" value="<?= (int)$cat['CategoryID'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm"><?= $cat['IsActive'] ? 'Ẩn' : 'Bật' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
