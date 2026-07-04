<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/includes/functions.php';
startSession();
$pdo = getDB();

// Test query yang sama seperti index.php
$totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered'")->fetchColumn();
echo "Orders OK: $totalOrders<br>";

$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
echo "Customers OK: $totalCustomers<br>";

$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
echo "Categories OK: " . count($categories) . "<br>";

$products = getProducts(8, 0, null, '');
echo "Products OK: " . count($products) . "<br>";

echo "<br><strong>Semua query OK. Masalah mungkin di header/footer PHP.</strong><br>";

// Test header
ob_start();
$pageTitle = 'Test';
require_once __DIR__ . '/includes/header.php';
$headerOutput = ob_get_clean();
echo "Header OK (" . strlen($headerOutput) . " bytes)<br>";
