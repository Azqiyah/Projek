<?php
/**
 * Chat API - Customer Side
 * PT Kamadi Fish Farm
 */
require_once __DIR__ . '/includes/functions.php';
startSession();

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo = getDB();
$userId = $_SESSION['user_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ── GET messages ──────────────────────────────────────────────
if ($action === 'get') {
    $since = sanitizeInt($_GET['since'] ?? 0);

    // Mark admin messages as read
    $pdo->prepare("UPDATE chat_messages SET is_read = 1
                   WHERE user_id = ? AND sender_role = 'admin' AND is_read = 0")
        ->execute([$userId]);

    $stmt = $pdo->prepare("
        SELECT id, sender_role, message, is_read,
               DATE_FORMAT(created_at, '%H:%i') as time,
               DATE_FORMAT(created_at, '%d %b %Y') as date,
               created_at
        FROM chat_messages
        WHERE user_id = ? AND id > ?
        ORDER BY created_at ASC
        LIMIT 100
    ");
    $stmt->execute([$userId, $since]);
    $messages = $stmt->fetchAll();

    echo json_encode(['messages' => $messages, 'status' => 'ok']);
    exit;
}

// ── GET all messages (initial load) ──────────────────────────
if ($action === 'history') {
    $pdo->prepare("UPDATE chat_messages SET is_read = 1
                   WHERE user_id = ? AND sender_role = 'admin' AND is_read = 0")
        ->execute([$userId]);

    $stmt = $pdo->prepare("
        SELECT id, sender_role, message, is_read,
               DATE_FORMAT(created_at, '%H:%i') as time,
               DATE_FORMAT(created_at, '%d %b %Y') as date
        FROM chat_messages
        WHERE user_id = ?
        ORDER BY created_at ASC
        LIMIT 100
    ");
    $stmt->execute([$userId]);
    $messages = $stmt->fetchAll();

    echo json_encode(['messages' => $messages, 'status' => 'ok']);
    exit;
}

// ── SEND message ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'send') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['error' => 'Token tidak valid']);
        exit;
    }

    $message = trim($_POST['message'] ?? '');
    if (empty($message) || mb_strlen($message) > 1000) {
        echo json_encode(['error' => 'Pesan tidak valid']);
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (user_id, sender_role, message)
        VALUES (?, 'customer', ?)
    ");
    $stmt->execute([$userId, $message]);
    $newId = $pdo->lastInsertId();

    echo json_encode([
        'status' => 'ok',
        'id' => $newId,
        'time' => date('H:i'),
        'date' => date('d M Y')
    ]);
    exit;
}

// ── Unread count ──────────────────────────────────────────────
if ($action === 'unread') {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM chat_messages
        WHERE user_id = ? AND sender_role = 'admin' AND is_read = 0
    ");
    $stmt->execute([$userId]);
    echo json_encode(['count' => (int)$stmt->fetchColumn()]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
