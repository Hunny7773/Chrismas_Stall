<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
requireAdminLogin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['_csrf'] ?? null)) { flash('danger', 'Security token expired. Please retry.'); header('Location: ' . APP_URL . '/admin/dashboard.php'); exit; }
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if ($orderId && $action === 'paid') {
        $update = $pdo->prepare("UPDATE orders SET payment_status = 'Paid' WHERE id = ? AND payment_status = 'Pending'");
        $update->execute([$orderId]);
        flash($update->rowCount() ? 'success' : 'warning', $update->rowCount() ? 'Order marked as paid.' : 'That order is no longer pending.');
    } elseif ($orderId && $action === 'cancel') {
        $update = $pdo->prepare("UPDATE orders SET payment_status = 'Cancelled' WHERE id = ? AND payment_status <> 'Cancelled'");
        $update->execute([$orderId]);
        flash($update->rowCount() ? 'success' : 'warning', $update->rowCount() ? 'Order cancelled.' : 'That order is already cancelled.');
    }
    header('Location: ' . APP_URL . '/admin/dashboard.php?' . http_build_query(array_intersect_key($_GET, array_flip(['q','method','status'])))); exit;
}
$q = trim((string) ($_GET['q'] ?? ''));
$method = in_array($_GET['method'] ?? '', ['Cash', 'UPI'], true) ? $_GET['method'] : '';
$status = in_array($_GET['status'] ?? '', ['Paid', 'Pending', 'Cancelled'], true) ? $_GET['status'] : '';
$where = [];$params = [];
if ($q !== '') { $where[] = '(o.order_number LIKE ? OR o.customer_name LIKE ?)'; $params[] = '%' . $q . '%'; $params[] = '%' . $q . '%'; }
if ($method !== '') { $where[] = 'o.payment_method = ?'; $params[] = $method; }
if ($status !== '') { $where[] = 'o.payment_status = ?'; $params[] = $status; }
$sql = 'SELECT o.* FROM orders o' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY o.created_at DESC, o.id DESC LIMIT 300';
$stmt = $pdo->prepare($sql);$stmt->execute($params);$orders = $stmt->fetchAll();
$itemMap = [];
if ($orders) {
    $ids = array_column($orders, 'id');$marks = implode(',', array_fill(0, count($ids), '?'));
    $items = $pdo->prepare("SELECT order_id, product_name, unit_price, quantity, subtotal, is_free FROM order_items WHERE order_id IN ({$marks}) ORDER BY id");$items->execute($ids);
    foreach ($items as $item) $itemMap[$item['order_id']][] = $item;
}
$paidRevenue = (float) $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE payment_status = 'Paid'")->fetchColumn();
$totalOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status IN ('Paid','Pending')")->fetchColumn();
$cash = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS amount FROM orders WHERE payment_status='Paid' AND payment_method='Cash'")->fetch();
$upi = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS amount FROM orders WHERE payment_status='Paid' AND payment_method='UPI'")->fetch();
$pending = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS amount FROM orders WHERE payment_status='Pending'")->fetch();
$today = $pdo->query("SELECT COUNT(*) AS order_count, COALESCE(SUM(CASE WHEN payment_status = 'Paid' THEN total_amount ELSE 0 END), 0) AS revenue FROM orders WHERE created_at >= CURDATE() AND payment_status <> 'Cancelled'")->fetch();
$sold = $pdo->query("SELECT oi.product_name, p.unit, SUM(oi.quantity) AS quantity FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id WHERE o.payment_status='Paid' GROUP BY oi.product_id, oi.product_name, p.unit ORDER BY oi.product_name")->fetchAll();
$pageTitle = 'Dashboard'; require __DIR__ . '/includes/layout_header.php';
function rupees(mixed $value): string { return '₹' . number_format((float) $value, 2); }
?>
<section class="dashboard-welcome">
    <div class="welcome-copy"><span class="welcome-sparkle"><i class="bi bi-stars"></i></span><p class="eyebrow">Your stall at a glance</p><h2>Good to see you, <?= e($adminName ?? ($_SESSION['admin_username'] ?? 'Admin')) ?>.</h2><p>Here’s what’s happening at your counter today.</p><span class="welcome-date"><i class="bi bi-calendar3"></i><?= e(date('l, d F Y')) ?></span></div>
    <div class="today-summary"><span class="today-summary-label">TODAY’S PAID SALES</span><strong><?= rupees($today['revenue']) ?></strong><span><i class="bi bi-receipt"></i><?= number_format((int)$today['order_count']) ?> active orders today</span></div>
    <div class="welcome-actions"><a href="<?= e(APP_URL) ?>/admin/products.php"><i class="bi bi-plus-lg"></i>Manage menu</a><a href="<?= e(APP_URL) ?>/admin/sales_report.php"><i class="bi bi-arrow-up-right"></i>View reports</a></div>
</section>
<div class="kpi-grid">
<div class="kpi-card"><span class="kpi-icon kpi-green"><i class="bi bi-currency-rupee"></i></span><span class="kpi-label">Paid revenue</span><strong><?= rupees($paidRevenue) ?></strong><small>Confirmed payments only</small></div>
<div class="kpi-card"><span class="kpi-icon kpi-blue"><i class="bi bi-receipt"></i></span><span class="kpi-label">Orders</span><strong><?= number_format($totalOrders) ?></strong><small>Paid + pending</small></div>
<div class="kpi-card"><span class="kpi-icon kpi-green"><i class="bi bi-cash-stack"></i></span><span class="kpi-label">Historical cash</span><strong><?= rupees($cash['amount']) ?></strong><small><?= number_format((int)$cash['cnt']) ?> paid orders</small></div>
<div class="kpi-card"><span class="kpi-icon kpi-indigo"><i class="bi bi-phone"></i></span><span class="kpi-label">UPI collection</span><strong><?= rupees($upi['amount']) ?></strong><small><?= number_format((int)$upi['cnt']) ?> paid orders</small></div>
<div class="kpi-card"><span class="kpi-icon kpi-amber"><i class="bi bi-hourglass-split"></i></span><span class="kpi-label">Pending payments</span><strong><?= number_format((int)$pending['cnt']) ?></strong><small><?= rupees($pending['amount']) ?> to collect</small></div>
</div>
<section class="admin-section"><div class="section-title-row"><div><p class="eyebrow">Confirmed sales</p><h2>Items sold</h2></div><span class="muted-caption">Paid orders only</span></div><div class="sold-strip"><?php if ($sold): foreach ($sold as $item): ?><div class="sold-pill"><i class="bi bi-check2-circle"></i><strong><?= e($item['product_name']) ?></strong><span><?= number_format((int)$item['quantity']) ?> <?= e($item['unit']) ?></span></div><?php endforeach; else: ?><div class="empty-state compact"><i class="bi bi-basket"></i><span>No paid items yet.</span></div><?php endif; ?></div></section>
<section class="admin-section orders-section"><div class="section-title-row"><div><p class="eyebrow">Live activity</p><h2>Orders</h2></div><span class="muted-caption">Latest 300</span></div><form class="filter-bar" method="get"><div class="search-field"><i class="bi bi-search"></i><input name="q" value="<?= e($q) ?>" placeholder="Search order or customer"></div><select class="form-select" name="method"><option value="">All payments</option><option value="Cash" <?= $method==='Cash'?'selected':'' ?>>Historical cash</option><option <?= $method==='UPI'?'selected':'' ?>>UPI</option></select><select class="form-select" name="status"><option value="">All statuses</option><?php foreach(['Paid','Pending','Cancelled'] as $s): ?><option <?= $status===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select><button class="btn btn-pine" type="submit">Filter</button><?php if ($q || $method || $status): ?><a class="btn btn-light" href="<?= e(APP_URL) ?>/admin/dashboard.php">Reset</a><?php endif; ?></form>
<div class="table-responsive"><table class="table admin-table align-middle"><thead><tr><th>Order</th><th>Customer</th><th>Items summary</th><th>Total</th><th>Method</th><th>Status</th><th>Date / time</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($orders as $order): $lines = $itemMap[$order['id']] ?? []; $summary = implode(', ', array_map(static fn($item) => (int)$item['quantity'] . '× ' . $item['product_name'] . ((int)$item['is_free'] ? ' (free)' : ''), $lines)); ?>
<tr><td><strong class="order-ref"><?= e($order['order_number']) ?></strong></td><td><?= e($order['customer_name']) ?><small class="table-subline">Customer</small></td><td class="items-summary"><?= e($summary ?: '—') ?></td><td class="money-cell"><?= rupees($order['total_amount']) ?><?php if ((float)$order['discount_amount'] > 0): ?><small class="table-subline order-discount-note"><i class="bi bi-stars"></i> <?= e($order['discount_label']) ?> · −<?= rupees($order['discount_amount']) ?></small><?php endif; ?></td><td><span class="badge-soft <?= $order['payment_method']==='Cash'?'badge-cash':'badge-upi' ?>"><?= $order['payment_method'] === 'Cash' ? 'Cash (historical)' : e($order['payment_method']) ?></span></td><td><span class="badge-soft badge-<?= strtolower($order['payment_status']) ?>"><?= e($order['payment_status']) ?></span></td><td><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></td><td><div class="table-actions"><button class="icon-action" type="button" data-bs-toggle="modal" data-bs-target="#details-<?= (int)$order['id'] ?>" aria-label="View details"><i class="bi bi-eye"></i></button><?php if ($order['payment_status']==='Pending'): ?><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><input type="hidden" name="action" value="paid"><button class="icon-action action-paid" type="submit" title="Mark paid"><i class="bi bi-check2"></i></button></form><?php endif; ?><?php if ($order['payment_status']!=='Cancelled'): ?><form method="post" data-confirm="Cancel order <?= e($order['order_number']) ?>? This removes it from paid revenue."><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><input type="hidden" name="action" value="cancel"><button class="icon-action action-cancel" type="submit" title="Cancel order"><i class="bi bi-x-lg"></i></button></form><?php endif; ?></div></td></tr>
<?php endforeach; if (!$orders): ?><tr><td colspan="8"><div class="empty-state"><i class="bi bi-receipt"></i><strong>No orders found</strong><span>Try changing the filters or take the first order at the POS.</span></div></td></tr><?php endif; ?></tbody></table></div></section>
<?php foreach ($orders as $order): ?><div class="modal fade" id="details-<?= (int)$order['id'] ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><div><p class="eyebrow mb-1">Order receipt</p><h2 class="modal-title"><?= e($order['order_number']) ?></h2></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><div class="receipt-meta"><span><?= e($order['customer_name']) ?></span><span><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span></div><?php foreach ($itemMap[$order['id']] ?? [] as $item): ?><div class="receipt-line"><span><?= (int)$item['quantity'] ?> × <?= e($item['product_name']) ?><?php if ((int)$item['is_free']): ?><small class="text-success"> (Complimentary wheel reward)</small><?php else: ?><small><?= rupees($item['unit_price']) ?> each</small><?php endif; ?></span><strong><?php if ((int)$item['is_free']): ?>FREE<?php else: ?><?= rupees($item['subtotal']) ?><?php endif; ?></strong></div><?php endforeach; ?><?php if ((float)$order['discount_amount'] > 0): ?><div class="receipt-line receipt-discount"><span><?= e($order['discount_label'] ?: number_format((float)$order['discount_percent'], 2) . '% discount') ?></span><strong>−<?= rupees($order['discount_amount']) ?></strong></div><?php endif; ?><div class="receipt-total"><span>Total</span><strong><?= rupees($order['total_amount']) ?></strong></div><div class="receipt-badges"><span class="badge-soft <?= $order['payment_method']==='Cash'?'badge-cash':'badge-upi' ?>"><?= $order['payment_method'] === 'Cash' ? 'Cash (historical)' : e($order['payment_method']) ?></span><span class="badge-soft badge-<?= strtolower($order['payment_status']) ?>"><?= e($order['payment_status']) ?></span></div></div></div></div></div><?php endforeach; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
