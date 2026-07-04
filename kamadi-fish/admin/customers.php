<?php
$pageTitle = 'Kelola Pelanggan';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';

$pdo = getDB();

// ── Toggle status ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle') {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $id = sanitizeInt($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE users SET is_active=NOT is_active WHERE id=? AND role='customer'")->execute([$id]);
        setFlash('success', 'Status pelanggan diperbarui.');
    }
    header('Location: '.ADMIN_URL.'/customers.php'); exit;
}

// ── Statistik ──────────────────────────────────────────────
$stTotal    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn();
$stActive   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer' AND is_active=1")->fetchColumn();
$stOrders   = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$stRevenue  = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='verified'")->fetchColumn();

// ── Filter & sort ──────────────────────────────────────────
$search      = trim($_GET['search'] ?? '');
$filterStatus= $_GET['status']   ?? '';
$sortBy      = $_GET['sort']     ?? 'created_at';
$sortDir     = $_GET['dir']      === 'asc' ? 'ASC' : 'DESC';
$perPage     = 10;
$pageNum     = max(1,(int)($_GET['p'] ?? 1));
$offset      = ($pageNum-1)*$perPage;

$allowSort = ['name','email','total_orders','total_spent','created_at'];
if (!in_array($sortBy,$allowSort)) $sortBy = 'created_at';

$where  = ["u.role='customer'"];
$params = [];
if ($search) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if ($filterStatus === 'active')   { $where[] = "u.is_active=1"; }
if ($filterStatus === 'inactive') { $where[] = "u.is_active=0"; }
$whereStr = implode(' AND ', $where);

// Count
$stmtC = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $whereStr");
$stmtC->execute($params);
$totalCount = (int)$stmtC->fetchColumn();
$totalPages = max(1,ceil($totalCount/$perPage));

// Data
$stmt = $pdo->prepare("
    SELECT u.*,
           COUNT(o.id) as total_orders,
           COALESCE(SUM(CASE WHEN o.payment_status='verified' THEN o.total ELSE 0 END),0) as total_spent
    FROM users u
    LEFT JOIN orders o ON u.id=o.user_id
    WHERE $whereStr
    GROUP BY u.id
    ORDER BY $sortBy $sortDir
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$customers = $stmt->fetchAll();

function sortLink($col,$label,$cur,$dir) {
    $newDir = ($cur===$col && $dir==='DESC') ? 'asc' : 'desc';
    $arrow  = $cur===$col ? ($dir==='DESC'?'↓':'↑') : '↕';
    $qs     = http_build_query(array_filter(['search'=>$_GET['search']??'','status'=>$_GET['status']??'','sort'=>$col,'dir'=>$newDir]));
    return '<a href="?'.$qs.'" style="color:inherit;text-decoration:none;">'.$label.' <span style="opacity:.6;font-size:.7rem;">'.$arrow.'</span></a>';
}
?>

<style>
/* ── Stat ── */
.cp-stat { background:#fff; border-radius:14px; padding:1rem 1.2rem; box-shadow:0 2px 12px rgba(0,0,0,.06); border:1.5px solid #f0f0f0; display:flex; align-items:center; gap:.85rem; }
.cp-stat-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.05rem; flex-shrink:0; }
.cp-stat-num  { font-size:1.4rem; font-weight:800; line-height:1; }
.cp-stat-lbl  { font-size:.7rem; color:#888; margin-top:2px; }

/* ── Table ── */
.cp-table-wrap { background:#fff; border-radius:18px; box-shadow:0 3px 16px rgba(0,0,0,.07); overflow:hidden; border:1.5px solid #f0f0f0; }
.cp-table { font-size:.84rem; margin:0; }
.cp-table thead th { background:linear-gradient(135deg,#1b4332,#2d6a4f); color:rgba(255,255,255,.9); font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; padding:.85rem 1rem; border:none; white-space:nowrap; }
.cp-table thead th a { color:rgba(255,255,255,.9); }
.cp-table thead th a:hover { color:#fff; }
.cp-table tbody tr { border-bottom:1px solid #f4f5f7; transition:background .15s; }
.cp-table tbody tr:nth-child(even) { background:#fafbfc; }
.cp-table tbody tr:hover { background:#f0fdfd !important; }
.cp-table tbody td { padding:.85rem 1rem; vertical-align:middle; border:none; }

/* ── Avatar ── */
.cp-avatar { width:40px; height:40px; border-radius:50%; object-fit:cover; border:2px solid #f0f0f0; flex-shrink:0; }
.cp-avatar-placeholder { width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:.9rem; font-weight:800; color:#fff; flex-shrink:0; }

/* ── Btns ── */
.cp-btn { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:1.5px solid; font-size:.75rem; cursor:pointer; transition:all .15s; text-decoration:none; }
.cp-btn:hover { transform:scale(1.1); }
.cp-btn-view   { border-color:#b2ebeb; background:#f0fdfd; color:#00838f; }
.cp-btn-view:hover   { background:#00b8b8; color:#fff; }
.cp-btn-toggle-on  { border-color:#fde68a; background:#fffbeb; color:#92400e; }
.cp-btn-toggle-on:hover  { background:#f59e0b; color:#fff; border-color:#f59e0b; }
.cp-btn-toggle-off { border-color:#bbf7d0; background:#f0fdf4; color:#065f46; }
.cp-btn-toggle-off:hover { background:#10b981; color:#fff; border-color:#10b981; }

/* ── Filter ── */
.cp-filter { background:#fff; border-radius:14px; padding:.85rem 1.1rem; box-shadow:0 2px 10px rgba(0,0,0,.05); border:1.5px solid #f0f0f0; margin-bottom:1.2rem; }

/* ── Modal ── */
#custModal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:flex-start; justify-content:center; padding:2rem 1rem; overflow-y:auto; }
#custModal.show { display:flex; }
#custModal .modal-box { background:#fff; border-radius:20px; padding:0; max-width:600px; width:100%; box-shadow:0 20px 60px rgba(0,0,0,.2); overflow:hidden; margin:auto; }
.modal-head { background:linear-gradient(135deg,#1b4332,#2d6a4f); padding:1.3rem 1.5rem; color:#fff; display:flex; align-items:center; justify-content:space-between; }
.modal-body { padding:1.5rem; }
.modal-info-row { display:flex; justify-content:space-between; padding:.45rem 0; border-bottom:1px solid #f4f5f7; font-size:.85rem; }
.modal-info-row:last-child { border-bottom:none; }
.modal-info-lbl { color:#888; }
.modal-info-val { font-weight:600; text-align:right; }

/* ── Order mini row ── */
.mini-order { display:flex; justify-content:space-between; align-items:center; padding:.4rem .6rem; border-radius:8px; font-size:.78rem; border:1px solid #f0f0f0; margin-bottom:.35rem; background:#fafbfc; }
</style>

<!-- Detail Modal -->
<div id="custModal" onclick="if(event.target===this)closeCustModal()">
    <div class="modal-box">
        <div class="modal-head">
            <div class="d-flex align-items-center gap-3">
                <div id="mAvatar" class="cp-avatar-placeholder" style="width:48px;height:48px;"></div>
                <div>
                    <div id="mName" class="fw-bold" style="font-size:1.05rem;"></div>
                    <div id="mEmail" style="font-size:.78rem;opacity:.8;"></div>
                </div>
            </div>
            <button onclick="closeCustModal()" style="background:rgba(255,255,255,.2);border:none;color:#fff;width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:1.1rem;">&times;</button>
        </div>
        <div class="modal-body">
            <div class="row g-3 mb-3">
                <div class="col-6">
                    <div style="background:#f0fdfd;border-radius:12px;padding:.85rem;text-align:center;">
                        <div id="mOrders" style="font-size:1.4rem;font-weight:800;color:#006064;"></div>
                        <div style="font-size:.7rem;color:#888;">Total Pesanan</div>
                    </div>
                </div>
                <div class="col-6">
                    <div style="background:#f0fdf4;border-radius:12px;padding:.85rem;text-align:center;">
                        <div id="mSpent" style="font-size:1.1rem;font-weight:800;color:#065f46;"></div>
                        <div style="font-size:.7rem;color:#888;">Total Belanja</div>
                    </div>
                </div>
            </div>
            <h6 class="fw-bold mb-2" style="font-size:.85rem;color:#1a1a2e;">Informasi Kontak</h6>
            <div class="modal-info-row"><span class="modal-info-lbl">Telepon</span><span class="modal-info-val" id="mPhone"></span></div>
            <div class="modal-info-row"><span class="modal-info-lbl">Alamat</span><span class="modal-info-val" id="mAddr" style="max-width:300px;"></span></div>
            <div class="modal-info-row"><span class="modal-info-lbl">Status</span><span class="modal-info-val" id="mStatus"></span></div>
            <div class="modal-info-row"><span class="modal-info-lbl">Terdaftar</span><span class="modal-info-val" id="mJoined"></span></div>
            <div id="mOrdersSection" class="mt-3"></div>
        </div>
    </div>
</div>

<!-- ══ HEADER ══════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-bold mb-0">Kelola Pelanggan</h5>
        <small class="text-muted">Menampilkan <?= $totalCount ?> pelanggan</small>
    </div>
</div>

<!-- ══ STAT CARDS ══════════════════════════════════════════ -->
<div class="row g-3 mb-4">
    <?php
    $statDef = [
        ['val'=>$stTotal,             'label'=>'Total Pelanggan','icon'=>'users',      'color'=>'#1e6091','bg'=>'#dbeafe'],
        ['val'=>$stActive,            'label'=>'Pelanggan Aktif','icon'=>'user-check', 'color'=>'#065f46','bg'=>'#d1fae5'],
        ['val'=>$stOrders,            'label'=>'Total Pesanan',  'icon'=>'shopping-bag','color'=>'#92400e','bg'=>'#fef3c7'],
        ['val'=>formatRupiah($stRevenue),'label'=>'Total Pendapatan','icon'=>'wallet','color'=>'#4a0e8f','bg'=>'#ede9fe'],
    ];
    foreach ($statDef as $sc): ?>
    <div class="col-6 col-md-3">
        <div class="cp-stat">
            <div class="cp-stat-icon" style="background:<?= $sc['bg'] ?>;color:<?= $sc['color'] ?>;">
                <i class="fas fa-<?= $sc['icon'] ?>"></i>
            </div>
            <div>
                <div class="cp-stat-num" style="color:<?= $sc['color'] ?>;<?= is_string($sc['val'])&&strlen($sc['val'])>8?'font-size:1rem;':'' ?>"><?= $sc['val'] ?></div>
                <div class="cp-stat-lbl"><?= $sc['label'] ?></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- ══ FILTER ══════════════════════════════════════════════ -->
<div class="cp-filter">
    <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <div class="input-group input-group-sm">
                <span class="input-group-text" style="background:#f8fffe;border-color:#e0e0e0;"><i class="fas fa-search" style="color:#2d6a4f;"></i></span>
                <input type="text" name="search" class="form-control" placeholder="Cari nama, email, atau HP..."
                       value="<?= sanitize($search) ?>" style="border-color:#e0e0e0;">
            </div>
        </div>
        <div class="col-6 col-md-3">
            <select name="status" class="form-select form-select-sm" style="border-color:#e0e0e0;">
                <option value="">Semua Status</option>
                <option value="active"   <?= $filterStatus==='active'  ?'selected':'' ?>>✅ Aktif</option>
                <option value="inactive" <?= $filterStatus==='inactive'?'selected':'' ?>>❌ Nonaktif</option>
            </select>
        </div>
        <input type="hidden" name="sort" value="<?= sanitize($sortBy) ?>">
        <input type="hidden" name="dir"  value="<?= $sortDir==='ASC'?'asc':'desc' ?>">
        <div class="col-6 col-md-4 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary flex-fill" style="border-radius:8px;background:#2d6a4f;border-color:#2d6a4f;">
                <i class="fas fa-filter me-1"></i> Filter
            </button>
            <?php if ($search||$filterStatus): ?>
            <a href="<?= ADMIN_URL ?>/customers.php" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;" title="Reset">
                <i class="fas fa-times"></i>
            </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- ══ TABLE ═══════════════════════════════════════════════ -->
<div class="cp-table-wrap">
    <div style="padding:.85rem 1.2rem;border-bottom:1px solid #f0f0f0;display:flex;align-items:center;justify-content:space-between;">
        <div class="fw-bold" style="font-size:.9rem;"><i class="fas fa-users me-2" style="color:#2d6a4f;"></i>Daftar Pelanggan</div>
        <small class="text-muted">
            <?= $offset+1 ?>–<?= min($offset+$perPage,$totalCount) ?> dari <?= $totalCount ?>
        </small>
    </div>
    <div class="table-responsive">
        <table class="table cp-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th><?= sortLink('name','Nama',$sortBy,$sortDir) ?></th>
                    <th><?= sortLink('email','Email',$sortBy,$sortDir) ?></th>
                    <th>No. HP</th>
                    <th><?= sortLink('total_orders','Pesanan',$sortBy,$sortDir) ?></th>
                    <th><?= sortLink('total_spent','Total Belanja',$sortBy,$sortDir) ?></th>
                    <th>Status</th>
                    <th><?= sortLink('created_at','Terdaftar',$sortBy,$sortDir) ?></th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($customers)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-5">
                        <i class="fas fa-users fa-3x d-block mb-2 opacity-25"></i>
                        Tidak ada pelanggan ditemukan
                    </td>
                </tr>
            <?php else: ?>
            <?php
            $colors = ['#1e6091','#065f46','#7c3aed','#b45309','#991b1b','#0f766e'];
            foreach ($customers as $i => $c):
                $initial = strtoupper(substr($c['name'],0,1));
                $color   = $colors[ord($initial) % count($colors)];
                $avatarUrl = '';
                if ($c['avatar'] && !str_starts_with($c['avatar'],'admin_') && file_exists(UPLOAD_PATH.'avatars/'.$c['avatar'])) {
                    $avatarUrl = UPLOAD_URL.'avatars/'.$c['avatar'];
                }
            ?>
            <tr>
                <td style="color:#aaa;font-size:.78rem;"><?= $offset+$i+1 ?></td>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <?php if ($avatarUrl): ?>
                            <img src="<?= $avatarUrl ?>" class="cp-avatar" alt="<?= sanitize($c['name']) ?>">
                        <?php else: ?>
                            <div class="cp-avatar-placeholder" style="background:<?= $color ?>;"><?= $initial ?></div>
                        <?php endif; ?>
                        <div>
                            <div class="fw-semibold" style="font-size:.87rem;"><?= sanitize($c['name']) ?></div>
                            <small class="text-muted" style="font-size:.72rem;max-width:140px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                <?= sanitize($c['address']??'-') ?>
                            </small>
                        </div>
                    </div>
                </td>
                <td style="font-size:.83rem;"><?= sanitize($c['email']) ?></td>
                <td style="font-size:.83rem;"><?= sanitize($c['phone']??'-') ?></td>
                <td>
                    <span class="badge" style="background:#dbeafe;color:#1e40af;font-size:.75rem;padding:.32rem .7rem;border-radius:20px;">
                        <i class="fas fa-shopping-bag me-1" style="font-size:.65rem;"></i><?= $c['total_orders'] ?>
                    </span>
                </td>
                <td class="fw-bold" style="color:#065f46;font-size:.88rem;"><?= formatRupiah($c['total_spent']) ?></td>
                <td>
                    <?php if ($c['is_active']): ?>
                        <span class="badge" style="background:#d1fae5;color:#065f46;font-size:.75rem;padding:.32rem .7rem;border-radius:20px;">
                            <i class="fas fa-circle" style="font-size:.45rem;margin-right:3px;"></i>Aktif
                        </span>
                    <?php else: ?>
                        <span class="badge" style="background:#fee2e2;color:#991b1b;font-size:.75rem;padding:.32rem .7rem;border-radius:20px;">
                            <i class="fas fa-circle" style="font-size:.45rem;margin-right:3px;"></i>Nonaktif
                        </span>
                    <?php endif; ?>
                </td>
                <td><small class="text-muted" style="font-size:.75rem;"><?= formatDate($c['created_at']) ?></small></td>
                <td>
                    <div class="d-flex gap-1">
                        <!-- Detail -->
                        <button type="button"
                                onclick="openCustModal(<?= htmlspecialchars(json_encode([
                                    'id'=>$c['id'],'name'=>$c['name'],'email'=>$c['email'],
                                    'phone'=>$c['phone']??'-','address'=>$c['address']??'-',
                                    'is_active'=>$c['is_active'],'created_at'=>$c['created_at'],
                                    'total_orders'=>$c['total_orders'],'total_spent'=>$c['total_spent'],
                                    'avatar'=>$avatarUrl,'color'=>$color,'initial'=>$initial
                                ],ENT_QUOTES),ENT_QUOTES) ?>)"
                                class="cp-btn cp-btn-view" title="Lihat Detail">
                            <i class="fas fa-eye"></i>
                        </button>
                        <!-- Toggle status -->
                        <form method="POST" action="" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                            <button type="submit"
                                    class="cp-btn <?= $c['is_active']?'cp-btn-toggle-on':'cp-btn-toggle-off' ?>"
                                    title="<?= $c['is_active']?'Nonaktifkan':'Aktifkan' ?>"
                                    onclick="return confirm('<?= $c['is_active']?'Nonaktifkan':'Aktifkan' ?> pelanggan <?= addslashes($c['name']) ?>?')">
                                <i class="fas fa-<?= $c['is_active']?'ban':'check' ?>"></i>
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
                <?php if ($pageNum>1): ?>
                <li class="page-item">
                    <a class="page-link" href="?p=<?= $pageNum-1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($filterStatus) ?>&sort=<?= urlencode($sortBy) ?>&dir=<?= strtolower($sortDir) ?>"
                       style="border-radius:8px;border-color:#e0e0e0;"><i class="fas fa-chevron-left"></i></a>
                </li>
                <?php endif; ?>
                <?php for ($i=max(1,$pageNum-2);$i<=min($totalPages,$pageNum+2);$i++): ?>
                <li class="page-item <?= $i===$pageNum?'active':'' ?>">
                    <a class="page-link" href="?p=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($filterStatus) ?>&sort=<?= urlencode($sortBy) ?>&dir=<?= strtolower($sortDir) ?>"
                       style="border-radius:8px;<?= $i===$pageNum?'background:#2d6a4f;border-color:#2d6a4f;':'border-color:#e0e0e0;' ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                <?php if ($pageNum<$totalPages): ?>
                <li class="page-item">
                    <a class="page-link" href="?p=<?= $pageNum+1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($filterStatus) ?>&sort=<?= urlencode($sortBy) ?>&dir=<?= strtolower($sortDir) ?>"
                       style="border-radius:8px;border-color:#e0e0e0;"><i class="fas fa-chevron-right"></i></a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
function openCustModal(data) {
    // Avatar
    const av = document.getElementById('mAvatar');
    if (data.avatar) {
        av.style.cssText = 'width:48px;height:48px;border-radius:50%;overflow:hidden;flex-shrink:0;';
        av.innerHTML = '<img src="'+data.avatar+'" style="width:100%;height:100%;object-fit:cover;">';
    } else {
        av.style.cssText = 'width:48px;height:48px;border-radius:50%;background:'+data.color+';display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:800;color:#fff;flex-shrink:0;';
        av.textContent = data.initial;
    }
    document.getElementById('mName').textContent   = data.name;
    document.getElementById('mEmail').textContent  = data.email;
    document.getElementById('mOrders').textContent = data.total_orders;
    document.getElementById('mSpent').textContent  = 'Rp ' + parseInt(data.total_spent).toLocaleString('id-ID');
    document.getElementById('mPhone').textContent  = data.phone || '-';
    document.getElementById('mAddr').textContent   = data.address || '-';
    document.getElementById('mStatus').innerHTML   = data.is_active
        ? '<span style="background:#d1fae5;color:#065f46;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700;">Aktif</span>'
        : '<span style="background:#fee2e2;color:#991b1b;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700;">Nonaktif</span>';
    document.getElementById('mJoined').textContent = data.created_at;

    // Fetch recent orders
    document.getElementById('mOrdersSection').innerHTML = '<div class="text-muted small">Memuat riwayat pesanan...</div>';
    fetch('<?= ADMIN_URL ?>/customers.php?ajax=orders&uid='+data.id)
        .then(r=>r.json())
        .then(orders=>{
            if (!orders.length) { document.getElementById('mOrdersSection').innerHTML='<div class="text-muted small">Belum ada pesanan.</div>'; return; }
            let html = '<h6 class="fw-bold mb-2" style="font-size:.85rem;color:#1a1a2e;">Pesanan Terbaru</h6>';
            orders.forEach(o=>{
                const payColors = {verified:'#065f46',uploaded:'#1e40af',rejected:'#991b1b',pending:'#92400e'};
                const pc = payColors[o.payment_status]||'#888';
                const pb = {verified:'#d1fae5',uploaded:'#dbeafe',rejected:'#fee2e2',pending:'#fef3c7'}[o.payment_status]||'#f4f5f7';
                html += `<div class="mini-order">
                    <span style="font-family:'Courier New',monospace;font-size:.75rem;font-weight:700;">${o.order_number}</span>
                    <span style="font-size:.75rem;font-weight:700;color:#065f46;">Rp ${parseInt(o.total).toLocaleString('id-ID')}</span>
                    <span style="background:${pb};color:${pc};padding:.15rem .5rem;border-radius:20px;font-size:.68rem;font-weight:700;">${o.payment_status}</span>
                </div>`;
            });
            document.getElementById('mOrdersSection').innerHTML = html;
        }).catch(()=>{ document.getElementById('mOrdersSection').innerHTML=''; });

    document.getElementById('custModal').classList.add('show');
}
function closeCustModal() { document.getElementById('custModal').classList.remove('show'); }
</script>

<?php
// ── AJAX handler untuk modal orders ─────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'orders') {
    header('Content-Type: application/json');
    $uid = sanitizeInt($_GET['uid'] ?? 0);
    $rows = $pdo->prepare("SELECT order_number,total,payment_status,order_status,created_at FROM orders WHERE user_id=? ORDER BY created_at DESC LIMIT 5");
    $rows->execute([$uid]);
    echo json_encode($rows->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

require_once __DIR__ . '/includes/footer.php';
?>
