<?php
$pageTitle = 'Beranda';
require_once __DIR__ . '/includes/functions.php';
startSession();

$pdo = getDB();

// Filter & Search
$categoryId = isset($_GET['category']) ? sanitizeInt($_GET['category']) : null;
$search     = isset($_GET['search']) ? trim($_GET['search']) : '';
$page       = isset($_GET['p']) ? max(1, sanitizeInt($_GET['p'])) : 1;
$perPage    = 8;
$offset     = ($page - 1) * $perPage;

$whereArr = ["p.is_active = 1"];
$params   = [];
if ($categoryId) { $whereArr[] = "p.category_id = ?"; $params[] = $categoryId; }
if ($search)     { $whereArr[] = "p.name LIKE ?";     $params[] = "%$search%"; }
$whereStr = implode(' AND ', $whereArr);

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $whereStr");
$stmtCount->execute($params);
$totalProducts = (int)$stmtCount->fetchColumn();
$totalPages    = ceil($totalProducts / $perPage);

$products   = getProducts($perPage, $offset, $categoryId, $search);
$categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$categoryMap = array_column($categories, 'name', 'id');

$totalOrders    = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered'")->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ══════════════════════════════════════════
   HERO
══════════════════════════════════════════ */
.faqua-hero {
    position: relative;
    min-height: 88vh;
    background: url('/kamadi-fish/assets/images/hero-bg.jpg') center center / cover no-repeat;
    display: flex; align-items: center;
    overflow: hidden;
}
.faqua-hero::before {
    content: '';
    position: absolute; inset: 0;
    background: linear-gradient(135deg,
        rgba(0,30,80,0.78) 0%,
        rgba(0,80,120,0.60) 50%,
        rgba(0,150,150,0.45) 100%);
}
.faqua-hero-content {
    position: relative; z-index: 2;
    text-align: center; padding: 5rem 1rem 4rem;
}
.faqua-hero h1 {
    font-size: clamp(2.4rem, 6vw, 4rem);
    font-weight: 800; color: #fff;
    line-height: 1.15; margin-bottom: 1.2rem;
    text-shadow: 0 2px 20px rgba(0,0,0,0.3);
}
.faqua-hero h1 span { color: #00d4d4; }
.faqua-hero p {
    color: rgba(255,255,255,0.82);
    font-size: 1.05rem; max-width: 560px;
    margin: 0 auto 2rem; line-height: 1.75;
}
.btn-faqua-primary {
    background: #00b8b8; color: #fff;
    border: none; border-radius: 50px;
    padding: 0.75rem 2rem; font-weight: 700;
    font-size: 1rem; transition: all 0.25s;
    box-shadow: 0 4px 20px rgba(0,184,184,0.4);
    text-decoration: none; display: inline-flex; align-items: center; gap: .5rem;
}
.btn-faqua-primary:hover {
    background: #00d4d4; color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 8px 28px rgba(0,184,184,0.5);
}
.btn-faqua-outline {
    background: transparent; color: #fff;
    border: 2px solid rgba(255,255,255,0.6);
    border-radius: 50px; padding: 0.7rem 1.8rem;
    font-weight: 600; font-size: 1rem;
    transition: all 0.25s; text-decoration: none;
    display: inline-flex; align-items: center; gap: .5rem;
}
.btn-faqua-outline:hover {
    border-color: #00d4d4; color: #00d4d4;
    background: rgba(0,212,212,0.08);
}
.hero-wave-bottom {
    position: absolute; bottom: 0; left: 0; width: 100%; line-height: 0; z-index: 2;
}

/* ══════════════════════════════════════════
   FEATURES STRIP
══════════════════════════════════════════ */
.feature-strip {
    background: #fff;
    box-shadow: 0 4px 32px rgba(0,0,0,0.08);
    border-radius: 18px;
    margin-top: -50px;
    position: relative; z-index: 10;
}
.feature-strip-item {
    display: flex; align-items: flex-start; gap: 1.1rem;
    padding: 1.4rem 1.5rem;
    transition: all .25s;
    border-radius: 18px;
}
.feature-strip-item:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 28px rgba(0,184,184,0.13);
    background: #f0fdfd;
}
.feature-strip-item + .feature-strip-item {
    border-left: 1px solid #f0f2f5;
}
.feature-strip-icon {
    width: 62px; height: 62px; border-radius: 14px;
    background: linear-gradient(135deg, #e0f7f7, #b2ebeb);
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; font-size: 1.65rem; color: #00b8b8;
    transition: all .25s;
}
.feature-strip-item:hover .feature-strip-icon {
    background: linear-gradient(135deg, #00b8b8, #0097a7);
    color: #fff;
    transform: scale(1.08);
}
.feature-strip-title {
    font-weight: 800; color: #1a1a2e; font-size: 1rem;
    margin-bottom: .15rem;
}
.feature-strip-badge {
    display: inline-block; font-size: .68rem; font-weight: 700;
    background: #e0f7f7; color: #00838f;
    border-radius: 20px; padding: .15rem .6rem;
    margin-bottom: .3rem;
}
.feature-strip-text  { color: #888; font-size: .8rem; margin: 0; line-height: 1.5; }

/* ══════════════════════════════════════════
   ABOUT
══════════════════════════════════════════ */
.about-label {
    color: #00b8b8; font-weight: 700; font-size: .82rem;
    letter-spacing: 1px; text-transform: uppercase;
    display: flex; align-items: center; gap: .5rem; margin-bottom: .5rem;
}
.about-label::after {
    content: ''; flex: 1; max-width: 40px; height: 2px; background: #00b8b8;
}
.about-title { font-size: clamp(1.6rem,3.5vw,2.4rem); font-weight: 800; color: #1a1a2e; line-height: 1.25; }
.about-img-wrap { position: relative; }
.about-img-wrap img { border-radius: 20px; width: 100%; object-fit: cover; height: 420px; }
.about-teal-box {
    position: absolute; bottom: -20px; right: -20px;
    width: 140px; height: 140px; background: #00b8b8;
    border-radius: 18px; z-index: -1;
}
.about-stat-circle {
    position: absolute; bottom: 24px; left: -24px;
    background: #fff; border-radius: 50%;
    width: 90px; height: 90px;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    box-shadow: 0 8px 28px rgba(0,0,0,0.12);
}
.about-stat-num { font-size: 1.4rem; font-weight: 800; color: #00b8b8; line-height: 1; }
.about-stat-lbl { font-size: 0.55rem; color: #888; text-align: center; margin-top: 2px; }
.about-check { display: flex; align-items: center; gap: .6rem; margin-bottom: .5rem; font-size: .88rem; color: #444; }
.about-check i { color: #00b8b8; font-size: 1rem; }

/* Mini stats strip di foto */
.about-mini-stats {
    position: absolute; bottom: -18px; left: 50%;
    transform: translateX(-50%);
    background: #fff; border-radius: 14px;
    box-shadow: 0 6px 24px rgba(0,0,0,0.12);
    display: flex; gap: 0; overflow: hidden;
    white-space: nowrap;
}
.about-mini-item {
    display: flex; flex-direction: column; align-items: center;
    padding: .65rem 1rem;
    border-right: 1px solid #f0f2f5;
}
.about-mini-item:last-child { border-right: none; }
.about-mini-num { font-size: 1rem; font-weight: 800; color: #00b8b8; line-height: 1; }
.about-mini-lbl { font-size: .6rem; color: #888; margin-top: 2px; }

/* Testimoni */
.testimoni-card {
    background: #fff; border-radius: 18px;
    padding: 1.6rem; box-shadow: 0 4px 20px rgba(0,0,0,0.06);
    border-left: 4px solid #00b8b8; height: 100%;
    transition: all .25s;
}
.testimoni-card:hover { transform: translateY(-4px); box-shadow: 0 10px 30px rgba(0,184,184,0.12); }
.testimoni-stars { color: #f59e0b; font-size: .85rem; margin-bottom: .6rem; }
.testimoni-text { color: #555; font-size: .95rem; line-height: 1.75; font-style: italic; margin-bottom: 1rem; }
.testimoni-avatar {
    width: 40px; height: 40px; border-radius: 50%;
    background: linear-gradient(135deg, #00b8b8, #0097a7);
    display: flex; align-items: center; justify-content: center;
    color: #fff; font-weight: 800; font-size: .9rem; flex-shrink: 0;
}
.testimoni-name { font-weight: 700; color: #1a1a2e; font-size: .88rem; }
.testimoni-loc  { font-size: .72rem; color: #aaa; }

/* ══════════════════════════════════════════
   PRODUCTS
══════════════════════════════════════════ */
.section-label {
    color: #00b8b8; font-weight: 700; font-size: .82rem;
    letter-spacing: 1px; text-transform: uppercase;
    display: flex; align-items: center; gap: .5rem;
}
.section-label::after { content:''; width:36px; height:2px; background:#00b8b8; }
.section-heading { font-size: clamp(1.5rem,3vw,2.1rem); font-weight: 800; color: #1a1a2e; }

.product-card-fq {
    background: #fff; border-radius: 18px; overflow: hidden;
    box-shadow: 0 2px 16px rgba(0,0,0,0.06);
    transition: transform .25s, box-shadow .25s;
    border: 1.5px solid transparent; height: 100%;
}
.product-card-fq:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 36px rgba(0,0,0,0.12);
    border-color: #b2ebeb;
}
.product-card-fq .img-wrap { position: relative; height: 220px; overflow: hidden; }
.product-card-fq .img-wrap img {
    width: 100%; height: 100%; object-fit: cover;
    transition: transform .4s;
}
.product-card-fq:hover .img-wrap img { transform: scale(1.07); }
.product-card-fq .prod-body { padding: 1rem 1.1rem 1.2rem; }
.prod-cat-badge {
    display: inline-block; font-size: .68rem; font-weight: 700;
    background: #e0f7f7; color: #00838f; border-radius: 20px;
    padding: .2rem .7rem; margin-bottom: .5rem;
}
.prod-name { font-size: .9rem; font-weight: 700; color: #1a1a2e; line-height: 1.35; margin-bottom: .4rem; }
.prod-price { font-size: 1.05rem; font-weight: 800; color: #00838f; }
.prod-unit  { font-size: .72rem; font-weight: 400; color: #aaa; }
.btn-add-cart {
    background: linear-gradient(135deg, #00b8b8, #0097a7);
    color: #fff; border: none; border-radius: 10px;
    padding: .48rem .9rem; font-size: .82rem; font-weight: 700;
    width: 100%; transition: all .2s; margin-top: .7rem;
}
.btn-add-cart:hover { background: linear-gradient(135deg,#0097a7,#006064); color:#fff; transform:translateY(-1px); }
.badge-stock {
    position: absolute; top: 10px; left: 10px;
    font-size: .65rem; font-weight: 700;
    padding: .22rem .65rem; border-radius: 20px;
}

/* category pills */
.cat-pill {
    display: inline-block; padding: .38rem 1.1rem;
    border: 1.5px solid #e0e0e0; border-radius: 50px;
    font-size: .8rem; font-weight: 600; color: #555;
    text-decoration: none; transition: all .2s;
}
.cat-pill:hover, .cat-pill.active {
    background: #00b8b8; border-color: #00b8b8; color: #fff;
}

/* ══════════════════════════════════════════
   WHY SECTION
══════════════════════════════════════════ */
.why-section { background: linear-gradient(135deg, #f0fdfd, #e8fafa); }
.why-card-fq {
    background: #fff; border-radius: 20px; padding: 2rem 1.5rem;
    text-align: center; box-shadow: 0 4px 20px rgba(0,0,0,0.06);
    transition: all .25s; border-bottom: 3px solid transparent;
    height: 100%;
}
.why-card-fq:hover {
    transform: translateY(-5px);
    border-bottom-color: #00b8b8;
    box-shadow: 0 12px 32px rgba(0,184,184,0.15);
}
.why-icon-fq {
    width: 64px; height: 64px; border-radius: 18px;
    background: linear-gradient(135deg, #e0f7f7, #80deea);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.6rem; color: #00838f; margin: 0 auto 1.2rem;
    transition: all .25s;
}
.why-card-fq:hover .why-icon-fq {
    background: linear-gradient(135deg, #00b8b8, #0097a7);
    color: #fff;
}
.why-card-fq h5 { font-weight: 700; color: #1a1a2e; margin-bottom: .5rem; }
.why-card-fq p  { color: #777; font-size: .85rem; line-height: 1.65; margin: 0; }

/* ══════════════════════════════════════════
   STATS COUNTER
══════════════════════════════════════════ */
.stats-fq { background: linear-gradient(135deg, #003d4d, #006064); }
.stat-fq-num { font-size: 2.4rem; font-weight: 800; color: #00e5e5; line-height: 1; }
.stat-fq-lbl { color: rgba(255,255,255,0.7); font-size: .82rem; margin-top: .3rem; }
.stat-fq-icon { font-size: 2.2rem; color: rgba(255,255,255,0.15); }
</style>

<?php if (!$search && !$categoryId && $page === 1): ?>

<!-- ══ HERO ══════════════════════════════════════════════ -->
<section class="faqua-hero">
    <div class="container faqua-hero-content">
        <p style="color:#00e5e5;font-weight:700;font-size:.85rem;letter-spacing:2px;text-transform:uppercase;margin-bottom:.75rem;">
            🐟 &nbsp;PT Kamadi Fish Farm
        </p>
        <h1>Budidaya Ikan Nila<br><span>Terbaik & Terpercaya</span></h1>
        <p>
            Ikan nila segar premium langsung dari kolam budidaya modern kami di Kab. Bogor.
            Dipanen setiap hari, dikemas higienis, siap untuk kebutuhan Anda.
        </p>
        <div class="d-flex justify-content-center gap-3 flex-wrap">
            <a href="#products" class="btn-faqua-primary">
                <i class="fas fa-shopping-cart"></i> Belanja Sekarang
            </a>
            <a href="#about" class="btn-faqua-outline">
                <i class="fas fa-play-circle"></i> Tentang Kami
            </a>
        </div>
    </div>
    <div class="hero-wave-bottom">
        <svg viewBox="0 0 1440 80" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M0,40 C360,80 1080,0 1440,40 L1440,80 L0,80 Z" fill="#f8fffe"/>
        </svg>
    </div>
</section>

<!-- ══ FEATURE STRIP ════════════════════════════════════ -->
<div class="container" style="margin-top:-10px;">
    <div class="feature-strip">
        <div class="row g-0">
            <div class="col-md-4">
                <div class="feature-strip-item">
                    <div class="feature-strip-icon"><i class="fas fa-certificate"></i></div>
                    <div>
                        <div class="feature-strip-badge">🏅 100% Terstandarisasi</div>
                        <div class="feature-strip-title">Kolam Bersertifikat</div>
                        <p class="feature-strip-text">Kolam budidaya kami telah memenuhi standar keamanan pangan nasional.</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-strip-item">
                    <div class="feature-strip-icon"><i class="fas fa-fish"></i></div>
                    <div>
                        <div class="feature-strip-badge">🐟 Panen Setiap Hari</div>
                        <div class="feature-strip-title">Ikan Organik Segar</div>
                        <p class="feature-strip-text">Bebas pengawet dan hormon, dipanen segar setiap pagi hari.</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-strip-item">
                    <div class="feature-strip-icon"><i class="fas fa-medal"></i></div>
                    <div>
                        <div class="feature-strip-badge">⭐ Kualitas Premium Terjamin</div>
                        <div class="feature-strip-title">Kualitas Premium</div>
                        <p class="feature-strip-text">Setiap produk melewati seleksi ketat sebelum sampai ke tangan Anda.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══ ABOUT ════════════════════════════════════════════ -->
<section class="py-6 mt-5" id="about" style="padding:5rem 0;">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-5">
                <div class="about-img-wrap">
                    <img src="/kamadi-fish/assets/images/about-farm.jpg"
                         alt="Panen Ikan Nila - PT Kamadi Fish Farm">
                    <div class="about-teal-box"></div>
                    <!-- Ganti badge 90% dengan 4 mini stats -->
                    <div class="about-mini-stats">
                        <div class="about-mini-item">
                            <span class="about-mini-num">100+</span>
                            <span class="about-mini-lbl">Pelanggan</span>
                        </div>
                        <div class="about-mini-item">
                            <span class="about-mini-num">5+</span>
                            <span class="about-mini-lbl">Tahun</span>
                        </div>
                        <div class="about-mini-item">
                            <span class="about-mini-num">10T</span>
                            <span class="about-mini-lbl">Kg/Bulan</span>
                        </div>
                        <div class="about-mini-item">
                            <span class="about-mini-num">100%</span>
                            <span class="about-mini-lbl">Segar</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="about-label">Tentang Kami <span></span></div>
                <h2 class="about-title mb-3">Ikan Nila Segar Langsung<br>dari Kolam Budidaya</h2>
                <p class="text-muted mb-3" style="line-height:1.85; font-size:.95rem;">
                    PT Kamadi Fish Farm menyediakan ikan nila segar langsung dari kolam budidaya di Bogor.
                    Kami berkomitmen menghasilkan ikan berkualitas dengan proses budidaya yang higienis
                    dan terjamin kesegarannya.
                </p>
                <p style="color:#555; font-size:.85rem; font-style:italic; margin-bottom:1.2rem;">
                    "Menjadi penyedia ikan nila berkualitas yang terpercaya dan berkelanjutan di Indonesia."
                </p>
                <div class="row g-2 mb-4">
                    <div class="col-6"><div class="about-check"><i class="fas fa-check-circle"></i> Ikan Segar Langsung dari Kolam</div></div>
                    <div class="col-6"><div class="about-check"><i class="fas fa-check-circle"></i> Bibit Unggul Berkualitas</div></div>
                    <div class="col-6"><div class="about-check"><i class="fas fa-check-circle"></i> Budidaya Higienis</div></div>
                    <div class="col-6"><div class="about-check"><i class="fas fa-check-circle"></i> Harga Kompetitif</div></div>
                    <div class="col-6"><div class="about-check"><i class="fas fa-check-circle"></i> Siap Partai Besar</div></div>
                    <div class="col-6"><div class="about-check"><i class="fas fa-check-circle"></i> Pickup Langsung ke Lokasi</div></div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="#products" class="btn-faqua-primary">
                        <i class="fas fa-shopping-cart"></i> Pesan Sekarang
                    </a>
                    <a href="#products" class="btn-faqua-outline" style="color:#00838f; border-color:#00b8b8;">
                        <i class="fas fa-tags"></i> Lihat Harga Ikan
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ══ STATS ════════════════════════════════════════════ -->
<section class="stats-fq py-5">
    <div class="container">
        <div class="row g-4 text-center">
            <div class="col-6 col-md-3">
                <div class="stat-fq-icon mb-2"><i class="fas fa-users"></i></div>
                <div class="stat-fq-num">500+</div>
                <div class="stat-fq-lbl">Pelanggan</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-fq-icon mb-2"><i class="fas fa-weight"></i></div>
                <div class="stat-fq-num">10 Ton</div>
                <div class="stat-fq-lbl">Produksi / Bulan</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-fq-icon mb-2"><i class="fas fa-calendar-check"></i></div>
                <div class="stat-fq-num">5+</div>
                <div class="stat-fq-lbl">Tahun Pengalaman</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-fq-icon mb-2"><i class="fas fa-fish"></i></div>
                <div class="stat-fq-num">100%</div>
                <div class="stat-fq-lbl">Ikan Segar</div>
            </div>
        </div>
    </div>
</section>

<?php endif; ?>

<!-- ══ PRODUCTS ═════════════════════════════════════════ -->
<section class="py-5 bg-light" id="products" style="background:#f8fffe !important;">
    <div class="container">
        <!-- Heading -->
        <div class="row mb-4 align-items-end">
            <div class="col-md-6">
                <div class="section-label mb-1">Produk Kami</div>
                <?php if ($search || $categoryId): ?>
                    <h2 class="section-heading">
                        <?= $search ? 'Hasil: "'.sanitize($search).'"' : sanitize($categoryMap[$categoryId] ?? '') ?>
                    </h2>
                    <p class="text-muted small"><?= $totalProducts ?> produk ditemukan</p>
                <?php else: ?>
                    <h2 class="section-heading">Ikan Nila Segar & Premium</h2>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <form method="GET" action="<?= SITE_URL ?>/" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control rounded-pill"
                           placeholder="Cari produk..." value="<?= sanitize($search) ?>"
                           style="border-color:#b2ebeb;">
                    <button type="submit" class="btn-faqua-primary px-3" style="border-radius:50px;">
                        <i class="fas fa-search"></i>
                    </button>
                    <?php if ($search || $categoryId): ?>
                        <a href="<?= SITE_URL ?>/" class="btn btn-outline-secondary rounded-pill px-3">
                            <i class="fas fa-times"></i>
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Category Filter -->
        <div class="d-flex flex-wrap gap-2 mb-4">
            <a href="<?= SITE_URL ?>/" class="cat-pill <?= !$categoryId ? 'active' : '' ?>">Semua</a>
            <?php foreach ($categories as $cat): ?>
                <a href="<?= SITE_URL ?>/?category=<?= $cat['id'] ?>"
                   class="cat-pill <?= $categoryId == $cat['id'] ? 'active' : '' ?>">
                    <?= sanitize($cat['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Product Grid -->
        <?php if (empty($products)): ?>
            <div class="text-center py-5">
                <i class="fas fa-fish fa-4x mb-3" style="color:#b2ebeb;"></i>
                <h4 class="text-muted">Produk tidak ditemukan</h4>
                <a href="<?= SITE_URL ?>/" class="btn-faqua-primary mt-3 d-inline-flex">Lihat Semua</a>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($products as $product): ?>
                    <div class="col-6 col-md-4 col-lg-3">
                        <div class="product-card-fq">
                            <div class="img-wrap">
                                <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode($product['slug']) ?>">
                                    <img src="<?= getProductImageUrl($product['image']) ?>"
                                         alt="<?= sanitize($product['name']) ?>" loading="lazy">
                                </a>
                                <?php if ($product['stock'] == 0): ?>
                                    <span class="badge-stock bg-danger">Habis</span>
                                <?php elseif ($product['stock'] <= 10): ?>
                                    <span class="badge-stock bg-warning text-dark">Stok Terbatas</span>
                                <?php else: ?>
                                    <span class="badge-stock" style="background:#00b8b8;color:#fff;">Ready Stock</span>
                                <?php endif; ?>
                            </div>
                            <div class="prod-body">
                                <span class="prod-cat-badge"><?= sanitize($product['category_name'] ?? '') ?></span>
                                <div class="prod-name">
                                    <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode($product['slug']) ?>"
                                       class="text-decoration-none" style="color:inherit;">
                                        <?= sanitize($product['name']) ?>
                                    </a>
                                </div>
                                <!-- Keterangan singkat -->
                                <div class="d-flex gap-2 flex-wrap mb-1" style="font-size:.7rem;color:#888;">
                                    <span><i class="fas fa-box me-1"></i><?= sanitize($product['unit']) ?></span>
                                    <?php if ($product['weight'] > 0): ?>
                                        <span><i class="fas fa-weight-hanging me-1"></i><?= $product['weight'] ?> kg</span>
                                    <?php endif; ?>
                                    <?php
                                        $cname = strtolower($product['category_name'] ?? '');
                                        $kondisi = str_contains($cname,'beku') ? '❄️ Beku' : '🟢 Segar';
                                    ?>
                                    <span><?= $kondisi ?></span>
                                </div>
                                <!-- Rating & terjual -->
                                <div class="d-flex align-items-center gap-2 mb-1" style="font-size:.72rem;">
                                    <span style="color:#f59e0b;">★★★★★</span>
                                    <span style="color:#aaa;">4.8</span>
                                    <span style="color:#bbb;">·</span>
                                    <span style="color:#aaa;">Terjual 100+</span>
                                </div>
                                <div class="prod-price">
                                    <?= formatRupiah($product['price']) ?>
                                    <span class="prod-unit">/ <?= sanitize($product['unit']) ?></span>
                                </div>
                                <?php if ($product['stock'] > 0): ?>
                                    <?php if (isLoggedIn()): ?>
                                        <form method="POST" action="<?= SITE_URL ?>/cart.php">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="add">
                                            <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                            <input type="hidden" name="qty" value="1">
                                            <button type="submit" class="btn-add-cart">
                                                <i class="fas fa-cart-plus me-1"></i> Beli Sekarang
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <div class="d-flex gap-1 mt-2">
                                            <a href="<?= SITE_URL ?>/login.php"
                                               class="btn-add-cart d-block text-center text-decoration-none"
                                               style="flex:1;">
                                                <i class="fas fa-sign-in-alt me-1"></i> Login untuk Pemesanan
                                            </a>
                                        </div>
                                        <a href="<?= SITE_URL ?>/product_detail.php?slug=<?= urlencode($product['slug']) ?>"
                                           class="d-block text-center mt-1 text-decoration-none"
                                           style="font-size:.75rem;color:#00838f;font-weight:600;">
                                            <i class="fas fa-eye me-1"></i> Lihat Detail
                                        </a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <button class="btn-add-cart" style="background:#ccc;cursor:not-allowed;" disabled>
                                        <i class="fas fa-times me-1"></i> Stok Habis
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <nav class="mt-5 d-flex justify-content-center">
                    <ul class="pagination">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?p=<?= $page-1 ?><?= $search ? '&search='.urlencode($search) : '' ?><?= $categoryId ? '&category='.$categoryId : '' ?>#products">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?p=<?= $i ?><?= $search ? '&search='.urlencode($search) : '' ?><?= $categoryId ? '&category='.$categoryId : '' ?>#products">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?p=<?= $page+1 ?><?= $search ? '&search='.urlencode($search) : '' ?><?= $categoryId ? '&category='.$categoryId : '' ?>#products">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php if (!$search && !$categoryId && $page === 1): ?>

<!-- ══ WHY US ═══════════════════════════════════════════ -->
<section class="why-section py-5">
    <div class="container">
        <div class="text-center mb-5">
            <div class="section-label justify-content-center mb-1">Keunggulan Kami</div>
            <h2 class="section-heading">Mengapa Memilih Kamadi Fish Farm?</h2>
        </div>
        <div class="row g-4">
            <div class="col-md-3">
                <div class="why-card-fq">
                    <div class="why-icon-fq"><i class="fas fa-leaf"></i></div>
                    <h5>Budidaya Ramah Lingkungan</h5>
                    <p>Kolam kami menggunakan sistem resirkulasi air yang bebas polutan dan tidak merusak alam.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="why-card-fq">
                    <div class="why-icon-fq"><i class="fas fa-store"></i></div>
                    <h5>Ambil Langsung ke Lokasi</h5>
                    <p>Pickup langsung ke kolam kami di Gunung Sindur, Bogor. Pesanan siap setelah pembayaran terverifikasi.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="why-card-fq">
                    <div class="why-icon-fq"><i class="fas fa-shield-alt"></i></div>
                    <h5>Kualitas Terjamin</h5>
                    <p>Setiap produk melewati quality control ketat sebelum sampai ke tangan Anda.</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="why-card-fq">
                    <div class="why-icon-fq"><i class="fas fa-tags"></i></div>
                    <h5>Harga Kompetitif</h5>
                    <p>Harga langsung dari peternak, tanpa perantara. Lebih hemat untuk kebutuhan rumah tangga maupun usaha.</p>
                </div>
            </div>
        </div>

        <!-- Statistik usaha -->
        <div class="row g-3 mt-4">
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 p-3 bg-white rounded-3 shadow-sm">
                    <div style="width:44px;height:44px;border-radius:12px;background:#e0f7f7;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="fas fa-users" style="color:#00b8b8;font-size:1.1rem;"></i>
                    </div>
                    <div>
                        <div style="font-size:1.2rem;font-weight:800;color:#1a1a2e;line-height:1;">100+</div>
                        <div style="font-size:.72rem;color:#888;">Pelanggan</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 p-3 bg-white rounded-3 shadow-sm">
                    <div style="width:44px;height:44px;border-radius:12px;background:#e0f7f7;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="fas fa-calendar-check" style="color:#00b8b8;font-size:1.1rem;"></i>
                    </div>
                    <div>
                        <div style="font-size:1.2rem;font-weight:800;color:#1a1a2e;line-height:1;">5+</div>
                        <div style="font-size:.72rem;color:#888;">Tahun Pengalaman</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 p-3 bg-white rounded-3 shadow-sm">
                    <div style="width:44px;height:44px;border-radius:12px;background:#e0f7f7;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="fas fa-fish" style="color:#00b8b8;font-size:1.1rem;"></i>
                    </div>
                    <div>
                        <div style="font-size:1.2rem;font-weight:800;color:#1a1a2e;line-height:1;">Harian</div>
                        <div style="font-size:.72rem;color:#888;">Panen Setiap Hari</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="d-flex align-items-center gap-3 p-3 bg-white rounded-3 shadow-sm">
                    <div style="width:44px;height:44px;border-radius:12px;background:#e0f7f7;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="fas fa-box-open" style="color:#00b8b8;font-size:1.1rem;"></i>
                    </div>
                    <div>
                        <div style="font-size:1.2rem;font-weight:800;color:#1a1a2e;line-height:1;">Stabil</div>
                        <div style="font-size:.72rem;color:#888;">Stok Selalu Ada</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ══ TESTIMONI ═════════════════════════════════════════ -->
<section class="py-5" style="background:#f8fffe;">
    <div class="container">
        <div class="text-center mb-5">
            <div class="section-label justify-content-center mb-1">Testimoni</div>
            <h2 class="section-heading">Apa Kata Pelanggan Kami?</h2>
        </div>
        <?php
        // Ambil ulasan nyata dari database
        try {
            $rvStmt = $pdo->query("
                SELECT r.rating, r.comment, r.created_at,
                       u.name as user_name, p.name as product_name
                FROM reviews r
                JOIN users u ON r.user_id=u.id
                LEFT JOIN products p ON r.product_id=p.id
                WHERE r.is_approved=1 AND r.comment!=''
                ORDER BY r.created_at DESC LIMIT 3
            ");
            $dbReviews = $rvStmt->fetchAll();
        } catch (Exception $e) { $dbReviews = []; }

        // Fallback statis jika belum ada ulasan
        if (empty($dbReviews)) {
            $dbReviews = [
                ['rating'=>5,'comment'=>'Sudah 6 bulan langganan untuk kebutuhan warung makan saya. Ikan nila dari Kamadi selalu segar sampai di tangan, ukuran sesuai pesanan.','user_name'=>'Bapak Ahmad','product_name'=>'Ikan Nila Segar'],
                ['rating'=>5,'comment'=>'Beli untuk stok mingguan di rumah. Harga lebih murah dibanding pasar, ikannya juga lebih segar karena langsung dari kolam.','user_name'=>'Ibu Sari','product_name'=>'Ikan Nila Segar'],
                ['rating'=>5,'comment'=>'Pesan partai besar untuk restoran, kualitas ikan konsisten setiap minggu. Stok selalu ada, tidak pernah kehabisan.','user_name'=>'Pak Rudi','product_name'=>'Fillet Ikan Nila'],
            ];
        }
        $colors = ['#00b8b8','#1e6091','#7c3aed','#065f46','#b45309'];
        ?>
        <div class="row g-4">
            <?php foreach ($dbReviews as $rv):
                $initial = strtoupper(substr($rv['user_name'],0,1));
                $color   = $colors[ord($initial) % count($colors)];
                $stars   = str_repeat('★',(int)$rv['rating']) . str_repeat('☆',5-(int)$rv['rating']);
            ?>
            <div class="col-md-4">
                <div class="testimoni-card">
                    <div class="testimoni-stars"><?= $stars ?></div>
                    <div class="testimoni-text">"<?= sanitize($rv['comment']) ?>"</div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="testimoni-avatar" style="background:<?= $color ?>;"><?= $initial ?></div>
                        <div>
                            <div class="testimoni-name"><?= sanitize($rv['user_name']) ?></div>
                            <?php if (!empty($rv['product_name'])): ?>
                            <div class="testimoni-loc"><i class="fas fa-fish me-1"></i><?= sanitize($rv['product_name']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ══ CTA BANNER ═══════════════════════════════════════ -->
<section style="background:linear-gradient(135deg,#003d4d,#006064); padding:4rem 0;">
    <div class="container text-center">
        <h2 style="color:#fff;font-weight:800;font-size:2rem;margin-bottom:.75rem;">
            Siap Pesan Ikan Nila Segar?
        </h2>
        <p style="color:rgba(255,255,255,0.75);margin-bottom:2rem;font-size:1rem;">
            Pesan ikan nila segar langsung dari kolam budidaya kami dengan kualitas terjamin.<br>
            Pickup langsung ke lokasi di Gunung Sindur, Bogor.
        </p>
        <div class="d-flex justify-content-center gap-3 flex-wrap">
            <a href="<?= isLoggedIn() ? '#products' : SITE_URL.'/register.php' ?>"
               class="btn-faqua-primary" style="font-size:1rem;padding:.8rem 2rem;">
                <i class="fas fa-shopping-cart"></i> Pesan Sekarang
            </a>
            <a href="<?= SITE_URL ?>/login.php"
               class="btn-faqua-outline" style="font-size:1rem;padding:.78rem 2rem;">
                <i class="fas fa-envelope"></i> Hubungi Kami
            </a>
        </div>
        <p style="color:rgba(255,255,255,0.5);font-size:.8rem;margin-top:1.2rem;">
            <i class="fas fa-envelope me-1" style="color:#00e5e5;"></i> info@kamadifishfarm.com
        </p>
    </div>
</section>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
