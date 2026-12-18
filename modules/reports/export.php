<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
if (!can('*') && !can('reports.inventory')) {
    requirePermission('*');
}

$pdo = getDB();
$type = ($_GET['type'] ?? 'sales') === 'inventory' ? 'inventory' : 'sales';
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate   = $_GET['end_date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate = date('Y-m-d');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="mamas_jewelry_' . $type . '_' . date('Ymd') . '.csv"');

$out = fopen('php://output', 'w');

if ($type === 'inventory') {
    fputcsv($out, ['Product Code', 'Name', 'Material', 'Karat', 'Weight (g)', 'Price (GHS)', 'Quantity', 'Min Stock']);
    $rows = $pdo->query("SELECT product_code, name, material, karat, weight_grams, price, quantity, min_stock_level FROM products WHERE status = 'active' ORDER BY product_code")->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, $r);
    }
} else {
    fputcsv($out, ['Receipt Number', 'Customer', 'Subtotal (GHS)', 'Discount (GHS)', 'Total (GHS)', 'Status', 'Sale Date']);
    $stmt = $pdo->prepare(
        "SELECT s.receipt_number, c.full_name, s.subtotal, s.discount_amount, s.total_amount, s.payment_status, s.sale_date
         FROM sales s INNER JOIN customers c ON c.id = s.customer_id
         WHERE DATE(s.sale_date) BETWEEN ? AND ?
         ORDER BY s.sale_date DESC"
    );
    $stmt->execute([$startDate, $endDate]);
    foreach ($stmt->fetchAll() as $r) {
        fputcsv($out, $r);
    }
}

fclose($out);
exit;
