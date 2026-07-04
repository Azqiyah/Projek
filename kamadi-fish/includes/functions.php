<?php
/**
 * Helper Functions
 * PT Kamadi Fish Farm
 */

require_once __DIR__ . '/../config/database.php';

// ============================================
// Session Management
// ============================================

function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function isLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']) && $_SESSION['role'] === 'customer';
}

function isAdminLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']) && $_SESSION['role'] === 'admin';
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . SITE_URL . '/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

function requireAdmin(): void {
    if (!isAdminLoggedIn()) {
        header('Location: ' . ADMIN_URL . '/login.php');
        exit;
    }
}

function getCurrentUser(): ?array {
    startSession();
    if (!isset($_SESSION['user_id'])) return null;
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT id, name, email, phone, address, avatar, role FROM users WHERE id = ? AND is_active = 1");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

function getUserAvatarUrl(?string $avatar): string {
    if ($avatar && file_exists(UPLOAD_PATH . 'avatars/' . $avatar)) {
        return UPLOAD_URL . 'avatars/' . $avatar;
    }
    return '';
}

// ============================================
// Input Sanitization
// ============================================

function sanitize(string $input): string {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function sanitizeInt(mixed $input): int {
    return (int) filter_var($input, FILTER_SANITIZE_NUMBER_INT);
}

function sanitizeFloat(mixed $input): float {
    return (float) filter_var($input, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
}

// ============================================
// Formatting
// ============================================

function formatRupiah(float $amount): string {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function formatDate(string $date, string $format = 'd M Y'): string {
    $months = [
        '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
        '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
        '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des'
    ];
    $d = date('d', strtotime($date));
    $m = date('m', strtotime($date));
    $y = date('Y', strtotime($date));
    return $d . ' ' . ($months[$m] ?? $m) . ' ' . $y;
}

function formatDateTime(string $date): string {
    return formatDate($date) . ' ' . date('H:i', strtotime($date));
}

function generateOrderNumber(): string {
    return 'KMD-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
}

function createSlug(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-');
}

// ============================================
// Flash Messages
// ============================================

function setFlash(string $type, string $message): void {
    startSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    startSession();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function showFlash(): string {
    $flash = getFlash();
    if (!$flash) return '';
    $icons = ['success' => 'check-circle', 'danger' => 'exclamation-circle', 'warning' => 'exclamation-triangle', 'info' => 'info-circle'];
    $icon = $icons[$flash['type']] ?? 'info-circle';
    return '<div class="alert alert-' . $flash['type'] . ' alert-dismissible fade show" role="alert">
        <i class="fas fa-' . $icon . ' me-2"></i>' . sanitize($flash['message']) . '
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>';
}

// ============================================
// Cart Functions
// ============================================

function getCartCount(int $userId): int {
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM cart WHERE user_id = ?");
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function getCartItems(int $userId): array {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT c.id, c.quantity, p.id as product_id, p.name, p.price, p.stock, p.unit, p.image,
               (c.quantity * p.price) as subtotal
        FROM cart c
        JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ? AND p.is_active = 1
        ORDER BY c.created_at DESC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function getCartTotal(int $userId): float {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(c.quantity * p.price), 0)
        FROM cart c
        JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ?
    ");
    $stmt->execute([$userId]);
    return (float) $stmt->fetchColumn();
}

function addToCart(int $userId, int $productId, int $qty = 1): bool {
    $pdo = getDB();
    // Cek stok
    $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ? AND is_active = 1");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) return false;

    // Cek item di cart
    $stmt = $pdo->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?");
    $stmt->execute([$userId, $productId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $newQty = $existing['quantity'] + $qty;
        if ($newQty > $product['stock']) $newQty = $product['stock'];
        $stmt = $pdo->prepare("UPDATE cart SET quantity = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newQty, $existing['id']]);
    } else {
        $qty = min($qty, $product['stock']);
        $stmt = $pdo->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
        $stmt->execute([$userId, $productId, $qty]);
    }
    return true;
}

// ============================================
// Product Functions
// ============================================

function getProducts(int $limit = 0, int $offset = 0, ?int $categoryId = null, string $search = ''): array {
    $pdo = getDB();
    $where = ["p.is_active = 1"];
    $params = [];

    if ($categoryId) {
        $where[] = "p.category_id = ?";
        $params[] = $categoryId;
    }
    if ($search) {
        $where[] = "p.name LIKE ?";
        $params[] = "%$search%";
    }

    $whereStr = implode(' AND ', $where);
    $limitStr = $limit > 0 ? "LIMIT $limit OFFSET $offset" : '';

    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE $whereStr
        ORDER BY p.created_at DESC
        $limitStr
    ");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getProductBySlug(string $slug): ?array {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.slug = ? AND p.is_active = 1
    ");
    $stmt->execute([$slug]);
    return $stmt->fetch() ?: null;
}

function getProductById(int $id): ?array {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.id = ?
    ");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function getProductImageUrl(?string $image): string {
    if ($image && file_exists(UPLOAD_PATH . 'products/' . $image)) {
        return UPLOAD_URL . 'products/' . $image;
    }
    return SITE_URL . '/assets/images/no-image.svg';
}

// ============================================
// Order Status Labels
// ============================================

function getOrderStatusBadge(string $status): string {
    $map = [
        'pending'    => ['warning', 'Menunggu'],
        'processing' => ['info', 'Diproses'],
        'ready'      => ['primary', 'Siap Diambil'],
        'delivered'  => ['success', 'Selesai'],
        'cancelled'  => ['danger', 'Dibatalkan'],
    ];
    $s = $map[$status] ?? ['secondary', $status];
    return '<span class="badge bg-' . $s[0] . '">' . $s[1] . '</span>';
}

function getPaymentStatusBadge(string $status): string {
    $map = [
        'pending'   => ['warning', 'Belum Bayar'],
        'uploaded'  => ['info', 'Bukti Dikirim'],
        'verified'  => ['success', 'Terverifikasi'],
        'rejected'  => ['danger', 'Ditolak'],
        'cancelled' => ['secondary', 'Dibatalkan'],
    ];
    $s = $map[$status] ?? ['secondary', $status];
    return '<span class="badge bg-' . $s[0] . '">' . $s[1] . '</span>';
}

// ============================================
// File Upload
// ============================================

function uploadImage(array $file, string $folder = 'products'): string|false {
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize = 5 * 1024 * 1024; // 5MB

    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    if (!in_array($file['type'], $allowedTypes)) return false;
    if ($file['size'] > $maxSize) return false;

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid() . '_' . time() . '.' . strtolower($ext);
    $uploadDir = UPLOAD_PATH . $folder . '/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        return $filename;
    }
    return false;
}

// ============================================
// CSRF Protection
// ============================================

function generateCsrfToken(): string {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(string $token): bool {
    startSession();
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . generateCsrfToken() . '">';
}
