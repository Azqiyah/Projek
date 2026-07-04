<?php
$currentAdminPage = basename($_SERVER['PHP_SELF']);

// Load admin avatar — selalu refresh dari DB
$pdo  = getDB();
$stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$row = $stmt->fetch();
$_SESSION['user_avatar'] = $row['avatar'] ?? null;

$adminAvatar = $_SESSION['user_avatar'] ?? null;
// Hanya tampilkan jika prefix "admin_" — tidak bocor ke foto customer
$adminAvatarUrl = ($adminAvatar && str_starts_with($adminAvatar, 'admin_')
                   && file_exists(UPLOAD_PATH . 'avatars/' . $adminAvatar))
                  ? UPLOAD_URL . 'avatars/' . $adminAvatar : '';
$adminInitial = strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1));
?>
<!-- Sidebar -->
<div class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
        <div class="d-flex align-items-center">
            <div class="me-2" style="font-size:1.5rem; color:#52b788;">
                <i class="fas fa-fish"></i>
            </div>
            <div>
                <div class="text-white fw-bold" style="font-size:0.95rem;">Kamadi Fish Farm</div>
                <small style="color:rgba(255,255,255,0.5); font-size:0.7rem;">Admin Panel</small>
            </div>
        </div>
    </div>

    <nav class="mt-3 pb-4">
        <div class="nav-section">Menu Utama</div>
        <a href="<?= ADMIN_URL ?>/index.php" class="nav-link <?= $currentAdminPage === 'index.php' ? 'active' : '' ?>">
            <i class="fas fa-tachometer-alt me-2"></i> Dashboard
        </a>

        <div class="nav-section mt-2">Produk & Stok</div>
        <a href="<?= ADMIN_URL ?>/products.php" class="nav-link <?= $currentAdminPage === 'products.php' ? 'active' : '' ?>">
            <i class="fas fa-fish me-2"></i> Produk
        </a>
        <a href="<?= ADMIN_URL ?>/stock.php" class="nav-link <?= $currentAdminPage === 'stock.php' ? 'active' : '' ?>">
            <i class="fas fa-boxes me-2"></i> Kelola Stok
        </a>

        <div class="nav-section mt-2">Transaksi</div>
        <a href="<?= ADMIN_URL ?>/orders.php" class="nav-link <?= $currentAdminPage === 'orders.php' ? 'active' : '' ?>">
            <i class="fas fa-shopping-bag me-2"></i> Pesanan
        </a>
        <a href="<?= ADMIN_URL ?>/verify_payment.php" class="nav-link <?= $currentAdminPage === 'verify_payment.php' ? 'active' : '' ?>">
            <i class="fas fa-check-circle me-2"></i> Verifikasi Bayar
        </a>

        <div class="nav-section mt-2">Pelanggan & Laporan</div>
        <a href="<?= ADMIN_URL ?>/customers.php" class="nav-link <?= $currentAdminPage === 'customers.php' ? 'active' : '' ?>">
            <i class="fas fa-users me-2"></i> Pelanggan
        </a>
        <a href="<?= ADMIN_URL ?>/chat.php" class="nav-link <?= $currentAdminPage === 'chat.php' ? 'active' : '' ?> d-flex align-items-center justify-content-between">
            <span><i class="fas fa-comments me-2"></i> Chat</span>
            <span class="badge bg-danger rounded-pill" id="adminChatBadge" style="display:none; font-size:0.65rem;"></span>
        </a>
        <a href="<?= ADMIN_URL ?>/reviews.php" class="nav-link <?= $currentAdminPage === 'reviews.php' ? 'active' : '' ?>">
            <i class="fas fa-star me-2"></i> Ulasan
        </a>
        <a href="<?= ADMIN_URL ?>/reports.php" class="nav-link <?= $currentAdminPage === 'reports.php' ? 'active' : '' ?>">
            <i class="fas fa-chart-bar me-2"></i> Laporan
        </a>

        <div class="nav-section mt-2">Lainnya</div>
        <a href="<?= ADMIN_URL ?>/profile.php" class="nav-link <?= $currentAdminPage === 'profile.php' ? 'active' : '' ?>">
            <i class="fas fa-user-circle me-2"></i> Profil Saya
        </a>
        <a href="<?= SITE_URL ?>/" class="nav-link" target="_blank">
            <i class="fas fa-external-link-alt me-2"></i> Lihat Toko
        </a>
        <a href="<?= ADMIN_URL ?>/logout.php" class="nav-link text-danger-emphasis"
           onclick="return confirm('Yakin ingin keluar?')">
            <i class="fas fa-sign-out-alt me-2"></i> Keluar
        </a>
    </nav>
</div>

<!-- Main Content Wrapper -->
<div class="admin-main">
    <!-- Top Bar -->
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-sm btn-light d-md-none" id="sidebarToggle" style="border-radius:10px;">
                <i class="fas fa-bars"></i>
            </button>
            <div>
                <div class="fw-bold" style="font-size:0.9rem; color:#1a1a2e; line-height:1.2;">
                    <?= isset($pageTitle) ? sanitize($pageTitle) : 'Dashboard' ?>
                </div>
                <div style="font-size:0.72rem; color:#aaa;">
                    <?= date('l, d F Y') ?>
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="<?= SITE_URL ?>/" target="_blank"
               class="admin-topbar-store-btn d-none d-md-flex">
                <i class="fas fa-store"></i>
                <span>Lihat Toko</span>
            </a>

            <!-- Notification bell -->
            <div class="dropdown" id="notifDropdown">
                <button class="admin-topbar-icon-btn" id="notifBtn"
                        data-bs-toggle="dropdown" data-bs-offset="0,8"
                        aria-expanded="false" title="Notifikasi">
                    <i class="fas fa-bell"></i>
                    <span class="admin-topbar-notif-dot" id="notifDot" style="display:none;"></span>
                </button>

                <div class="dropdown-menu dropdown-menu-end p-0"
                     style="min-width:340px; border-radius:18px; border:none;
                            box-shadow:0 20px 56px rgba(0,0,0,0.14), 0 4px 16px rgba(0,0,0,0.07);
                            overflow:hidden; margin-top:8px;">
                    <!-- Header -->
                    <div class="d-flex align-items-center justify-content-between px-3 py-2"
                         style="background:linear-gradient(135deg,#f0faf5,#e8f4fd);
                                border-bottom:1px solid #eaecf0;">
                        <span class="fw-bold" style="font-size:0.88rem; color:#1a1a2e;">
                            <i class="fas fa-bell me-2 text-primary"></i>Notifikasi
                        </span>
                        <span id="notifCount" class="badge bg-danger rounded-pill" style="font-size:0.65rem;"></span>
                    </div>
                    <!-- List -->
                    <div id="notifList" style="max-height:360px; overflow-y:auto;">
                        <div class="text-center text-muted py-4" style="font-size:0.82rem;">
                            <i class="fas fa-spinner fa-spin d-block mb-2" style="font-size:1.5rem;"></i>
                            Memuat notifikasi...
                        </div>
                    </div>
                    <!-- Footer -->
                    <div class="text-center py-2" style="border-top:1px solid #f0f2f5;">
                        <a href="<?= ADMIN_URL ?>/orders.php" class="text-decoration-none"
                           style="font-size:0.78rem; color:#2d6a4f; font-weight:600;">
                            Lihat semua pesanan <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Admin user dropdown -->
            <div class="dropdown">
                <button class="admin-user-btn dropdown-toggle"
                        data-bs-toggle="dropdown"
                        data-bs-offset="0,8"
                        aria-expanded="false">
                    <div class="admin-user-avatar">
                        <?php if ($adminAvatarUrl): ?>
                            <img src="<?= $adminAvatarUrl ?>" alt="<?= sanitize($_SESSION['user_name'] ?? 'Admin') ?>"
                                 style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
                        <?php else: ?>
                            <?= $adminInitial ?>
                        <?php endif; ?>
                    </div>
                    <div class="admin-user-info d-none d-md-block">
                        <div class="admin-user-name"><?= sanitize($_SESSION['user_name'] ?? 'Admin') ?></div>
                        <div class="admin-user-role">Administrator</div>
                    </div>
                    <i class="fas fa-chevron-down admin-user-chevron d-none d-md-inline"></i>
                </button>

                <div class="dropdown-menu dropdown-menu-end admin-user-dropdown">
                    <!-- Header -->
                    <div class="admin-dd-header">
                        <div class="admin-dd-avatar">
                            <?php if ($adminAvatarUrl): ?>
                                <img src="<?= $adminAvatarUrl ?>" alt="Admin"
                                     style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
                            <?php else: ?>
                                <?= $adminInitial ?>
                            <?php endif; ?>
                        </div>
                        <div class="admin-dd-info">
                            <div class="admin-dd-name"><?= sanitize($_SESSION['user_name'] ?? 'Admin') ?></div>
                            <div class="admin-dd-role">
                                <span class="admin-dd-dot"></span> Super Admin
                            </div>
                        </div>
                    </div>
                    <div class="admin-dd-divider"></div>
                    <a class="admin-dd-item" href="<?= ADMIN_URL ?>/profile.php">
                        <div class="admin-dd-icon" style="background:#f3e8ff;color:#7b2d8b;">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        <div class="admin-dd-text">
                            <div class="admin-dd-item-title">Profil Saya</div>
                            <div class="admin-dd-item-sub">Edit profil & foto</div>
                        </div>
                    </a>
                    <a class="admin-dd-item" href="<?= SITE_URL ?>/" target="_blank">
                        <div class="admin-dd-icon" style="background:#f0faf5;color:#2d6a4f;">
                            <i class="fas fa-store"></i>
                        </div>
                        <div class="admin-dd-text">
                            <div class="admin-dd-item-title">Lihat Toko</div>
                            <div class="admin-dd-item-sub">Buka halaman publik</div>
                        </div>
                        <i class="fas fa-external-link-alt" style="font-size:0.65rem;color:#aaa;"></i>
                    </a>
                    <a class="admin-dd-item" href="<?= ADMIN_URL ?>/chat.php">
                        <div class="admin-dd-icon" style="background:#eff6ff;color:#1e6091;">
                            <i class="fas fa-comments"></i>
                        </div>
                        <div class="admin-dd-text">
                            <div class="admin-dd-item-title">Chat Pelanggan</div>
                            <div class="admin-dd-item-sub">Balas pesan masuk</div>
                        </div>
                    </a>
                    <div class="admin-dd-divider"></div>
                    <a class="admin-dd-item admin-dd-item-danger"
                       href="<?= ADMIN_URL ?>/logout.php"
                       onclick="return confirm('Yakin ingin keluar?')">
                        <div class="admin-dd-icon" style="background:#fef2f2;color:#e74c3c;">
                            <i class="fas fa-sign-out-alt"></i>
                        </div>
                        <div class="admin-dd-text">
                            <div class="admin-dd-item-title">Keluar</div>
                            <div class="admin-dd-item-sub">Akhiri sesi admin</div>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Flash Message -->
    <div class="admin-content pb-0">
        <?= showFlash() ?>
    </div>

    <div class="admin-content">

<script>
// ── Notifikasi Admin ──────────────────────────────────────
(function() {
    const ADMIN_URL = '<?= ADMIN_URL ?>';

    function iconFor(type) {
        const map = {
            payment:   { icon: 'fa-file-invoice-dollar', bg: '#fff3e0', color: '#e65100' },
            order:     { icon: 'fa-shopping-bag',        bg: '#e8f4fd', color: '#1e6091' },
            chat:      { icon: 'fa-comments',            bg: '#f0faf5', color: '#2d6a4f' },
            cancelled: { icon: 'fa-times-circle',        bg: '#fef2f2', color: '#e74c3c' },
        };
        return map[type] || { icon: 'fa-bell', bg: '#f4f5f7', color: '#888' };
    }

    function timeAgo(dateStr) {
        const diff = Math.floor((Date.now() - new Date(dateStr)) / 1000);
        if (diff < 60)   return diff + ' detik lalu';
        if (diff < 3600) return Math.floor(diff / 60) + ' menit lalu';
        if (diff < 86400) return Math.floor(diff / 3600) + ' jam lalu';
        return Math.floor(diff / 86400) + ' hari lalu';
    }

    function loadNotif() {
        fetch(ADMIN_URL + '/notif_api.php')
            .then(r => r.json())
            .then(data => {
                const dot   = document.getElementById('notifDot');
                const count = document.getElementById('notifCount');
                const list  = document.getElementById('notifList');
                const total = data.length;

                dot.style.display  = total > 0 ? 'block' : 'none';
                count.textContent  = total > 0 ? total : '';
                count.style.display = total > 0 ? 'inline-block' : 'none';

                if (total === 0) {
                    list.innerHTML = `
                        <div class="text-center text-muted py-4" style="font-size:0.82rem;">
                            <i class="fas fa-check-circle d-block mb-2 text-success" style="font-size:1.8rem;"></i>
                            Tidak ada notifikasi baru
                        </div>`;
                    return;
                }

                list.innerHTML = data.map(n => {
                    const ic = iconFor(n.type);
                    return `
                    <a href="${n.url}" class="d-flex align-items-start gap-3 px-3 py-2 text-decoration-none
                               notif-item" style="border-bottom:1px solid #f4f5f7; transition:background .15s;"
                       onmouseover="this.style.background='#f8f9fb'"
                       onmouseout="this.style.background=''">
                        <div style="width:36px;height:36px;border-radius:10px;background:${ic.bg};
                                    color:${ic.color};display:flex;align-items:center;
                                    justify-content:center;flex-shrink:0;margin-top:2px;">
                            <i class="fas ${ic.icon}" style="font-size:0.85rem;"></i>
                        </div>
                        <div style="flex:1;min-width:0;">
                            <div style="font-size:0.82rem;font-weight:600;color:#1a1a2e;
                                        white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                ${n.title}
                            </div>
                            <div style="font-size:0.73rem;color:#888;margin-top:1px;
                                        white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                ${n.message}
                            </div>
                            <div style="font-size:0.68rem;color:#bbb;margin-top:2px;">
                                <i class="fas fa-clock me-1"></i>${timeAgo(n.time)}
                            </div>
                        </div>
                    </a>`;
                }).join('');
            })
            .catch(() => {});
    }

    // Load saat dropdown dibuka
    document.getElementById('notifBtn').addEventListener('click', loadNotif);

    // Auto-refresh dot setiap 60 detik (cek di background)
    function checkDot() {
        fetch(ADMIN_URL + '/notif_api.php')
            .then(r => r.json())
            .then(data => {
                document.getElementById('notifDot').style.display = data.length > 0 ? 'block' : 'none';
            }).catch(() => {});
    }
    checkDot();
    setInterval(checkDot, 60000);
})();
</script>
