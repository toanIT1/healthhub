<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config.php';
require __DIR__ . '/inc/symptom_search.php';

// 1. Đọc tham số tìm kiếm & lọc trên URL
$query = trim((string)($_GET['q'] ?? ''));
$symptomQuery = trim((string)($_GET['symptom'] ?? ''));
$city = trim((string)($_GET['city'] ?? ''));
$region = (string)($_GET['region'] ?? 'all');
$region = in_array($region, ['all', 'vietnam', 'world'], true) ? $region : 'all';

// Nếu người dùng nhập từ khóa ở ô tìm kiếm Hero (?q=):
// khớp triệu chứng thì hiển thị ngay mục tra cứu, còn lại chuyển sang trang Tin tức (news.php)
if ($symptomQuery === '' && $query !== '') {
    $symptomHint = db_fetch_val(
        'SELECT TOP 1 Name FROM Symptoms WHERE Name LIKE ? OR Specialty LIKE ?',
        ['%' . $query . '%', '%' . $query . '%']
    );
    if ($symptomHint) {
        $symptomQuery = $query;
    } else {
        redirect('news.php?q=' . urlencode($query));
    }
}

// 2. Tra cứu triệu chứng (tách gọn trong inc/symptom_search.php)
$symptoms = db_fetch_all('SELECT SymptomID, Name, Description, Specialty, WarningText FROM Symptoms ORDER BY Name');
$lookup = search_symptoms($symptomQuery, $city, $symptoms);

// 3. Tin y tế mới nhất (preview trên trang chủ, xem đầy đủ tại news.php)
$newsSql = 'SELECT TOP 5 a.ArticleID, a.Title, a.Slug, a.Summary, a.CoverImage, a.SourceName, a.PublishedAt, c.Name AS CategoryName
            FROM Articles a
            JOIN Categories c ON c.CategoryID = a.CategoryID
            WHERE a.Status = ? AND a.PublishedAt <= SYSUTCDATETIME()';
$newsParams = ['published'];
if ($region === 'vietnam') {
    $newsSql .= ' AND (a.SourceName LIKE ? OR a.SourceName LIKE ?)';
    array_push($newsParams, '%Việt Nam%', '%Bộ Y tế%');
} elseif ($region === 'world') {
    $newsSql .= ' AND (a.SourceName LIKE ? OR a.SourceName LIKE ?)';
    array_push($newsParams, '%WHO%', '%quốc tế%');
}
$newsItems = db_fetch_all($newsSql . ' ORDER BY a.PublishedAt DESC', $newsParams);
$newsFeatured = $newsItems[0] ?? null;
$newsSecondary = array_slice($newsItems, 1, 4);

$quickTopics = [
    ['label' => 'Đau bụng, khó tiêu', 'href' => '?symptom=' . urlencode('Đau bụng, khó tiêu') . '#symptom-results'],
    ['label' => 'Ho, đau họng', 'href' => '?symptom=' . urlencode('Ho, đau họng') . '#symptom-results'],
    ['label' => 'Nổi mẩn, ngứa da', 'href' => '?symptom=' . urlencode('Nổi mẩn, ngứa da') . '#symptom-results'],
    ['label' => 'Dinh dưỡng', 'href' => 'news.php?q=' . urlencode('dinh dưỡng')],
];

$notice = pop_flash();
$pageTitle = 'HealthHub | Hiểu đúng triệu chứng, chọn đúng nơi khám';
$activeNav = 'home';
require __DIR__ . '/partials/header.php';
?>

<main id="main">
  <?php if ($notice): ?>
    <div class="wrap"><div class="notice"><?= e($notice) ?></div></div>
  <?php endif; ?>

  <!-- HERO -->
  <section class="hero">
    <div class="wrap hero-grid">
      <div>
        <div class="eyebrow">CỔNG THÔNG TIN SỨC KHỎE</div>
        <h1>Hiểu đúng triệu chứng. <span class="hero-accent">Chọn đúng nơi khám.</span></h1>
        <p class="hero-lead">
          Tra cứu chuyên khoa gợi ý, đọc bài y tế kiểm chứng và đặt lịch khám phù hợp.
        </p>

        <form class="hero-search" action="index.php" method="get" role="search">
          <input name="q" value="<?= e($query) ?>" placeholder="Tìm triệu chứng, tên bệnh hoặc chủ đề..." aria-label="Tìm triệu chứng hoặc bài viết sức khỏe">
          <button type="submit" class="btn btn-primary">Tìm kiếm</button>
        </form>

        <div class="quick-chips" aria-label="Tìm kiếm gợi ý phổ biến">
          <?php foreach ($quickTopics as $chip): ?>
            <a class="chip" href="<?= e($chip['href']) ?>"><?= e($chip['label']) ?></a>
          <?php endforeach; ?>
        </div>

        <p class="hero-safety-note">
          Nội dung chỉ mang tính tham khảo, không thay thế chẩn đoán của bác sĩ.
        </p>
      </div>

      <div class="hero-media">
        <picture>
          <source media="(max-width: 639px)" srcset="assets/img/photo-f197807244-780x975.webp 780w" sizes="100vw">
          <img
            src="assets/img/photo-f197807244.webp"
            srcset="assets/img/photo-f197807244-500.webp 500w, assets/img/photo-f197807244-960.webp 960w, assets/img/photo-f197807244-1280.webp 1280w, assets/img/photo-f197807244.webp 1920w"
            sizes="(max-width: 1024px) 100vw, 45vw"
            width="1920" height="1280"
            alt="Ống nghe y tế phục vụ thăm khám và tư vấn sức khỏe ban đầu"
            fetchpriority="high" decoding="async">
        </picture>
      </div>
    </div>
  </section>

  <!-- 3 LỐI TẮT CHỨC NĂNG (Phẳng, tối giản, không dùng icon hộp) -->
  <section class="service-strip" aria-label="Chức năng chính">
    <div class="wrap service-grid">
      <a class="service-card" href="#symptom-search">
        <span class="service-num">01</span>
        <h2>Tra cứu triệu chứng</h2>
        <p>Gợi ý chuyên khoa &amp; dấu hiệu cần đi khám sớm.</p>
        <span class="service-link">Tra cứu →</span>
      </a>

      <a class="service-card" href="facilities.php">
        <span class="service-num">02</span>
        <h2>Cơ sở y tế &amp; Bác sĩ</h2>
        <p>Lọc bệnh viện, phòng khám theo khu vực và chuyên khoa.</p>
        <span class="service-link">Xem danh bạ →</span>
      </a>

      <a class="service-card" href="appointments.php">
        <span class="service-num">03</span>
        <h2>Đặt lịch khám</h2>
        <p>Chọn khung giờ khám cho bản thân hoặc người thân.</p>
        <span class="service-link">Đặt lịch →</span>
      </a>
    </div>
  </section>

  <!-- TRA CỨU TRIỆU CHỨNG -->
  <section class="section section-surface" id="symptom-search">
    <div class="wrap">
      <div class="section-head">
        <div>
          <div class="eyebrow">TRA CỨU TRIỆU CHỨNG</div>
          <h2>Bạn đang gặp biểu hiện gì?</h2>
          <p class="section-sub">Hỗ trợ gõ có dấu hoặc không dấu (ví dụ: “đau bụng”, “ho”).</p>
        </div>
      </div>

      <div class="lookup-box">
        <form method="get" action="index.php#symptom-results">
          <div class="lookup-form-grid">
            <label class="field">
              <span>Triệu chứng hoặc chuyên khoa</span>
              <input class="input" id="symptom" name="symptom" list="symptom-options" value="<?= e($symptomQuery) ?>" placeholder="Ví dụ: đau bụng, ho, nổi mẩn..." required>
              <datalist id="symptom-options">
                <?php foreach ($symptoms as $opt): ?>
                  <option value="<?= e($opt['Name']) ?>"></option>
                <?php endforeach; ?>
              </datalist>
            </label>
            <label class="field">
              <span>Tỉnh / thành phố (không bắt buộc)</span>
              <input class="input" name="city" value="<?= e($city) ?>" placeholder="Ví dụ: Đà Nẵng">
            </label>
            <button type="submit" class="btn btn-primary">Tra cứu ngay</button>
          </div>
        </form>

        <div class="quick-chips mt-sm">
          <?php foreach (array_slice($symptoms, 0, 5) as $sym): ?>
            <a class="chip <?= $symptomQuery === $sym['Name'] ? 'is-active' : '' ?>"
               href="?symptom=<?= urlencode($sym['Name']) ?>&amp;city=<?= urlencode($city) ?>#symptom-results">
              <?= e($sym['Name']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($symptomQuery !== ''): ?>
        <div class="lookup-results" id="symptom-results">
          <h3 class="result-title">Kết quả tra cứu cho “<?= e($symptomQuery) ?>”</h3>

          <?php if ($lookup['matched']): ?>
            <div class="cards-3">
              <?php foreach ($lookup['matched'] as $sym): ?>
                <article class="card">
                  <span class="specialty-badge">Chuyên khoa gợi ý: <?= e($sym['Specialty']) ?></span>
                  <h3><?= e($sym['Name']) ?></h3>
                  <p><?= e($sym['Description']) ?></p>
                  <?php if (!empty($sym['WarningText'])): ?>
                    <div class="warning-box">
                      <strong>Dấu hiệu cần đi khám gấp:</strong> <?= e($sym['WarningText']) ?>
                    </div>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>

            <?php if ($lookup['relatedArticles']): ?>
              <div class="mt-lg">
                <h3 class="mt-0 mb-sm">Bài viết tham khảo liên quan</h3>
                <div class="cards-2">
                  <?php foreach ($lookup['relatedArticles'] as $rel): ?>
                    <a class="card card-hover" href="article.php?slug=<?= urlencode($rel['Slug']) ?>">
                      <span class="eyebrow"><?= e($rel['CategoryName']) ?></span>
                      <h3><?= e($rel['Title']) ?></h3>
                      <p><?= e($rel['Summary']) ?></p>
                      <span class="service-link">Đọc bài viết →</span>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <div class="mt-lg">
              <div class="section-head mb-sm">
                <h3 class="m-0">Cơ sở y tế có chuyên khoa liên quan</h3>
                <a class="text-link" href="facilities.php">Xem toàn bộ danh bạ →</a>
              </div>

              <?php if ($lookup['facilities']): ?>
                <div class="cards-3">
                  <?php foreach ($lookup['facilities'] as $fac): ?>
                    <article class="card">
                      <span class="pill <?= $fac['IsVerified'] ? 'pill-ok' : 'pill-off' ?>">
                        <?= $fac['FacilityType'] === 'hospital' ? 'Bệnh viện' : 'Phòng khám' ?>
                        · <?= $fac['IsVerified'] ? 'Đã xác minh' : 'Chưa xác minh' ?>
                      </span>
                      <h3><?= e($fac['Name']) ?></h3>
                      <p><?= e($fac['Address']) ?>, <?= e($fac['City']) ?></p>
                      <p><strong>Chuyên khoa:</strong> <?= e($fac['Specialties']) ?></p>
                      <div class="card-actions">
                        <a class="btn btn-primary btn-sm" href="appointments.php?facility_id=<?= (int)$fac['FacilityID'] ?>">Đặt lịch khám</a>
                        <?php if (!empty($fac['WebsiteUrl'])): ?>
                          <a class="btn btn-secondary btn-sm" href="<?= e($fac['WebsiteUrl']) ?>" target="_blank" rel="noopener">Website ↗</a>
                        <?php endif; ?>
                      </div>
                    </article>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="empty-state">Chưa tìm thấy cơ sở khớp với khu vực này. Bạn có thể xem danh sách đầy đủ tại <a class="text-link" href="facilities.php">Danh bạ cơ sở khám</a>.</div>
              <?php endif; ?>
            </div>

          <?php else: ?>
            <div class="empty-state">
              Chưa có mục triệu chứng “<?= e($symptomQuery) ?>” trong cơ sở dữ liệu HealthHub. Hệ thống không tự ý chẩn đoán khi thiếu dữ liệu.
            </div>

            <?php if ($lookup['didYouMean']): ?>
              <div class="panel mt-sm mb-0">
                <div class="eyebrow">CÓ PHẢI BẠN MUỐN TÌM</div>
                <div class="quick-chips">
                  <?php foreach ($lookup['didYouMean'] as $sug): ?>
                    <a class="chip" href="?symptom=<?= urlencode($sug['Name']) ?>&amp;city=<?= urlencode($city) ?>#symptom-results"><?= e($sug['Name']) ?></a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($lookup['fallbackArticles']): ?>
              <div class="mt-md">
                <h3 class="mt-0 mb-sm">Bài viết có nhắc đến từ khóa của bạn</h3>
                <div class="cards-3">
                  <?php foreach ($lookup['fallbackArticles'] as $fb): ?>
                    <a class="card card-hover" href="article.php?slug=<?= urlencode($fb['Slug']) ?>">
                      <span class="eyebrow"><?= e($fb['CategoryName']) ?></span>
                      <h3><?= e($fb['Title']) ?></h3>
                      <p><?= e($fb['Summary']) ?></p>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <div class="safety-grid">
              <div class="safety-card">
                <div class="eyebrow">KHUYẾN NGHỊ AN TOÀN</div>
                <h3>Chưa rõ chuyên khoa? Hãy khám Nội tổng quát</h3>
                <p>Bác sĩ đa khoa hoặc nội tổng quát sẽ thăm khám ban đầu và hướng dẫn chuyển chuyên khoa phù hợp.</p>
                <a class="btn btn-primary btn-sm" href="facilities.php?specialty=<?= urlencode('Nội tổng quát') ?>">Tìm nơi khám tổng quát</a>
              </div>
              <div class="safety-card is-emergency">
                <div class="eyebrow eyebrow-warn">DẤU HIỆU CẤP CỨU</div>
                <h3>Gọi 115 hoặc đi cấp cứu ngay nếu có:</h3>
                <p>Khó thở, đau thắt ngực, lơ mơ/hôn mê, co giật, sốt cao không hạ, nôn ra máu hoặc sưng nề lan nhanh.</p>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- TIN Y TẾ MỚI NHẤT (Xem đầy đủ & lưu bài tại news.php) -->
  <section class="section" id="latest">
    <div class="wrap">
      <div class="section-head">
        <div>
          <div class="eyebrow">CẬP NHẬT SỨC KHỎE</div>
          <h2>Tin y tế mới nhất</h2>
        </div>
        <a class="text-link" href="news.php">Xem tất cả tin tức →</a>
      </div>

      <div class="tabs" role="tablist" aria-label="Lọc tin theo khu vực">
        <a class="chip <?= $region === 'all' ? 'is-active' : '' ?>" href="?region=all#latest">Tất cả tin</a>
        <a class="chip <?= $region === 'vietnam' ? 'is-active' : '' ?>" href="?region=vietnam#latest">Việt Nam</a>
        <a class="chip <?= $region === 'world' ? 'is-active' : '' ?>" href="?region=world#latest">Quốc tế</a>
      </div>

      <?php if ($newsFeatured): ?>
        <div class="news-layout">
          <article class="article-card">
            <a class="article-thumb" href="article.php?slug=<?= urlencode($newsFeatured['Slug']) ?>">
              <img src="<?= e(cover_image_or_default($newsFeatured['CoverImage'] ?? '', $newsFeatured['CategoryName'])) ?>" alt="<?= e($newsFeatured['Title']) ?>" loading="lazy" decoding="async">
            </a>
            <div class="article-body">
              <div class="article-meta">
                <strong><?= e($newsFeatured['CategoryName']) ?></strong>
                <span>·</span>
                <span><?= e($newsFeatured['SourceName'] ?: 'HealthHub') ?></span>
                <span>·</span>
                <span><?= local_dt($newsFeatured['PublishedAt'], 'd/m/Y') ?></span>
              </div>
              <h3><a href="article.php?slug=<?= urlencode($newsFeatured['Slug']) ?>"><?= e($newsFeatured['Title']) ?></a></h3>
              <p><?= e($newsFeatured['Summary']) ?></p>
              <div class="article-foot">
                <a class="text-link" href="article.php?slug=<?= urlencode($newsFeatured['Slug']) ?>">Đọc chi tiết →</a>
              </div>
            </div>
          </article>

          <div class="news-list">
            <?php foreach ($newsSecondary as $news): ?>
              <a class="news-row" href="article.php?slug=<?= urlencode($news['Slug']) ?>">
                <div class="news-row-img">
                  <img src="<?= e(cover_image_or_default($news['CoverImage'] ?? '', $news['CategoryName'])) ?>" alt="<?= e($news['Title']) ?>" loading="lazy" decoding="async">
                </div>
                <div class="news-row-copy">
                  <div class="article-meta">
                    <strong><?= e($news['CategoryName']) ?></strong>
                    <span><?= local_dt($news['PublishedAt'], 'd/m/Y') ?></span>
                  </div>
                  <h3><?= e($news['Title']) ?></h3>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php else: ?>
        <div class="empty-state">Chưa có bản tin nào trong nhóm này.</div>
      <?php endif; ?>
    </div>
  </section>

  <!-- DẢI NHẤN TRÁCH NHIỆM Y TẾ -->
  <section class="band-dark">
    <div class="wrap band-dark-inner">
      <div>
        <div class="eyebrow eyebrow-light">CAM KẾT THÔNG TIN MINH BẠCH</div>
        <h2 class="band-title">Thông tin sức khỏe có kiểm chứng</h2>
        <p>
          Mọi nội dung trên HealthHub chỉ mang tính giáo dục và tham khảo ban đầu, không thay thế thăm khám trực tiếp từ bác sĩ. Trong trường hợp khẩn cấp, vui lòng gọi 115.
        </p>
      </div>
      <a class="btn btn-primary" href="facilities.php">Tìm cơ sở y tế ngay →</a>
    </div>
  </section>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
