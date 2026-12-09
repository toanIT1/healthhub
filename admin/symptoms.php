<?php
// Module quản trị 02: Triệu chứng, cảnh báo sức khỏe & từ khóa thiếu (SearchLogs)
$editSymptom = null;
$editSymptomId = filter_input(INPUT_GET, 'edit_symptom', FILTER_VALIDATE_INT);
if ($editSymptomId) {
    $editSymptom = db_fetch_one('SELECT * FROM Symptoms WHERE SymptomID = ?', [$editSymptomId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_symptom') {
            $symId = filter_input(INPUT_POST, 'symptom_id', FILTER_VALIDATE_INT) ?: 0;
            $name = trim((string)($_POST['symptom_name'] ?? ''));
            $description = trim((string)($_POST['symptom_description'] ?? ''));
            $specialty = trim((string)($_POST['symptom_specialty'] ?? ''));
            $warning = trim((string)($_POST['warning_text'] ?? '')) ?: null;

            if ($name === '' || $description === '' || $specialty === '') {
                throw new RuntimeException('Nhập tên triệu chứng, mô tả và chuyên khoa gợi ý.');
            }
            if ($symId) {
                db_exec(
                    'UPDATE Symptoms SET Name = ?, Description = ?, Specialty = ?, WarningText = ? WHERE SymptomID = ?',
                    [$name, $description, $specialty, $warning, $symId]
                );
                flash('Đã cập nhật thông tin triệu chứng.');
            } else {
                $slug = create_slug($name) . '-' . bin2hex(random_bytes(3));
                db_exec(
                    'INSERT INTO Symptoms (Name, Slug, Description, Specialty, WarningText) VALUES (?, ?, ?, ?, ?)',
                    [$name, $slug, $description, $specialty, $warning]
                );
                flash('Đã thêm triệu chứng mới.');
            }
            redirect('admin.php?tab=symptoms');
        }

        if ($action === 'delete_symptom') {
            $symId = filter_input(INPUT_POST, 'symptom_id', FILTER_VALIDATE_INT);
            if ($symId) {
                db_exec('DELETE FROM Symptoms WHERE SymptomID = ?', [$symId]);
                flash('Đã xóa triệu chứng.');
            }
            redirect('admin.php?tab=symptoms');
        }
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$symptoms = db_fetch_all('SELECT SymptomID, Name, Specialty, WarningText FROM Symptoms ORDER BY Name');

$missingKeywords = [];
try {
    $missingKeywords = db_fetch_all(
        'SELECT TOP 20 Keyword, COUNT(*) AS Times, MAX(CreatedAt) AS LastSeen
         FROM SearchLogs
         WHERE FoundCount = 0
         GROUP BY Keyword
         ORDER BY Times DESC, LastSeen DESC'
    );
} catch (RuntimeException) {
    $missingKeywords = [];
}
?>

<section class="panel" id="symptoms">
  <div class="panel-head">
    <div>
      <div class="eyebrow">02 · THÔNG TIN BỆNH &amp; CẢNH BÁO</div>
      <h2><?= $editSymptom ? 'Sửa triệu chứng' : 'Quản lý triệu chứng &amp; cảnh báo sức khỏe' ?></h2>
    </div>
  </div>

  <form method="post" class="admin-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="save_symptom">
    <input type="hidden" name="symptom_id" value="<?= (int)($editSymptom['SymptomID'] ?? 0) ?>">
    <div class="form-grid-2">
      <label class="field"><span>Tên triệu chứng</span><input class="input" name="symptom_name" required value="<?= e($editSymptom['Name'] ?? '') ?>"></label>
      <label class="field"><span>Chuyên khoa gợi ý</span><input class="input" name="symptom_specialty" required value="<?= e($editSymptom['Specialty'] ?? '') ?>"></label>
      <label class="field wide-field"><span>Mô tả tham khảo</span><textarea class="textarea" name="symptom_description" rows="2" required><?= e($editSymptom['Description'] ?? '') ?></textarea></label>
      <label class="field wide-field"><span>Cảnh báo dấu hiệu nguy hiểm</span><textarea class="textarea" name="warning_text" rows="2"><?= e($editSymptom['WarningText'] ?? '') ?></textarea></label>
    </div>
    <div class="btn-row mt-sm">
      <button type="submit" class="btn btn-primary"><?= $editSymptom ? 'Cập nhật triệu chứng' : 'Thêm triệu chứng' ?></button>
      <?php if ($editSymptom): ?><a class="btn btn-secondary" href="admin.php?tab=symptoms">Hủy sửa</a><?php endif; ?>
    </div>
  </form>

  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Triệu chứng</th><th>Chuyên khoa</th><th>Cảnh báo</th><th>Thao tác</th></tr></thead>
      <tbody>
        <?php foreach ($symptoms as $sym): ?>
          <tr>
            <td><strong><?= e($sym['Name']) ?></strong></td>
            <td><?= e($sym['Specialty']) ?></td>
            <td><?= e($sym['WarningText'] ?: '—') ?></td>
            <td class="btn-row">
              <a class="btn btn-secondary btn-sm" href="admin.php?tab=symptoms&amp;edit_symptom=<?= (int)$sym['SymptomID'] ?>">Sửa</a>
              <form method="post" class="m-0" onsubmit="return confirm('Xóa triệu chứng này?');">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete_symptom">
                <input type="hidden" name="symptom_id" value="<?= (int)$sym['SymptomID'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel" id="missing-keywords">
  <div class="panel-head">
    <div>
      <div class="eyebrow">02B · THỐNG KÊ TÌM KIẾM</div>
      <h2>Từ khóa tra cứu chưa có dữ liệu</h2>
    </div>
  </div>
  <?php if ($missingKeywords): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Từ khóa người dùng tìm</th><th>Số lượt tìm</th><th>Lần gần nhất</th></tr></thead>
        <tbody>
          <?php foreach ($missingKeywords as $row): ?>
            <tr>
              <td><?= e($row['Keyword']) ?></td>
              <td><?= (int)$row['Times'] ?></td>
              <td><?= local_dt($row['LastSeen']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="empty-state">Chưa ghi nhận từ khóa nào thiếu dữ liệu.</div>
  <?php endif; ?>
</section>
