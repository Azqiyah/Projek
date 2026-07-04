<?php
$pageTitle = 'Ulasan Pelanggan';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// ── Toggle approve ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $id     = sanitizeInt($_POST['id'] ?? 0);

    if ($action === 'approve') {
        $pdo->prepare("UPDATE reviews SET is_approved=1 WHERE id=?")->execute([$id]);
        setFlash('success', 'Ulasan ditampilkan.');
    } elseif ($action === 'hide') {
        $pdo->prepare("UPDATE reviews SET is_approved=0 WHERE id=?")->execute([$id]);
        setFlash('warning', 'Ulasan disembunyikan.');
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM reviews WHERE id=?")->execute([$id]);
        setFlash('success', 'Ulasan dihapus.');
    }
    header('Location: '.ADMIN_URL.'/reviews.php'); exit;
}

// ── Statistik ──────────────────────────────────────────────
$stTotal    = (int)$pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
$stApproved = (int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE is_approved=1")->fetchColumn();
$stHidden   = (int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE is_approved=0")->fetchColumn();
$stAvgRaw   = (float)$pdo->query("SELECT COALESCE(AVG(rating),0) FROM reviews WHERE is_approved=1")->fetchColumn();
$stAvg      = number_format($stAvgRaw, 1);

// Rating breakdown
$ratingRows = $pdo->query("SELECT rating, COUNT(*) as cnt FROM reviews GROUP BY rating ORDER BY rating DESC")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Filter ────────────────────────────────────────────────
$search      = trim($_GET['search'] ?? '');
$filterRating= $_GET['rating']  ?? '';
$filterShow  = $_GET['show']    ?? '';
$perPage     = 15;
$pageNum     = max(1,(int)($_GET['p'] ?? 1));
$offset      = ($pageNum-1)*$perPage;

$where  = ["1=1"];
$params = [];
if ($search)       { $where[] = "(u.name LIKE ? OR p.name LIKE ? OR r.comment LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filterRating) { $where[] = "r.rating=?"; $params[] = $filterRating; }
if ($filterShow === 'shown')  { $where[] = "r.is_approved=1"; }
if ($filterShow === 'hidden') { $where[] = "r.is_approved=0"; }
$whereStr = implode(' AND ', $where);

$stmtC = $pdo->prepare("SELECT COUNT(*) FROM reviews r JOIN users u ON r.user_id=u.id LEFT JOIN products p ON r.product_id=p.id WHERE $whereStr");
$stmtC->execute($params);
$totalCount = (int)$stmtC->fetchColumn();
$totalPages = max(1,ceil($totalCount/$perPage));

$stmt = $pdo->prepare("
    SELECT r.*, u.name as user_name, u.avatar as user_avatar,
           p.name as product_name, o.order_number
    FROM reviews r
    JOIN users u ON r.user_id=u.id
    LEFT JOIN products p ON r.product_id=p.id
    JOIN orders o ON r.order_id=o.id
    WHERE $whereStr
    ORDER BY r.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$reviews = $stmt->fetchAll();
?>

<style>
.rv-stat { background:#fff; border-radius:14px; padding:1rem 1.2rem; box-shadow:0 2px 12px rgba(0,0,0,.06); border:1.5px solid #f0f0f0; display:flex; align-items:center; gap:.85rem; }
.rv-stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.05rem; flex-shrink:0; }
.rv-stat-num  { font-size:1.4rem; font-weight:800; line-height:1; }
.rv-stat-lbl  { font-size:.7rem; color:#888; margin-top:2px; }

.rv-card { background:#fff; border-radius:14px; border:1.5px solid #f0f0f0; box-shadow:0 2px 10px rgba(0,0,0,.05); transition:all .2s; }
.rv-card:hover { box-shadow:0 6px 20px rgba(0,0,0,.1); border-color:#e0e0e0; }
.rv-card.hidden-card { opacity:.6; border-style:dashed; }

.stars { color:#f59e0b; font-size:.95rem; letter-spacing:1px; }
.stars-gray { color:#d1d5db; }

.rv-filter { background:#fff; border-radius:14px; padding:.85rem 1.1rem; box-shadow:0 2px 10px rgba(0,0,0,.05); border:1.5px solid #f0f0f0; margin-bottom:1.2rem; }

.rv-table-wrap { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); overflow:hidden; border:1.5px solid #f0f0f0; }
.rv-table thead th { background:linear-gradient(135deg,#1b4332,#2d6a4f); color:rgba(255,255,255,.9); font-size:.72rem; font-weight:700; text-transform:uppercase; padding:.85rem 1rem; border:none; }
.rv-table tbody tr { border-bottom:1px solid #f4f5f7; transition:background .15s; }
.rv-table tbody tr:nth-child(even) { background:#fafbfc; }
.rv-table tbody tr:hover { background:#f0fdfd !important; }
.rv-table tbody td { padding:.85rem 1rem; vertical-align:middle; border:none; font-size:.84rem; }

.rv-btn { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:1.5px solid; font-size:.75rem; cursor:pointer; transition:all .15s; }
.rv-btn:hover { transform:scale(1.1); }
.rv-btn-show   { border-color:#b2ebeb; background:#f0fdfd; color:#00838f; }
.rv-btn-show:hover   { background:#00b8b8; color:#fff; }
.rv-btn-hide   { border-color:#fde68a; background:#fffbeb; color:#92400e; }
.rv-btn-hide:hover   { background:#f59e0b; color:#fff; border-color:#f59e0b; }
.rv-btn-del    { border-color:#fecaca; background:#fef2f2; color:#dc2626; }
.rv-btn-del:hover    { background:#dc2626; color:#fff; border-color:#dc2626; }

.rating-bar-wrap { background:#f0f0f0; border-radius:6px; height:7px; flex:1; }
.rating-bar      { height:100%; border-radius:6px; background:linear-gradient(90deg,#f59e0b,#fbbf24); }

.rv-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; }
.rv-avatar-ph { width:36px; height:36px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:.85rem; font-weight:800; color:#fff; flex-shrink:0; }
</style>

<!-- ══ HEADER ══════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Ulasan Pelanggan</h5>
        <small class="text-muted"><?= $totalCount ?> ulasan ditemukan</small>
    </div>
</div>

<!-- ══ STAT CARDS ══════════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="rv-stat">
            <div class="rv-stat-icon" style="background:#dbeafe;color:#1e40af;"><i class="fas fa-star"></i></div>
            <div>
                <div class="rv-stat-num" style="color:#1e40af;"><?= $stTotal ?></div>
                <div class="rv-stat-lbl">Total Ulasan</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="rv-stat">
            <div class="rv-stat-icon" style="background:#d1fae5;color:#065f46;"><i class="fas fa-check-circle"></i></div>
            <div>
                <div class="rv-stat-num" style="color:#065f46;"><?= $stApproved ?></div>
                <div class="rv-stat-lbl">Ditampilkan</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="rv-stat">
            <div class="rv-stat-icon" style="background:#fef3c7;color:#92400e;"><i class="fas fa-eye-slash"></i></div>
            <div>
                <div class="rv-stat-num" style="color:#92400e;"><?= $stHidden ?></div>
                <div class="rv-stat-lbl">Disembunyikan</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="rv-stat">
            <div class="rv-stat-icon" style="background:#fef9c3;color:#b45309;"><i class="fas fa-star-half-alt"></i></div>
            <div>
                <div class="rv-stat-num" style="color:#b45309;"><?= $stAvg ?>★</div>
                <div class="rv-stat-lbl">Rating Rata-rata</div>
            </div>
        </div>
    </div>
</div>

<!-- Rating breakdown -->
<?php if ($stTotal > 0): ?>
<div class="rv-filter mb-4">
    <div class="fw-semibold mb-3" style="font-size:.88rem;color:#1a1a2e;"><i class="fas fa-chart-bar me-2" style="color:#2d6a4f;"></i>Distribusi Rating</div>
    <div class="d-flex flex-column gap-2">
        <?php for ($s=5;$s>=1;$s--): 
            $cnt = $ratingRows[$s] ?? 0;
            $pct = $stTotal > 0 ? round($cnt/$stTotal*100) : 0;
        ?>
        <div class="d-flex align-items-center gap-2" style="font-size:.82rem;">
            <span style="min-width:20px;color:#888;"><?= $s ?>★</span>
            <div class="rating-bar-wrap">
                <div class="rating-bar" style="width:<?= $pct ?>%;"></div>
            </div>
            <span style="min-width:45px;color:#888;"><?= $cnt ?> (<?= $pct ?>%)</span>
        </div>
        <?php endfor; ?>
    </div>
</div>
<?php endif; ?>

<!-- ══ FILTER ══════════════════════════════════════════════ -->
<div class="rv-filter">
    <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <div class="input-group input-group-sm">
                <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-search" style="color:#2d6a4f;"></i></span>
                <input type="text" name="search" class="form-control" placeholder="Cari nama, produk, atau komentar..."
                       value="<?= sanitize($search) ?>" style="border-color:#e0e0e0;">
            </div>
        </div>
        <div class="col-6 col-md-2">
            <select name="rating" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua Rating</option>
                <?php for ($s=5;$s>=1;$s--): ?>
                <option value="<?= $s ?>" <?= $filterRating==(string)$s?'selected':'' ?>><?= $s ?> Bintang</option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select name="show" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua</option>
                <option value="shown"  <?= $filterShow==='shown' ?'selected':'' ?>>✅ Ditampilkan</option>
                <option value="hidden" <?= $filterShow==='hidden'?'selected':'' ?>>🔒 Disembunyikan</option>
            </select>
        </div>
        <div class="col-12 col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary flex-fill" style="border-radius:8px;background:#2d6a4f;border-color:#2d6a4f;">
                <i class="fas fa-filter me-1"></i> Filter
            </button>
            <?php if ($search||$filterRating||$filterShow): ?>
            <a href="<?= ADMIN_URL ?>/reviews.php" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;" title="Reset">
                <i class="fas fa-times"></i>
            </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ══ TABEL ULASAN ════════════════════════════════════════ -->
<div class="rv-table-wrap">
    <div style="padding:.85rem 1.2rem;border-bottom:1px solid #f0f0f0;display:flex;align-items:center;justify-content:space-between;">
        <div class="fw-bold" style="font-size:.9rem;"><i class="fas fa-comments me-2" style="color:#2d6a4f;"></i>Daftar Ulasan</div>
        <small class="text-muted"><?= $offset+1 ?>–<?= min($offset+$perPage,$totalCount) ?> dari <?= $totalCount ?></small>
    </div>
    <div class="table-responsive">
        <table class="table rv-table mb-0">
            <thead>
                <tr>
                    <th>Pelanggan</th>
                    <th>Produk</th>
                    <th>Rating</th>
                    <th>Komentar</th>
                    <th>No. Pesanan</th>
                    <th>Waktu</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($reviews)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-5">
                        <i class="fas fa-star fa-3x d-block mb-2 opacity-25"></i>
                        Belum ada ulasan
                    </td>
                </tr>
            <?php else: ?>
            <?php
            $avatarColors = ['#1e6091','#065f46','#7c3aed','#b45309','#991b1b'];
            foreach ($reviews as $rv):
                $initial = strtoupper(substr($rv['user_name'],0,1));
                $aColor  = $avatarColors[ord($initial) % count($avatarColors)];
                $avatarUrl = '';
                if ($rv['user_avatar'] && !str_starts_with($rv['user_avatar'],'admin_') && file_exists(UPLOAD_PATH.'avatars/'.$rv['user_avatar'])) {
                    $avatarUrl = UPLOAD_URL.'avatars/'.$rv['user_avatar'];
                }
                $stars = str_repeat('★',$rv['rating']).str_repeat('☆',5-$rv['rating']);
            ?>
            <tr class="<?= !$rv['is_approved']?'rv-card hidden-card':'' ?>">
                <!-- Pelanggan -->
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($avatarUrl): ?>
                            <img src="<?= $avatarUrl ?>" class="rv-avatar" alt="">
                        <?php else: ?>
                            <div class="rv-avatar-ph" style="background:<?= $aColor ?>;"><?= $initial ?></div>
                        <?php endif; ?>
                        <span class="fw-semibold" style="font-size:.85rem;"><?= sanitize($rv['user_name']) ?></span>
                    </div>
                </td>
                <!-- Produk -->
                <td style="font-size:.82rem;color:#555;max-width:140px;">
                    <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                        <?= sanitize($rv['product_name'] ?? '-') ?>
                    </div>
                </td>
                <!-- Rating -->
                <td>
                    <div class="stars" style="font-size:.88rem;"><?= $stars ?></div>
                    <div style="font-size:.7rem;color:#888;"><?= $rv['rating'] ?>/5</div>
                </td>
                <!-- Komentar -->
                <td style="max-width:220px;">
                    <?php if ($rv['comment']): ?>
                        <div style="font-size:.82rem;color:#444;font-style:italic;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                            "<?= sanitize($rv['comment']) ?>"
                        </div>
                    <?php else: ?>
                        <span class="text-muted small">—</span>
                    <?php endif; ?>
                </td>
                <!-- No. Pesanan -->
                <td>
                    <a href="<?= ADMIN_URL ?>/order_detail.php?id=<?= $rv['order_id'] ?>"
                       style="font-family:'Courier New',monospace;font-size:.75rem;font-weight:700;background:#f4f5f7;padding:.2rem .45rem;border-radius:6px;text-decoration:none;color:#1a1a2e;">
                        <?= sanitize($rv['order_number']) ?>
                    </a>
                </td>
                <!-- Waktu -->
                <td><small class="text-muted" style="font-size:.75rem;"><?= formatDateTime($rv['created_at']) ?></small></td>
                <!-- Status -->
                <td>
                    <?php if ($rv['is_approved']): ?>
                        <span class="badge" style="background:#d1fae5;color:#065f46;font-size:.72rem;padding:.3rem .7rem;border-radius:20px;">
                            <i class="fas fa-eye me-1" style="font-size:.6rem;"></i>Tampil
                        </span>
                    <?php else: ?>
                        <span class="badge" style="background:#f3f4f6;color:#6b7280;font-size:.72rem;padding:.3rem .7rem;border-radius:20px;">
                            <i class="fas fa-eye-slash me-1" style="font-size:.6rem;"></i>Tersembunyi
                        </span>
                    <?php endif; ?>
                </td>
                <!-- Aksi -->
                <td>
                    <div class="d-flex gap-1">
                        <?php if ($rv['is_approved']): ?>
                        <form method="POST" action="" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="hide">
                            <input type="hidden" name="id" value="<?= $rv['id'] ?>">
                            <button type="submit" class="rv-btn rv-btn-hide" title="Sembunyikan">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </form>
                        <?php else: ?>
                        <form method="POST" action="" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="id" value="<?= $rv['id'] ?>">
                            <button type="submit" class="rv-btn rv-btn-show" title="Tampilkan">
                                <i class="fas fa-eye"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" action="" class="d-inline" onsubmit="return confirm('Hapus ulasan ini?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $rv['id'] ?>">
                            <button type="submit" class="rv-btn rv-btn-del" title="Hapus">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="d-flex justify-content-between align-items-center px-3 py-3" style="border-top:1px solid #f0f0f0;">
        <small class="text-muted">Halaman <?= $pageNum ?> dari <?= $totalPages ?></small>
        <nav>
            <ul class="pagination pagination-sm mb-0" style="gap:.2rem;">
                <?php for ($i=max(1,$pageNum-2);$i<=min($totalPages,$pageNum+2);$i++): ?>
                <li class="page-item <?= $i===$pageNum?'active':'' ?>">
                    <a class="page-link" href="?p=<?= $i ?>&search=<?= urlencode($search) ?>&rating=<?= urlencode($filterRating) ?>&show=<?= urlencode($filterShow) ?>"
                       style="border-radius:8px;<?= $i===$pageNum?'background:#2d6a4f;border-color:#2d6a4f;':'' ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
