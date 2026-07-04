<?php
/**
 * Database Configuration
 * PT Kamadi Fish Farm
 */

// ── Deteksi otomatis: hosting atau localhost ─────────────────
$isHosting = (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') === false);

if ($isHosting) {
    // ── Konfigurasi Hosting ──────────────────────────────────
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'u394821574_ptkamadi');   // <-- nama DB di hosting
    define('DB_USER',    'u394821574_ptkamadi');   // <-- user DB di hosting
    define('DB_PASS',    '');                       // <-- password DB hosting (isi sesuai)
    define('DB_CHARSET', 'utf8mb4');

    define('SITE_NAME',  'PT Kamadi Fish Farm');
    define('SITE_URL',   'https://ptkamadifishfarm.my.id');
    define('ADMIN_URL',  'https://ptkamadifishfarm.my.id/admin');
} else {
    // ── Konfigurasi Localhost ────────────────────────────────
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'kamadi_fish');
    define('DB_USER',    'root');
    define('DB_PASS',    '');
    define('DB_CHARSET', 'utf8mb4');

    define('SITE_NAME',  'PT Kamadi Fish Farm');
    define('SITE_URL',   'http://localhost/kamadi-fish');
    define('ADMIN_URL',  'http://localhost/kamadi-fish/admin');
}

define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('UPLOAD_URL',  SITE_URL . '/uploads/');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die('<div style="font-family:sans-serif;padding:20px;background:#fee;border:1px solid #f00;margin:20px;">
                <h3>Database Connection Error</h3>
                <p>Tidak dapat terhubung ke database.</p>
                <small>' . htmlspecialchars($e->getMessage()) . '</small>
            </div>');
        }
    }
    return $pdo;
}
