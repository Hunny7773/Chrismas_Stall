<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['ok' => false, 'message' => 'Use POST to save an order.']);
}
$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload) || !verifyCsrf($payload['csrf'] ?? null)) {
    respond(419, ['ok' => false, 'message' => 'Your session token expired. Refresh the page and try again.']);
}
$token = (string) ($payload['request_token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    respond(422, ['ok' => false, 'message' => 'Invalid order token. Refresh the page and try again.']);
}

try {
    $existing = $pdo->prepare('SELECT id, order_number, subtotal_amount, discount_percent, discount_amount, discount_label, total_amount, payment_method, payment_status, customer_name, customer_type, created_at FROM orders WHERE request_token = ?');
    $existing->execute([$token]);
    if ($order = $existing->fetch()) {
        $itemsQuery = $pdo->prepare('SELECT product_name, unit_price, quantity, subtotal, is_free FROM order_items WHERE order_id = ? ORDER BY id');
        $itemsQuery->execute([$order['id']]);
        respond(200, ['ok' => true, 'duplicate' => true, 'order' => $order, 'items' => $itemsQuery->fetchAll()]);
    }

    $method = $payload['payment_method'] ?? '';
    $status = $payload['payment_status'] ?? '';
    if (!in_array($method, ['Cash', 'UPI'], true) || !in_array($status, ['Paid', 'Pending'], true) || ($method === 'Cash' && $status !== 'Paid')) {
        respond(422, ['ok' => false, 'message' => 'Invalid payment selection.']);
    }
    $customerName = trim((string) ($payload['customer_name'] ?? ''));
    if ($customerName === '') {
        respond(422, ['ok' => false, 'message' => 'Enter the customer name to save this order.']);
    }
    $customerName = mb_substr($customerName, 0, 100);
    $customerType = 'Employee';
    $rawItems = $payload['items'] ?? null;
    if (!is_array($rawItems) || count($rawItems) < 1 || count($rawItems) > 100) {
        respond(422, ['ok' => false, 'message' => 'Add at least one product to the order.']);
    }

    $requested = [];
    foreach ($rawItems as $item) {
        $id = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !$quantity || $quantity < 1 || $quantity > 999) {
            respond(422, ['ok' => false, 'message' => 'One or more product quantities are invalid.']);
        }
        $requested[$id] = ($requested[$id] ?? 0) + $quantity;
        if ($requested[$id] > 999) {
            respond(422, ['ok' => false, 'message' => 'Product quantity is too large.']);
        }
    }
    ksort($requested, SORT_NUMERIC);

    $ids = array_keys($requested);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $productQuery = $pdo->prepare("SELECT id, name, price, unit FROM products WHERE is_active = 1 AND id IN ({$placeholders})");
    $productQuery->execute($ids);
    $products = [];
    foreach ($productQuery->fetchAll() as $product) {
        $products[(int) $product['id']] = $product;
    }
    if (count($products) !== count($requested)) {
        respond(422, ['ok' => false, 'message' => 'A selected product is no longer available. Refresh the menu and try again.']);
    }

    $totalCents = 0;
    $lineItems = [];
    foreach ($requested as $id => $quantity) {
        $product = $products[$id];
        $priceCents = (int) round((float) $product['price'] * 100);
        $subtotalCents = $priceCents * $quantity;
        $totalCents += $subtotalCents;
        $lineItems[] = ['product' => $product, 'quantity' => $quantity, 'subtotal' => $subtotalCents / 100];
    }
    if ($totalCents <= 0 || $totalCents > 9999999999) {
        respond(422, ['ok' => false, 'message' => 'The calculated order total is invalid.']);
    }

    $discountPercent = 0.0;
    $discountLabel = '';
    $freeReward = null;
    $discountToken = trim((string) ($payload['discount_token'] ?? ''));
    if ($discountToken !== '') {
        $grant = $_SESSION['_wheel_grants'][$discountToken] ?? null;
        $cart = [];
        foreach ($requested as $id => $quantity) {
            $cart[] = [(int) $id, (int) $quantity, (int) round((float) $products[$id]['price'] * 100)];
        }
        $cartHash = hash('sha256', json_encode(['customer' => $customerName, 'cart' => $cart], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (!is_array($grant) || (int) ($grant['expires'] ?? 0) < time() || ($grant['order_token'] ?? '') !== $token || !hash_equals((string) ($grant['cart_hash'] ?? ''), $cartHash)) {
            respond(422, ['ok' => false, 'message' => 'This reward no longer matches the order. Update the basket and spin again.']);
        }
        if (($grant['reward_type'] ?? 'discount') === 'free_product') {
            $freeProductId = filter_var($grant['free_product_id'] ?? null, FILTER_VALIDATE_INT);
            $freeQuantity = filter_var($grant['free_product_quantity'] ?? null, FILTER_VALIDATE_INT);
            $freeQuery = $pdo->prepare('SELECT id, name, unit, price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
            $freeQuery->execute([$freeProductId]);
            $freeProduct = $freeQuery->fetch();
            if (!$freeProduct || !$freeQuantity || $freeQuantity < 1 || $freeQuantity > 99) {
                respond(422, ['ok' => false, 'message' => 'The free reward item is no longer available. Please contact the administrator.']);
            }
            $freeValueCents = (int) round((float) $freeProduct['price'] * 100) * $freeQuantity;
            if ($freeValueCents > $totalCents) respond(422, ['ok' => false, 'message' => 'This basket total is too low for the free-item reward.']);
            $freeReward = ['product' => $freeProduct, 'quantity' => $freeQuantity, 'value_cents' => $freeValueCents];
            $discountLabel = 'Free ' . $freeQuantity . ' × ' . $freeProduct['name'];
        } elseif (($grant['reward_type'] ?? 'discount') === 'discount') {
            $discountPercent = (float) $grant['discount_percent'];
            $discountLabel = (string) $grant['label'];
        } else {
            $discountLabel = (string) $grant['label'];
        }
    }
    $discountCents = $freeReward
        ? $freeReward['value_cents']
        : (int) round($totalCents * $discountPercent / 100);
    $discountCents = min($totalCents, max(0, $discountCents));
    $payableCents = $totalCents - $discountCents;

    $pdo->beginTransaction();
    $temporaryNumber = 'TMP-' . strtoupper(bin2hex(random_bytes(10)));
    $insert = $pdo->prepare('INSERT INTO orders (order_number, request_token, customer_name, customer_type, subtotal_amount, discount_percent, discount_amount, discount_label, total_amount, payment_method, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insert->execute([$temporaryNumber, $token, $customerName, $customerType, number_format($totalCents / 100, 2, '.', ''), number_format($discountPercent, 2, '.', ''), number_format($discountCents / 100, 2, '.', ''), $discountLabel, number_format($payableCents / 100, 2, '.', ''), $method, $status]);
    $orderId = (int) $pdo->lastInsertId();
    $orderNumber = 'XMAS-' . str_pad((string) $orderId, 3, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute([$orderNumber, $orderId]);
    $insertItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity, subtotal, is_free) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($lineItems as $line) {
        $product = $line['product'];
        $insertItem->execute([$orderId, $product['id'], $product['name'], $product['price'], $line['quantity'], number_format($line['subtotal'], 2, '.', ''), 0]);
    }
    if ($freeReward) {
        $product = $freeReward['product'];
        $lineItems[] = ['product' => $product, 'quantity' => $freeReward['quantity'], 'subtotal' => 0, 'is_free' => true];
        $insertItem->execute([$orderId, $product['id'], $product['name'], $product['price'], $freeReward['quantity'], '0.00', 1]);
    }
    $pdo->commit();
    if ($discountToken !== '') unset($_SESSION['_wheel_grants'][$discountToken]);

    respond(201, [
        'ok' => true,
        'duplicate' => false,
        'order' => ['id' => $orderId, 'order_number' => $orderNumber, 'subtotal_amount' => number_format($totalCents / 100, 2, '.', ''), 'discount_percent' => number_format($discountPercent, 2, '.', ''), 'discount_amount' => number_format($discountCents / 100, 2, '.', ''), 'discount_label' => $discountLabel, 'total_amount' => number_format($payableCents / 100, 2, '.', ''), 'payment_method' => $method, 'payment_status' => $status, 'customer_name' => $customerName, 'customer_type' => $customerType, 'created_at' => date('Y-m-d H:i:s')],
        'items' => array_map(static fn(array $line): array => ['product_name' => $line['product']['name'], 'unit_price' => $line['product']['price'], 'quantity' => $line['quantity'], 'subtotal' => number_format($line['subtotal'], 2, '.', ''), 'is_free' => (bool) ($line['is_free'] ?? false)], $lineItems),
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
        $existing = $pdo->prepare('SELECT id, order_number, subtotal_amount, discount_percent, discount_amount, discount_label, total_amount, payment_method, payment_status, customer_name, customer_type, created_at FROM orders WHERE request_token = ?');
        $existing->execute([$token]);
        if ($order = $existing->fetch()) {
            $itemsQuery = $pdo->prepare('SELECT product_name, unit_price, quantity, subtotal, is_free FROM order_items WHERE order_id = ? ORDER BY id');
            $itemsQuery->execute([$order['id']]);
            respond(200, ['ok' => true, 'duplicate' => true, 'order' => $order, 'items' => $itemsQuery->fetchAll()]);
        }
    }
    error_log('Create order failed: ' . $exception->getMessage());
    respond(500, ['ok' => false, 'message' => 'The order could not be saved. Please try again or contact the administrator.']);
}
