<?php
require_once dirname(__DIR__, 2) . '/config/db.php';
requireAdminLogin();
$pageTitle = $pageTitle ?? 'Admin';
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$adminName = $_SESSION['admin_username'] ?? 'Admin';
$stallName = setting($pdo, 'stall_name', 'Girnari Bhajiya');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($pageTitle) ?> · Stall Admin</title>
<link rel="icon" type="image/png" href="<?= e(APP_URL) ?>/assets/uploads/logo.png">
<link rel="shortcut icon" type="image/png" href="<?= e(APP_URL) ?>/assets/uploads/logo.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="<?= e(APP_URL) ?>/assets/css/style.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/style.css') ?>" rel="stylesheet"><link href="<?= e(APP_URL) ?>/assets/css/admin.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/admin.css') ?>" rel="stylesheet"><link href="<?= e(APP_URL) ?>/assets/css/team.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/team.css') ?>" rel="stylesheet"><link href="<?= e(APP_URL) ?>/assets/css/modern.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/modern.css') ?>" rel="stylesheet"><link href="<?= e(APP_URL) ?>/assets/css/wheel.css?v=<?= hash_file('crc32b', APP_ROOT . '/assets/css/wheel.css') ?>" rel="stylesheet"></head><body class="admin-page">
<div class="admin-shell"><aside class="admin-sidebar" id="adminSidebar"><a class="brand-lockup admin-brand" href="<?= e(APP_URL) ?>/admin/dashboard.php"><span class="brand-icon"><img class="brand-logo-image" src="<?= e(APP_URL) ?>/assets/uploads/logo.png" alt="Girnari Bhajiya logo"></span><span><strong>Girnari Bhajiya</strong><small>STALL ADMIN</small></span></a><p class="sidebar-label">WORKSPACE</p><nav class="admin-nav">
<a class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/admin/dashboard.php"><i class="bi bi-grid-1x2"></i>Dashboard</a>
<a class="<?= $currentPage === 'products.php' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/admin/products.php"><i class="bi bi-basket2"></i>Products</a>
<a class="<?= $currentPage === 'team.php' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/admin/team.php"><i class="bi bi-people"></i>Our Team</a>
<a class="<?= $currentPage === 'discount_wheel.php' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/admin/discount_wheel.php"><i class="bi bi-disc"></i>Discount Wheel</a>
<a class="<?= $currentPage === 'sales_report.php' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/admin/sales_report.php"><i class="bi bi-graph-up-arrow"></i>Sales Report</a>
<a class="<?= $currentPage === 'settings.php' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/admin/settings.php"><i class="bi bi-qr-code"></i>UPI QR Settings</a>
</nav><div class="sidebar-bottom"><a href="<?= e(APP_URL) ?>/" target="_blank"><i class="bi bi-box-arrow-up-right"></i>Back to POS Counter</a><form method="post" action="<?= e(APP_URL) ?>/admin/logout.php"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><button type="submit"><i class="bi bi-box-arrow-left"></i>Logout</button></form></div></aside><div class="admin-main"><header class="admin-topbar"><button class="sidebar-toggle" type="button" data-sidebar-toggle aria-label="Toggle navigation"><i class="bi bi-list"></i></button><div><span class="topbar-kicker"><?= e($stallName) ?></span><h1><?= e($pageTitle) ?></h1></div><div class="admin-user"><span class="user-avatar"><i class="bi bi-person"></i></span><span><?= e($adminName) ?></span></div></header><main class="admin-content">
<?php if ($flash = takeFlash()): ?><div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert"><?= e($flash['message']) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div><?php endif; ?>
