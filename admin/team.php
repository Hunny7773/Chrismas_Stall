<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
requireAdminLogin();

function teamUpload(array $file, array &$errors): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 3 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'] ?? '')) {
        $errors[] = 'Choose a valid team photo up to 3 MB.';
        return null;
    }
    $info = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $info ? finfo_file($info, $file['tmp_name']) : false;
    if ($info) finfo_close($info);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        $errors[] = 'Team photos must be JPG, PNG, or WebP images.';
        return null;
    }
    $filename = 'team-' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $filename)) {
        $errors[] = 'The uploaded team photo could not be saved.';
        return null;
    }
    return $filename;
}

function removeTeamPhoto(string $photo): void
{
    if ($photo !== '' && basename($photo) === $photo && is_file(UPLOAD_DIR . '/' . $photo)) @unlink(UPLOAD_DIR . '/' . $photo);
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['_csrf'] ?? null)) {
        flash('danger', 'Security token expired. Please retry.');
        header('Location: ' . APP_URL . '/admin/team.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($action === 'toggle' && $id) {
        $toggle = $pdo->prepare('UPDATE team_members SET is_active = 1 - is_active WHERE id = ?');
        $toggle->execute([$id]);
        flash('success', 'Team profile visibility updated.');
        header('Location: ' . APP_URL . '/admin/team.php');
        exit;
    }
    if ($action === 'delete' && $id) {
        $find = $pdo->prepare('SELECT photo FROM team_members WHERE id = ?');
        $find->execute([$id]);
        $photo = (string) ($find->fetchColumn() ?: '');
        $pdo->prepare('DELETE FROM team_members WHERE id = ?')->execute([$id]);
        removeTeamPhoto($photo);
        flash('success', 'Team profile removed.');
        header('Location: ' . APP_URL . '/admin/team.php');
        exit;
    }
    if (in_array($action, ['add', 'edit'], true)) {
        $name = trim((string) ($_POST['name'] ?? ''));
        $role = trim((string) ($_POST['role'] ?? ''));
        $bio = '';
        $displayOrder = filter_var($_POST['display_order'] ?? '0', FILTER_VALIDATE_INT);
        if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Name is required and must be 100 characters or fewer.';
        if (mb_strlen($role) > 100) $errors[] = 'Role must be 100 characters or fewer.';
        if ($displayOrder === false || $displayOrder < 0 || $displayOrder > 9999) $errors[] = 'Display order must be a number from 0 to 9999.';
        if ($action === 'edit' && !$id) $errors[] = 'Select a valid team profile to edit.';
        $uploadedPhoto = $errors ? null : teamUpload($_FILES['photo'] ?? [], $errors);
        if (!$errors && $action === 'add') {
            $insert = $pdo->prepare('INSERT INTO team_members (name, role, bio, photo, display_order) VALUES (?, ?, ?, ?, ?)');
            $insert->execute([$name, $role, $bio, $uploadedPhoto ?? '', $displayOrder]);
            flash('success', 'Team profile added.');
            header('Location: ' . APP_URL . '/admin/team.php');
            exit;
        }
        if (!$errors && $action === 'edit' && $id) {
            $find = $pdo->prepare('SELECT photo FROM team_members WHERE id = ?');
            $find->execute([$id]);
            $oldPhoto = (string) ($find->fetchColumn() ?: '');
            $removePhoto = isset($_POST['remove_photo']);
            $photo = $uploadedPhoto ?? ($removePhoto ? '' : $oldPhoto);
            $update = $pdo->prepare('UPDATE team_members SET name = ?, role = ?, bio = ?, photo = ?, display_order = ? WHERE id = ?');
            $update->execute([$name, $role, $bio, $photo, $displayOrder, $id]);
            if ($photo !== $oldPhoto) removeTeamPhoto($oldPhoto);
            flash('success', 'Team profile updated.');
            header('Location: ' . APP_URL . '/admin/team.php');
            exit;
        }
    }
}
$members = $pdo->query('SELECT * FROM team_members ORDER BY display_order, name')->fetchAll();
$pageTitle = 'Our Team';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-intro-row team-admin-intro"><div><h2>Meet the team</h2><p class="text-secondary mb-0">Manage team photos, names, and titles.</p></div><span class="team-count"><i class="bi bi-people"></i><?= number_format(count($members)) ?> profiles</span></div>
<?php if ($errors): ?><div class="alert alert-danger"><strong>Could not save this profile</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="team-admin-layout">
<section class="admin-card team-add-card"><div class="team-admin-heading"><span class="team-admin-icon"><i class="bi bi-person-plus"></i></span><div><h3>Add a teammate</h3><p>Create a friendly profile for the public page.</p></div></div><form method="post" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="add"><label class="form-label" for="teamName">Name</label><input id="teamName" class="form-control mb-3" name="name" maxlength="100" placeholder="e.g. Maya Sharma" required><label class="form-label" for="teamRole">Role <span class="text-secondary fw-normal">· optional</span></label><input id="teamRole" class="form-control mb-3" name="role" maxlength="100" placeholder="e.g. Kitchen lead"><label class="form-label" for="teamPhoto">Profile photo <span class="text-secondary fw-normal">· optional</span></label><input id="teamPhoto" class="form-control" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text mb-3">JPG, PNG, or WebP · maximum 3 MB.</div><label class="form-label" for="teamOrder">Display order</label><input id="teamOrder" class="form-control mb-4" type="number" name="display_order" min="0" max="9999" value="0"><button class="btn btn-pine" type="submit"><i class="bi bi-plus-lg me-1"></i>Add teammate</button></form></section>
<section class="team-roster"><div class="team-roster-heading"><div><p class="eyebrow">Public profiles</p><h3>Your people</h3></div><span class="muted-caption">Lower number shows first</span></div>
<?php if ($members): ?><div class="team-admin-grid"><?php foreach ($members as $member): ?><article class="admin-card team-admin-card"><div class="team-admin-photo-wrap"><?php if ($member['photo'] !== '' && is_file(UPLOAD_DIR . '/' . basename($member['photo']))): ?><img class="team-admin-photo" src="<?= e(APP_URL) ?>/assets/uploads/<?= rawurlencode(basename($member['photo'])) ?>" alt=""><?php else: ?><span class="team-admin-photo team-admin-photo-empty"><i class="bi bi-person-fill"></i></span><?php endif; ?><span class="badge-soft <?= $member['is_active'] ? 'badge-paid' : 'badge-cancelled' ?> team-active-badge"><?= $member['is_active'] ? 'Visible' : 'Hidden' ?></span></div><div class="team-admin-card-body"><span class="team-order-tag">DISPLAY <?= number_format((int)$member['display_order']) ?></span><h4><?= e($member['name']) ?></h4><?php if ($member['role'] !== ''): ?><p class="team-admin-role"><?= e($member['role']) ?></p><?php endif; ?><div class="team-admin-actions"><button class="icon-action" type="button" data-bs-toggle="modal" data-bs-target="#editTeam<?= (int)$member['id'] ?>" aria-label="Edit <?= e($member['name']) ?>"><i class="bi bi-pencil"></i></button><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$member['id'] ?>"><button class="icon-action" type="submit" title="<?= $member['is_active'] ? 'Hide' : 'Show' ?> profile"><i class="bi bi-<?= $member['is_active'] ? 'eye-slash' : 'eye' ?>"></i></button></form><form method="post" data-confirm="Remove <?= e($member['name']) ?> from the team? This also deletes their uploaded photo."><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$member['id'] ?>"><button class="icon-action action-cancel" type="submit" aria-label="Delete <?= e($member['name']) ?>"><i class="bi bi-trash3"></i></button></form></div></div></article>
<div class="modal fade" id="editTeam<?= (int)$member['id'] ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post" enctype="multipart/form-data"><div class="modal-header"><div><p class="eyebrow mb-1">Team profile</p><h2 class="modal-title">Edit <?= e($member['name']) ?></h2></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= (int)$member['id'] ?>"><label class="form-label">Name</label><input class="form-control mb-3" name="name" maxlength="100" value="<?= e($member['name']) ?>" required><label class="form-label">Role <span class="text-secondary fw-normal">· optional</span></label><input class="form-control mb-3" name="role" maxlength="100" value="<?= e($member['role']) ?>"><label class="form-label">Replace photo</label><input class="form-control" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text mb-2">Leave blank to keep the current photo.</div><?php if ($member['photo'] !== ''): ?><label class="team-remove-photo"><input type="checkbox" name="remove_photo"> Remove current photo</label><?php endif; ?><label class="form-label d-block mt-3">Display order</label><input class="form-control" type="number" name="display_order" min="0" max="9999" value="<?= (int)$member['display_order'] ?>"></div><div class="modal-footer"><button class="btn btn-pine" type="submit"><i class="bi bi-check2 me-1"></i>Save profile</button></div></form></div></div></div>
<?php endforeach; ?></div><?php else: ?><div class="admin-card team-admin-empty"><span><i class="bi bi-people"></i></span><h4>Your team roster is ready</h4><p>Add your first teammate using the form. Their profile will show on the public POS page.</p></div><?php endif; ?></section>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
