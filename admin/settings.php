<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
requireAdminLogin();
$errors = [];
$passwordErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string) ($_POST['action'] ?? 'save-stall');
    if (!verifyCsrf($_POST['_csrf'] ?? null)) {
        $targetErrors = $postAction === 'change-password' ? 'passwordErrors' : 'errors';
        $$targetErrors[] = 'Security token expired. Refresh and try again.';
    } elseif ($postAction === 'change-password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $adminStmt = $pdo->prepare('SELECT password_hash FROM admin WHERE id = ? LIMIT 1');
        $adminStmt->execute([(int) $_SESSION['admin_id']]);
        $currentHash = (string) ($adminStmt->fetchColumn() ?: '');
        if ($currentHash === '' || !password_verify($currentPassword, $currentHash)) {
            $passwordErrors[] = 'Current password is incorrect.';
        }
        if (strlen($newPassword) < 8) {
            $passwordErrors[] = 'New password must be at least 8 characters.';
        }
        if ($newPassword !== $confirmPassword) {
            $passwordErrors[] = 'New password and confirmation do not match.';
        }
        if (!$passwordErrors) {
            $updatePass = $pdo->prepare('UPDATE admin SET password_hash = ? WHERE id = ?');
            $updatePass->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $_SESSION['admin_id']]);
            flash('success', 'Admin password updated.');
            header('Location: ' . APP_URL . '/admin/settings.php');
            exit;
        }
    } else {
        $stallName = trim((string) ($_POST['stall_name'] ?? ''));
        if ($stallName === '' || mb_strlen($stallName) > 120) $errors[] = 'Stall name is required and must be 120 characters or fewer.';
        $newImage = null;
        if (isset($_FILES['upi_qr']) && $_FILES['upi_qr']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['upi_qr'];
            $allowed = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
                $errors[] = 'Upload a valid image no larger than 2 MB.';
            } else {
                $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $fileInfo ? finfo_file($fileInfo, $file['tmp_name']) : false;
                if ($fileInfo) finfo_close($fileInfo);
                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!isset($allowed[$mime]) || !in_array($extension, $allowed[$mime], true)) {
                    $errors[] = 'QR image must be a matching JPG, PNG, or WebP file.';
                } else {
                    $newImage = 'upi-qr-' . bin2hex(random_bytes(12)) . '.' . ($mime === 'image/jpeg' ? 'jpg' : $allowed[$mime][0]);
                    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $newImage)) $errors[] = 'The uploaded image could not be saved.';
                }
            }
        }
        if (!$errors) {
            $oldImage = setting($pdo, 'upi_qr_image');
            $save = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            $save->execute(['stall_name', $stallName]);
            if ($newImage !== null) {
                $save->execute(['upi_qr_image', $newImage]);
                if ($oldImage !== '' && basename($oldImage) === $oldImage && is_file(UPLOAD_DIR . '/' . $oldImage)) @unlink(UPLOAD_DIR . '/' . $oldImage);
            }
            flash('success', 'Stall settings saved.'); header('Location: ' . APP_URL . '/admin/settings.php'); exit;
        }
    }
}
$stallName = setting($pdo, 'stall_name', 'Christmas Food Stall');
$qrImage = setting($pdo, 'upi_qr_image');
$pageTitle = 'UPI QR Settings'; require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-intro-row"><div><p class="eyebrow">Checkout setup</p><h2>Stall settings</h2><p class="text-secondary mb-0">These details appear on your customer-facing order counter.</p></div></div>
<?php if ($errors): ?><div class="alert alert-danger"><strong>Could not save settings</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="settings-grid"><section class="admin-card settings-card"><div class="card-heading"><span class="settings-icon"><i class="bi bi-shop"></i></span><div><h3>Stall identity</h3><p>Choose the name shown at the POS counter.</p></div></div><form method="post" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="save-stall"><label class="form-label" for="stallName">Stall name</label><input id="stallName" class="form-control mb-4" name="stall_name" maxlength="120" value="<?= e($_POST['stall_name'] ?? $stallName) ?>" required><div class="upload-divider"></div><div class="card-heading"><span class="settings-icon crimson"><i class="bi bi-qr-code"></i></span><div><h3>UPI payment QR</h3><p>Customers scan this code to pay the exact order total.</p></div></div><label class="form-label" for="upiQr">Upload QR image</label><input id="upiQr" class="form-control" type="file" name="upi_qr" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text mb-4">JPG, PNG, or WebP · maximum 2 MB. Leave blank to keep the current QR.</div><button class="btn btn-pine" type="submit"><i class="bi bi-check2 me-1"></i>Save settings</button></form></section><aside class="admin-card qr-preview-card"><p class="eyebrow">Live preview</p><h3>Customer payment QR</h3><?php if ($qrImage !== '' && is_file(UPLOAD_DIR . '/' . basename($qrImage))): ?><img class="qr-preview" src="<?= e(APP_URL) ?>/assets/uploads/<?= rawurlencode(basename($qrImage)) ?>" alt="Current UPI QR code"><div class="preview-caption"><span class="preview-status"><i></i> Active QR code</span><small>Displayed in the UPI checkout modal</small></div><?php else: ?><div class="qr-empty"><i class="bi bi-qr-code"></i><strong>No QR uploaded yet</strong><span>Upload your UPI QR to make digital payments easier.</span></div><?php endif; ?></aside></div>
<section class="admin-card settings-card mt-4">
  <div class="card-heading"><span class="settings-icon"><i class="bi bi-shield-lock"></i></span><div><h3>Account security</h3><p>Update your administrator password (recommended after first sign-in).</p></div></div>
  <?php if ($passwordErrors): ?><div class="alert alert-danger"><strong>Could not update password</strong><ul class="mb-0 mt-2"><?php foreach ($passwordErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" class="row g-3">
    <input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="action" value="change-password">
    <div class="col-md-4"><label class="form-label" for="currentPassword">Current password</label><input id="currentPassword" class="form-control" type="password" name="current_password" autocomplete="current-password" required></div>
    <div class="col-md-4"><label class="form-label" for="newPassword">New password</label><input id="newPassword" class="form-control" type="password" name="new_password" minlength="8" autocomplete="new-password" placeholder="At least 8 characters" required></div>
    <div class="col-md-4"><label class="form-label" for="confirmPassword">Confirm new password</label><input id="confirmPassword" class="form-control" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></div>
    <div class="col-12"><button class="btn btn-pine" type="submit"><i class="bi bi-key me-1"></i>Update password</button></div>
  </form>
</section>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
