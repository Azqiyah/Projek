<?php
$pageTitle = 'Kelola Stok';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// ── Handle stock update ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Token tidak valid.');
    } else {
        $productId = sanitizeInt($_POST['product_id'] ?? 0);
        $type      = in_array($_POST['type'] ?? '', ['in','out','adjustment']) ? $_POST['type'] : 'in';
        $quantity  = sanitizeInt($_POST['quantity'] ?? 0);
        $note      = trim($_POST['note'] ?? '');

        if ($productId <= 0 || $quantity <= 0) {
            setFlash('danger', 'Jumlah stok tidak boleh kosong atau nol.');
        } else {
            $stmt = $pdo->prepare("SELECT id,name,stock FROM products WHERE id=? AND is_active=1");
            $stmt->execute([$productId]);
            $product = $stmt->fetch();

            if (!$product) {
                setFlash('danger', 'Produk tidak ditemukan.');
            } elseif ($type === 'out' && $quantity > $product['stock']) {
                setFlash('danger', 'Stok tidak mencukupi. Stok saat ini: '.$product['stock']);
            } else {
                $newStock = match($type) {
                    'in'  => $product['stock'] + $quantity,
                    'out' => $product['stock'] - $quantity,
                    default => $quantity
                };
                $pdo->beginTransaction();
                try {
                    $pdo->prepare("UPDATE products SET stock=?,updated_at=NOW() WHERE id=?")->execute([$newStock,$productId]);
                    $pdo->prepare("INSERT INTO stock_logs(product_id,type,quantity,note,created_by) VALUES(?,?,?,?,?)")->execute([$productId,$type,$quantity,$note?:null,$_SESSION['user_id']]);
                    $pdo->commit();
                    setFlash('success', '✅ Stok "'.$product['name'].'" berhasil diperbarui. Stok baru: '.$newStock);
                } catch (Exception $e) {
                    $pdo->rollBack();
                    setFlash('danger', 'Gagal memperbarui stok.');
                }
            }
        }
    }
    header('Location: '.ADMIN_URL.'/stock.php'); exit;
}

// ── Filter produk ──────────────────────────────────────────
$searchProd  = trim($_GET['search'] ?? '');
$filterStock = $_GET['stock_status'] ?? '';
$prodWhere   = ["p.is_active=1"];
$prodParams  = [];
if ($searchProd)  { $prodWhere[] = "(p.name LIKE ? OR c.name LIKE ?)"; $prodParams[] = "%$searchProd%"; $prodParams[] = "%$searchProd%"; }
if ($filterStock === 'available') { $prodWhere[] = "p.stock > 20"; }
elseif ($filterStock === 'low')   { $prodWhere[] = "p.stock > 0 AND p.stock <= 20"; }
elseif ($filterStock === 'empty') { $prodWhere[] = "p.stock = 0"; }

$prodWhereStr = implode(' AND ', $prodWhere);

// Pagination produk
$perPageProd  = 10;
$pageNumProd  = max(1,(int)($_GET['pp'] ?? 1));
$offsetProd   = ($pageNumProd-1)*$perPageProd;
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON p.category_id=c.id WHERE $prodWhereStr");
$stmtCount->execute($prodParams);
$totalProd  = (int)$stmtCount->fetchColumn();
$totalPagesProd = max(1,ceil($totalProd/$perPageProd));

$stmt = $pdo->prepare("
    SELECT p.*, c.name as category_name
    FROM products p LEFT JOIN categories c ON p.category_id=c.id
    WHERE $prodWhereStr ORDER BY p.stock ASC, p.name ASC
    LIMIT $perPageProd OFFSET $offsetProd
");
$stmt->execute($prodParams);
$products = $stmt->fetchAll();

// ── Filter riwayat ─────────────────────────────────────────
$logSearch   = trim($_GET['log_search'] ?? '');
$logType     = $_GET['log_type'] ?? '';
$logDateFrom = $_GET['log_from'] ?? '';
$logDateTo   = $_GET['log_to']   ?? '';
$logWhere    = ["1=1"];
$logParams   = [];
if ($logSearch)   { $logWhere[] = "(p.name LIKE ? OR u.name LIKE ?)"; $logParams[] = "%$logSearch%"; $logParams[] = "%$logSearch%"; }
if ($logType)     { $logWhere[] = "sl.type=?"; $logParams[] = $logType; }
if ($logDateFrom) { $logWhere[] = "DATE(sl.created_at)>=?"; $logParams[] = $logDateFrom; }
if ($logDateTo)   { $logWhere[] = "DATE(sl.created_at)<=?"; $logParams[] = $logDateTo; }
$logWhereStr = implode(' AND ', $logWhere);

$perPageLog  = 15;
$pageNumLog  = max(1,(int)($_GET['pl'] ?? 1));
$offsetLog   = ($pageNumLog-1)*$perPageLog;
$stmtLC = $pdo->prepare("SELECT COUNT(*) FROM stock_logs sl JOIN products p ON sl.product_id=p.id LEFT JOIN users u ON sl.created_by=u.id WHERE $logWhereStr");
$stmtLC->execute($logParams);
$totalLog     = (int)$stmtLC->fetchColumn();
$totalPagesLog = max(1,ceil($totalLog/$perPageLog));

$stmtL = $pdo->prepare("
    SELECT sl.*, p.name as product_name, p.stock as current_stock, u.name as admin_name
    FROM stock_logs sl JOIN products p ON sl.product_id=p.id LEFT JOIN users u ON sl.created_by=u.id
    WHERE $logWhereStr ORDER BY sl.created_at DESC LIMIT $perPageLog OFFSET $offsetLog
");
$stmtL->execute($logParams);
$stockLogs = $stmtL->fetchAll();

// ── Statistik ──────────────────────────────────────────────
$stTotal     = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1")->fetchColumn();
$stAvailable = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1 AND stock>20")->fetchColumn();
$stLow       = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1 AND stock>0 AND stock<=20")->fetchColumn();
$stEmpty     = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1 AND stock=0")->fetchColumn();
$stToday     = (int)$pdo->query("SELECT COUNT(*) FROM stock_logs WHERE DATE(created_at)=CURDATE()")->fetchColumn();

// ── Grafik stok bulanan (5 produk terbanyak keluar) ────────
$chartProducts = $pdo->query("
    SELECT p.id, p.name,
           SUM(CASE WHEN sl.type='out' THEN sl.quantity ELSE 0 END) as total_out,
           SUM(CASE WHEN sl.type='in'  THEN sl.quantity ELSE 0 END) as total_in
    FROM stock_logs sl JOIN products p ON sl.product_id=p.id
    WHERE sl.created_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
    GROUP BY sl.product_id ORDER BY total_out DESC LIMIT 5
")->fetchAll();
?>

<style>
/* ── Stat cards ── */
.sk-stat { background:#fff; border-radius:14px; padding:1rem 1.1rem; box-shadow:0 2px 12px rgba(0,0,0,.06); border:1.5px solid #f0f0f0; display:flex; align-items:center; gap:.85rem; transition:all .2s; cursor:pointer; text-decoration:none; }
.sk-stat:hover { transform:translateY(-3px); box-shadow:0 6px 20px rgba(0,0,0,.1); }
.sk-stat.active { border-width:2px; }
.sk-stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.05rem; flex-shrink:0; }
.sk-stat-num  { font-size:1.4rem; font-weight:800; line-height:1; }
.sk-stat-lbl  { font-size:.7rem; color:#888; margin-top:2px; }

/* ── Form card ── */
.sk-form { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); border:1.5px solid #f0f0f0; overflow:hidden; }
.sk-form-header { background:linear-gradient(135deg,#1b4332,#2d6a4f); padding:1rem 1.4rem; color:#fff; }
.sk-form-body   { padding:1.4rem; }

/* ── Table ── */
.sk-table-wrap { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); overflow:hidden; border:1.5px solid #f0f0f0; }
.sk-table-header { padding:1rem 1.4rem; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; justify-content:space-between; }
.sk-table { font-size:.84rem; margin:0; }
.sk-table thead th { background:linear-gradient(135deg,#1b4332,#2d6a4f); color:rgba(255,255,255,.9); font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; padding:.85rem 1rem; border:none; white-space:nowrap; }
.sk-table tbody tr { transition:background .15s; border-bottom:1px solid #f4f5f7; }
.sk-table tbody tr:nth-child(even) { background:#fafbfc; }
.sk-table tbody tr:hover { background:#f0fdfd !important; }
.sk-table tbody tr.row-empty { background:#fff8f8 !important; }
.sk-table tbody tr.row-low   { background:#fffbeb !important; }
.sk-table tbody td { padding:.85rem 1rem; vertical-align:middle; border:none; }

/* ── Stock bar ── */
.stock-bar-wrap { background:#f0f0f0; border-radius:6px; height:6px; min-width:60px; }
.stock-bar { height:100%; border-radius:6px; transition:width .5s; }

/* ── Status badge ── */
.sk-badge { display:inline-flex; align-items:center; gap:.3rem; padding:.32rem .75rem; border-radius:20px; font-size:.76rem; font-weight:700; }
.sk-available { background:#d1fae5; color:#065f46; }
.sk-low       { background:#fef3c7; color:#92400e; }
.sk-empty     { background:#fee2e2; color:#991b1b; }
.sk-in        { background:#d1fae5; color:#065f46; }
.sk-out       { background:#fee2e2; color:#991b1b; }
.sk-adj       { background:#dbeafe; color:#1e40af; }

/* ── Action btns ── */
.sk-btn { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:1.5px solid; font-size:.75rem; cursor:pointer; transition:all .15s; text-decoration:none; }
.sk-btn:hover { transform:scale(1.1); }
.sk-btn-add  { border-color:#b2ebeb; background:#f0fdfd; color:#00838f; }
.sk-btn-add:hover  { background:#00b8b8; color:#fff; }
.sk-btn-edit { border-color:#bfdbfe; background:#eff6ff; color:#1e6091; }
.sk-btn-edit:hover { background:#1e6091; color:#fff; }

/* ── Filter mini ── */
.sk-filter { background:#fff; border-radius:14px; padding:.85rem 1.1rem; box-shadow:0 2px 10px rgba(0,0,0,.05); border:1.5px solid #f0f0f0; margin-bottom:1rem; }

/* ── Confirm modal ── */
#skModal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center; }
#skModal.show { display:flex; }
#skModal .modal-box { background:#fff; border-radius:20px; padding:1.75rem; max-width:400px; width:90%; box-shadow:0 20px 60px rgba(0,0,0,.2); }
</style>

<!-- Confirm Modal -->
<div id="skModal">
    <div class="modal-box">
        <h5 class="fw-bold mb-2"><i class="fas fa-boxes text-warning me-2"></i>Konfirmasi Perubahan Stok</h5>
        <p class="text-muted small mb-1">Produk: <strong id="skModalProduct"></strong></p>
        <p class="text-muted small mb-3">Jenis: <strong id="skModalType"></strong> · Jumlah: <strong id="skModalQty"></strong></p>
        <div class="d-flex gap-2">
            <button onclick="document.getElementById('skModal').classList.remove('show')" class="btn btn-outline-secondary flex-fill" style="border-radius:10px;">Batal</button>
            <button id="skModalOk" class="btn btn-primary flex-fill" style="border-radius:10px;background:#2d6a4f;border-color:#2d6a4f;">Ya, Perbarui</button>
        </div>
    </div>
</div>

<!-- ══ HEADER ══════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Kelola Stok Produk</h5>
        <small class="text-muted">Pantau dan perbarui stok produk secara real-time</small>
    </div>
    <a href="<?= ADMIN_URL ?>/reports.php?export=excel" class="btn btn-sm btn-success fw-semibold" style="border-radius:10px;">
        <i class="fas fa-file-excel me-1"></i> Export Excel
    </a>
</div>

<!-- ══ STAT CARDS ══════════════════════════════════════════ -->
<div class="row g-2 mb-4">
    <?php
    $statDef = [
        ['val'=>$stTotal,    'label'=>'Total Produk',    'icon'=>'fish',              'color'=>'#1e6091','bg'=>'#dbeafe','filter'=>''],
        ['val'=>$stAvailable,'label'=>'Tersedia',         'icon'=>'check-circle',      'color'=>'#065f46','bg'=>'#d1fae5','filter'=>'available'],
        ['val'=>$stLow,      'label'=>'Stok Menipis',    'icon'=>'exclamation-circle','color'=>'#92400e','bg'=>'#fef3c7','filter'=>'low'],
        ['val'=>$stEmpty,    'label'=>'Stok Habis',      'icon'=>'times-circle',      'color'=>'#991b1b','bg'=>'#fee2e2','filter'=>'empty'],
        ['val'=>$stToday,    'label'=>'Perubahan Hari Ini','icon'=>'sync-alt',         'color'=>'#4a0e8f','bg'=>'#ede9fe','filter'=>''],
    ];
    foreach ($statDef as $sc):
        $href     = ADMIN_URL.'/stock.php?stock_status='.$sc['filter'];
        $isActive = $filterStock === $sc['filter'] && $sc['filter'] !== '';
    ?>
    <div class="col-6 col-md-4 col-xl-<?= $sc['filter']==='' ? '2' : '2' ?>">
        <a href="<?= $href ?>" class="sk-stat <?= $isActive?'active':'' ?>"
           style="border-color:<?= $isActive?$sc['color']:'#f0f0f0' ?>;">
            <div class="sk-stat-icon" style="background:<?= $sc['bg'] ?>;color:<?= $sc['color'] ?>;">
                <i class="fas fa-<?= $sc['icon'] ?>"></i>
            </div>
            <div>
                <div class="sk-stat-num" style="color:<?= $sc['color'] ?>;"><?= $sc['val'] ?></div>
                <div class="sk-stat-lbl"><?= $sc['label'] ?></div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">

<!-- ══ FORM UPDATE STOK ════════════════════════════════════ -->
<div class="col-lg-4">
    <div class="sk-form">
        <div class="sk-form-header">
            <h6 class="mb-0 fw-bold"><i class="fas fa-edit me-2"></i> Perbarui Stok</h6>
            <small style="color:rgba(255,255,255,.7);">Tambah, kurangi, atau sesuaikan stok</small>
        </div>
        <div class="sk-form-body">
            <form method="POST" action="" id="stockForm">
                <?= csrfField() ?>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Produk <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-fish" style="color:#2d6a4f;"></i></span>
                        <select name="product_id" id="selProduct" class="form-select" required style="border-color:#e0e0e0;">
                            <option value="">— Pilih Produk —</option>
                            <?php foreach ($pdo->query("SELECT id,name,stock FROM products WHERE is_active=1 ORDER BY name")->fetchAll() as $p): ?>
                                <option value="<?= $p['id'] ?>" data-stock="<?= $p['stock'] ?>"><?= sanitize($p['name']) ?> (<?= $p['stock'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="currentStockInfo" class="mt-1" style="font-size:.75rem;color:#888;"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Jenis Perubahan <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-exchange-alt" style="color:#2d6a4f;"></i></span>
                        <select name="type" id="selType" class="form-select" required style="border-color:#e0e0e0;">
                            <option value="in">➕ Tambah Stok (Masuk)</option>
                            <option value="out">➖ Kurangi Stok (Keluar)</option>
                            <option value="adjustment">🔧 Penyesuaian (Set Nilai)</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Jumlah <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-sort-numeric-up" style="color:#2d6a4f;"></i></span>
                        <input type="number" name="quantity" id="inpQty" class="form-control"
                               min="1" placeholder="Masukkan jumlah stok" required style="border-color:#e0e0e0;">
                    </div>
                    <div id="typeHint" class="form-text text-muted"></div>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold">Keterangan</label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-comment" style="color:#2d6a4f;"></i></span>
                        <textarea name="note" class="form-control" rows="2"
                                  placeholder="Contoh: Restock dari supplier..." style="border-color:#e0e0e0;"></textarea>
                    </div>
                </div>

                <button type="button" onclick="confirmStock()"
                        class="btn w-100 fw-bold" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;border-radius:12px;padding:.75rem;">
                    <i class="fas fa-save me-2"></i> Perbarui Stok
                </button>
            </form>
        </div>
    </div>

    <!-- Grafik -->
    <div class="sk-form mt-3">
        <div class="sk-form-header">
            <h6 class="mb-0 fw-bold"><i class="fas fa-chart-bar me-2"></i> Pergerakan Stok (3 Bulan)</h6>
        </div>
        <div style="padding:1rem;">
            <canvas id="stockChart" height="200"></canvas>
        </div>
    </div>
</div>

<!-- ══ TABEL PRODUK ═══════════════════════════════════════ -->
<div class="col-lg-8">

    <!-- Filter produk -->
    <div class="sk-filter">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-search" style="color:#2d6a4f;"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Cari produk atau kategori..."
                           value="<?= sanitize($searchProd) ?>" style="border-color:#e0e0e0;">
                </div>
            </div>
            <div class="col-6 col-md-4">
                <select name="stock_status" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                    <option value="">Semua Stok</option>
                    <option value="available" <?= $filterStock==='available'?'selected':'' ?>>✅ Tersedia</option>
                    <option value="low"       <?= $filterStock==='low'      ?'selected':'' ?>>⚠️ Menipis</option>
                    <option value="empty"     <?= $filterStock==='empty'    ?'selected':'' ?>>❌ Habis</option>
                </select>
            </div>
            <div class="col-6 col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill" style="border-radius:8px;background:#2d6a4f;border-color:#2d6a4f;"><i class="fas fa-filter"></i></button>
                <?php if ($searchProd||$filterStock): ?>
                <a href="<?= ADMIN_URL ?>/stock.php" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;" title="Reset"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>
            <!-- Preserve log filters -->
            <?php if ($logSearch)   echo '<input type="hidden" name="log_search" value="'.sanitize($logSearch).'">'; ?>
            <?php if ($logType)     echo '<input type="hidden" name="log_type"   value="'.sanitize($logType).'">'; ?>
            <?php if ($logDateFrom) echo '<input type="hidden" name="log_from"   value="'.sanitize($logDateFrom).'">'; ?>
            <?php if ($logDateTo)   echo '<input type="hidden" name="log_to"     value="'.sanitize($logDateTo).'">'; ?>
        </form>
    </div>

    <!-- Tabel produk -->
    <div class="sk-table-wrap mb-4">
        <div class="sk-table-header">
            <div class="fw-bold" style="font-size:.9rem;"><i class="fas fa-boxes me-2" style="color:#2d6a4f;"></i>Status Stok Produk</div>
            <small class="text-muted">Menampilkan <?= $offsetProd+1 ?>–<?= min($offsetProd+$perPageProd,$totalProd) ?> dari <?= $totalProd ?></small>
        </div>
        <div class="table-responsive">
            <table class="table sk-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Produk</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($products)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada produk ditemukan</td></tr>
                <?php else: ?>
                <?php foreach ($products as $i => $p):
                    $rowClass = $p['stock'] == 0 ? 'row-empty' : ($p['stock'] <= 20 ? 'row-low' : '');
                    $maxStock = 500;
                    $barPct   = min(100, round(($p['stock']/$maxStock)*100));
                    $barColor = $p['stock'] == 0 ? '#ef4444' : ($p['stock'] <= 20 ? '#f59e0b' : '#10b981');
                ?>
                <tr class="<?= $rowClass ?>">
                    <td style="color:#aaa;font-size:.78rem;"><?= $offsetProd+$i+1 ?></td>
                    <td>
                        <div class="fw-semibold" style="font-size:.87rem;"><?= sanitize($p['name']) ?></div>
                        <small class="text-muted"><?= formatRupiah($p['price']) ?> / <?= sanitize($p['unit']) ?></small>
                    </td>
                    <td><span class="badge bg-light text-dark" style="font-size:.72rem;"><?= sanitize($p['category_name']??'-') ?></span></td>
                    <td>
                        <div class="fw-bold" style="font-size:.95rem;color:<?= $barColor ?>;"><?= $p['stock'] ?></div>
                        <div class="stock-bar-wrap mt-1">
                            <div class="stock-bar" style="width:<?= $barPct ?>%;background:<?= $barColor ?>;"></div>
                        </div>
                    </td>
                    <td>
                        <?php if ($p['stock'] == 0): ?>
                            <span class="sk-badge sk-empty"><i class="fas fa-times" style="font-size:.65rem;"></i> Habis</span>
                        <?php elseif ($p['stock'] <= 20): ?>
                            <span class="sk-badge sk-low"><i class="fas fa-exclamation" style="font-size:.65rem;"></i> Menipis</span>
                        <?php else: ?>
                            <span class="sk-badge sk-available"><i class="fas fa-check" style="font-size:.65rem;"></i> Tersedia</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            <a href="<?= ADMIN_URL ?>/stock.php#stockForm"
                               onclick="fillForm(<?= $p['id'] ?>,'<?= addslashes($p['name']) ?>',<?= $p['stock'] ?>)"
                               class="sk-btn sk-btn-add" title="Update Stok">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a href="<?= ADMIN_URL ?>/products_edit.php?id=<?= $p['id'] ?>"
                               class="sk-btn sk-btn-edit" title="Edit Produk">
                                <i class="fas fa-cog"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <!-- Pagination produk -->
        <?php if ($totalPagesProd > 1): ?>
        <div class="d-flex justify-content-center py-2" style="border-top:1px solid #f0f0f0;">
            <nav><ul class="pagination pagination-sm mb-0" style="gap:.2rem;">
                <?php for ($i=1;$i<=$totalPagesProd;$i++): ?>
                <li class="page-item <?= $i===$pageNumProd?'active':'' ?>">
                    <a class="page-link" href="?pp=<?= $i ?>&search=<?= urlencode($searchProd) ?>&stock_status=<?= urlencode($filterStock) ?>"
                       style="border-radius:8px;<?= $i===$pageNumProd?'background:#2d6a4f;border-color:#2d6a4f;':'' ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
            </ul></nav>
        </div>
        <?php endif; ?>
    </div>

    <!-- Filter riwayat -->
    <div class="sk-filter">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-search" style="color:#2d6a4f;"></i></span>
                    <input type="text" name="log_search" class="form-control" placeholder="Produk / admin..."
                           value="<?= sanitize($logSearch) ?>" style="border-color:#e0e0e0;">
                </div>
            </div>
            <div class="col-4 col-md-2">
                <select name="log_type" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                    <option value="">Semua Jenis</option>
                    <option value="in"         <?= $logType==='in'        ?'selected':'' ?>>Masuk</option>
                    <option value="out"        <?= $logType==='out'       ?'selected':'' ?>>Keluar</option>
                    <option value="adjustment" <?= $logType==='adjustment'?'selected':'' ?>>Penyesuaian</option>
                </select>
            </div>
            <div class="col-4 col-md-2">
                <input type="date" name="log_from" class="form-control form-control-sm" value="<?= sanitize($logDateFrom) ?>" style="border-color:#e0e0e0;">
            </div>
            <div class="col-4 col-md-2">
                <input type="date" name="log_to" class="form-control form-control-sm" value="<?= sanitize($logDateTo) ?>" style="border-color:#e0e0e0;">
            </div>
            <div class="col-12 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-fill" style="border-radius:8px;background:#2d6a4f;border-color:#2d6a4f;"><i class="fas fa-filter"></i></button>
                <?php if ($logSearch||$logType||$logDateFrom||$logDateTo): ?>
                <a href="<?= ADMIN_URL ?>/stock.php" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>
            <?php if ($searchProd)   echo '<input type="hidden" name="search"       value="'.sanitize($searchProd).'">'; ?>
            <?php if ($filterStock)  echo '<input type="hidden" name="stock_status" value="'.sanitize($filterStock).'">'; ?>
        </form>
    </div>

    <!-- Tabel riwayat -->
    <div class="sk-table-wrap">
        <div class="sk-table-header">
            <div class="fw-bold" style="font-size:.9rem;"><i class="fas fa-history me-2" style="color:#2d6a4f;"></i>Riwayat Perubahan Stok</div>
            <small class="text-muted"><?= $totalLog ?> entri</small>
        </div>
        <div class="table-responsive">
            <table class="table sk-table">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Jenis</th>
                        <th>Jumlah</th>
                        <th>Keterangan</th>
                        <th>Admin</th>
                        <th>Waktu</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($stockLogs)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada riwayat</td></tr>
                <?php else: ?>
                <?php foreach ($stockLogs as $log):
                    $badgeClass = match($log['type']) { 'in'=>'sk-in','out'=>'sk-out',default=>'sk-adj' };
                    $badgeIcon  = match($log['type']) { 'in'=>'arrow-up','out'=>'arrow-down',default=>'sync-alt' };
                    $badgeLabel = match($log['type']) { 'in'=>'Masuk','out'=>'Keluar',default=>'Penyesuaian' };
                ?>
                <tr>
                    <td>
                        <div class="fw-semibold" style="font-size:.83rem;"><?= sanitize($log['product_name']) ?></div>
                    </td>
                    <td>
                        <span class="sk-badge <?= $badgeClass ?>">
                            <i class="fas fa-<?= $badgeIcon ?>" style="font-size:.65rem;"></i>
                            <?= $badgeLabel ?>
                        </span>
                    </td>
                    <td class="fw-bold" style="font-size:.9rem;"><?= $log['quantity'] ?></td>
                    <td style="max-width:160px;"><small class="text-muted"><?= sanitize($log['note']??'-') ?></small></td>
                    <td><small><?= sanitize($log['admin_name']??'-') ?></small></td>
                    <td><small class="text-muted" style="font-size:.75rem;"><?= formatDateTime($log['created_at']) ?></small></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <!-- Pagination log -->
        <?php if ($totalPagesLog > 1): ?>
        <div class="d-flex justify-content-center py-2" style="border-top:1px solid #f0f0f0;">
            <nav><ul class="pagination pagination-sm mb-0" style="gap:.2rem;">
                <?php for ($i=1;$i<=$totalPagesLog;$i++): ?>
                <li class="page-item <?= $i===$pageNumLog?'active':'' ?>">
                    <a class="page-link" href="?pl=<?= $i ?>&log_search=<?= urlencode($logSearch) ?>&log_type=<?= urlencode($logType) ?>&log_from=<?= urlencode($logDateFrom) ?>&log_to=<?= urlencode($logDateTo) ?>"
                       style="border-radius:8px;<?= $i===$pageNumLog?'background:#2d6a4f;border-color:#2d6a4f;':'' ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
            </ul></nav>
        </div>
        <?php endif; ?>
    </div>

</div><!-- col-lg-8 -->
</div><!-- row -->

<?php
$chartLabels = json_encode(array_column($chartProducts,'name'));
$chartOut    = json_encode(array_column($chartProducts,'total_out'));
$chartIn     = json_encode(array_column($chartProducts,'total_in'));
?>

<script>
// ── Confirm submit ────────────────────────────────────────
function confirmStock() {
    const sel  = document.getElementById('selProduct');
    const type = document.getElementById('selType');
    const qty  = document.getElementById('inpQty');
    if (!sel.value||!qty.value||parseInt(qty.value)<=0) {
        alert('Pilih produk dan masukkan jumlah yang valid.');
        return;
    }
    const labels = {in:'Tambah Stok',out:'Kurangi Stok',adjustment:'Penyesuaian'};
    document.getElementById('skModalProduct').textContent = sel.options[sel.selectedIndex].text;
    document.getElementById('skModalType').textContent    = labels[type.value];
    document.getElementById('skModalQty').textContent     = qty.value;
    document.getElementById('skModal').classList.add('show');
    document.getElementById('skModalOk').onclick = function() {
        document.getElementById('skModal').classList.remove('show');
        document.getElementById('stockForm').submit();
    };
}
document.getElementById('skModal').addEventListener('click',function(e){if(e.target===this)this.classList.remove('show');});

// ── Fill form dari tombol tabel ───────────────────────────
function fillForm(id, name, stock) {
    const sel = document.getElementById('selProduct');
    for (let opt of sel.options) { if (parseInt(opt.value)===id) { opt.selected=true; break; } }
    document.getElementById('currentStockInfo').textContent = 'Stok saat ini: ' + stock;
}

// ── Info stok saat produk dipilih ─────────────────────────
document.getElementById('selProduct').addEventListener('change',function(){
    const opt = this.options[this.selectedIndex];
    const st  = opt.dataset.stock;
    document.getElementById('currentStockInfo').textContent = st !== undefined ? 'Stok saat ini: '+st : '';
});

// ── Hint tipe ─────────────────────────────────────────────
document.getElementById('selType').addEventListener('change',function(){
    const hints = {in:'Masukkan jumlah yang akan ditambahkan ke stok.',out:'Masukkan jumlah yang akan dikurangi dari stok.',adjustment:'Masukkan nilai stok akhir yang diinginkan.'};
    document.getElementById('typeHint').textContent = hints[this.value]||'';
});

// ── Chart ─────────────────────────────────────────────────
const ctx = document.getElementById('stockChart').getContext('2d');
new Chart(ctx,{
    type:'bar',
    data:{
        labels:<?= $chartLabels ?>,
        datasets:[
            {label:'Keluar',data:<?= $chartOut ?>,backgroundColor:'rgba(239,68,68,.8)',borderRadius:6,borderSkipped:false},
            {label:'Masuk', data:<?= $chartIn  ?>,backgroundColor:'rgba(16,185,129,.8)',borderRadius:6,borderSkipped:false}
        ]
    },
    options:{
        responsive:true,
        interaction:{mode:'index',intersect:false},
        plugins:{legend:{position:'top',labels:{font:{family:'Poppins',size:11},usePointStyle:true}}},
        scales:{
            x:{grid:{display:false},ticks:{font:{family:'Poppins',size:9},color:'#888',maxRotation:30}},
            y:{grid:{color:'rgba(0,0,0,.04)'},ticks:{font:{family:'Poppins',size:10},color:'#888'}}
        }
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
