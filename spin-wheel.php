<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';

$requestToken = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['request_token'] ?? ''));
if (strlen($requestToken) !== 64) {
    $requestToken = bin2hex(random_bytes(32));
}
$customerName = mb_substr(trim((string) ($_GET['customer_name'] ?? '')), 0, 100);
$basket = [];
if (isset($_GET['basket'])) {
    $rawBasket = (string) $_GET['basket'];
    $parsed = json_decode($rawBasket, true);
    if (!is_array($parsed)) {
        $decoded = base64_decode($rawBasket, true);
        if ($decoded !== false) $parsed = json_decode($decoded, true);
    }
    if (is_array($parsed)) $basket = $parsed;
}
if (!$basket) {
    $basket = $_SESSION['_wheel_pending_basket'][$requestToken] ?? [];
}
$_SESSION['_wheel_pending_basket'][$requestToken] = $basket;

$wheelConfig = $pdo->query('SELECT is_enabled, qualifying_unit, qualifying_quantity, minimum_order_amount FROM discount_wheel_settings WHERE id = 1')->fetch() ?: ['is_enabled' => 0, 'qualifying_unit' => 'Plate', 'qualifying_quantity' => 2, 'minimum_order_amount' => 0];
$eligible = false;
if ($basket && (bool) $wheelConfig['is_enabled']) {
    $basketQuantities = [];
    foreach ($basket as $item) {
        $id = (int) ($item['product_id'] ?? 0);
        $quantity = (int) ($item['quantity'] ?? 0);
        if ($id > 0 && $quantity > 0) $basketQuantities[$id] = ($basketQuantities[$id] ?? 0) + $quantity;
    }
    if ($basketQuantities) {
        $placeholders = implode(',', array_fill(0, count($basketQuantities), '?'));
        $statement = $pdo->prepare("SELECT id, name, unit, price FROM products WHERE id IN ({$placeholders}) AND is_active = 1");
        $statement->execute(array_keys($basketQuantities));
        $qualifyingQty = 0;
        $subtotalCents = 0;
        $targetUnit = mb_strtolower(trim((string) $wheelConfig['qualifying_unit']));
        foreach ($statement->fetchAll() as $product) {
            $qty = (int) ($basketQuantities[(int) $product['id']] ?? 0);
            $subtotalCents += (int) round((float) $product['price'] * 100) * $qty;
            if (mb_strtolower(trim((string) $product['unit'])) === $targetUnit) {
                $qualifyingQty += $qty;
            }
        }
        $minCents = (int) round((float) $wheelConfig['minimum_order_amount'] * 100);
        $eligible = $qualifyingQty >= (int) $wheelConfig['qualifying_quantity'] && $subtotalCents >= $minCents;
    }
}
$wheelPrizes = $pdo->query('SELECT id, label, reward_type, discount_percent, free_product_id, free_product_quantity, color, weight FROM discount_wheel_prizes WHERE is_active = 1 ORDER BY display_order, id')->fetchAll();
$existingSpin = null;
if (strlen($requestToken) === 64) {
    $statement = $pdo->prepare('SELECT prize_label FROM wheel_spins WHERE order_token = ? LIMIT 1');
    $statement->execute([$requestToken]);
    $existingSpin = $statement->fetchColumn() ?: null;
}
$stallName = setting($pdo, 'stall_name', 'Girnari Bhajiya');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Spin Wheel · <?= e($stallName) ?></title>
<link rel="icon" type="image/png" href="<?= e(APP_URL) ?>/assets/uploads/logo.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@500;600;700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/style.css" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/home.css" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/wheel.css" rel="stylesheet">
<link href="<?= e(APP_URL) ?>/assets/css/wheel-page.css" rel="stylesheet">
</head>
<body class="spin-wheel-page" data-wheel-page data-base="<?= e(APP_URL) ?>" data-csrf="<?= e(csrfToken()) ?>" data-request-token="<?= e($requestToken) ?>" data-customer-name="<?= e($customerName) ?>" data-basket="<?= e(json_encode($basket, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>" data-prizes="<?= e(json_encode($wheelPrizes, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>" data-eligible="<?= $eligible ? '1' : '' ?>" data-already-used="<?= e($existingSpin ? '1' : '') ?>" data-used-prize="<?= e((string) ($existingSpin ?: '')) ?>" data-qualifying-unit="<?= e((string) $wheelConfig['qualifying_unit']) ?>" data-qualifying-qty="<?= (int) $wheelConfig['qualifying_quantity'] ?>" data-min-amount="<?= e((string) $wheelConfig['minimum_order_amount']) ?>">
<header class="spin-wheel-topbar"><a class="brand-lockup" href="<?= e(APP_URL) ?>/" aria-label="Back to menu"><span class="brand-icon"><img class="brand-logo-image" src="<?= e(APP_URL) ?>/assets/uploads/logo.png" alt="<?= e($stallName) ?> logo"></span><span><strong><?= e($stallName) ?></strong><small>FESTIVE REWARD</small></span></a><nav class="spin-wheel-nav"><a href="<?= e(APP_URL) ?>/">Menu</a><a class="active" href="<?= e(APP_URL) ?>/spin-wheel.php">Spin Wheel</a></nav><a class="admin-link" href="<?= e(APP_URL) ?>/admin/login.php"><i class="bi bi-shield-lock"></i><span>Staff sign in</span></a></header>
<main class="spin-wheel-main">
  <div class="spin-snow snow-one"></div><div class="spin-snow snow-two"></div>
  <section class="spin-wheel-layout">
    <div class="spin-wheel-copy"><span class="spin-kicker"><i class="bi bi-stars"></i> Special surprise</span><h1>Spin. Win.<br><span>Celebrate!</span></h1><p>Order <?= (int) $wheelConfig['qualifying_quantity'] ?>+ <?= e($wheelConfig['qualifying_unit']) ?> items to unlock your reward wheel and reveal a surprise.</p><div class="spin-customer"><span>Playing as</span><strong><?= e($customerName ?: 'Customer') ?></strong></div></div>
    <div class="spin-wheel-stage-wrap">
      <span class="spin-stage-spark sparkle-a">✦</span><span class="spin-stage-spark sparkle-b">✧</span>
      <div class="spin-wheel-pointer"><i class="bi bi-caret-down-fill"></i></div>
      <div class="spin-wheel-disc" id="standaloneWheel" aria-label="Girnari Bhajiya discount prize wheel"></div>
      <button type="button" class="spin-wheel-hub" id="wheelHubButton" aria-label="Spin the reward wheel" title="Spin the reward wheel"><i class="bi bi-stars" aria-hidden="true"></i><span>SPIN</span></button>
    </div>
  </section>
  <section class="spin-action-bar"><div><span id="spinStatus">Ready to spin</span><small>Tap the centre of the wheel or use this button.</small></div><button type="button" class="spin-main-button" id="standaloneSpinButton"><i class="bi bi-arrow-repeat"></i> Spin the Wheel</button></section>
</main>
<div class="modal fade" id="spinPrizeModal" tabindex="-1" aria-labelledby="spinPrizeTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content spin-prize-modal"><button type="button" class="btn-close spin-prize-close" data-bs-dismiss="modal" aria-label="Close"></button><div class="spin-prize-burst" aria-hidden="true"><span>✦</span><span>●</span><span>★</span><span>●</span><span>✦</span></div><div class="spin-prize-icon"><i class="bi bi-gift-fill"></i></div><p class="eyebrow">Congratulations</p><h2 id="spinPrizeTitle">You won!</h2><strong id="spinPrizeLabel">Exciting prize</strong><p id="spinPrizeMessage">Your reward is ready to use.</p><a href="<?= e(APP_URL) ?>/" class="spin-return-button" id="spinReturnButton"><i class="bi bi-bag-check"></i> Back to My Order</a></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(APP_URL) ?>/assets/js/wheel-page.js?v=<?= hash_file('crc32b', APP_ROOT . '/assets/js/wheel-page.js') ?>"></script>
</body></html>
