<?php
/**
 * Notifikasi API untuk Admin Topbar
 * Mengembalikan daftar notifikasi aktif dalam format JSON
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
startSession();
requireAdmin();

header('Content-Type: application/json');

$pdo   = getDB();
$notifs = [];

// ── 1. Bukti pembayaran menunggu verifikasi ──────────────
$stmt = $pdo->query("
    SELECT o.order_number, o.total, o.updated_at, u.name AS customer
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.payment_status = 'uploaded'
    ORDER BY o.updated_at DESC
    LIMIT 10
");
foreach ($stmt->fetchAll() as $row) {
    $notifs[] = [
        'type'    => 'payment',
        'title'   => 'Bukti Bayar — ' . $row['customer'],
        'message' => 'Order #' . $row['order_number'] . ' · ' . 'Rp ' . number_format($row['total'], 0, ',', '.'),
        'url'     => ADMIN_URL . '/verify_payment.php?order_id=' . urlencode($row['order_number']),
        'time'    => $row['updated_at'],
    ];
}

// ── 2. Pesanan baru (pending, belum diproses) ────────────
$stmt = $pdo->query("
    SELECT o.order_number, o.total, o.created_at, u.name AS customer
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.order_status = 'pending'
      AND o.payment_status != 'cancelled'
    ORDER BY o.created_at DESC
    LIMIT 5
");
foreach ($stmt->fetchAll() as $row) {
    $notifs[] = [
        'type'    => 'order',
        'title'   => 'Pesanan Baru — ' . $row['customer'],
        'message' => 'Order #' . $row['order_number'] . ' · ' . 'Rp ' . number_format($row['total'], 0, ',', '.'),
        'url'     => ADMIN_URL . '/orders.php?status=pending',
        'time'    => $row['created_at'],
    ];
}

// ── 3. Pesanan dibatalkan customer (belum dilihat / baru) ─
$stmt = $pdo->query("
    SELECT o.order_number, o.total, o.updated_at, u.name AS customer
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.order_status  = 'cancelled'
      AND o.payment_status = 'cancelled'
      AND o.updated_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ORDER BY o.updated_at DESC
    LIMIT 5
");
foreach ($stmt->fetchAll() as $row) {
    $notifs[] = [
        'type'    => 'cancelled',
        'title'   => 'Dibatalkan — ' . $row['customer'],
        'message' => 'Order #' . $row['order_number'] . ' dibatalkan customer',
        'url'     => ADMIN_URL . '/orders.php?status=cancelled',
        'time'    => $row['updated_at'],
    ];
}

// ── 4. Chat belum dibalas ────────────────────────────────
$stmt = $pdo->query("
    SELECT u.name AS customer, m.created_at, m.user_id
    FROM chat_messages m
    JOIN users u ON m.user_id = u.id
    WHERE m.sender_role = 'customer'
      AND m.user_id NOT IN (
          SELECT DISTINCT user_id FROM chat_messages
          WHERE sender_role = 'admin'
            AND created_at > (
                SELECT MAX(created_at) FROM chat_messages cm2
                WHERE cm2.user_id = chat_messages.user_id
                  AND cm2.sender_role = 'customer'
            )
      )
    GROUP BY m.user_id
    ORDER BY m.created_at DESC
    LIMIT 5
");
foreach ($stmt->fetchAll() as $row) {
    $notifs[] = [
        'type'    => 'chat',
        'title'   => 'Chat Belum Dibalas',
        'message' => $row['customer'] . ' menunggu balasan',
        'url'     => ADMIN_URL . '/chat.php',
        'time'    => $row['created_at'],
    ];
}

// Urutkan semua notif berdasarkan waktu terbaru
usort($notifs, fn($a, $b) => strtotime($b['time']) - strtotime($a['time']));

echo json_encode(array_values($notifs));
