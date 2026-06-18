<?php
/**
 * Halaman Data Siswa
 * Menampilkan daftar semua siswa dengan fitur CRUD (Create, Update, Delete)
 */
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

Auth::requireLogin();

$client = new SupabaseClient();

// ── Handle POST actions ──────────────────────────────────
$flashMessage = '';
$flashType    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $nama  = trim($_POST['nama'] ?? '');
        $kelas = trim($_POST['kelas'] ?? '');
        if (!empty($nama) && !empty($kelas)) {
            $ok = $client->createSiswa($nama, $kelas);
            $flashMessage = $ok ? 'Santri berhasil ditambahkan!' : 'Gagal menambahkan santri.';
            $flashType    = $ok ? 'success' : 'error';
        }
    } elseif ($action === 'update') {
        $id    = $_POST['id'] ?? '';
        $nama  = trim($_POST['nama'] ?? '');
        $kelas = trim($_POST['kelas'] ?? '');
        if (!empty($id) && !empty($nama) && !empty($kelas)) {
            $ok = $client->updateSiswa($id, $nama, $kelas);
            $flashMessage = $ok ? 'Data santri berhasil diperbarui!' : 'Gagal memperbarui data santri.';
            $flashType    = $ok ? 'success' : 'error';
        }
    } elseif ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        if (!empty($id)) {
            $ok = $client->deleteSiswa($id);
            $flashMessage = $ok ? 'Santri berhasil dihapus!' : 'Gagal menghapus santri.';
            $flashType    = $ok ? 'success' : 'error';
        }
    }

    // PRG pattern: store flash in session, then redirect
    session_start();
    $_SESSION['flash_message'] = $flashMessage;
    $_SESSION['flash_type']    = $flashType;

    // Preserve current filters (including kelas)
    $redirectKelas = $_POST['redirect_kelas'] ?? $_GET['kelas'] ?? '';
    $qs = http_build_query(array_filter([
        'kelas' => $redirectKelas,
    ]));
    header('Location: siswa.php' . ($qs ? '?' . $qs : ''));
    exit;
}

// ── Read flash message from session ──────────────────────
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['flash_message'])) {
    $flashMessage = $_SESSION['flash_message'];
    $flashType    = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// ── Fetch data ───────────────────────────────────────────
$search      = $_GET['search'] ?? '';
$filterKelas = $_GET['kelas'] ?? '';

$siswaList = $client->getSiswa($search, $filterKelas);
$kelasList = $client->getKelasList();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Data Santri - The Journey of Ayat. Kelola dan lihat profil santri.">
    <title>Data Santri | The Journey of Ayat</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/components/sidebar.php'; ?>

    <main class="main-content">
        <!-- Flash Message -->
        <?php if (!empty($flashMessage)): ?>
        <div class="flash-message flash-<?= e($flashType) ?>" id="flashMessage">
            <span class="flash-icon"><?= $flashType === 'success' ? '✅' : '❌' ?></span>
            <span><?= e($flashMessage) ?></span>
            <button class="flash-close" onclick="this.parentElement.remove()">✕</button>
        </div>
        <?php endif; ?>

        <div class="page-header animate-in">
            <h2>👥 Data Santri</h2>
            <p>Pilih kelas terlebih dahulu untuk melihat daftar santri.</p>
        </div>

        <?php if (empty($filterKelas)): ?>
        <!-- ═══ Tampilan Pemilih Kelas ═══ -->
        <div class="kelas-picker animate-in">
            <div class="kelas-picker-title">🏫 Pilih Kelas</div>
            <p class="kelas-picker-subtitle">Silakan pilih kelas yang ingin ditampilkan data santrinya</p>
            <div class="kelas-cards">
                <a href="siswa.php?kelas=Kelas+3" class="kelas-card kelas-card-3" id="pilihKelas3">
                    <div class="kelas-card-icon">📗</div>
                    <div class="kelas-card-number">3</div>
                    <div class="kelas-card-label">Kelas 3</div>
                    <div class="kelas-card-desc">Santri Tingkat Dasar</div>
                    <div class="kelas-card-arrow">→</div>
                </a>
                <a href="siswa.php?kelas=Kelas+4" class="kelas-card kelas-card-4" id="pilihKelas4">
                    <div class="kelas-card-icon">📘</div>
                    <div class="kelas-card-number">4</div>
                    <div class="kelas-card-label">Kelas 4</div>
                    <div class="kelas-card-desc">Santri Tingkat Menengah</div>
                    <div class="kelas-card-arrow">→</div>
                </a>
                <a href="siswa.php?kelas=Kelas+5" class="kelas-card kelas-card-5" id="pilihKelas5">
                    <div class="kelas-card-icon">📙</div>
                    <div class="kelas-card-number">5</div>
                    <div class="kelas-card-label">Kelas 5</div>
                    <div class="kelas-card-desc">Santri Tingkat Lanjut</div>
                    <div class="kelas-card-arrow">→</div>
                </a>
            </div>
        </div>

        <?php else: ?>
        <!-- ═══ Toolbar (setelah kelas dipilih) ═══ -->
        <div class="filter-bar animate-in" style="justify-content: space-between; align-items: center;">
            <!-- Breadcrumb Kelas -->
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; flex:1;">
                <a href="siswa.php" class="btn btn-ghost btn-sm" id="btnGantiKelas" style="gap:6px;">
                    ← Ganti Kelas
                </a>
                <div class="kelas-badge-active">
                    <?php
                        $kelasIcons = ['Kelas 3' => '📗', 'Kelas 4' => '📘', 'Kelas 5' => '📙'];
                        $icon = $kelasIcons[$filterKelas] ?? '🏫';
                    ?>
                    <span><?= $icon ?></span>
                    <span><?= e($filterKelas) ?></span>
                </div>
                <form method="GET" id="filterForm" style="display:flex; gap:10px; align-items:center; flex:1;">
                    <input type="hidden" name="kelas" value="<?= e($filterKelas) ?>">
                    <div class="search-box" style="min-width:220px; flex:1;">
                        <span class="search-icon">🔍</span>
                        <input type="text" name="search" placeholder="Cari nama santri..." value="<?= e($search) ?>" id="searchInput">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Cari</button>
                    <?php if (!empty($search)): ?>
                    <a href="siswa.php?kelas=<?= urlencode($filterKelas) ?>" class="btn btn-ghost btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <button class="btn btn-success" onclick="openCreateModal()" id="btnTambahSiswa" style="flex-shrink:0;">
                <span>＋</span> Tambah Santri
            </button>
        </div>

        <!-- Daftar Siswa -->
        <div class="card animate-in">
            <div class="card-header">
                <h3>📋 Daftar Santri <?= e($filterKelas) ?> (<?= count($siswaList) ?>)</h3>
            </div>

            <?php if (empty($siswaList)): ?>
            <div class="empty-state">
                <div class="empty-icon">🔍</div>
                <h3>Santri tidak ditemukan</h3>
                <p>Belum ada santri di <?= e($filterKelas) ?> atau coba ubah kata kunci pencarian.</p>
            </div>
            <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Santri</th>
                            <th>Kelas</th>
                            <th>Terdaftar</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_values($siswaList) as $i => $s): ?>
                        <tr>
                            <td data-label="No" style="color:var(--text-muted);"><?= $i + 1 ?></td>
                            <td data-label="Nama">
                                <a href="detail.php?id=<?= e($s['id'] ?? '') ?>" style="display:flex; align-items:center; gap:12px; text-decoration:none; color:inherit;" class="siswa-name-link">
                                    <div class="profile-avatar" style="width:38px; height:38px; border-radius:10px; font-size:14px; font-weight:700;">
                                        <?= getInitial($s['nama'] ?? '?') ?>
                                    </div>
                                    <strong style="transition: color 0.2s;"><?= e($s['nama'] ?? '-') ?></strong>
                                </a>
                            </td>
                            <td data-label="Kelas"><span class="badge badge-purple"><?= e($s['kelas'] ?? '-') ?></span></td>
                            <td data-label="Terdaftar" style="font-size:12px; color:var(--text-muted);"><?= formatTanggal($s['created_at'] ?? '') ?></td>
                            <td data-label="Aksi">
                                <div class="action-btns">
                                    <a href="detail.php?id=<?= e($s['id'] ?? '') ?>" class="btn btn-primary btn-sm" id="detail-<?= e($s['id'] ?? '') ?>">
                                        👁️ Detail
                                    </a>
                                    <button class="btn btn-warning btn-sm" onclick="openEditModal('<?= e($s['id'] ?? '') ?>', '<?= e(addslashes($s['nama'] ?? '')) ?>', '<?= e(addslashes($s['kelas'] ?? '')) ?>')" id="edit-<?= e($s['id'] ?? '') ?>">
                                        ✏️ Edit
                                    </button>
                                    <button class="btn btn-danger btn-sm" onclick="openDeleteModal('<?= e($s['id'] ?? '') ?>', '<?= e(addslashes($s['nama'] ?? '')) ?>')" id="delete-<?= e($s['id'] ?? '') ?>">
                                        🗑️ Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
</div>

<!-- ═══════════════════════════════════════════════════════
     MODAL: Tambah Siswa
     ═══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="createModal">
    <div class="modal">
        <div class="modal-header">
            <h3>➕ Tambah Santri Baru</h3>
            <button class="modal-close" onclick="closeModal('createModal')">✕</button>
        </div>
        <form method="POST" id="createForm">
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label for="createNama">Nama Santri</label>
                <input type="text" name="nama" id="createNama" placeholder="Masukkan nama lengkap..." required>
            </div>
            <div class="form-group">
                <label for="createKelas">Kelas</label>
                <select name="kelas" id="createKelas" required>
                    <option value="" disabled>Pilih Kelas...</option>
                    <option value="Kelas 3">Kelas 3</option>
                    <option value="Kelas 4">Kelas 4</option>
                    <option value="Kelas 5">Kelas 5</option>
                </select>
            </div>
            <input type="hidden" name="redirect_kelas" id="createRedirectKelas" value="<?= e($filterKelas) ?>">
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" onclick="closeModal('createModal')">Batal</button>
                <button type="submit" class="btn btn-success">💾 Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════
     MODAL: Edit Siswa
     ═══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <div class="modal-header">
            <h3>✏️ Edit Data Santri</h3>
            <button class="modal-close" onclick="closeModal('editModal')">✕</button>
        </div>
        <form method="POST" id="editForm">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editId">
            <div class="form-group">
                <label for="editNama">Nama Santri</label>
                <input type="text" name="nama" id="editNama" placeholder="Nama lengkap..." required>
            </div>
            <div class="form-group">
                <label for="editKelas">Kelas</label>
                <select name="kelas" id="editKelas" required>
                    <option value="" disabled>Pilih Kelas...</option>
                    <option value="Kelas 3">Kelas 3</option>
                    <option value="Kelas 4">Kelas 4</option>
                    <option value="Kelas 5">Kelas 5</option>
                </select>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" onclick="closeModal('editModal')">Batal</button>
                <button type="submit" class="btn btn-primary">💾 Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════
     MODAL: Konfirmasi Hapus
     ═══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="deleteModal">
    <div class="modal modal-sm">
        <div class="modal-header">
            <h3>🗑️ Hapus Santri</h3>
            <button class="modal-close" onclick="closeModal('deleteModal')">✕</button>
        </div>
        <div class="modal-body">
            <div class="delete-warning-icon">⚠️</div>
            <p>Apakah Anda yakin ingin menghapus santri:</p>
            <p class="delete-name" id="deleteNamaDisplay"></p>
            <p style="color:var(--text-muted); font-size:13px; margin-top:8px;">Tindakan ini tidak dapat dibatalkan. Semua riwayat bermain santri juga akan terhapus.</p>
        </div>
        <form method="POST" id="deleteForm">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteId">
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" onclick="closeModal('deleteModal')">Batal</button>
                <button type="submit" class="btn btn-danger">🗑️ Ya, Hapus</button>
            </div>
        </form>
    </div>
</div>

<script>
// ── Modal Functions ────────────────────────────────────────
function openCreateModal() {
    document.getElementById('createForm').reset();
    // Pre-fill kelas yang sedang aktif
    const activeKelas = document.getElementById('createRedirectKelas')?.value || '';
    if (activeKelas) {
        document.getElementById('createKelas').value = activeKelas;
    }
    document.getElementById('createModal').classList.add('active');
    setTimeout(() => document.getElementById('createNama').focus(), 200);
}

function openEditModal(id, nama, kelas) {
    document.getElementById('editId').value = id;
    document.getElementById('editNama').value = nama;
    document.getElementById('editKelas').value = kelas;
    document.getElementById('editModal').classList.add('active');
    setTimeout(() => document.getElementById('editNama').focus(), 200);
}

function openDeleteModal(id, nama) {
    document.getElementById('deleteId').value = id;
    document.getElementById('deleteNamaDisplay').textContent = nama;
    document.getElementById('deleteModal').classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

// Close modal on overlay click
document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', function(e) {
        if (e.target === this) {
            this.classList.remove('active');
        }
    });
});

// Close modal on ESC key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));
    }
});

// Auto-dismiss flash message
const flash = document.getElementById('flashMessage');
if (flash) {
    setTimeout(() => {
        flash.style.opacity = '0';
        flash.style.transform = 'translateY(-20px)';
        setTimeout(() => flash.remove(), 300);
    }, 4000);
}
</script>
<style>
    .siswa-name-link:hover strong {
        color: var(--accent-primary) !important;
    }
    .siswa-name-link:hover .profile-avatar {
        box-shadow: 0 0 12px var(--accent-glow);
    }

    /* ── Kelas Picker ── */
    .kelas-picker {
        margin-bottom: 32px;
        text-align: center;
    }
    .kelas-picker-title {
        font-size: 22px;
        font-weight: 800;
        margin-bottom: 8px;
        color: var(--text-primary);
    }
    .kelas-picker-subtitle {
        color: var(--text-muted);
        font-size: 14px;
        margin-bottom: 36px;
    }
    .kelas-cards {
        display: grid !important;
        grid-template-columns: repeat(3, 1fr) !important;
        gap: 24px;
        max-width: 900px;
        margin: 0 auto;
    }
    .kelas-card {
        position: relative;
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 48px 24px 36px;
        border-radius: 20px;
        border: 1px solid var(--border-glass);
        background: var(--bg-card);
        backdrop-filter: blur(20px);
        text-decoration: none !important;
        color: inherit !important;
        cursor: pointer;
        overflow: hidden;
        transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        gap: 10px;
        min-height: 280px;
    }
    .kelas-card:hover {
        transform: translateY(-10px);
        text-decoration: none !important;
        color: inherit !important;
    }
    .kelas-card-3 { border-top: 4px solid #10b981; }
    .kelas-card-3:hover { box-shadow: 0 20px 50px rgba(16,185,129,0.25); border-color: #10b981; }
    .kelas-card-4 { border-top: 4px solid #6366f1; }
    .kelas-card-4:hover { box-shadow: 0 20px 50px rgba(99,102,241,0.25); border-color: #6366f1; }
    .kelas-card-5 { border-top: 4px solid #f97316; }
    .kelas-card-5:hover { box-shadow: 0 20px 50px rgba(249,115,22,0.25); border-color: #f97316; }

    .kelas-card-icon {
        font-size: 48px;
        line-height: 1;
        display: block;
    }
    .kelas-card-number {
        font-size: 80px;
        font-weight: 900;
        line-height: 1;
        display: block;
    }
    .kelas-card-3 .kelas-card-number { color: #10b981; }
    .kelas-card-4 .kelas-card-number { color: #6366f1; }
    .kelas-card-5 .kelas-card-number { color: #f97316; }

    .kelas-card-label {
        font-size: 20px;
        font-weight: 700;
        color: var(--text-primary);
        display: block;
    }
    .kelas-card-desc {
        font-size: 13px;
        color: var(--text-muted);
        display: block;
    }
    .kelas-card-arrow {
        font-size: 24px;
        font-weight: 700;
        margin-top: 8px;
        opacity: 0;
        transform: translateX(-8px);
        transition: opacity 0.3s ease, transform 0.3s ease;
        display: block;
    }
    .kelas-card-3 .kelas-card-arrow { color: #10b981; }
    .kelas-card-4 .kelas-card-arrow { color: #6366f1; }
    .kelas-card-5 .kelas-card-arrow { color: #f97316; }
    .kelas-card:hover .kelas-card-arrow {
        opacity: 1;
        transform: translateX(0);
    }

    /* Kelas Badge Aktif */
    .kelas-badge-active {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 16px;
        background: rgba(99,102,241,0.15);
        border: 1px solid rgba(99,102,241,0.35);
        border-radius: 50px;
        font-size: 13px;
        font-weight: 700;
        color: #a5b4fc;
        white-space: nowrap;
    }

    @media (max-width: 700px) {
        .kelas-cards {
            grid-template-columns: 1fr !important;
            max-width: 340px;
        }
        .kelas-card { min-height: auto; padding: 32px 20px; }
        .kelas-card-number { font-size: 56px; }
    }
</style>
</body>
</html>