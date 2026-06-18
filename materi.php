<?php
/**
 * Halaman Materi
 * CRUD materi surat — gambar disimpan di Supabase Storage (bucket: surat)
 * Contoh path: al-fil.png (langsung di root bucket)
 */
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

Auth::requireLogin();

$client = new SupabaseClient();

// ── Konstanta ─────────────────────────────────────────────
define('MATERI_BUCKET', 'surat');
define('MATERI_MAX_BYTES', 5 * 1024 * 1024); // 5 MB
$materiAllowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
$kelasList = ['Kelas 3', 'Kelas 4', 'Kelas 5'];

// ── Fungsi kompresi gambar (sama seperti soal.php) ────────
function compressMateriImage(string $sourcePath, string $mimeType): string
{
    $maxDimension = 1200;
    $jpegQuality = 82;
    $pngCompress = 6;

    if ($mimeType === 'image/gif')
        return $sourcePath;
    if (!extension_loaded('gd'))
        return $sourcePath;

    $src = match ($mimeType) {
        'image/jpeg' => @imagecreatefromjpeg($sourcePath),
        'image/png' => @imagecreatefrompng($sourcePath),
        'image/webp' => @imagecreatefromwebp($sourcePath),
        default => @imagecreatefromjpeg($sourcePath),
    };
    if (!$src)
        return $sourcePath;

    $origW = imagesx($src);
    $origH = imagesy($src);

    if ($origW <= $maxDimension && $origH <= $maxDimension) {
        $newW = $origW;
        $newH = $origH;
    } elseif ($origW >= $origH) {
        $newW = $maxDimension;
        $newH = (int) round($origH * $maxDimension / $origW);
    } else {
        $newH = $maxDimension;
        $newW = (int) round($origW * $maxDimension / $origH);
    }

    $dst = imagecreatetruecolor($newW, $newH);

    if ($mimeType === 'image/png' || $mimeType === 'image/webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
    }

    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
    imagedestroy($src);

    if ($mimeType === 'image/png') {
        $tmpOut = tempnam(sys_get_temp_dir(), 'mat_') . '.png';
        imagepng($dst, $tmpOut, $pngCompress);
    } else {
        $tmpOut = tempnam(sys_get_temp_dir(), 'mat_') . '.jpg';
        imagejpeg($dst, $tmpOut, $jpegQuality);
    }

    imagedestroy($dst);
    return $tmpOut;
}

/**
 * Upload satu gambar materi ke bucket 'surat'.
 * Nama file diambil dari slug nama surat, misal: al-fil.png
 */
function uploadMateriFile(SupabaseClient $client, array $file, string $namaSurat): string|false
{
    global $materiAllowedTypes;

    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK)
        return false;
    if (!in_array($file['type'], $materiAllowedTypes, true))
        return false;
    if ($file['size'] > MATERI_MAX_BYTES)
        return false;

    // Kompres dulu
    $compressed = compressMateriImage($file['tmp_name'], $file['type']);
    $isCompressed = $compressed !== $file['tmp_name'];

    $ext = $isCompressed ? pathinfo($compressed, PATHINFO_EXTENSION)
        : strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mimeType = ($ext === 'png') ? 'image/png' : 'image/jpeg';

    // Slug nama surat jadi nama file, misal "Al-Fil" → "al-fil.png"
    $slug = strtolower(preg_replace('/[^a-zA-Z0-9-]/', '-', trim($namaSurat)));
    $slug = trim(preg_replace('/-+/', '-', $slug), '-');
    $filename = $slug . '.' . $ext;

    $url = $client->uploadToStorage(MATERI_BUCKET, $filename, $compressed, $mimeType);

    if ($isCompressed && file_exists($compressed))
        @unlink($compressed);

    return $url;
}

// ── Handle POST ───────────────────────────────────────────
$flashMessage = '';
$flashType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $kelas = trim($_POST['kelas'] ?? '');
    $namaSurat = trim($_POST['nama_surat'] ?? '');

    if ($action === 'create') {
        $errors = [];
        if (empty($kelas))
            $errors[] = 'Kelas wajib dipilih.';
        if (empty($namaSurat))
            $errors[] = 'Nama surat wajib diisi.';

        $gambarUrl = '';
        if (!empty($_FILES['gambar']['tmp_name']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
            $url = uploadMateriFile($client, $_FILES['gambar'], $namaSurat);
            if ($url) {
                $gambarUrl = $url;
            } else {
                $errors[] = 'Gagal upload gambar materi.';
            }
        } else {
            $errors[] = 'Gambar materi wajib diunggah.';
        }

        if (empty($errors)) {
            $ok = $client->createMateri($kelas, $namaSurat, $gambarUrl);
            $flashMessage = $ok ? 'Materi berhasil ditambahkan!' : 'Gagal menyimpan materi ke database.';
            $flashType = $ok ? 'success' : 'error';
        } else {
            $flashMessage = implode(' ', $errors);
            $flashType = 'error';
        }

    } elseif ($action === 'update') {
        $id = $_POST['id'] ?? '';
        $errors = [];

        if (empty($id))
            $errors[] = 'ID tidak valid.';
        if (empty($kelas))
            $errors[] = 'Kelas wajib dipilih.';
        if (empty($namaSurat))
            $errors[] = 'Nama surat wajib diisi.';

        // Gambar: pakai baru jika ada, atau pertahankan lama
        if (!empty($_FILES['gambar']['tmp_name']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
            $url = uploadMateriFile($client, $_FILES['gambar'], $namaSurat);
            $gambarUrl = $url ?: ($_POST['existing_gambar'] ?? '');
            if (!$url)
                $errors[] = 'Gagal upload gambar baru — gambar lama dipertahankan.';
        } else {
            $gambarUrl = $_POST['existing_gambar'] ?? '';
        }

        if (empty($errors) && !empty($id)) {
            $ok = $client->updateMateri($id, $kelas, $namaSurat, $gambarUrl);
            $flashMessage = $ok ? 'Materi berhasil diperbarui!' : 'Gagal memperbarui materi.';
            $flashType = $ok ? 'success' : 'error';
        } else {
            $flashMessage = implode(' ', $errors);
            $flashType = 'error';
        }

    } elseif ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        if (!empty($id)) {
            $ok = $client->deleteMateri($id);
            $flashMessage = $ok ? 'Materi berhasil dihapus!' : 'Gagal menghapus materi.';
            $flashType = $ok ? 'success' : 'error';
        }
    }

    // PRG pattern
    session_start();
    $_SESSION['flash_message'] = $flashMessage;
    $_SESSION['flash_type'] = $flashType;

    $qs = http_build_query(array_filter(['kelas' => $_POST['redirect_kelas'] ?? $_GET['kelas'] ?? '']));
    header('Location: materi.php' . ($qs ? '?' . $qs : ''));
    exit;
}

// ── Read flash ────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!empty($_SESSION['flash_message'])) {
    $flashMessage = $_SESSION['flash_message'];
    $flashType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// ── Fetch data ────────────────────────────────────────────
$filterKelas = $_GET['kelas'] ?? '';
$materiList = $client->getMateri($filterKelas);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Materi - The Journey of Ayat. Kelola materi surat untuk setiap kelas.">
    <title>Materi | The Journey of Ayat</title>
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
                <h2>📚 Materi</h2>
                <p>Kelola materi surat yang tampil di permainan.</p>
            </div>

            <!-- ── Filter & Toolbar ── -->
            <div class="filter-bar animate-in"
                style="justify-content:space-between; align-items:center; flex-wrap:wrap;">
                <form method="GET" id="filterMateriForm"
                    style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; flex:1;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <label style="font-size:13px; color:var(--text-muted); white-space:nowrap;">Kelas:</label>
                        <select name="kelas" id="filterKelasSelect" onchange="this.form.submit()">
                            <option value="">Semua Kelas</option>
                            <?php foreach ($kelasList as $k): ?>
                                <option value="<?= e($k) ?>" <?= $filterKelas === $k ? 'selected' : '' ?>><?= e($k) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (!empty($filterKelas)): ?>
                        <a href="materi.php" class="btn btn-ghost btn-sm" id="resetFilterBtn">✕ Reset</a>
                    <?php endif; ?>
                </form>
                <button class="btn btn-success" onclick="openCreateModal()" id="btnTambahMateri" style="flex-shrink:0;">
                    <span>＋</span> Tambah Materi
                </button>
            </div>

            <!-- ── Ringkasan ── -->
            <?php if (!empty($materiList)): ?>
                <div class="materi-summary animate-in">
                    <span class="badge badge-purple">📖 <?= count($materiList) ?> Materi</span>
                    <?php if (!empty($filterKelas)): ?>
                        <span class="badge badge-blue"><?= e($filterKelas) ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- ── Tabel Materi ── -->
            <div class="card animate-in">
                <?php if (empty($materiList)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">📭</div>
                        <h3>Belum ada materi</h3>
                        <p>Klik <strong>Tambah Materi</strong> untuk mulai menambahkan surat.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table id="materiTable">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Gambar</th>
                                    <th>Nama Surat</th>
                                    <th>Kelas</th>
                                    <th>Ditambahkan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_values($materiList) as $i => $m): ?>
                                    <tr id="row-<?= e($m['id']) ?>">
                                        <td data-label="No" style="color:var(--text-muted); font-size:13px;"><?= $i + 1 ?></td>
                                        <td data-label="Gambar">
                                            <div class="materi-thumb-wrap">
                                                <img src="<?= e($m['gambar'] ?? '') ?>" alt="<?= e($m['nama_surat'] ?? '') ?>"
                                                    class="materi-thumb"
                                                    onerror="this.src='';this.parentElement.classList.add('thumb-error');"
                                                    loading="lazy">
                                            </div>
                                        </td>
                                        <td data-label="Nama Surat">
                                            <span class="materi-nama"><?= e($m['nama_surat'] ?? '-') ?></span>
                                        </td>
                                        <td data-label="Kelas">
                                            <span class="badge badge-purple"><?= e($m['kelas'] ?? '-') ?></span>
                                        </td>
                                        <td data-label="Ditambahkan" style="font-size:12px; color:var(--text-muted);">
                                            <?= formatTanggal($m['created_at'] ?? '') ?>
                                        </td>
                                        <td data-label="Aksi">
                                            <div class="action-btns">
                                                <button class="btn btn-warning btn-sm" id="edit-<?= e($m['id']) ?>" onclick="openEditModal(
                                            '<?= e($m['id']) ?>',
                                            '<?= e(addslashes($m['kelas'] ?? '')) ?>',
                                            '<?= e(addslashes($m['nama_surat'] ?? '')) ?>',
                                            '<?= e(addslashes($m['gambar'] ?? '')) ?>'
                                        )">
                                                    ✏️ Edit
                                                </button>
                                                <button class="btn btn-danger btn-sm" id="delete-<?= e($m['id']) ?>"
                                                    onclick="openDeleteModal('<?= e($m['id']) ?>', '<?= e(addslashes($m['nama_surat'] ?? '')) ?>')">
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

        </main>
    </div>

    <!-- ══════════════════════════════════════════
     MODAL: Tambah Materi
══════════════════════════════════════════ -->
    <div class="modal-overlay" id="createModal">
        <div class="modal">
            <div class="modal-header">
                <h3>➕ Tambah Materi Baru</h3>
                <button class="modal-close" onclick="closeModal('createModal')">✕</button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="createForm">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="redirect_kelas" value="<?= e($filterKelas) ?>">

                <div class="form-group" style="margin-top:20px;">
                    <label for="createKelas">Kelas</label>
                    <select name="kelas" id="createKelas" required>
                        <option value="" disabled selected>Pilih Kelas...</option>
                        <?php foreach ($kelasList as $k): ?>
                            <option value="<?= e($k) ?>"><?= e($k) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="createNamaSurat">Nama Surat</label>
                    <input type="text" name="nama_surat" id="createNamaSurat" placeholder="Contoh: Al-Fil, An-Nasr ..."
                        required maxlength="100">
                    <p class="field-hint">Nama ini akan menjadi nama file di storage (contoh: al-fil.png)</p>
                </div>

                <div class="form-group">
                    <label>Gambar Materi <span class="form-hint">JPG / PNG / WebP, maks 5 MB</span></label>
                    <label class="upload-zone" id="createGambarZone" for="createGambar">
                        <div class="upload-icon">🖼️</div>
                        <div class="upload-text">Klik atau seret gambar ke sini</div>
                        <div class="upload-sub">Format: JPG, PNG, WebP — Maks 5 MB</div>
                        <img class="upload-preview" id="createGambarPreview" src="" alt="" style="display:none;">
                    </label>
                    <input type="file" name="gambar" id="createGambar" accept="image/*" required
                        class="file-input-hidden"
                        onchange="previewUpload(this, 'createGambarPreview', 'createGambarZone')">
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-ghost" onclick="closeModal('createModal')">Batal</button>
                    <button type="submit" class="btn btn-success" id="createSubmitBtn">
                        <span class="btn-spinner" style="display:none;">⏳</span>
                        <span class="btn-label">💾 Simpan Materi</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════
     MODAL: Edit Materi
══════════════════════════════════════════ -->
    <div class="modal-overlay" id="editModal">
        <div class="modal">
            <div class="modal-header">
                <h3>✏️ Edit Materi</h3>
                <button class="modal-close" onclick="closeModal('editModal')">✕</button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="editForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                <input type="hidden" name="redirect_kelas" value="<?= e($filterKelas) ?>">
                <input type="hidden" name="existing_gambar" id="editExistingGambar">

                <div class="form-group" style="margin-top:20px;">
                    <label for="editKelas">Kelas</label>
                    <select name="kelas" id="editKelas" required>
                        <option value="" disabled>Pilih Kelas...</option>
                        <?php foreach ($kelasList as $k): ?>
                            <option value="<?= e($k) ?>"><?= e($k) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="editNamaSurat">Nama Surat</label>
                    <input type="text" name="nama_surat" id="editNamaSurat" placeholder="Contoh: Al-Fil, An-Nasr ..."
                        required maxlength="100">
                    <p class="field-hint">Mengubah nama akan memperbarui nama file di storage.</p>
                </div>

                <div class="form-group">
                    <label>Gambar Materi <span class="form-hint">Biarkan kosong untuk mempertahankan gambar
                            lama</span></label>
                    <label class="upload-zone" id="editGambarZone" for="editGambar">
                        <div class="upload-icon">🖼️</div>
                        <div class="upload-text">Klik untuk ganti gambar</div>
                        <div class="upload-sub">Format: JPG, PNG, WebP — Maks 5 MB</div>
                        <img class="upload-preview" id="editGambarPreview" src="" alt="" style="display:none;">
                    </label>
                    <input type="file" name="gambar" id="editGambar" accept="image/*" class="file-input-hidden"
                        onchange="previewUpload(this, 'editGambarPreview', 'editGambarZone')">
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-ghost" onclick="closeModal('editModal')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="editSubmitBtn">
                        <span class="btn-spinner" style="display:none;">⏳</span>
                        <span class="btn-label">💾 Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════
     MODAL: Hapus Materi
══════════════════════════════════════════ -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3>🗑️ Hapus Materi</h3>
                <button class="modal-close" onclick="closeModal('deleteModal')">✕</button>
            </div>
            <div class="modal-body">
                <div class="delete-warning-icon">⚠️</div>
                <p>Apakah Anda yakin ingin menghapus materi:</p>
                <p class="delete-name" id="deleteNamaDisplay"></p>
                <p style="color:var(--text-muted); font-size:13px; margin-top:8px;">Tindakan ini tidak dapat dibatalkan.
                </p>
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
        // ── Preview upload ──────────────────────────────────────────
        function previewUpload(input, previewId, zoneId) {
            const file = input.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = e => {
                const preview = document.getElementById(previewId);
                const zone = document.getElementById(zoneId);
                if (preview) { preview.src = e.target.result; preview.style.display = 'block'; }
                if (zone) zone.classList.add('zone-has-file');
            };
            reader.readAsDataURL(file);
        }

        // ── Modal Functions ─────────────────────────────────────────
        function openCreateModal() {
            document.getElementById('createForm').reset();
            document.getElementById('createGambarPreview').style.display = 'none';
            document.getElementById('createGambarZone').classList.remove('zone-has-file');

            const kelas = document.getElementById('filterKelasSelect')?.value || '';
            if (kelas) document.getElementById('createKelas').value = kelas;

            document.getElementById('createModal').classList.add('active');
            setTimeout(() => document.getElementById('createNamaSurat').focus(), 200);
        }

        function openEditModal(id, kelas, namaSurat, gambar) {
            document.getElementById('editId').value = id;
            document.getElementById('editKelas').value = kelas;
            document.getElementById('editNamaSurat').value = namaSurat;
            document.getElementById('editExistingGambar').value = gambar;

            // Tampilkan gambar lama
            const preview = document.getElementById('editGambarPreview');
            const zone = document.getElementById('editGambarZone');
            if (gambar) {
                preview.src = gambar;
                preview.style.display = 'block';
                preview.onerror = () => { preview.style.display = 'none'; };
                zone.classList.add('zone-has-file');
            } else {
                preview.style.display = 'none';
                zone.classList.remove('zone-has-file');
            }
            // Reset file input
            document.getElementById('editGambar').value = '';

            document.getElementById('editModal').classList.add('active');
            setTimeout(() => document.getElementById('editNamaSurat').focus(), 200);
        }

        function openDeleteModal(id, nama) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteNamaDisplay').textContent = nama;
            document.getElementById('deleteModal').classList.add('active');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }

        // Loading spinner saat submit
        ['createForm', 'editForm'].forEach(fid => {
            const form = document.getElementById(fid);
            if (!form) return;
            form.addEventListener('submit', () => {
                const btn = form.querySelector('[id$="SubmitBtn"]');
                if (!btn) return;
                btn.disabled = true;
                btn.querySelector('.btn-spinner').style.display = 'inline';
                btn.querySelector('.btn-label').textContent = 'Mengupload...';
            });
        });

        // Close on overlay click / ESC
        document.querySelectorAll('.modal-overlay').forEach(o => {
            o.addEventListener('click', e => { if (e.target === o) o.classList.remove('active'); });
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape')
                document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));
        });

        // Auto-dismiss flash
        const flash = document.getElementById('flashMessage');
        if (flash) setTimeout(() => {
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-20px)';
            setTimeout(() => flash.remove(), 300);
        }, 4000);
    </script>

    <style>
        /* ── Summary ── */
        .materi-summary {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        /* ── Thumb ── */
        .materi-thumb-wrap {
            width: 80px;
            height: 56px;
            border-radius: 8px;
            overflow: hidden;
            border: 1px solid var(--border-glass);
            background: var(--bg-glass);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .materi-thumb-wrap.thumb-error::after {
            content: '⚠️';
            font-size: 18px;
        }

        .materi-thumb {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.3s ease;
        }

        tr:hover .materi-thumb {
            transform: scale(1.06);
        }

        /* ── Nama surat ── */
        .materi-nama {
            font-weight: 600;
            font-size: 14px;
            color: var(--text-primary);
        }

        /* ── Upload Zone ── */
        .upload-zone {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 24px 16px;
            border: 2px dashed var(--border-glass);
            border-radius: var(--radius-sm);
            cursor: pointer;
            text-align: center;
            transition: var(--transition);
            background: var(--bg-glass);
            min-height: 130px;
        }

        .upload-zone:hover {
            border-color: var(--accent-primary);
            background: rgba(99, 102, 241, .05);
        }

        .upload-zone.zone-has-file {
            border-color: rgba(34, 197, 94, .5);
            background: rgba(34, 197, 94, .04);
        }

        .upload-icon {
            font-size: 28px;
        }

        .upload-text {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-secondary);
        }

        .upload-sub {
            font-size: 11px;
            color: var(--text-muted);
        }

        .upload-preview {
            max-width: 100%;
            max-height: 160px;
            object-fit: contain;
            border-radius: 8px;
            margin-top: 8px;
        }

        /* ── Hidden file input ── */
        .file-input-hidden {
            display: none !important;
        }

        /* ── Form hint / field hint ── */
        .form-hint {
            font-size: 11px;
            color: var(--text-muted);
            font-weight: 400;
            margin-left: 6px;
        }

        .field-hint {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 5px;
        }

        /* ── Input text inside modal ── */
        .form-group input[type="text"] {
            width: 100%;
            padding: 12px 16px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            color: var(--text-primary);
            font-size: 14px;
            font-family: inherit;
            outline: none;
            transition: var(--transition);
        }

        .form-group input[type="text"]::placeholder {
            color: var(--text-muted);
        }

        .form-group input[type="text"]:focus {
            border-color: var(--accent-primary);
            box-shadow: 0 0 0 3px var(--accent-glow);
        }

        /* ── code tag ── */
        code {
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: 4px;
            padding: 1px 6px;
            font-size: 12px;
            font-family: monospace;
            color: var(--accent-secondary);
        }

        /* ── Table min-width override for materi ── */
        #materiTable {
            min-width: 600px;
        }

        /* ── Responsive ── */
        @media (max-width: 700px) {
            .materi-thumb-wrap {
                width: 60px;
                height: 44px;
            }
        }
    </style>
</body>

</html>