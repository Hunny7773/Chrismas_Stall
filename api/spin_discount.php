<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
header('Content-Type: application/json; charset=utf-8');

function spinRespond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') spinRespond(405, ['ok' => false, 'message' => 'Use POST to spin the reward wheel.']);
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload) || !verifyCsrf($payload['csrf'] ?? null)) spinRespond(419, ['ok' => false, 'message' => 'Your session token expired. Refresh the page and try again.']);
$orderToken = (string) ($payload['request_token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $orderToken)) spinRespond(422, ['ok' => false, 'message' => 'Refresh the page and try again.']);
$customerName = trim((string) ($payload['customer_name'] ?? ''));
if ($customerName === '') spinRespond(422, ['ok' => false, 'message' => 'Enter the customer name before spinning.']);
$customerName = mb_substr($customerName, 0, 100);
$rawItems = $payload['items'] ?? null;
if (!is_array($rawItems) || count($rawItems) < 1 || count($rawItems) > 100) spinRespond(422, ['ok' => false, 'message' => 'Add menu items before spinning.']);

try {
    $settings = $pdo->query('SELECT * FROM discount_wheel_settings WHERE id = 1')->fetch();
    if (!$settings || !(int) $settings['is_enabled']) spinRespond(403, ['ok' => false, 'message' => 'The reward wheel is not available right now.']);
    $requested = [];
    foreach ($rawItems as $item) {
        $id = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !$quantity || $quantity < 1 || $quantity > 999) spinRespond(422, ['ok' => false, 'message' => 'One or more basket quantities are invalid.']);
        $requested[$id] = ($requested[$id] ?? 0) + $quantity;
        if ($requested[$id] > 999) spinRespond(422, ['ok' => false, 'message' => 'A basket quantity is too large.']);
    }
    ksort($requested, SORT_NUMERIC);
    $ids = array_keys($requested);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $query = $pdo->prepare("SELECT id, price, unit FROM products WHERE is_active = 1 AND id IN ({$marks})");
    $query->execute($ids);
    $products = [];
    foreach ($query->fetchAll() as $product) $products[(int) $product['id']] = $product;
    if (count($products) !== count($requested)) spinRespond(422, ['ok' => false, 'message' => 'A selected item is no longer available. Refresh the menu.']);

    $qualifyingQuantity = 0;
    $subtotalCents = 0;
    $cart = [];
    foreach ($requested as $id => $quantity) {
        $product = $products[$id];
        $priceCents = (int) round((float) $product['price'] * 100);
        $subtotalCents += $priceCents * $quantity;
        if (mb_strtolower(trim((string) $product['unit'])) === mb_strtolower(trim((string) $settings['qualifying_unit']))) $qualifyingQuantity += $quantity;
        $cart[] = [(int) $id, (int) $quantity, $priceCents];
    }
    $minimumCents = (int) round((float) $settings['minimum_order_amount'] * 100);
    if ($qualifyingQuantity < (int) $settings['qualifying_quantity'] || $subtotalCents < $minimumCents) {
        spinRespond(422, ['ok' => false, 'message' => 'This basket does not meet the reward wheel requirements.']);
    }
    $prizes = $pdo->query("SELECT w.id, w.label, w.reward_type, w.discount_percent, w.free_product_id, w.free_product_quantity, w.color, w.weight, p.name AS free_product_name, p.unit AS free_product_unit, p.price AS free_product_price FROM discount_wheel_prizes w LEFT JOIN products p ON p.id = w.free_product_id AND p.is_active = 1 WHERE w.is_active = 1 AND (w.reward_type <> 'free_product' OR p.id IS NOT NULL) ORDER BY w.display_order, w.id")->fetchAll();
    $prizes = array_values(array_filter($prizes, static function (array $prize) use ($subtotalCents): bool {
        if ($prize['reward_type'] !== 'free_product') return true;
        $freeValue = (int) round((float) $prize['free_product_price'] * 100) * (int) $prize['free_product_quantity'];
        return $freeValue <= $subtotalCents;
    }));
    if (!$prizes) spinRespond(503, ['ok' => false, 'message' => 'No wheel rewards are active right now. Please ask an admin.']);

    $spins = $_SESSION['_wheel_spins'] ?? [];
    foreach ($spins as $key => $time) if ((int) $time < time() - 1800) unset($spins[$key]);
    if (isset($spins[$orderToken])) spinRespond(409, ['ok' => false, 'message' => 'This basket has already used its spin. Start a new order to spin again.']);
    $existingSpin = $pdo->prepare('SELECT id FROM wheel_spins WHERE order_token = ? LIMIT 1');
    $existingSpin->execute([$orderToken]);
    if ($existingSpin->fetchColumn()) spinRespond(409, ['ok' => false, 'message' => 'This basket has already used its spin. Start a new order to spin again.']);

    $totalWeight = array_sum(array_map(static fn(array $prize): int => (int) $prize['weight'], $prizes));
    if ($totalWeight < 1 || $totalWeight > 1000000) spinRespond(503, ['ok' => false, 'message' => 'Wheel rewards are not configured correctly.']);
    $pick = random_int(1, $totalWeight);
    $winnerIndex = 0;
    foreach ($prizes as $index => $prize) {
        $pick -= (int) $prize['weight'];
        if ($pick <= 0) { $winnerIndex = $index; break; }
    }
    $winner = $prizes[$winnerIndex];
    $cartHash = hash('sha256', json_encode(['customer' => $customerName, 'cart' => $cart], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $recordSpin = $pdo->prepare('INSERT INTO wheel_spins (order_token, customer_name, prize_id, prize_label, cart_hash) VALUES (?, ?, ?, ?, ?)');
    try {
        $recordSpin->execute([$orderToken, $customerName, (int) $winner['id'], (string) $winner['label'], $cartHash]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) spinRespond(409, ['ok' => false, 'message' => 'This basket has already used its spin. Start a new order to spin again.']);
        throw $exception;
    }

    $discountToken = bin2hex(random_bytes(32));

    $grants = $_SESSION['_wheel_grants'] ?? [];
    foreach ($grants as $key => $grant) if ((int) ($grant['expires'] ?? 0) < time()) unset($grants[$key]);
    $grants[$discountToken] = [
        'order_token' => $orderToken,
        'cart_hash' => $cartHash,
        'prize_id' => (int) $winner['id'],
        'label' => (string) $winner['label'],
        'reward_type' => (string) $winner['reward_type'],
        'discount_percent' => (float) $winner['discount_percent'],
        'free_product_id' => $winner['reward_type'] === 'free_product' ? (int) $winner['free_product_id'] : null,
        'free_product_name' => $winner['reward_type'] === 'free_product' ? (string) $winner['free_product_name'] : '',
        'free_product_unit' => $winner['reward_type'] === 'free_product' ? (string) $winner['free_product_unit'] : '',
        'free_product_price' => $winner['reward_type'] === 'free_product' ? (float) $winner['free_product_price'] : 0,
        'free_product_quantity' => $winner['reward_type'] === 'free_product' ? (int) $winner['free_product_quantity'] : 0,
        'expires' => time() + 900,
    ];
    $_SESSION['_wheel_grants'] = $grants;
    $spins[$orderToken] = time();
    $_SESSION['_wheel_spins'] = $spins;
    spinRespond(200, [
        'ok' => true,
        'discount_token' => $discountToken,
        'winner_index' => $winnerIndex,
        'prize' => ['label' => $winner['label'], 'reward_type' => $winner['reward_type'], 'discount_percent' => (float) $winner['discount_percent'], 'free_product_id' => $winner['free_product_id'] ? (int) $winner['free_product_id'] : null, 'free_product_name' => $winner['free_product_name'] ?? '', 'free_product_unit' => $winner['free_product_unit'] ?? '', 'free_product_quantity' => (int) ($winner['free_product_quantity'] ?? 0), 'color' => $winner['color']],
        'prizes' => array_map(static fn(array $prize): array => ['label' => $prize['label'], 'reward_type' => $prize['reward_type'], 'discount_percent' => (float) $prize['discount_percent'], 'free_product_id' => $prize['free_product_id'] ? (int) $prize['free_product_id'] : null, 'free_product_name' => $prize['free_product_name'] ?? '', 'free_product_quantity' => (int) ($prize['free_product_quantity'] ?? 0), 'color' => $prize['color']], $prizes),
    ]);
} catch (Throwable $exception) {
    error_log('Discount wheel spin failed: ' . $exception->getMessage());
    spinRespond(500, ['ok' => false, 'message' => 'The reward wheel could not spin. Please try again.']);
}
