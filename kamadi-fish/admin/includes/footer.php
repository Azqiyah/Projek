    </div><!-- end admin-content -->
</div><!-- end admin-main -->

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
// Sidebar toggle for mobile
const sidebarToggle = document.getElementById('sidebarToggle');
const sidebar = document.getElementById('adminSidebar');
if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener('click', function() {
        sidebar.classList.toggle('show');
    });
}

// Confirm delete
document.querySelectorAll('.btn-delete').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        if (!confirm('Yakin ingin menghapus data ini?')) {
            e.preventDefault();
        }
    });
});

// Poll unread chat badge
(function pollUnreadChat() {
    const badge = document.getElementById('adminChatBadge');
    if (!badge) return;
    function check() {
        fetch('<?= SITE_URL ?>/admin/chat_api.php?action=unread_total')
            .then(r => r.json())
            .then(data => {
                if (data.count > 0) {
                    badge.textContent = data.count;
                    badge.style.display = 'inline-flex';
                } else {
                    badge.style.display = 'none';
                }
            }).catch(() => {});
    }
    check();
    setInterval(check, 10000);
})();
</script>
<?php if (isset($extraJs)) echo $extraJs; ?>
</body>
</html>
