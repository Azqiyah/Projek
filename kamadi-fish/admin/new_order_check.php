<?php
/**
 * Cek pesanan baru sejak ID tertentu — untuk real-time notifikasi dashboard
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
startSession();
requireAdmin();

header('Content-Type: application/json');

$since = (int)($_GET['since'] ?? 0);
$pdo   = getDB();

$stmt = $pdo->prepare("
    SELECT o.id, u.name AS customer
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id > ?
    ORDER BY o.id DESC
    LIMIT 5
");
$stmt->execute([$since]);
$rows = $stmt->fetchAll();

$count    = count($rows);
$latestId = $count > 0 ? (int)$rows[0]['id'] : $since;
$customer = $count > 0 ? $rows[0]['customer'] : '';

echo json_encode([
    'count'     => $count,
    'latest_id' => $latestId,
    'customer'  => $customer,
]);
