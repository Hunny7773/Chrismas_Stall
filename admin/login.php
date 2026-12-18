<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
if (!empty($_SESSION['admin_id'])) { header('Location: ' . APP_URL . '/admin/dashboard.php'); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['_csrf'] ?? null)) {
        $error = 'Your form session expired. Please try again.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $statement = $pdo->prepare('SELECT id, username, password_hash FROM admin WHERE username = ? LIMIT 1');
        $statement->execute([$username]);
        $admin = $statement->fetch();
        if ($admin && password_verify((string) ($_POST['password'] ?? ''), $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            header('Location: ' . APP_URL . '/admin/dashboard.php'); exit;
        }
        $error = 'Incorrect username or password.';
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#123d2b">
<title>Admin Login · Christmas Stall</title>
<link rel="icon" type="image/png" href="<?= e(APP_URL) ?>/assets/uploads/logo.png">
<link rel="shortcut icon" type="image/png" href="<?= e(APP_URL) ?>/assets/uploads/logo.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/style.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/style.css') ?>" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/admin.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/admin.css') ?>" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/modern.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/modern.css') ?>" rel="stylesheet">
</head>
<body class="login-page">
<a class="login-pos-link" href="<?= e(APP_URL) ?>/"><i class="bi bi-arrow-left"></i> Back to POS</a>
<main class="login-layout">
  <section class="login-story">
    <a class="login-brand" href="<?= e(APP_URL) ?>/"><span class="brand-icon"><img class="brand-logo-image" src="<?= e(APP_URL) ?>/assets/uploads/logo.png" alt="Christmas Stall logo"></span><span><strong>Christmas Stall</strong><small>ORDER COUNTER</small></span></a>
    <div class="login-story-copy"><span class="story-kicker"><i class="bi bi-shield-check"></i> YOUR STALL, IN GOOD HANDS</span><h1>Make every<br>service count.</h1><p>One calm place to manage orders, track sales, and keep your menu ready for the rush.</p><div class="story-points"><span><i class="bi bi-check2-circle"></i> Live order overview</span><span><i class="bi bi-check2-circle"></i> Simple menu controls</span><span><i class="bi bi-check2-circle"></i> Clear sales reports</span></div></div>
    <div class="login-story-foot"><i class="bi bi-lock-fill"></i> Private management access</div>
    <span class="story-decoration story-decoration-one"></span><span class="story-decoration story-decoration-two"></span>
  </section>
  <section class="login-form-side"><div class="login-card">
    <div class="login-emblem"><i class="bi bi-person-lock"></i></div><p class="eyebrow">Management access</p><h2>Welcome back</h2><p class="login-subtitle">Sign in to pick up where you left off.</p>
    <?php if ($error !== ''): ?><div class="alert alert-danger py-2" role="alert"><i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?></div><?php endif; ?>
    <form method="post"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>">
      <div class="mb-3"><label class="form-label" for="username">Username</label><div class="login-input-wrap"><i class="bi bi-person"></i><input class="form-control" id="username" name="username" autocomplete="username" placeholder="Enter your username" required autofocus></div></div>
      <div class="mb-4"><label class="form-label" for="password">Password</label><div class="login-input-wrap"><i class="bi bi-key"></i><input class="form-control" id="password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required><button class="password-toggle" type="button" data-password-toggle aria-label="Show password"><i class="bi bi-eye"></i></button></div></div>
      <button class="btn btn-pine w-100 btn-lg login-submit" type="submit">Sign in <i class="bi bi-arrow-right ms-1"></i></button>
    </form><p class="login-help"><i class="bi bi-shield-lock"></i> Secure sign-in for authorized administrators</p>
  </div><span class="login-footer">© <?= date('Y') ?> Christmas Stall · Management Portal</span></section>
</main>
<script>document.querySelector('[data-password-toggle]')?.addEventListener('click', event => { const button = event.currentTarget; const input = document.getElementById('password'); const visible = input.type === 'password'; input.type = visible ? 'text' : 'password'; button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password'); button.innerHTML = visible ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>'; });</script>
</body></html>
