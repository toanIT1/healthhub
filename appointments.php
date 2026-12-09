<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config.php';

$user = require_login();
$error = '';
$notice = pop_flash();

/** Kiểm tra xem người đi khám (bản thân hoặc người thân) có bị trùng khung giờ không. */
function has_overlapping_appointment(int $userId, ?int $profileId, string $startsAt, string $endsAt): bool
{
    $sql = "SELECT TOP 1 a.AppointmentID
            FROM Appointments a
            JOIN AppointmentSlots s ON s.SlotID = a.SlotID
            WHERE a.UserID = ? AND a.Status IN ('pending', 'confirmed')
              AND s.StartsAt < ? AND s.EndsAt > ?";
    $params = [$userId, $endsAt, $startsAt];

    if ($profileId !== null) {
        $sql .= ' AND a.ProfileID = ?';
        $params[] = $profileId;
    } else {
        $sql .= ' AND a.ProfileID IS NULL';
    }

    return (bool)db_fetch_val($sql, $params);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? 'book');

    try {
        if ($action === 'cancel') {
            $appointmentId = filter_input(INPUT_POST, 'appointment_id', FILTER_VALIDATE_INT);
            if ($appointmentId) {
                db_exec(
                    "UPDATE Appointments SET Status = 'cancelled' WHERE AppointmentID = ? AND UserID = ? AND Status IN ('pending', 'confirmed')",
                    [$appointmentId, $user['id']]
                );
                flash('Đã hủy lịch hẹn trong hệ thống HealthHub.');
            }
            redirect('appointments.php#my-appointments');
        }

        // Đặt lịch khám mới (Transaction + UPDLOCK, HOLDLOCK chống vượt chỗ và trùng giờ)
        $slotId = filter_input(INPUT_POST, 'slot_id', FILTER_VALIDATE_INT);
        $profileId = filter_input(INPUT_POST, 'profile_id', FILTER_VALIDATE_INT) ?: null;
        $contactPhone = trim((string)($_POST['contact_phone'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));

        if (!$slotId) {
            throw new RuntimeException('Vui lòng chọn khung giờ khám hợp lệ.');
        }
        $digitsOnly = preg_replace('/[^0-9]/', '', $contactPhone) ?? '';
        if (strlen($digitsOnly) < 9 || strlen($digitsOnly) > 15) {
            throw new RuntimeException('Vui lòng nhập số điện thoại liên hệ hợp lệ (9–15 chữ số).');
        }

        if ($profileId) {
            $profile = db_fetch_one(
                'SELECT ProfileID, DisplayName FROM FamilyProfiles WHERE ProfileID = ? AND UserID = ?',
                [$profileId, $user['id']]
            );
            if (!$profile) {
                throw new RuntimeException('Hồ sơ người thân không hợp lệ.');
            }
            $patientName = $profile['DisplayName'];
        } else {
            $patientName = $user['name'];
        }

        db_begin();

        $slot = db_fetch_one(
            'SELECT s.SlotID, s.StartsAt, s.EndsAt, s.Capacity
             FROM AppointmentSlots s WITH (UPDLOCK, HOLDLOCK)
             WHERE s.SlotID = ? AND s.IsActive = 1 AND s.StartsAt > SYSUTCDATETIME()',
            [$slotId]
        );
        if (!$slot) {
            throw new RuntimeException('Khung giờ này không còn hiệu lực hoặc đã qua giờ.');
        }

        $booked = (int)db_fetch_val(
            "SELECT COUNT(*) FROM Appointments WHERE SlotID = ? AND Status IN ('pending', 'confirmed')",
            [$slotId]
        );
        if ($booked >= (int)$slot['Capacity']) {
            throw new RuntimeException('Khung giờ này đã đủ chỗ. Vui lòng chọn giờ khác.');
        }

        if (has_overlapping_appointment((int)$user['id'], $profileId, (string)$slot['StartsAt'], (string)$slot['EndsAt'])) {
            throw new RuntimeException('Người khám này đã có một lịch hẹn khác trùng khung giờ.');
        }

        db_exec(
            'INSERT INTO Appointments (UserID, ProfileID, SlotID, PatientName, ContactPhone, Note) VALUES (?, ?, ?, ?, ?, ?)',
            [$user['id'], $profileId, $slotId, $patientName, $contactPhone, $note !== '' ? $note : null]
        );
        // Tự lưu SĐT mặc định vào tài khoản nếu người dùng chưa lưu trước đó
        db_exec("UPDATE Users SET Phone = ? WHERE UserID = ? AND (Phone IS NULL OR Phone = '')", [$contactPhone, $user['id']]);

        db_commit();
        flash('Đã gửi yêu cầu đặt lịch mô phỏng. Vui lòng xác nhận trực tiếp với cơ sở y tế trước khi đến.');
        redirect('appointments.php#my-appointments');
    } catch (RuntimeException $ex) {
        if (db()) {
            @db_rollback();
        }
        $error = $ex->getMessage();
    }
}

// Đọc bộ lọc khung giờ
$city = trim((string)($_GET['city'] ?? ''));
$specialty = trim((string)($_GET['specialty'] ?? ''));
$facilityFilter = filter_input(INPUT_GET, 'facility_id', FILTER_VALIDATE_INT) ?: 0;
$doctorFilter = filter_input(INPUT_GET, 'doctor_id', FILTER_VALIDATE_INT) ?: 0;
$dateFilter = trim((string)($_GET['date'] ?? ''));
$slotState = (string)($_GET['state'] ?? 'all');
$slotState = in_array($slotState, ['all', 'available', 'full'], true) ? $slotState : 'all';

$sql = "SELECT s.SlotID, s.StartsAt, s.EndsAt, s.Capacity,
               f.FacilityID, f.Name AS FacilityName, f.FacilityType, f.Address, f.City, f.Phone, f.WebsiteUrl,
               d.DoctorID, d.DisplayName AS DoctorName, d.Specialty AS DoctorSpecialty,
               (SELECT COUNT(*) FROM Appointments a WHERE a.SlotID = s.SlotID AND a.Status IN ('pending', 'confirmed')) AS Booked,
               (SELECT COUNT(*) FROM Appointments a WHERE a.SlotID = s.SlotID AND a.UserID = ? AND a.Status IN ('pending', 'confirmed')) AS UserBooked
        FROM AppointmentSlots s
        JOIN Facilities f ON f.FacilityID = s.FacilityID
        LEFT JOIN Doctors d ON d.DoctorID = s.DoctorID
        WHERE s.IsActive = 1 AND f.IsActive = 1 AND s.StartsAt > SYSUTCDATETIME()";
$params = [$user['id']];

if ($city !== '') {
    $sql .= ' AND f.City = ?';
    $params[] = $city;
}
if ($specialty !== '') {
    $sql .= ' AND (d.Specialty LIKE ? OR f.Specialties LIKE ?)';
    array_push($params, '%' . $specialty . '%', '%' . $specialty . '%');
}
if ($facilityFilter > 0) {
    $sql .= ' AND f.FacilityID = ?';
    $params[] = $facilityFilter;
}
if ($doctorFilter > 0) {
    $sql .= ' AND d.DoctorID = ?';
    $params[] = $doctorFilter;
}
if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
    $dayStart = (new DateTime($dateFilter . ' 00:00:00', new DateTimeZone('Asia/Ho_Chi_Minh')))->setTimezone(new DateTimeZone('UTC'));
    $dayEnd = (new DateTime($dateFilter . ' 23:59:59', new DateTimeZone('Asia/Ho_Chi_Minh')))->setTimezone(new DateTimeZone('UTC'));
    $sql .= ' AND s.StartsAt BETWEEN ? AND ?';
    array_push($params, $dayStart->format('Y-m-d H:i:s'), $dayEnd->format('Y-m-d H:i:s'));
}

$allSlots = db_fetch_all($sql . ' ORDER BY s.StartsAt', $params);
$availableCount = 0;
$fullCount = 0;
foreach ($allSlots as $sl) {
    if ((int)$sl['Booked'] < (int)$sl['Capacity']) {
        $availableCount++;
    } else {
        $fullCount++;
    }
}

$visibleSlots = array_values(array_filter($allSlots, static function (array $slot) use ($slotState): bool {
    $isAvailable = (int)$slot['Booked'] < (int)$slot['Capacity'];
    if ($slotState === 'available') {
        return $isAvailable;
    }
    if ($slotState === 'full') {
        return !$isAvailable;
    }
    return true;
}));

$baseFilterQuery = http_build_query(array_filter([
    'facility_id' => $facilityFilter ?: null,
    'doctor_id' => $doctorFilter ?: null,
    'specialty' => $specialty !== '' ? $specialty : null,
    'date' => $dateFilter !== '' ? $dateFilter : null,
    'city' => $city !== '' ? $city : null,
]));
$stateUrl = static function (string $state) use ($baseFilterQuery): string {
    $prefix = $baseFilterQuery !== '' ? $baseFilterQuery . '&' : '';
    return 'appointments.php?' . $prefix . 'state=' . $state;
};

// Dữ liệu cho các dropdown bộ lọc (tránh người dùng phải gõ tay dễ sai chính tả)
$facilitiesList = db_fetch_all('SELECT FacilityID, Name, City, Specialties FROM Facilities WHERE IsActive = 1 ORDER BY City, Name');
$doctorsList = db_fetch_all(
    'SELECT d.DoctorID, d.DisplayName, d.Specialty, f.Name AS FacilityName
     FROM Doctors d
     JOIN Facilities f ON f.FacilityID = d.FacilityID
     WHERE d.IsActive = 1
     ORDER BY f.Name, d.DisplayName'
);

$citiesList = array_values(array_unique(array_map(static fn(array $f): string => (string)$f['City'], $facilitiesList)));
sort($citiesList);

$specialtiesSet = [];
foreach ($doctorsList as $doc) {
    $sp = trim((string)$doc['Specialty']);
    if ($sp !== '') {
        $specialtiesSet[$sp] = true;
    }
}
foreach ($facilitiesList as $fac) {
    foreach (preg_split('/[;,]+/u', (string)($fac['Specialties'] ?? '')) ?: [] as $sp) {
        $sp = trim($sp);
        if ($sp !== '') {
            $specialtiesSet[$sp] = true;
        }
    }
}
$specialtiesList = array_keys($specialtiesSet);
sort($specialtiesList);

$profiles = db_fetch_all(
    'SELECT ProfileID, DisplayName, Relationship FROM FamilyProfiles WHERE UserID = ? ORDER BY DisplayName',
    [$user['id']]
);
$defaultPhone = (string)(db_fetch_val('SELECT Phone FROM Users WHERE UserID = ?', [$user['id']]) ?? '');
$appointments = db_fetch_all(
    'SELECT a.AppointmentID, a.PatientName, a.ContactPhone, a.Note, a.Status, a.CreatedAt,
            s.StartsAt, s.EndsAt, f.Name AS FacilityName, f.Address, f.City, d.DisplayName AS DoctorName, d.Specialty AS DoctorSpecialty
     FROM Appointments a
     JOIN AppointmentSlots s ON s.SlotID = a.SlotID
     JOIN Facilities f ON f.FacilityID = s.FacilityID
     LEFT JOIN Doctors d ON d.DoctorID = s.DoctorID
     WHERE a.UserID = ?
     ORDER BY a.CreatedAt DESC',
    [$user['id']]
);

$pageTitle = 'Đặt lịch khám trực tuyến | HealthHub';
$activeNav = 'appointments';
require __DIR__ . '/partials/header.php';
?>

<main id="main" class="page-shell">
  <div class="wrap">
    <a class="back-link" href="index.php">← Quay lại trang chủ</a>
    <div class="page-header">
      <div class="eyebrow">ĐẶT LỊCH MÔ PHỎNG</div>
      <h1>Lịch khám bác sĩ &amp; Đặt lịch hẹn</h1>
      <p class="section-sub">Chọn nhanh bác sĩ, chuyên khoa hoặc khu vực bên dưới rồi bấm “Đặt lịch ngay” tại khung giờ phù hợp.</p>
    </div>

    <?php if ($notice): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="form-error"><?= e($error) ?></div><?php endif; ?>

    <section class="panel">
      <div class="panel-head">
        <div>
          <div class="eyebrow">01 · LỊCH KHÁM SẮP TỚI</div>
          <h2>Lịch khám của bác sĩ (<?= count($allSlots) ?> khung giờ)</h2>
        </div>
        <a class="text-link" href="profile.php#family">+ Quản lý hồ sơ người thân →</a>
      </div>

      <form method="get" class="admin-form">
        <input type="hidden" name="state" value="<?= e($slotState) ?>">
        <div class="filter-grid filter-grid-5">
          <label class="field">
            <span>Cơ sở y tế</span>
            <select class="select" name="facility_id">
              <option value="0">Tất cả cơ sở</option>
              <?php foreach ($facilitiesList as $fac): ?>
                <option value="<?= (int)$fac['FacilityID'] ?>" <?= $facilityFilter === (int)$fac['FacilityID'] ? 'selected' : '' ?>>
                  <?= e($fac['Name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="field">
            <span>Bác sĩ</span>
            <select class="select" name="doctor_id">
              <option value="0">Tất cả bác sĩ</option>
              <?php foreach ($doctorsList as $doc): ?>
                <option value="<?= (int)$doc['DoctorID'] ?>" <?= $doctorFilter === (int)$doc['DoctorID'] ? 'selected' : '' ?>>
                  <?= e($doc['DisplayName']) ?> · <?= e($doc['Specialty']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="field">
            <span>Chuyên khoa</span>
            <select class="select" name="specialty">
              <option value="">Tất cả chuyên khoa</option>
              <?php foreach ($specialtiesList as $sp): ?>
                <option value="<?= e($sp) ?>" <?= $specialty === $sp ? 'selected' : '' ?>><?= e($sp) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="field">
            <span>Ngày khám</span>
            <input class="input" type="date" name="date" value="<?= e($dateFilter) ?>">
          </label>

          <label class="field">
            <span>Khu vực</span>
            <select class="select" name="city">
              <option value="">Tất cả khu vực</option>
              <?php foreach ($citiesList as $c): ?>
                <option value="<?= e($c) ?>" <?= $city === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>

        <div class="btn-row mt-sm">
          <button type="submit" class="btn btn-primary btn-sm">Lọc khung giờ</button>
          <a class="btn btn-secondary btn-sm" href="appointments.php">Xem tất cả</a>
        </div>
      </form>

      <!-- Chuyển nhanh: Tất cả / Còn trống / Đã kín -->
      <div class="tabs mb-md">
        <a class="chip <?= $slotState === 'all' ? 'is-active' : '' ?>" href="<?= e($stateUrl('all')) ?>">
          Tất cả (<?= count($allSlots) ?>)
        </a>
        <a class="chip <?= $slotState === 'available' ? 'is-active' : '' ?>" href="<?= e($stateUrl('available')) ?>">
          Còn trống (<?= $availableCount ?>)
        </a>
        <a class="chip <?= $slotState === 'full' ? 'is-active' : '' ?>" href="<?= e($stateUrl('full')) ?>">
          Đã kín lịch (<?= $fullCount ?>)
        </a>
      </div>

      <?php if ($visibleSlots): ?>
        <div class="cards-3">
          <?php foreach ($visibleSlots as $slot): ?>
            <?php
              $capacity = (int)$slot['Capacity'];
              $booked = (int)$slot['Booked'];
              $remaining = max(0, $capacity - $booked);
              $isFull = $remaining === 0;
              $userBooked = (int)$slot['UserBooked'] > 0;
              $doctorLabel = $slot['DoctorName'] ?: 'Bác sĩ trực chuyên khoa';
              $timeLabel = local_dt($slot['StartsAt'], 'd/m/Y') . ' (' . local_dt($slot['StartsAt'], 'H:i') . ' – ' . local_dt($slot['EndsAt'], 'H:i') . ')';
            ?>
            <article class="card <?= $isFull ? 'card-full' : '' ?>">
              <div class="card-top-row">
                <?php if ($userBooked): ?>
                  <span class="pill pill-done">Bạn đã đặt · <?= $booked ?>/<?= $capacity ?> chỗ</span>
                <?php elseif ($isFull): ?>
                  <span class="pill pill-off">Đã kín lịch · <?= $booked ?>/<?= $capacity ?> chỗ</span>
                <?php else: ?>
                  <span class="pill pill-ok">Còn <?= $remaining ?>/<?= $capacity ?> chỗ</span>
                <?php endif; ?>
                <small class="text-muted"><?= e($slot['City']) ?></small>
              </div>

              <h3><?= e($doctorLabel) ?></h3>
              <p>
                <strong><?= e($slot['FacilityName']) ?></strong>
                <?= !empty($slot['DoctorSpecialty']) ? '· ' . e($slot['DoctorSpecialty']) : '' ?>
              </p>
              <p><strong>Thời gian:</strong> <?= e($timeLabel) ?></p>
              <p class="text-muted text-sm"><?= e($slot['Address']) ?></p>

              <div class="card-actions">
                <?php if ($userBooked): ?>
                  <a class="btn btn-secondary btn-block" href="#my-appointments">Xem lịch đã đặt ↓</a>
                <?php elseif ($isFull): ?>
                  <button type="button" class="btn btn-secondary btn-block" disabled>Đã hết chỗ</button>
                <?php else: ?>
                  <button
                    type="button"
                    class="btn btn-primary btn-block js-open-book"
                    data-slot-id="<?= (int)$slot['SlotID'] ?>"
                    data-doctor="<?= e($doctorLabel) ?>"
                    data-facility="<?= e($slot['FacilityName']) ?>"
                    data-time="<?= e($timeLabel) ?>"
                  >
                    Đặt lịch ngay
                  </button>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state">
          Chưa có khung giờ nào phù hợp điều kiện lọc. Bạn có thể bấm “Xem tất cả” hoặc chờ quản trị viên mở thêm lịch khám.
        </div>
      <?php endif; ?>
    </section>

    <section class="panel" id="my-appointments">
      <div class="panel-head">
        <div>
          <div class="eyebrow">02 · LỊCH SỬ ĐẶT LỊCH</div>
          <h2>Lịch hẹn của tôi (<?= count($appointments) ?>)</h2>
        </div>
      </div>

      <?php if ($appointments): ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Người khám</th>
                <th>Cơ sở &amp; Bác sĩ</th>
                <th>Giờ khám</th>
                <th>Ghi chú</th>
                <th>Trạng thái</th>
                <th>Thao tác</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($appointments as $app): ?>
                <?php $st = appointment_status_meta($app['Status']); ?>
                <tr>
                  <td>
                    <strong><?= e($app['PatientName']) ?></strong>
                    <?php if (!empty($app['ContactPhone'])): ?>
                      <br><small class="text-muted">SĐT: <?= e($app['ContactPhone']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?= e($app['FacilityName']) ?> (<?= e($app['City']) ?>)<br>
                    <small class="text-muted">
                      <?= e($app['DoctorName'] ?: 'Chưa gán bác sĩ') ?>
                      <?= !empty($app['DoctorSpecialty']) ? '· ' . e($app['DoctorSpecialty']) : '' ?>
                    </small>
                  </td>
                  <td><?= local_dt($app['StartsAt'], 'd/m/Y H:i') ?> – <?= local_dt($app['EndsAt'], 'H:i') ?></td>
                  <td><?= e($app['Note'] ?: '—') ?></td>
                  <td><span class="pill <?= e($st['class']) ?>"><?= e($st['label']) ?></span></td>
                  <td>
                    <?php if (in_array($app['Status'], ['pending', 'confirmed'], true)): ?>
                      <form method="post" class="m-0">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="appointment_id" value="<?= (int)$app['AppointmentID'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Hủy lịch</button>
                      </form>
                    <?php else: ?>
                      —
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state">Bạn chưa có lịch hẹn nào trên HealthHub.</div>
      <?php endif; ?>
    </section>
  </div>

  <!-- Hộp thoại đặt lịch dùng chung (HTML5 <dialog>) -->
  <dialog class="book-modal" id="book-modal" aria-labelledby="book-modal-title">
    <form method="post" class="book-modal-inner">
      <div class="book-modal-head">
        <div>
          <div class="eyebrow">XÁC NHẬN ĐẶT LỊCH</div>
          <h2 id="book-modal-title">Điền thông tin người khám</h2>
        </div>
        <button type="button" class="modal-close js-close-book" aria-label="Đóng hộp thoại">×</button>
      </div>

      <div class="book-modal-summary" id="book-modal-summary"></div>

      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="book">
      <input type="hidden" name="slot_id" id="modal-slot-id" value="">

      <div class="auth-form mt-sm">
        <label class="field">
          <span>Người đi khám</span>
          <select class="select" name="profile_id">
            <option value="">Bản thân (<?= e($user['name']) ?>)</option>
            <?php foreach ($profiles as $profile): ?>
              <option value="<?= (int)$profile['ProfileID'] ?>">
                <?= e($profile['DisplayName']) ?> (<?= e($profile['Relationship']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="field">
          <span>Số điện thoại liên hệ *</span>
          <input class="input" type="tel" name="contact_phone" maxlength="20" required value="<?= e($defaultPhone) ?>" placeholder="Ví dụ: 0905 123 456">
        </label>

        <label class="field">
          <span>Ghi chú triệu chứng ngắn</span>
          <input class="input" name="note" maxlength="500" placeholder="Ví dụ: Khám tổng quát buổi sáng">
        </label>
      </div>

      <div class="btn-row mt-md book-modal-foot">
        <button type="button" class="btn btn-secondary js-close-book">Hủy</button>
        <button type="submit" class="btn btn-primary">Xác nhận đặt lịch</button>
      </div>
    </form>
  </dialog>
</main>

<?php require __DIR__ . '/partials/footer.php'; ?>
