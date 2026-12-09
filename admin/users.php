<?php
// Module quản trị 05: Tài khoản & Phân quyền (chỉ dành cho Admin)
if (!is_admin()) {
    echo '<div class="form-error">Chỉ tài khoản Admin mới có quyền quản lý người dùng.</div>';
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'update_user_role') {
            $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $role = (string)($_POST['role'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if (!$targetUserId || !in_array($role, ['member', 'editor', 'admin'], true)) {
                throw new RuntimeException('Dữ liệu tài khoản không hợp lệ.');
            }
            if ($targetUserId === (int)$editor['id'] && ($role !== 'admin' || $isActive === 0)) {
                throw new RuntimeException('Không thể tự hạ quyền hoặc tự khóa tài khoản đang đăng nhập.');
            }
            db_exec('UPDATE Users SET Role = ?, IsActive = ? WHERE UserID = ?', [$role, $isActive, $targetUserId]);
            flash('Đã cập nhật quyền và trạng thái tài khoản.');
            redirect('admin.php?tab=users');
        }
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$usersList = db_fetch_all('SELECT UserID, DisplayName, Email, Role, IsActive, CreatedAt FROM Users ORDER BY CreatedAt DESC');
?>

<section class="panel" id="users-manage">
  <div class="panel-head">
    <div>
      <div class="eyebrow">05 · PHÂN QUYỀN HỆ THỐNG</div>
      <h2>Quản lý tài khoản người dùng</h2>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Họ tên</th><th>Email</th><th>Ngày tạo</th><th>Vai trò &amp; Trạng thái</th></tr></thead>
      <tbody>
        <?php foreach ($usersList as $u): ?>
          <tr>
            <td><strong><?= e($u['DisplayName']) ?></strong></td>
            <td><?= e($u['Email']) ?></td>
            <td><?= local_dt($u['CreatedAt'], 'd/m/Y') ?></td>
            <td>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_user_role">
                <input type="hidden" name="user_id" value="<?= (int)$u['UserID'] ?>">
                <select class="select select-compact" name="role">
                  <option value="member" <?= $u['Role'] === 'member' ? 'selected' : '' ?>>member</option>
                  <option value="editor" <?= $u['Role'] === 'editor' ? 'selected' : '' ?>>editor</option>
                  <option value="admin" <?= $u['Role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                </select>
                <label class="check-inline">
                  <input type="checkbox" name="is_active" value="1" <?= $u['IsActive'] ? 'checked' : '' ?>> Hoạt động
                </label>
                <button type="submit" class="btn btn-secondary btn-sm">Cập nhật</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
