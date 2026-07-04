# PT Kamadi Fish Farm - E-Commerce Ikan Nila

Aplikasi e-commerce penjualan ikan nila berbasis web menggunakan PHP 8 dan Bootstrap 5.

## Persyaratan Sistem

- PHP 8.0 atau lebih baru
- MySQL 5.7 / MariaDB 10.3 atau lebih baru
- Web server: Apache / Nginx / XAMPP / Laragon
- Ekstensi PHP: PDO, PDO_MySQL, GD (opsional, untuk gambar)

## Instalasi

### 1. Setup Database

```sql
-- Buka phpMyAdmin atau MySQL CLI
-- Import file database.sql
mysql -u root -p < database.sql
```

Atau buka phpMyAdmin → Import → pilih file `database.sql`

### 2. Konfigurasi Database

Edit file `config/database.php`:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'kamadi_fish');
define('DB_USER', 'root');       // sesuaikan username MySQL
define('DB_PASS', '');           // sesuaikan password MySQL
define('SITE_URL', 'http://localhost/kamadi-fish');
define('ADMIN_URL', 'http://localhost/kamadi-fish/admin');
```

### 3. Permissions Upload

Pastikan folder `uploads/` dapat ditulis:

```bash
chmod 755 uploads/
chmod 755 uploads/products/
chmod 755 uploads/payments/
```

### 4. Akses Aplikasi

- **Toko:** http://localhost/kamadi-fish/
- **Admin:** http://localhost/kamadi-fish/admin/

## Akun Default

### Admin
- Email: `admin@kamadi.com`
- Password: `admin123`

### Pelanggan Demo
- Email: `budi@email.com`
- Password: `customer123`

## Fitur

### Pelanggan
- ✅ Registrasi & Login
- ✅ Lihat produk dengan filter kategori & pencarian
- ✅ Detail produk
- ✅ Keranjang belanja (tambah, update qty, hapus)
- ✅ Checkout dengan form pengiriman
- ✅ Pembayaran QRIS & Transfer Bank
- ✅ Upload bukti pembayaran
- ✅ Cek status pesanan

### Admin
- ✅ Dashboard dengan statistik & grafik
- ✅ Kelola produk (tambah, edit, hapus, foto)
- ✅ Kelola stok dengan log perubahan
- ✅ Kelola pesanan dengan update status
- ✅ Verifikasi pembayaran (approve/reject)
- ✅ Kelola pelanggan
- ✅ Laporan penjualan dengan grafik

## Struktur Database

| Tabel | Keterangan |
|-------|-----------|
| users | Admin & pelanggan |
| categories | Kategori produk |
| products | Data produk |
| stock_logs | Log perubahan stok |
| cart | Keranjang belanja |
| orders | Data pesanan |
| order_items | Item dalam pesanan |
| payments | Data pembayaran |

## Teknologi

- **Backend:** PHP 8, PDO (prepared statements)
- **Frontend:** Bootstrap 5.3, Font Awesome 6
- **Database:** MySQL
- **Charts:** Chart.js 4
- **Security:** CSRF protection, password_hash(), input sanitization

## Keamanan

- Password di-hash dengan `password_hash()` (BCRYPT)
- Semua query menggunakan PDO prepared statements (anti SQL injection)
- CSRF token pada semua form
- Input sanitization dengan `htmlspecialchars()`
- Upload file divalidasi (tipe & ukuran)
- Direktori uploads dilindungi dari eksekusi PHP
