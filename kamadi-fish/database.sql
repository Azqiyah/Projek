-- ============================================
-- Database: kamadi_fish
-- PT Kamadi Fish Farm - E-Commerce Ikan Nila
-- ============================================

CREATE DATABASE IF NOT EXISTS kamadi_fish CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kamadi_fish;

-- ============================================
-- Tabel: categories
-- ============================================
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- Tabel: users (admin & pelanggan)
-- ============================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    avatar VARCHAR(255) DEFAULT NULL,
    role ENUM('admin','customer') DEFAULT 'customer',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- Tabel: products
-- ============================================
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT,
    name VARCHAR(200) NOT NULL,
    slug VARCHAR(200) NOT NULL UNIQUE,
    description TEXT,
    price DECIMAL(12,2) NOT NULL DEFAULT 0,
    stock INT NOT NULL DEFAULT 0,
    unit VARCHAR(20) DEFAULT 'kg',
    weight DECIMAL(8,2) DEFAULT 0,
    image VARCHAR(255),
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================
-- Tabel: stock_logs
-- ============================================
CREATE TABLE IF NOT EXISTS stock_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    type ENUM('in','out','adjustment') NOT NULL,
    quantity INT NOT NULL,
    note TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================
-- Tabel: cart
-- ============================================
CREATE TABLE IF NOT EXISTS cart (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_cart (user_id, product_id)
) ENGINE=InnoDB;

-- ============================================
-- Tabel: orders
-- ============================================
CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(50) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    shipping_name VARCHAR(150) NOT NULL,
    shipping_phone VARCHAR(20),
    shipping_address TEXT NOT NULL,
    shipping_city VARCHAR(100),
    shipping_province VARCHAR(100),
    shipping_postal VARCHAR(10),
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    shipping_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    payment_method ENUM('qris','transfer','cod') DEFAULT 'qris',
    payment_status ENUM('pending','uploaded','verified','rejected') DEFAULT 'pending',
    order_status ENUM('pending','processing','shipped','delivered','cancelled') DEFAULT 'pending',
    shipping_courier VARCHAR(50) DEFAULT 'sicepat REG',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================
-- Tabel: order_items
-- ============================================
CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT,
    product_name VARCHAR(200) NOT NULL,
    product_price DECIMAL(12,2) NOT NULL,
    quantity INT NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================
-- Tabel: payments
-- ============================================
CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    payment_proof VARCHAR(255),
    snap_token VARCHAR(255) DEFAULT NULL,
    amount DECIMAL(12,2),
    verified_by INT,
    verified_at TIMESTAMP NULL,
    rejection_reason TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================
-- DATA DUMMY
-- ============================================

-- Kategori
INSERT INTO categories (name, slug, description) VALUES
('Ikan Nila Segar', 'ikan-nila-segar', 'Ikan nila segar langsung dari kolam'),
('Ikan Nila Fillet', 'ikan-nila-fillet', 'Fillet ikan nila tanpa tulang siap masak'),
('Ikan Nila Beku', 'ikan-nila-beku', 'Ikan nila beku berkualitas tinggi'),
('Bibit Ikan Nila', 'bibit-ikan-nila', 'Bibit ikan nila unggul untuk budidaya');

-- Admin (password: admin123)
INSERT INTO users (name, email, password, phone, address, role) VALUES
('Administrator', 'admin@kamadi.com', '$2y$10$AIAwLNtIeDwd1ow/o9xhv.zeeMKC2bxK1jU.rdIlU.6RTI85ghDem', '081234567890', 'Jl. Perikanan No. 1, Jakarta', 'admin');

-- Pelanggan dummy (password: customer123)
INSERT INTO users (name, email, password, phone, address, role) VALUES
('Budi Santoso', 'budi@email.com', '$2y$10$OHMk2nuesyeoal9omVoZCOZivxsrIWUezyfeShbVo279r9Z6T.eDC', '081298765432', 'Jl. Merdeka No. 10, Bandung', 'customer'),
('Siti Rahayu', 'siti@email.com', '$2y$10$OHMk2nuesyeoal9omVoZCOZivxsrIWUezyfeShbVo279r9Z6T.eDC', '085612345678', 'Jl. Sudirman No. 5, Surabaya', 'customer');

-- Produk Ikan Nila
INSERT INTO products (category_id, name, slug, description, price, stock, unit, weight, image) VALUES
(1, 'Ikan Nila Segar Ukuran Kecil (150-200gr)', 'ikan-nila-segar-kecil', 'Ikan nila segar pilihan ukuran kecil 150-200 gram per ekor. Dipanen langsung dari kolam budidaya PT Kamadi Fish Farm yang menggunakan sistem air bersih. Cocok untuk digoreng atau dibakar. Tekstur daging lembut dan rasa gurih alami.', 35000, 150, 'kg', 1.00, NULL),
(1, 'Ikan Nila Segar Ukuran Sedang (300-400gr)', 'ikan-nila-segar-sedang', 'Ikan nila segar ukuran sedang 300-400 gram per ekor. Ideal untuk keluarga, cocok untuk berbagai olahan masakan seperti pepes, bakar, goreng, atau sup. Dipanen segar setiap hari dari kolam bersih kami.', 45000, 120, 'kg', 1.00, NULL),
(1, 'Ikan Nila Segar Ukuran Besar (500-600gr)', 'ikan-nila-segar-besar', 'Ikan nila segar premium ukuran besar 500-600 gram per ekor. Daging tebal dan lezat, sangat cocok untuk acara keluarga atau restoran. Kualitas terjamin dari kolam budidaya modern PT Kamadi Fish Farm.', 60000, 80, 'kg', 1.00, NULL),
(2, 'Fillet Ikan Nila Tanpa Tulang 500gr', 'fillet-ikan-nila-500gr', 'Fillet ikan nila segar tanpa tulang, bersih dan siap masak. Dikemas dalam kemasan 500 gram. Proses fillet dilakukan secara higienis oleh tenaga ahli kami. Cocok untuk steak ikan, nugget, atau olahan modern lainnya.', 55000, 100, 'pack', 0.50, NULL),
(3, 'Ikan Nila Beku IQF 1kg', 'ikan-nila-beku-iqf-1kg', 'Ikan nila beku dengan teknologi IQF (Individual Quick Freezing) 1 kg. Menjaga kesegaran dan nutrisi ikan tetap optimal. Tahan simpan hingga 6 bulan dalam freezer. Praktis dan ekonomis untuk kebutuhan sehari-hari.', 50000, 200, 'pack', 1.00, NULL),
(4, 'Bibit Ikan Nila Merah Ukuran 3-5cm', 'bibit-ikan-nila-merah-3-5cm', 'Bibit ikan nila merah unggul ukuran 3-5 cm. Berasal dari indukan berkualitas tinggi dengan pertumbuhan cepat dan ketahanan penyakit yang baik. Cocok untuk pemula maupun peternak berpengalaman.', 5000, 500, 'ekor', 0.01, NULL),
(4, 'Bibit Ikan Nila Hitam Ukuran 5-7cm', 'bibit-ikan-nila-hitam-5-7cm', 'Bibit ikan nila hitam pilihan ukuran 5-7 cm. Sudah melewati seleksi ketat untuk memastikan kualitas dan kesehatan bibit. Pertumbuhan optimal dan adaptasi lingkungan yang baik.', 7000, 300, 'ekor', 0.02, NULL),
(4, 'Bibit Ikan Nila Gift Ukuran 7-10cm', 'bibit-ikan-nila-gift-7-10cm', 'Bibit ikan nila gift (Genetically Improved Farmed Tilapia) ukuran 7-10 cm. Strain unggul dengan laju pertumbuhan 20-30% lebih cepat dari nila biasa. Pilihan terbaik untuk budidaya intensif.', 10000, 200, 'ekor', 0.03, NULL);

-- ============================================
-- Tabel: chat_messages
-- ============================================
CREATE TABLE IF NOT EXISTS chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    sender_role ENUM('customer','admin') NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Stock logs awal
INSERT INTO stock_logs (product_id, type, quantity, note, created_by) VALUES
(1, 'in', 150, 'Stok awal produk', 1),
(2, 'in', 120, 'Stok awal produk', 1),
(3, 'in', 80, 'Stok awal produk', 1),
(4, 'in', 100, 'Stok awal produk', 1),
(5, 'in', 200, 'Stok awal produk', 1),
(6, 'in', 500, 'Stok awal produk', 1),
(7, 'in', 300, 'Stok awal produk', 1),
(8, 'in', 200, 'Stok awal produk', 1);
