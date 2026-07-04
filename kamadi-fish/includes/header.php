<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
startSession();

$cartCount = 0;
if (isLoggedIn()) {
    $cartCount = getCartCount($_SESSION['user_id']);
    $pdo  = getDB();
    $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    $_SESSION['user_avatar'] = $row['avatar'] ?? null;
}
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? sanitize($pageTitle) . ' - ' : '' ?>PT Kamadi Fish Farm</title>
    <meta name="description" content="PT Kamadi Fish Farm - Penjualan Ikan Nila Segar Berkualitas Tinggi">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= SITE_URL ?>/assets/css/style.css" rel="stylesheet">
    <style>
    .topbar {
        background: linear-gradient(135deg, #0a2a1a 0%, #1b4332 100%);
        border-bottom: 1px solid rgba(255,255,255,0.06);
        padding: 6px 0 !important;
    }
    .topbar small {
        font-size: 0.8rem !important;
        color: rgba(255,255,255,0.85) !important;
    }
    .topbar small i { color: #52b788; }

    .main-navbar {
        background: linear-gradient(135deg, #1b4332 0%, #2d6a4f 100%) !important;
        padding: 0.4rem 0 !important;
        box-shadow: 0 2px 16px rgba(0,0,0,0.18) !important;
    }
    .navbar-brand { padding: 0 !important; }
    .brand-icon {
        width: 44px; height: 44px; border-radius: 12px;
        background: linear-gradient(135deg, #52b788, #2d6a4f);
        display: flex; align-items: center; justify-content: center;
        font-size: 1.3rem; color: #fff;
        box-shadow: 0 3px 10px rgba(0,0,0,0.2);
        margin-right: 10px !important; flex-shrink: 0;
        transition: transform .2s;
    }
    .navbar-brand:hover .brand-icon { transform: scale(1.08) rotate(-5deg); }
    .brand-name { font-size: 1.15rem; font-weight: 800; color: #fff; line-height: 1.1; }
    .brand-sub  { font-size: 0.62rem; color: rgba(255,255,255,0.6); font-weight: 400; }

    .main-navbar .nav-link {
        color: rgba(255,255,255,0.8) !important;
        font-size: 0.9rem; font-weight: 600;
        padding: 0.45rem 0.85rem !important;
        border-radius: 10px; transition: all .2s;
        display: flex; align-items: center; gap: .35rem;
    }
    .main-navbar .nav-link i { font-size: 0.85rem; }
    .main-navbar .nav-link:hover { color: #fff !important; background: rgba(255,255,255,0.14); transform: translateY(-1px); }
    .main-navbar .nav-link.active { color: #fff !important; background: rgba(255,255,255,0.18); }

    .navbar-cart-btn {
        width: 40px; height: 40px;
        background: rgba(255,255,255,0.12);
        border: 1.5px solid rgba(255,255,255,0.2);
        border-radius: 11px;
        display: flex !important; align-items: center; justify-content: center;
        color: #fff !important; font-size: 1rem;
        text-decoration: none; transition: all 0.2s; position: relative;
    }
    .navbar-cart-btn:hover { background: rgba(255,255,255,0.22); transform: translateY(-2px); box-shadow: 0 4px 14px rgba(0,0,0,0.18); }
    .navbar-cart-badge {
        position: absolute; top: -6px; right: -6px;
        background: #e74c3c; color: #fff;
        font-size: 0.55rem; font-weight: 800;
        min-width: 18px; height: 18px; border-radius: 9px;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid #2d6a4f; padding: 0 3px;
    }

    .navbar-user-btn {
        display: flex !important; align-items: center; gap: 0.45rem;
        background: rgba(255,255,255,0.12) !important;
        border: 1.5px solid rgba(255,255,255,0.2) !important;
        border-radius: 50px !important;
        padding: 0.25rem 0.75rem 0.25rem 0.25rem !important;
        color: #fff !important; cursor: pointer; transition: all 0.2s;
        outline: none !important; box-shadow: none !important;
    }
    .navbar-user-btn:hover, .navbar-user-btn[aria-expanded="true"] {
        background: rgba(255,255,255,0.22) !important;
        border-color: rgba(255,255,255,0.4) !important;
        box-shadow: 0 4px 14px rgba(0,0,0,0.18) !important;
    }
    .navbar-user-btn::after { display: none !important; }
    .navbar-user-avatar {
        width: 32px; height: 32px; border-radius: 50%;
        background: linear-gradient(135deg, #52b788, #2d6a4f);
        display: flex; align-items: center; justify-content: center;
        font-size: 0.8rem; font-weight: 800; color: #fff;
        border: 2px solid rgba(255,255,255,0.3); overflow: hidden;
    }
    .navbar-user-name { font-size: 0.84rem; font-weight: 600; color: #fff; max-width: 88px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .navbar-user-chevron { font-size: 0.55rem; color: rgba(255,255,255,0.6); transition: transform 0.2s; }
    .navbar-user-btn[aria-expanded="true"] .navbar-user-chevron { transform: rotate(180deg); }

    .navbar-dropdown-menu {
        padding: 0.5rem !important; border: none !important;
        border-radius: 18px !important;
        box-shadow: 0 20px 56px rgba(0,0,0,0.14), 0 4px 16px rgba(0,0,0,0.07) !important;
        min-width: 250px !important; margin-top: 8px !important;
        overflow: hidden !important;
        animation: ddSlideIn .2s cubic-bezier(0.34,1.2,0.64,1);
    }
    @keyframes ddSlideIn {
        from { opacity:0; transform:translateY(-6px) scale(0.97); }
        to   { opacity:1; transform:translateY(0) scale(1); }
    }
    .navbar-dd-header {
        display: flex; align-items: center; gap: 0.75rem;
        padding: 0.85rem 0.9rem;
        background: linear-gradient(135deg, #f0faf5, #e8f4fd);
        border-radius: 12px; margin-bottom: 0.35rem;
    }
    .navbar-dd-avatar {
        width: 44px; height: 44px; border-radius: 50%;
        background: linear-gradient(135deg, #2d6a4f, #1e6091);
        display: flex; align-items: center; justify-content: center;
        font-size: 1.1rem; font-weight: 800; color: #fff;
        box-shadow: 0 3px 10px rgba(45,106,79,0.28); overflow: hidden;
    }
    .navbar-dd-info { flex: 1; min-width: 0; }
    .navbar-dd-name { font-size: 0.9rem; font-weight: 700; color: #1a1a2e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .navbar-dd-role { font-size: 0.68rem; color: #2d6a4f; font-weight: 600; display: flex; align-items: center; gap: .3rem; margin-top: 2px; }
    .navbar-dd-dot {
        width: 6px; height: 6px; border-radius: 50%; background: #2ecc71;
        box-shadow: 0 0 0 2px rgba(46,204,113,0.25);
        animation: dotPulse 2s ease-in-out infinite;
    }
    @keyframes dotPulse {
        0%,100% { box-shadow: 0 0 0 2px rgba(46,204,113,0.25); }
        50%      { box-shadow: 0 0 0 5px rgba(46,204,113,0); }
    }
    .navbar-dd-divider { height: 1px; background: #f0f2f5; margin: 0.3rem 0.2rem; }
    .navbar-dd-item {
        display: flex !important; align-items: center !important; gap: 0.7rem !important;
        padding: 0.6rem 0.8rem !important; border-radius: 10px !important;
        text-decoration: none !important; color: #1a1a2e !important;
        transition: all .15s !important; width: 100%;
    }
    .navbar-dd-item:hover { background: #f4f6f8 !important; transform: translateX(2px) !important; }
    .navbar-dd-item-danger:hover { background: #fef2f2 !important; }
    .navbar-dd-icon { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; flex-shrink: 0; }
    .navbar-dd-text { flex: 1; min-width: 0; }
    .navbar-dd-item-title { font-size: 0.86rem; font-weight: 600; color: #1a1a2e; line-height: 1.25; }
    .navbar-dd-item-sub   { font-size: 0.7rem; color: #9aa5b4; margin-top: 1px; }
    .navbar-dd-badge {
        background: linear-gradient(135deg,#2d6a4f,#1e6091); color:#fff;
        font-size:.62rem; font-weight:800; min-width:20px; height:20px;
        border-radius:10px; display:flex; align-items:center; justify-content:center; padding:0 4px;
    }
    .navbar-login-btn {
        display: flex; align-items: center; gap: .4rem;
        background: rgba(255,255,255,0.12);
        border: 1.5px solid rgba(255,255,255,0.22);
        border-radius: 50px; padding: .38rem 1rem;
        color: #fff !important; font-size: .83rem; font-weight: 600;
        text-decoration: none; transition: all .2s;
    }
    .navbar-login-btn:hover { background: rgba(255,255,255,0.22); transform: translateY(-1px); }
    .navbar-register-btn {
        display: flex; align-items: center; gap: .4rem;
        background: linear-gradient(135deg,#f4a261,#e07c3a);
        border: none; border-radius: 50px; padding: .38rem 1rem;
        color: #fff !important; font-size: .83rem; font-weight: 700;
        text-decoration: none; transition: all .25s;
        box-shadow: 0 3px 12px rgba(244,162,97,0.4);
    }
    .navbar-register-btn:hover { transform: translateY(-2px) scale(1.03); box-shadow: 0 6px 20px rgba(244,162,97,0.5); }

    @media (max-width: 991px) {
        .main-navbar .nav-link { border-radius: 8px; }
        .navbar-collapse { padding: .5rem 0; }
    }
    </style>
</head>
<body>

<!-- Top Bar -->
<div class="topbar py-1">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-6 d-none d-md-block">
                <small>
                    <i class="fas fa-phone me-1"></i> +62 896-2173-7799 &nbsp;|&nbsp;
                    <i class="fas fa-envelope me-1"></i> info@kamadifishfarm.com
                </small>
            </div>
            <div class="col-md-6 text-md-end text-center">
                <small>
                    <i class="fas fa-clock me-1"></i> Senin - Sabtu: 07.00 - 17.00 WIB
                </small>
            </div>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark main-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="<?= SITE_URL ?>/">
            <div class="brand-icon me-2">
                <i class="fas fa-fish"></i>
            </div>
            <div>
                <span class="brand-name">Kamadi</span>
                <small class="d-block brand-sub">Fish Farm</small>
            </div>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarMain">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="<?= SITE_URL ?>/">
                        <i class="fas fa-home me-1"></i> Beranda
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= SITE_URL ?>/#products">
                        <i class="fas fa-store me-1"></i> Produk
                    </a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <?php if (isLoggedIn()):
                    $userName   = sanitize($_SESSION['user_name'] ?? 'Akun');
                    $firstName  = sanitize(explode(' ', $_SESSION['user_name'] ?? 'Akun')[0]);
                    $initial    = strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1));
                    $userAvatar = $_SESSION['user_avatar'] ?? null;
                    $avatarUrl  = '';
                    if ($userAvatar && file_exists(UPLOAD_PATH . 'avatars/' . $userAvatar)) {
                        if (!str_starts_with($userAvatar, 'admin_')) {
                            $avatarUrl = UPLOAD_URL . 'avatars/' . $userAvatar;
                        }
                    }
                ?>
                    <a href="<?= SITE_URL ?>/cart.php" class="navbar-cart-btn" title="Keranjang">
                        <i class="fas fa-shopping-bag"></i>
                        <?php if ($cartCount > 0): ?>
                            <span class="navbar-cart-badge"><?= $cartCount ?></span>
                        <?php endif; ?>
                    </a>

                    <div class="dropdown">
                        <button class="navbar-user-btn dropdown-toggle" type="button"
                                data-bs-toggle="dropdown" data-bs-offset="0,8" aria-expanded="false">
                            <div class="navbar-user-avatar">
                                <?php if ($avatarUrl): ?>
                                    <img src="<?= $avatarUrl ?>" alt="<?= $firstName ?>" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
                                <?php else: ?>
                                    <?= $initial ?>
                                <?php endif; ?>
                            </div>
                            <span class="navbar-user-name d-none d-md-inline"><?= $firstName ?></span>
                            <i class="fas fa-chevron-down navbar-user-chevron d-none d-md-inline"></i>
                        </button>

                        <div class="dropdown-menu dropdown-menu-end navbar-dropdown-menu">
                            <div class="navbar-dd-header">
                                <div class="navbar-dd-avatar">
                                    <?php if ($avatarUrl): ?>
                                        <img src="<?= $avatarUrl ?>" alt="<?= $userName ?>" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
                                    <?php else: ?>
                                        <?= $initial ?>
                                    <?php endif; ?>
                                </div>
                                <div class="navbar-dd-info">
                                    <div class="navbar-dd-name"><?= $userName ?></div>
                                    <div class="navbar-dd-role"><span class="navbar-dd-dot"></span> Pelanggan</div>
                                </div>
                            </div>
                            <div class="navbar-dd-divider"></div>
                            <a class="navbar-dd-item" href="<?= SITE_URL ?>/profile.php">
                                <div class="navbar-dd-icon" style="background:#f3e8ff;color:#7b2d8b;"><i class="fas fa-user-circle"></i></div>
                                <div class="navbar-dd-text">
                                    <div class="navbar-dd-item-title">Profil Saya</div>
                                    <div class="navbar-dd-item-sub">Edit profil & foto</div>
                                </div>
                            </a>
                            <a class="navbar-dd-item" href="<?= SITE_URL ?>/order_status.php">
                                <div class="navbar-dd-icon" style="background:#f0faf5;color:#2d6a4f;"><i class="fas fa-box"></i></div>
                                <div class="navbar-dd-text">
                                    <div class="navbar-dd-item-title">Pesanan Saya</div>
                                    <div class="navbar-dd-item-sub">Lacak status pesanan</div>
                                </div>
                            </a>
                            <a class="navbar-dd-item" href="<?= SITE_URL ?>/cart.php">
                                <div class="navbar-dd-icon" style="background:#eff6ff;color:#1e6091;"><i class="fas fa-shopping-bag"></i></div>
                                <div class="navbar-dd-text">
                                    <div class="navbar-dd-item-title">Keranjang</div>
                                    <div class="navbar-dd-item-sub"><?= $cartCount ?> produk</div>
                                </div>
                                <?php if ($cartCount > 0): ?>
                                    <span class="navbar-dd-badge ms-auto"><?= $cartCount ?></span>
                                <?php endif; ?>
                            </a>
                            <div class="navbar-dd-divider"></div>
                            <a class="navbar-dd-item navbar-dd-item-danger" href="<?= SITE_URL ?>/logout.php">
                                <div class="navbar-dd-icon" style="background:#fef2f2;color:#e74c3c;"><i class="fas fa-sign-out-alt"></i></div>
                                <div class="navbar-dd-text">
                                    <div class="navbar-dd-item-title">Keluar</div>
                                    <div class="navbar-dd-item-sub">Sampai jumpa lagi!</div>
                                </div>
                            </a>
                        </div>
                    </div>

                <?php else: ?>
                    <a href="<?= SITE_URL ?>/login.php" class="navbar-login-btn">
                        <i class="fas fa-sign-in-alt me-1"></i>
                        <span class="d-none d-sm-inline">Masuk</span>
                    </a>
                    <a href="<?= SITE_URL ?>/register.php" class="navbar-register-btn">
                        <i class="fas fa-user-plus me-1"></i>
                        <span class="d-none d-sm-inline">Daftar</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- Flash Message -->
<div class="container mt-3">
    <?= showFlash() ?>
</div>
