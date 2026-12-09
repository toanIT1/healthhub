<?php
// Module quản trị 03: Danh bạ bệnh viện & phòng khám
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_facility') {
            $name = trim((string)($_POST['name'] ?? ''));
            $address = trim((string)($_POST['address'] ?? ''));
            $city = trim((string)($_POST['city'] ?? ''));
            $type = in_array($_POST['type'] ?? '', ['hospital', 'clinic'], true) ? $_POST['type'] : 'clinic';
            $website = trim((string)($_POST['website'] ?? ''));

            if ($name === '' || $address === '' || $city === '') {
                throw new RuntimeException('Tên cơ sở, địa chỉ và tỉnh/thành là bắt buộc.');
            }
            if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
                throw new RuntimeException('Đường dẫn website không hợp lệ.');
            }
            db_exec(
                'INSERT INTO Facilities (Name, FacilityType, Address, City, Phone, WebsiteUrl, Specialties, IsVerified) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$name, $type, $address, $city, trim((string)($_POST['phone'] ?? '')) ?: null, $website ?: null, trim((string)($_POST['specialties'] ?? '')) ?: null, isset($_POST['verified']) ? 1 : 0]
            );
            flash('Đã thêm cơ sở y tế.');
            redirect('admin.php?tab=facilities');
        }

        if ($action === 'toggle_facility_verify') {
            $facId = filter_input(INPUT_POST, 'facility_id', FILTER_VALIDATE_INT);
            if ($facId) {
                db_exec('UPDATE Facilities SET IsVerified = CASE WHEN IsVerified = 1 THEN 0 ELSE 1 END WHERE FacilityID = ?', [$facId]);
                flash('Đã cập nhật trạng thái xác minh cơ sở.');
            }
            redirect('admin.php?tab=facilities');
        }

        if ($action === 'toggle_facility_active') {
            $facId = filter_input(INPUT_POST, 'facility_id', FILTER_VALIDATE_INT);
            if ($facId) {
                db_exec('UPDATE Facilities SET IsActive = CASE WHEN IsActive = 1 THEN 0 ELSE 1 END WHERE FacilityID = ?', [$facId]);
                flash('Đã cập nhật trạng thái hiển thị cơ sở.');
            }
            redirect('admin.php?tab=facilities');
        }
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$facilities = db_fetch_all('SELECT FacilityID, Name, City, Specialties, IsVerified, IsActive FROM Facilities ORDER BY City, Name');
?>

<section class="panel" id="facilities">
  <div class="panel-head">
    <div>
      <div class="eyebrow">03 · DANH BẠ Y TẾ</div>
      <h2>Quản lý bệnh viện &amp; phòng khám</h2>
    </div>
  </div>

  <form method="post" class="admin-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="save_facility">
    <div class="form-grid-2">
      <label class="field"><span>Tên cơ sở</span><input class="input" name="name" required></label>
      <label class="field"><span>Loại hình</span>
        <select class="select" name="type">
          <option value="hospital">Bệnh viện</option>
          <option value="clinic">Phòng khám</option>
        </select>
      </label>
      <label class="field wide-field"><span>Địa chỉ</span><input class="input" name="address" required></label>
      <label class="field"><span>Tỉnh/thành</span><input class="input" name="city" required></label>
      <label class="field"><span>Điện thoại</span><input class="input" name="phone"></label>
      <label class="field"><span>Chuyên khoa (ngăn cách ;)</span><input class="input" name="specialties" placeholder="Nội tổng quát; Tiêu hóa"></label>
      <label class="field"><span>Website chính thức</span><input class="input" name="website" type="url" placeholder="https://..."></label>
      <label class="check-inline wide-field"><input type="checkbox" name="verified" value="1"> Đã đối chiếu nguồn chính thức</label>
    </div>
    <button type="submit" class="btn btn-primary mt-sm">Thêm cơ sở</button>
  </form>

  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Cơ sở</th><th>Khu vực</th><th>Chuyên khoa</th><th>Xác minh</th><th>Hiển thị</th></tr></thead>
      <tbody>
        <?php foreach ($facilities as $fac): ?>
          <tr>
            <td><strong><?= e($fac['Name']) ?></strong></td>
            <td><?= e($fac['City']) ?></td>
            <td><?= e($fac['Specialties']) ?></td>
            <td>
              <form method="post" class="m-0">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle_facility_verify">
                <input type="hidden" name="facility_id" value="<?= (int)$fac['FacilityID'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm"><?= $fac['IsVerified'] ? 'Đã xác minh' : 'Chưa xác minh' ?></button>
              </form>
            </td>
            <td>
              <form method="post" class="m-0">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle_facility_active">
                <input type="hidden" name="facility_id" value="<?= (int)$fac['FacilityID'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm"><?= $fac['IsActive'] ? 'Đang bật' : 'Đang ẩn' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
