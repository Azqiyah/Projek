<?php
/**
 * Redirect ke halaman upload bukti pembayaran
 * PT Kamadi Fish Farm
 */
require_once __DIR__ . '/includes/functions.php';
startSession();
requireLogin();

$orderNumber = trim($_GET['order'] ?? '');
if (empty($orderNumber)) {
    header('Location: ' . SITE_URL . '/order_status.php');
    exit;
}

header('Location: ' . SITE_URL . '/upload_payment.php?order=' . urlencode($orderNumber));
exit;
