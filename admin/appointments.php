<?php
// Module quản trị 04: Bác sĩ, khung giờ khám & duyệt lịch hẹn
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_doctor') {
            $facilityId = filter_input(INPUT_POST, 'facility_id', FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['doctor_name'] ?? ''));
            $specialty = trim((string)($_POST['doctor_specialty'] ?? ''));
            if (!$facilityId || $name === '' || $specialty === '') {
                throw new RuntimeException('Chọn cơ sở và nhập tên bác sĩ, chuyên khoa.');
            }
            db_exec('INSERT INTO Doctors (FacilityID, DisplayName, Specialty) VALUES (?, ?, ?)', [$facilityId, $name, $specialty]);
            flash('Đã thêm bác sĩ.');
            redirect('admin.php?tab=appointments');
        }

        if ($action === 'toggle_doctor') {
            $doctorId = filter_input(INPUT_POST, 'doctor_id', FILTER_VALIDATE_INT);
            if ($doctorId) {
                db_exec('UPDATE Doctors SET IsActive = CASE WHEN IsActive = 1 THEN 0 ELSE 1 END WHERE DoctorID = ?', [$doctorId]);
                flash('Đã cập nhật trạng thái bác sĩ.');
            }
            redirect('admin.php?tab=appointments');
        }

        if ($action === 'save_slot') {
            $facilityId = filter_input(INPUT_POST, 'facility_id', FILTER_VALIDATE_INT);
            $doctorId = filter_input(INPUT_POST, 'doctor_id', FILTER_VALIDATE_INT) ?: null;
            $startRaw = (string)($_POST['starts_at'] ?? '');
            $endRaw = (string)($_POST['ends_at'] ?? '');
            $capacity = filter_input(INPUT_POST, 'capacity', FILTER_VALIDATE_INT) ?: 1;

            $start = DateTime::createFromFormat('Y-m-d\TH:i', $startRaw);
            $end = DateTime::createFromFormat('Y-m-d\TH:i', $endRaw);
            if (!$facilityId || !$start || !$end || $end <= $start || $capacity < 1 || $start <= new DateTime()) {
                throw new RuntimeException('Kiểm tra lại cơ sở, khung giờ tương lai và số chỗ.');
            }
            $startUtc = (clone $start)->setTimezone(new DateTimeZone('UTC'));
            $endUtc = (clone $end)->setTimezone(new DateTimeZone('UTC'));
            db_exec(
                'INSERT INTO AppointmentSlots (FacilityID, DoctorID, StartsAt, EndsAt, Capacity) VALUES (?, ?, ?, ?, ?)',
                [$facilityId, $doctorId, $startUtc->format('Y-m-d H:i:s'), $endUtc->format('Y-m-d H:i:s'), $capacity]
            );
            flash('Đã thêm khung giờ khám mô phỏng.');
            redirect('admin.php?tab=appointments');
        }

        if ($action === 'update_appointment_status') {
            $appointmentId = filter_input(INPUT_POST, 'appointment_id', FILTER_VALIDATE_INT);
            $newStatus = (string)($_POST['status'] ?? '');
            if ($appointmentId && in_array($newStatus, ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
                db_exec('UPDATE Appointments SET Status = ? WHERE AppointmentID = ?', [$newStatus, $appointmentId]);
                flash('Đã cập nhật trạng thái lịch hẹn.');
            }
            redirect('admin.php?tab=appointments#appointments-manage');
        }
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$facilities = db_fetch_all('SELECT FacilityID, Name FROM Facilities ORDER BY City, Name');
$doctors = db_fetch_all(
    'SELECT d.DoctorID, d.DisplayName, d.Specialty, d.IsActive, f.Name AS FacilityName
     FROM Doctors d
     JOIN Facilities f ON f.FacilityID = d.FacilityID
     ORDER BY f.Name, d.DisplayName'
);
$slots = db_fetch_all(
    "SELECT TOP 25 s.SlotID, s.StartsAt, s.EndsAt, s.Capacity, f.Name AS FacilityName, d.DisplayName AS DoctorName,
            (SELECT COUNT(*) FROM Appointments a WHERE a.SlotID = s.SlotID AND a.Status IN ('pending', 'confirmed')) AS Booked
     FROM AppointmentSlots s
     JOIN Facilities f ON f.FacilityID = s.FacilityID
     LEFT JOIN Doctors d ON d.DoctorID = s.DoctorID
     WHERE s.IsActive = 1
     ORDER BY s.StartsAt DESC"
);
$appointmentsAll = db_fetch_all(
    'SELECT TOP 30 a.AppointmentID, a.PatientName, a.ContactPhone, a.Note, a.Status, a.CreatedAt,
            u.Email AS UserEmail, s.StartsAt, f.Name AS FacilityName, d.DisplayName AS DoctorName
     FROM Appointments a
     JOIN Users u ON u.UserID = a.UserID
     JOIN AppointmentSlots s ON s.SlotID = a.SlotID
     JOIN Facilities f ON f.FacilityID = s.FacilityID
     LEFT JOIN Doctors d ON d.DoctorID = s.DoctorID
     ORDER BY a.CreatedAt DESC'
);
?>

<section class="panel" id="slots">
  <div class="panel-head">
    <div>
      <div class="eyebrow">04 · BÁC SĨ &amp; LỊCH KHÁM MÔ PHỎNG</div>
      <h2>Quản lý bác sĩ và khung giờ khám</h2>
    </div>
  </div>

  <div class="cards-2 mb-md">
    <form method="post" class="admin-form m-0">
      <h3 class="mt-0 mb-sm">Thêm bác sĩ</h3>
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_doctor">
      <label class="field mb-xs"><span>Cơ sở y tế</span>
        <select class="select" name="facility_id" required>
          <option value="">Chọn cơ sở</option>
          <?php foreach ($facilities as $fac): ?><option value="<?= (int)$fac['FacilityID'] ?>"><?= e($fac['Name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="field mb-xs"><span>Tên bác sĩ</span><input class="input" name="doctor_name" required></label>
      <label class="field mb-sm"><span>Chuyên khoa</span><input class="input" name="doctor_specialty" required></label>
      <button type="submit" class="btn btn-primary btn-sm">Thêm bác sĩ</button>
    </form>

    <form method="post" class="admin-form m-0">
      <h3 class="mt-0 mb-sm">Thêm khung giờ khám (giờ Việt Nam)</h3>
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_slot">
      <label class="field mb-xs"><span>Cơ sở y tế</span>
        <select class="select" name="facility_id" required>
          <option value="">Chọn cơ sở</option>
          <?php foreach ($facilities as $fac): ?><option value="<?= (int)$fac['FacilityID'] ?>"><?= e($fac['Name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="field mb-xs"><span>Bác sĩ (không bắt buộc)</span>
        <select class="select" name="doctor_id">
          <option value="">Chưa gán bác sĩ</option>
          <?php foreach ($doctors as $doc): ?><option value="<?= (int)$doc['DoctorID'] ?>"><?= e($doc['DisplayName'] . ' · ' . $doc['FacilityName']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <div class="form-grid-2 mb-xs">
        <label class="field"><span>Bắt đầu</span><input class="input" type="datetime-local" name="starts_at" required></label>
        <label class="field"><span>Kết thúc</span><input class="input" type="datetime-local" name="ends_at" required></label>
      </div>
      <label class="field mb-sm"><span>Số chỗ tối đa</span><input class="input" type="number" name="capacity" min="1" value="3" required></label>
      <button type="submit" class="btn btn-primary btn-sm">Thêm khung giờ</button>
    </form>
  </div>

  <div class="table-wrap mb-md">
    <table class="data-table">
      <thead><tr><th>Bác sĩ</th><th>Chuyên khoa</th><th>Cơ sở</th><th>Trạng thái</th></tr></thead>
      <tbody>
        <?php foreach ($doctors as $doc): ?>
          <tr>
            <td><strong><?= e($doc['DisplayName']) ?></strong></td>
            <td><?= e($doc['Specialty']) ?></td>
            <td><?= e($doc['FacilityName']) ?></td>
            <td>
              <form method="post" class="m-0">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle_doctor">
                <input type="hidden" name="doctor_id" value="<?= (int)$doc['DoctorID'] ?>">
                <button type="submit" class="btn btn-secondary btn-sm"><?= $doc['IsActive'] ? 'Đang hoạt động' : 'Tạm nghỉ' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Cơ sở</th><th>Bác sĩ</th><th>Khung giờ</th><th>Đã đặt</th></tr></thead>
      <tbody>
        <?php foreach ($slots as $slot): ?>
          <tr>
            <td><?= e($slot['FacilityName']) ?></td>
            <td><?= e($slot['DoctorName'] ?: 'Chưa gán') ?></td>
            <td><?= local_dt($slot['StartsAt'], 'd/m/Y H:i') ?> – <?= local_dt($slot['EndsAt'], 'H:i') ?></td>
            <td><?= (int)$slot['Booked'] ?> / <?= (int)$slot['Capacity'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel" id="appointments-manage">
  <div class="panel-head">
    <div>
      <div class="eyebrow">04B · QUẢN LÝ LỊCH HẸN BỆNH NHÂN</div>
      <h2>Duyệt &amp; cập nhật trạng thái lịch hẹn</h2>
    </div>
  </div>
  <?php if ($appointmentsAll): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Người khám</th><th>Tài khoản</th><th>Cơ sở / Bác sĩ</th><th>Giờ khám</th><th>Trạng thái</th><th>Cập nhật</th></tr></thead>
        <tbody>
          <?php foreach ($appointmentsAll as $ap): ?>
            <?php $st = appointment_status_meta($ap['Status']); ?>
            <tr>
              <td>
                <strong><?= e($ap['PatientName']) ?></strong>
                <?php if (!empty($ap['ContactPhone'])): ?>
                  <br><a class="text-link" href="tel:<?= e($ap['ContactPhone']) ?>"><?= e($ap['ContactPhone']) ?></a>
                <?php endif; ?>
                <?php if (!empty($ap['Note'])): ?>
                  <br><small class="text-muted"><?= e($ap['Note']) ?></small>
                <?php endif; ?>
              </td>
              <td><?= e($ap['UserEmail']) ?></td>
              <td><?= e($ap['FacilityName']) ?><br><small class="text-muted"><?= e($ap['DoctorName'] ?: 'Chưa gán') ?></small></td>
              <td><?= local_dt($ap['StartsAt']) ?></td>
              <td><span class="pill <?= e($st['class']) ?>"><?= e($st['label']) ?></span></td>
              <td>
                <form method="post" class="inline-form">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="update_appointment_status">
                  <input type="hidden" name="appointment_id" value="<?= (int)$ap['AppointmentID'] ?>">
                  <select class="select select-compact" name="status">
                    <option value="pending" <?= $ap['Status'] === 'pending' ? 'selected' : '' ?>>Chờ xác nhận</option>
                    <option value="confirmed" <?= $ap['Status'] === 'confirmed' ? 'selected' : '' ?>>Đã xác nhận</option>
                    <option value="completed" <?= $ap['Status'] === 'completed' ? 'selected' : '' ?>>Hoàn thành</option>
                    <option value="cancelled" <?= $ap['Status'] === 'cancelled' ? 'selected' : '' ?>>Hủy lịch</option>
                  </select>
                  <button type="submit" class="btn btn-primary btn-sm">Lưu</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="empty-state">Chưa có lịch hẹn nào từ người dùng.</div>
  <?php endif; ?>
</section>
