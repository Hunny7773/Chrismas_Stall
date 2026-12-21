<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/db.php';
requireAdminLogin();
function csvSafe(mixed $value): string
{
    $text = (string) $value;
    if (preg_match('/^[=+@\-\t\r]/', $text)) $text = "'" . $text;
    return $text;
}
$rows = $pdo->query('SELECT o.order_number, o.customer_name, o.subtotal_amount, o.discount_percent, o.discount_amount, o.discount_label, o.total_amount, o.payment_method, o.payment_status, o.created_at, oi.product_name, oi.unit_price, oi.quantity, oi.subtotal, oi.is_free FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id ORDER BY o.created_at DESC, o.id DESC, oi.id');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="girnari-bhajiya-sales-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate');
$output = fopen('php://output', 'wb');
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, ['Order Number', 'Customer', 'Subtotal (INR)', 'Discount Label', 'Discount Percent', 'Discount Amount (INR)', 'Order Total (INR)', 'Product', 'Unit Price (INR)', 'Quantity', 'Line Total (INR)', 'Complimentary', 'Payment Method', 'Payment Status', 'Timestamp (IST)']);
while ($row = $rows->fetch()) {
    fputcsv($output, array_map('csvSafe', [$row['order_number'], $row['customer_name'], $row['subtotal_amount'], $row['discount_label'], $row['discount_percent'], $row['discount_amount'], $row['total_amount'], $row['product_name'] ?? '', $row['unit_price'] ?? '', $row['quantity'] ?? '', $row['subtotal'] ?? '', !empty($row['is_free']) ? 'Yes' : 'No', $row['payment_method'], $row['payment_status'], $row['created_at']]));
}
fclose($output);
exit;
