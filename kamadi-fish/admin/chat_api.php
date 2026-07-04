<?php
/**
 * Admin Chat API
 * PT Kamadi Fish Farm
 */
require_once __DIR__ . '/../includes/functions.php';
startSession();

header('Content-Type: application/json');

if (!isAdminLoggedIn()) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo = getDB();
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$userId = sanitizeInt($_GET['user_id'] ?? $_POST['user_id'] ?? 0);

if (!$userId) {
    echo json_encode(['error' => 'user_id required']);
    exit;
}

// ── GET history ───────────────────────────────────────────────
if ($action === 'history') {
    // Mark customer messages as read
    $pdo->prepare("UPDATE chat_messages SET is_read = 1
                   WHERE user_id = ? AND sender_role = 'customer' AND is_read = 0")
        ->execute([$userId]);

    $stmt = $pdo->prepare("
        SELECT id, sender_role, message, is_read,
               DATE_FORMAT(created_at, '%H:%i') as time,
               DATE_FORMAT(created_at, '%d %b %Y') as date
        FROM chat_messages
        WHERE user_id = ?
        ORDER BY created_at ASC
        LIMIT 200
    ");
    $stmt->execute([$userId]);
    echo json_encode(['messages' => $stmt->fetchAll(), 'status' => 'ok']);
    exit;
}

// ── GET new messages ──────────────────────────────────────────
if ($action === 'get') {
    $since = sanitizeInt($_GET['since'] ?? 0);

    $pdo->prepare("UPDATE chat_messages SET is_read = 1
                   WHERE user_id = ? AND sender_role = 'customer' AND is_read = 0")
        ->execute([$userId]);

    $stmt = $pdo->prepare("
        SELECT id, sender_role, message, is_read,
               DATE_FORMAT(created_at, '%H:%i') as time,
               DATE_FORMAT(created_at, '%d %b %Y') as date
        FROM chat_messages
        WHERE user_id = ? AND id > ?
        ORDER BY created_at ASC
        LIMIT 50
    ");
    $stmt->execute([$userId, $since]);
    echo json_encode(['messages' => $stmt->fetchAll(), 'status' => 'ok']);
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

    // Verify user exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer'");
    $stmt->execute([$userId]);
    if (!$stmt->fetch()) {
        echo json_encode(['error' => 'User tidak ditemukan']);
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO chat_messages (user_id, sender_role, message)
        VALUES (?, 'admin', ?)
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

// ── Unread count (all customers) ─────────────────────────────
if ($action === 'unread_total') {
    $stmt = $pdo->query("
        SELECT COUNT(*) FROM chat_messages
        WHERE sender_role = 'customer' AND is_read = 0
    ");
    echo json_encode(['count' => (int)$stmt->fetchColumn()]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
