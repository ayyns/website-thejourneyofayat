<?php
/**
 * Sidebar Component
 */
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$currentUser = Auth::user();
?>
<!-- Mobile Menu Button -->
<button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle menu">☰</button>
<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">📖</div>
        <div>
            <h1>Journey of Ayat</h1>
            <span class="subtitle">Dashboard Guru</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a href="index.php" class="nav-item <?= $currentPage === 'index' ? 'active' : '' ?>">
            <span class="nav-icon">📊</span>
            <span>Dashboard</span>
        </a>
        <a href="siswa.php" class="nav-item <?= ($currentPage === 'siswa' || $currentPage === 'detail') ? 'active' : '' ?>">
            <span class="nav-icon">👥</span>
            <span>Data Santri</span>
        </a>
        <a href="riwayat.php" class="nav-item <?= $currentPage === 'riwayat' ? 'active' : '' ?>">
            <span class="nav-icon">🎮</span>
            <span>Riwayat Bermain</span>
        </a>
        <a href="soal.php" class="nav-item <?= $currentPage === 'soal' ? 'active' : '' ?>">
            <span class="nav-icon">📝</span>
            <span>Bank Soal</span>
        </a>
        <a href="materi.php" class="nav-item <?= $currentPage === 'materi' ? 'active' : '' ?>">
            <span class="nav-icon">📚</span>
            <span>Materi</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <?php if ($currentUser):
            $userName = $currentUser['nama'] ?? '';
            $userEmail = $currentUser['email'] ?? '';
            // Buat inisial dari nama, fallback ke email
            if (!empty($userName)) {
                $parts = explode(' ', trim($userName));
                $initials = strtoupper(substr($parts[0], 0, 1));
                if (count($parts) > 1) {
                    $initials .= strtoupper(substr(end($parts), 0, 1));
                }
            } else {
                $initials = strtoupper(substr($userEmail, 0, 1));
            }
        ?>
        <div class="sidebar-user">
            <div class="sidebar-user-avatar">
                <?= $initials ?>
            </div>
            <div class="sidebar-user-info">
                <?php if (!empty($userName)): ?>
                <span class="sidebar-user-name"><?= htmlspecialchars($userName) ?></span>
                <?php endif; ?>
                <span class="sidebar-user-email"><?= htmlspecialchars($userEmail) ?></span>
            </div>
        </div>
        <a href="logout.php" class="nav-item logout-item" id="logoutBtn">
            <span class="nav-icon">🚪</span>
            <span>Keluar</span>
        </a>
        <?php endif; ?>
        <p>© 2026 The Journey of Ayat</p>
    </div>
</aside>

<script>
(function() {
    const btn = document.getElementById('mobileMenuBtn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!btn || !sidebar || !overlay) return;

    function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('active');
        btn.innerHTML = '✕';
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
        btn.innerHTML = '☰';
        document.body.style.overflow = '';
    }

    btn.addEventListener('click', function() {
        if (sidebar.classList.contains('open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    overlay.addEventListener('click', closeSidebar);

    // Close sidebar on nav link click (mobile)
    sidebar.querySelectorAll('.nav-item').forEach(function(link) {
        link.addEventListener('click', function() {
            if (window.innerWidth <= 768) {
                closeSidebar();
            }
        });
    });

    // Auto-close on resize to desktop
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            closeSidebar();
        }
    });
})();
</script>

