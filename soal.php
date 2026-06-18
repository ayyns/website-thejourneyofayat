<?php
/**
 * Halaman Bank Soal
 * Upload gambar soal & jawaban ke Supabase Storage (bucket: quiz-images)
 * Struktur path: {kelas_folder}/{level_folder}/soal_{uuid}.ext
 */
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

Auth::requireLogin();

$client = new SupabaseClient();

// ── Konstanta ─────────────────────────────────────────────
const BUCKET = 'quiz-images';
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
const MAX_FILE_BYTES = 5 * 1024 * 1024; // 5 MB

// Map "Kelas 3" → "kelas3" untuk path storage
$kelasMap = [
    'Kelas 3' => 'kelas3',
    'Kelas 4' => 'kelas4',
    'Kelas 5' => 'kelas5',
];
// Map "Level 1" → "level1"
$levelMap = [
    'Level 1' => 'level1',
    'Level 2' => 'level2',
    'Level 3' => 'level3',
];

/**
 * Kompres & resize gambar menggunakan GD sebelum upload.
 *
 * Strategi:
 *  - Resize jika lebar atau tinggi melebihi MAX_DIMENSION (1200px)
 *  - GIF → simpan as-is (tidak di-kompres agar animasi tetap utuh)
 *  - PNG  → ekspor sebagai PNG dengan kompresi level 6
 *  - JPEG / WebP / lainnya → ekspor sebagai JPEG quality 82
 *
 * @param string $sourcePath  Path file sumber (tmp_name)
 * @param string $mimeType    MIME type asli
 * @return string             Path file hasil kompresi (temp file baru)
 */
function compressImage(string $sourcePath, string $mimeType): string
{
    $maxDimension = 1200; // px — lebar atau tinggi maksimal
    $jpegQuality = 82;   // 0-100, 82 = balance kualitas & ukuran
    $pngCompress = 6;    // 0-9, 6 = default zlib

    // GIF tidak di-proses (jaga animasi)
    if ($mimeType === 'image/gif')
        return $sourcePath;

    // Pastikan GD tersedia
    if (!extension_loaded('gd'))
        return $sourcePath;

    // Buat image resource dari source
    $src = match ($mimeType) {
        'image/jpeg' => @imagecreatefromjpeg($sourcePath),
        'image/png' => @imagecreatefrompng($sourcePath),
        'image/webp' => @imagecreatefromwebp($sourcePath),
        default => @imagecreatefromjpeg($sourcePath),
    };

    if (!$src)
        return $sourcePath; // fallback jika gagal

    $origW = imagesx($src);
    $origH = imagesy($src);

    // Hitung dimensi baru (proporsional)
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

    // Buat canvas baru
    $dst = imagecreatetruecolor($newW, $newH);

    // Pertahankan transparansi untuk PNG & WebP
    if ($mimeType === 'image/png' || $mimeType === 'image/webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
    }

    // Resize dengan resampling berkualitas tinggi
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
    imagedestroy($src);

    // Tulis ke temp file
    $tmpOut = tempnam(sys_get_temp_dir(), 'soal_') . '.jpg';

    if ($mimeType === 'image/png') {
        $tmpOut = tempnam(sys_get_temp_dir(), 'soal_') . '.png';
        imagepng($dst, $tmpOut, $pngCompress);
    } else {
        // Semua format lain → JPEG (termasuk WebP → JPEG untuk kompatibilitas)
        imagejpeg($dst, $tmpOut, $jpegQuality);
    }

    imagedestroy($dst);
    return $tmpOut;
}

/**
 * Upload satu file $_FILES ke Supabase Storage (dengan kompresi otomatis).
 * Kembalikan public URL atau false.
 */
function uploadSoalFile(SupabaseClient $client, array $file, string $kelas, string $level, string $prefix): string|false
{
    global $kelasMap, $levelMap;

    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK)
        return false;
    if (!in_array($file['type'], ALLOWED_TYPES, true))
        return false;
    if ($file['size'] > MAX_FILE_BYTES)
        return false;

    $kelasFolder = $kelasMap[$kelas] ?? 'kelas3';
    $levelFolder = $levelMap[$level] ?? 'level1';

    // ── Kompres gambar sebelum upload ──
    $compressedPath = compressImage($file['tmp_name'], $file['type']);
    $isCompressed = $compressedPath !== $file['tmp_name'];

    // Tentukan ext & MIME type hasil kompresi
    if ($isCompressed) {
        $ext = pathinfo($compressedPath, PATHINFO_EXTENSION); // 'jpg' atau 'png'
        $mimeType = ($ext === 'png') ? 'image/png' : 'image/jpeg';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mimeType = $file['type'];
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $path = $kelasFolder . '/' . $levelFolder . '/' . $filename;

    $url = $client->uploadToStorage(BUCKET, $path, $compressedPath, $mimeType);

    // Hapus temp file kompresi jika berbeda dari sumber asli
    if ($isCompressed && file_exists($compressedPath)) {
        @unlink($compressedPath);
    }

    return $url;
}

// ── Ekstrak path storage dari public URL ─────────────────
// URL format: https://xxx.supabase.co/storage/v1/object/public/quiz-images/kelas3/level1/file.png
function extractStoragePath(string $publicUrl): string
{
    $marker = '/object/public/' . BUCKET . '/';
    $pos = strpos($publicUrl, $marker);
    return $pos !== false ? substr($publicUrl, $pos + strlen($marker)) : '';
}

// ── Handle POST ───────────────────────────────────────────
$flashMessage = '';
$flashType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $kelas = trim($_POST['kelas'] ?? '');
        $level = trim($_POST['level'] ?? '');
        $jawaban_benar = intval($_POST['jawaban_benar'] ?? 0);
        $errors = [];

        // ── Upload gambar soal
        $gambar_soal_url = '';
        if (!empty($_FILES['gambar_soal']['tmp_name']) && $_FILES['gambar_soal']['error'] === UPLOAD_ERR_OK) {
            $url = uploadSoalFile($client, $_FILES['gambar_soal'], $kelas, $level, 'soal');
            if ($url) {
                $gambar_soal_url = $url;
            } else {
                $errors[] = 'Gagal upload gambar soal.';
            }
        } else {
            $errors[] = 'Gambar soal wajib diunggah.';
        }

        // ── Upload gambar jawaban (array)
        $gambar_jawaban_urls = [];
        $jawabanFiles = $_FILES['gambar_jawaban'] ?? [];
        if (!empty($jawabanFiles['tmp_name'])) {
            foreach ($jawabanFiles['tmp_name'] as $j => $tmp) {
                if ($jawabanFiles['error'][$j] !== UPLOAD_ERR_OK)
                    continue;
                $singleFile = [
                    'tmp_name' => $tmp,
                    'name' => $jawabanFiles['name'][$j],
                    'type' => $jawabanFiles['type'][$j],
                    'size' => $jawabanFiles['size'][$j],
                    'error' => $jawabanFiles['error'][$j],
                ];
                $url = uploadSoalFile($client, $singleFile, $kelas, $level, 'jawaban' . $j);
                if ($url) {
                    $gambar_jawaban_urls[] = $url;
                } else {
                    $errors[] = 'Gagal upload gambar jawaban ' . chr(65 + $j) . '.';
                }
            }
        }

        if (count($gambar_jawaban_urls) < 2) {
            $errors[] = 'Minimal 2 gambar jawaban harus berhasil diunggah.';
        }

        if (empty($errors) && !empty($kelas) && !empty($level)) {
            $ok = $client->createSoal($kelas, $level, $gambar_soal_url, $gambar_jawaban_urls, $jawaban_benar);
            $flashMessage = $ok ? 'Soal berhasil ditambahkan!' : 'Soal diupload tapi gagal disimpan ke database.';
            $flashType = $ok ? 'success' : 'error';
        } else {
            $flashMessage = 'Gagal: ' . implode(' ', $errors) ?: 'Harap lengkapi semua field.';
            $flashType = 'error';
        }

    } elseif ($action === 'update') {
        $id = $_POST['id'] ?? '';
        $kelas = trim($_POST['kelas'] ?? '');
        $level = trim($_POST['level'] ?? '');
        $jawaban_benar = intval($_POST['jawaban_benar'] ?? 0);
        $errors = [];

        // Ambil data soal lama untuk fallback URL yang tidak diganti
        $soalLama = $client->getSoalById($id);

        // ── Gambar soal: pakai file baru jika ada, atau tetap URL lama
        if (!empty($_FILES['gambar_soal']['tmp_name']) && $_FILES['gambar_soal']['error'] === UPLOAD_ERR_OK) {
            $url = uploadSoalFile($client, $_FILES['gambar_soal'], $kelas, $level, 'soal');
            if ($url) {
                $gambar_soal_url = $url;
            } else {
                $errors[] = 'Gagal upload gambar soal baru.';
                $gambar_soal_url = $soalLama['gambar_soal'] ?? '';
            }
        } else {
            // Tidak ada file baru → pertahankan URL lama
            $gambar_soal_url = $_POST['existing_gambar_soal'] ?? ($soalLama['gambar_soal'] ?? '');
        }

        // ── Gambar jawaban: per-slot, pakai file baru jika ada, atau URL lama
        $jawabanLamaArr = $soalLama['gambar_jawaban'] ?? [];
        if (is_string($jawabanLamaArr)) {
            $jawabanLamaArr = json_decode($jawabanLamaArr, true) ?? [];
        }

        $gambar_jawaban_urls = [];
        $jumlahSlot = max(
            count($jawabanLamaArr),
            isset($_FILES['gambar_jawaban']) ? count($_FILES['gambar_jawaban']['tmp_name']) : 0
        );

        $newFiles = $_FILES['gambar_jawaban'] ?? [];

        for ($j = 0; $j < $jumlahSlot; $j++) {
            $tmpName = $newFiles['tmp_name'][$j] ?? '';
            $errCode = $newFiles['error'][$j] ?? UPLOAD_ERR_NO_FILE;

            if ($tmpName && $errCode === UPLOAD_ERR_OK) {
                // Ada file baru untuk slot ini
                $singleFile = [
                    'tmp_name' => $tmpName,
                    'name' => $newFiles['name'][$j],
                    'type' => $newFiles['type'][$j],
                    'size' => $newFiles['size'][$j],
                    'error' => $errCode,
                ];
                $url = uploadSoalFile($client, $singleFile, $kelas, $level, 'jawaban' . $j);
                if ($url) {
                    $gambar_jawaban_urls[] = $url;
                } else {
                    $errors[] = 'Gagal upload gambar jawaban ' . chr(65 + $j) . ' baru.';
                    $gambar_jawaban_urls[] = $jawabanLamaArr[$j] ?? '';
                }
            } else {
                // Tidak ada file baru → pakai URL lama dari hidden input atau array lama
                $existingUrl = $_POST['existing_jawaban'][$j] ?? ($jawabanLamaArr[$j] ?? '');
                $gambar_jawaban_urls[] = $existingUrl;
            }
        }

        // Filter URL kosong
        $gambar_jawaban_urls = array_values(array_filter($gambar_jawaban_urls));

        if (count($gambar_jawaban_urls) < 2) {
            $errors[] = 'Minimal 2 pilihan jawaban harus ada.';
        }

        if (empty($errors) && !empty($id) && !empty($kelas) && !empty($level)) {
            $ok = $client->updateSoal($id, $kelas, $level, $gambar_soal_url, $gambar_jawaban_urls, $jawaban_benar);
            $flashMessage = $ok ? 'Soal berhasil diperbarui!' : 'Gagal memperbarui soal.';
            $flashType = $ok ? 'success' : 'error';
        } else {
            $flashMessage = 'Gagal: ' . implode(' ', $errors) ?: 'Harap lengkapi semua field.';
            $flashType = 'error';
        }

    } elseif ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        if (!empty($id)) {
            $ok = $client->deleteSoal($id);
            $flashMessage = $ok ? 'Soal berhasil dihapus!' : 'Gagal menghapus soal.';
            $flashType = $ok ? 'success' : 'error';
        }
    }

    // PRG pattern
    session_start();
    $_SESSION['flash_message'] = $flashMessage;
    $_SESSION['flash_type'] = $flashType;

    $qs = http_build_query(array_filter([
        'kelas' => $_POST['redirect_kelas'] ?? $_GET['kelas'] ?? '',
        'level' => $_POST['redirect_level'] ?? $_GET['level'] ?? '',
    ]));
    header('Location: soal.php' . ($qs ? '?' . $qs : ''));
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
$filterLevel = $_GET['level'] ?? '';
$soalList = $client->getSoal($filterKelas, $filterLevel);

$kelasList = array_keys($kelasMap);
$levelList = array_keys($levelMap);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Bank Soal - The Journey of Ayat. Kelola soal kuis untuk setiap kelas dan level.">
    <title>Bank Soal | The Journey of Ayat</title>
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
                <h2>📝 Bank Soal</h2>
                <p>Kelola soal kuis</p>
            </div>

            <!-- Filter & Toolbar -->
            <div class="filter-bar animate-in"
                style="justify-content: space-between; align-items: center; flex-wrap: wrap;">
                <form method="GET" id="filterSoalForm"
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
                    <div style="display:flex; align-items:center; gap:8px;">
                        <label style="font-size:13px; color:var(--text-muted); white-space:nowrap;">Level:</label>
                        <select name="level" id="filterLevelSelect" onchange="this.form.submit()">
                            <option value="">Semua Level</option>
                            <?php foreach ($levelList as $l): ?>
                                <option value="<?= e($l) ?>" <?= $filterLevel === $l ? 'selected' : '' ?>><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (!empty($filterKelas) || !empty($filterLevel)): ?>
                        <a href="soal.php" class="btn btn-ghost btn-sm" id="resetFilterBtn">✕ Reset</a>
                    <?php endif; ?>
                </form>
                <button class="btn btn-success" onclick="openCreateModal()" id="btnTambahSoal" style="flex-shrink:0;">
                    <span>＋</span> Tambah Soal
                </button>
            </div>

            <!-- Soal Grid / Empty State -->
            <?php if (empty($soalList)): ?>
                <div class="card animate-in">
                    <div class="empty-state">
                        <div class="empty-icon">📭</div>
                        <h3>Belum ada soal</h3>
                        <p>Belum ada soal yang
                            tersimpan<?= (!empty($filterKelas) || !empty($filterLevel)) ? ' untuk filter yang dipilih' : '' ?>.
                        </p>
                    </div>
                </div>
            <?php else: ?>

                <div class="soal-summary animate-in">
                    <span class="badge badge-purple">📊 <?= count($soalList) ?> Soal</span>
                    <?php if (!empty($filterKelas)): ?><span
                            class="badge badge-blue"><?= e($filterKelas) ?></span><?php endif; ?>
                    <?php if (!empty($filterLevel)): ?><span
                            class="badge badge-green"><?= e($filterLevel) ?></span><?php endif; ?>
                </div>

                <div class="soal-grid">
                    <?php foreach ($soalList as $i => $soal): ?>
                        <?php
                        $jawabanArr = $soal['gambar_jawaban'] ?? [];
                        if (is_string($jawabanArr))
                            $jawabanArr = json_decode($jawabanArr, true) ?? [];
                        $jawabanBenar = (int) ($soal['jawaban_benar'] ?? 0);
                        ?>
                        <div class="soal-card animate-in" id="soal-card-<?= e($soal['id']) ?>">
                            <div class="soal-card-header">
                                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                    <span class="badge badge-purple"><?= e($soal['kelas'] ?? '-') ?></span>
                                    <span class="badge badge-blue"><?= e($soal['level'] ?? '-') ?></span>
                                </div>
                                <span class="soal-number">#<?= $i + 1 ?></span>
                            </div>

                            <div class="soal-img-wrap">
                                <div class="soal-img-label">Soal</div>
                                <img src="<?= e($soal['gambar_soal'] ?? '') ?>" alt="Gambar soal <?= $i + 1 ?>" class="soal-img"
                                    loading="lazy"
                                    onerror="this.src='';this.parentElement.innerHTML='<div class=\'img-error-placeholder\'>⚠️ Gambar tidak dapat dimuat</div>'">
                            </div>

                            <div class="soal-answers">
                                <div class="soal-answers-label">Pilihan Jawaban</div>
                                <div class="soal-answers-grid">
                                    <?php foreach ($jawabanArr as $j => $url): ?>
                                        <div class="soal-answer-item <?= $j === $jawabanBenar ? 'answer-correct' : '' ?>">
                                            <div class="answer-badge"><?= $j === $jawabanBenar ? '✅' : chr(65 + $j) ?></div>
                                            <img src="<?= e($url) ?>" alt="Jawaban <?= chr(65 + $j) ?>" class="answer-img"
                                                loading="lazy" onerror="this.style.display='none'">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="soal-card-footer">
                                <span style="font-size:11px; color:var(--text-muted);">📅
                                    <?= formatTanggal($soal['created_at'] ?? '') ?></span>
                                <div class="action-btns">
                                    <button class="btn btn-warning btn-sm" id="edit-<?= e($soal['id']) ?>"
                                        onclick="openEditModal(this)" data-id="<?= e($soal['id']) ?>"
                                        data-kelas="<?= e($soal['kelas'] ?? '') ?>" data-level="<?= e($soal['level'] ?? '') ?>"
                                        data-gambar-soal="<?= e($soal['gambar_soal'] ?? '') ?>"
                                        data-jawaban='<?= e(json_encode($jawabanArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>'
                                        data-jawaban-benar="<?= $jawabanBenar ?>">✏️ Edit</button>
                                    <button class="btn btn-danger btn-sm" id="delete-<?= e($soal['id']) ?>"
                                        onclick="openDeleteModal('<?= e($soal['id']) ?>', <?= $i + 1 ?>)">🗑️ Hapus</button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- ══════════════════════════════════════════
     MODAL: Tambah Soal
══════════════════════════════════════════ -->
    <div class="modal-overlay" id="createModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h3>➕ Tambah Soal Baru</h3>
                <button class="modal-close" onclick="closeModal('createModal')">✕</button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="createForm">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="redirect_kelas" value="<?= e($filterKelas) ?>">
                <input type="hidden" name="redirect_level" value="<?= e($filterLevel) ?>">

                <div class="modal-scroll-body">
                    <!-- Kelas & Level -->
                    <div class="form-row">
                        <div class="form-group">
                            <label for="createKelas">Kelas</label>
                            <select name="kelas" id="createKelas" required>
                                <option value="" disabled selected>Pilih Kelas...</option>
                                <?php foreach ($kelasList as $k): ?>
                                    <option value="<?= e($k) ?>"><?= e($k) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="createLevel">Level</label>
                            <select name="level" id="createLevel" required>
                                <option value="" disabled selected>Pilih Level...</option>
                                <?php foreach ($levelList as $l): ?>
                                    <option value="<?= e($l) ?>"><?= e($l) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Gambar Soal -->
                    <div class="form-group">
                        <label>Gambar Soal <span class="form-hint">JPG / PNG / WebP, maks 5 MB</span></label>
                        <label class="upload-zone" id="createSoalZone" for="createGambarSoal">
                            <div class="upload-icon">🖼️</div>
                            <div class="upload-text">Klik atau seret gambar soal ke sini</div>
                            <div class="upload-sub">Format: JPG, PNG, WebP — Maks 5 MB</div>
                            <img class="upload-preview" id="createSoalPreview" src="" alt="" style="display:none;">
                        </label>
                        <input type="file" name="gambar_soal" id="createGambarSoal" accept="image/*" required
                            class="file-input-hidden"
                            onchange="previewUpload(this, 'createSoalPreview', 'createSoalZone')">
                    </div>

                    <!-- Gambar Jawaban -->
                    <div class="form-group">
                        <label>Pilihan Jawaban <span class="form-hint">minimal 2 gambar — tandai jawaban
                                benar</span></label>
                        <div id="createAnswersContainer"></div>
                        <input type="hidden" name="jawaban_benar" id="createJawabanBenar" value="0">
                        <button type="button" class="btn btn-ghost btn-sm" onclick="addAnswerSlot('create')"
                            id="btnAddCreate" style="margin-top:10px;">
                            ＋ Tambah Pilihan
                        </button>
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-ghost" onclick="closeModal('createModal')">Batal</button>
                    <button type="submit" class="btn btn-success" id="createSubmitBtn">
                        <span class="btn-spinner" style="display:none;">⏳</span>
                        <span class="btn-label">💾 Simpan Soal</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════
     MODAL: Edit Soal
══════════════════════════════════════════ -->
    <div class="modal-overlay" id="editModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h3>✏️ Edit Soal</h3>
                <button class="modal-close" onclick="closeModal('editModal')">✕</button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="editForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                <input type="hidden" name="redirect_kelas" value="<?= e($filterKelas) ?>">
                <input type="hidden" name="redirect_level" value="<?= e($filterLevel) ?>">
                <!-- URL gambar soal lama (fallback jika tidak upload baru) -->
                <input type="hidden" name="existing_gambar_soal" id="editExistingSoal">

                <div class="modal-scroll-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="editKelas">Kelas</label>
                            <select name="kelas" id="editKelas" required>
                                <option value="" disabled>Pilih Kelas...</option>
                                <?php foreach ($kelasList as $k): ?>
                                    <option value="<?= e($k) ?>"><?= e($k) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="editLevel">Level</label>
                            <select name="level" id="editLevel" required>
                                <option value="" disabled>Pilih Level...</option>
                                <?php foreach ($levelList as $l): ?>
                                    <option value="<?= e($l) ?>"><?= e($l) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Gambar Soal -->
                    <div class="form-group">
                        <label>Gambar Soal <span class="form-hint">Biarkan kosong untuk mempertahankan gambar
                                lama</span></label>
                        <label class="upload-zone" id="editSoalZone" for="editGambarSoal">
                            <div class="upload-icon">🖼️</div>
                            <div class="upload-text" id="editSoalZoneText">Klik untuk ganti gambar soal</div>
                            <div class="upload-sub">Format: JPG, PNG, WebP — Maks 5 MB</div>
                            <img class="upload-preview" id="editSoalPreview" src="" alt="" style="display:none;">
                        </label>
                        <input type="file" name="gambar_soal" id="editGambarSoal" accept="image/*"
                            class="file-input-hidden" onchange="previewUpload(this, 'editSoalPreview', 'editSoalZone')">
                    </div>

                    <!-- Gambar Jawaban -->
                    <div class="form-group">
                        <label>Pilihan Jawaban <span class="form-hint">Upload baru untuk ganti, biarkan kosong untuk
                                mempertahankan</span></label>
                        <div id="editAnswersContainer"></div>
                        <input type="hidden" name="jawaban_benar" id="editJawabanBenar" value="0">
                        <button type="button" class="btn btn-ghost btn-sm" onclick="addAnswerSlot('edit')"
                            id="btnAddEdit" style="margin-top:10px;">
                            ＋ Tambah Pilihan
                        </button>
                    </div>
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
     MODAL: Hapus Soal
══════════════════════════════════════════ -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3>🗑️ Hapus Soal</h3>
                <button class="modal-close" onclick="closeModal('deleteModal')">✕</button>
            </div>
            <div class="modal-body">
                <div class="delete-warning-icon">⚠️</div>
                <p>Apakah Anda yakin ingin menghapus:</p>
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
        // ── Upload preview ─────────────────────────────────────────
        function previewUpload(input, previewId, zoneId) {
            const file = input.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = e => {
                const preview = document.getElementById(previewId);
                const zone = document.getElementById(zoneId);
                if (preview) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                if (zone) zone.classList.add('zone-has-file');
            };
            reader.readAsDataURL(file);
        }

        // ── Answer Slot Management ──────────────────────────────────
        let createSlotCount = 0;
        let editSlotCount = 0;

        function addAnswerSlot(mode, existingUrl = '', isCorrect = false) {
            const container = document.getElementById(mode + 'AnswersContainer');
            const idx = mode === 'create' ? createSlotCount++ : editSlotCount++;
            const letter = String.fromCharCode(65 + idx);

            const wrap = document.createElement('div');
            wrap.className = 'answer-slot';
            wrap.dataset.idx = idx;

            wrap.innerHTML = `
        <div class="answer-slot-letter">${letter}</div>
        <div style="flex:1; min-width:0;">
            ${existingUrl
                    ? `<div class="existing-img-wrap">
                        <img src="${esc(existingUrl)}" alt="Jawaban ${letter}" class="existing-img-thumb"
                             onerror="this.style.display='none'">
                        <span class="existing-label">Gambar saat ini</span>
                   </div>
                   <input type="hidden" name="existing_jawaban[${idx}]" value="${esc(existingUrl)}">`
                    : ''
                }
            <label class="upload-zone-sm" for="${mode}AnswerFile${idx}">
                <div style="display:flex; align-items:center; gap:8px;">
                    <span>📁</span>
                    <span class="upload-zone-sm-text" id="${mode}AnsLabel${idx}">${existingUrl ? 'Klik untuk ganti gambar' : 'Pilih gambar jawaban ' + letter}</span>
                </div>
                <img class="upload-preview-sm" id="${mode}AnsPreview${idx}" src="" alt="" style="display:none;">
            </label>
            <input type="file" name="gambar_jawaban[]" id="${mode}AnswerFile${idx}" accept="image/*" class="file-input-hidden"
                   onchange="previewAnswerSlot(this, '${mode}', ${idx})">
        </div>
        <button type="button" class="correct-btn ${isCorrect ? 'correct-active' : ''}"
                onclick="setCorrect('${mode}', ${idx})" id="${mode}CorrectBtn${idx}" title="Tandai jawaban benar">
            ${isCorrect ? '✅ Benar' : '○ Benar'}
        </button>
        <button type="button" class="remove-answer-btn" onclick="removeAnswerSlot(this, '${mode}')" title="Hapus pilihan">✕</button>
    `;
            container.appendChild(wrap);
            if (isCorrect) setCorrect(mode, idx);
        }

        function previewAnswerSlot(input, mode, idx) {
            const file = input.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = e => {
                const preview = document.getElementById(mode + 'AnsPreview' + idx);
                const label = document.getElementById(mode + 'AnsLabel' + idx);
                if (preview) { preview.src = e.target.result; preview.style.display = 'block'; }
                if (label) { label.textContent = file.name; }
            };
            reader.readAsDataURL(file);
        }

        function removeAnswerSlot(btn, mode) {
            btn.closest('.answer-slot').remove();
            reIndexSlots(mode);
        }

        function reIndexSlots(mode) {
            const slots = document.querySelectorAll(`#${mode}AnswersContainer .answer-slot`);
            slots.forEach((slot, i) => {
                slot.dataset.idx = i;
                slot.querySelector('.answer-slot-letter').textContent = String.fromCharCode(65 + i);
                const correctBtn = slot.querySelector('.correct-btn');
                correctBtn.id = mode + 'CorrectBtn' + i;
                correctBtn.setAttribute('onclick', `setCorrect('${mode}', ${i})`);
                const fileInput = slot.querySelector('input[type="file"]');
                if (fileInput) {
                    fileInput.id = mode + 'AnswerFile' + i;
                    fileInput.setAttribute('onchange', `previewAnswerSlot(this, '${mode}', ${i})`);
                    const label = slot.querySelector('.upload-zone-sm');
                    if (label) label.setAttribute('for', mode + 'AnswerFile' + i);
                }
            });
        }

        function setCorrect(mode, idx) {
            const slots = document.querySelectorAll(`#${mode}AnswersContainer .answer-slot`);
            slots.forEach((slot, i) => {
                const btn = slot.querySelector('.correct-btn');
                if (i === idx) {
                    btn.classList.add('correct-active');
                    btn.textContent = '✅ Benar';
                } else {
                    btn.classList.remove('correct-active');
                    btn.textContent = '○ Benar';
                }
            });
            document.getElementById(mode + 'JawabanBenar').value = idx;
        }

        function esc(str) {
            return str.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        // ── Modal Functions ─────────────────────────────────────────
        function openCreateModal() {
            createSlotCount = 0;
            document.getElementById('createForm').reset();
            document.getElementById('createAnswersContainer').innerHTML = '';
            document.getElementById('createSoalPreview').style.display = 'none';
            document.getElementById('createSoalZone').classList.remove('zone-has-file');
            document.getElementById('createJawabanBenar').value = '0';

            // Prefill filter aktif
            const kelas = document.getElementById('filterKelasSelect')?.value || '';
            const level = document.getElementById('filterLevelSelect')?.value || '';
            if (kelas) document.getElementById('createKelas').value = kelas;
            if (level) document.getElementById('createLevel').value = level;

            // Default 4 slot jawaban
            addAnswerSlot('create', '', true);
            addAnswerSlot('create');
            addAnswerSlot('create');
            addAnswerSlot('create');

            document.getElementById('createModal').classList.add('active');
        }

        function openEditModal(btn) {
            const id = btn.dataset.id;
            const kelas = btn.dataset.kelas;
            const level = btn.dataset.level;
            const gambarSoal = btn.dataset.gambarSoal;
            const jawabanArr = JSON.parse(btn.dataset.jawaban || '[]');
            const jawabanBenar = parseInt(btn.dataset.jawabanBenar, 10) || 0;

            editSlotCount = 0;
            document.getElementById('editForm').reset();
            document.getElementById('editId').value = id;
            document.getElementById('editKelas').value = kelas;
            document.getElementById('editLevel').value = level;
            document.getElementById('editExistingSoal').value = gambarSoal;
            document.getElementById('editJawabanBenar').value = jawabanBenar;

            // Tampilkan gambar soal lama
            const preview = document.getElementById('editSoalPreview');
            const zone = document.getElementById('editSoalZone');
            if (gambarSoal) {
                preview.src = gambarSoal;
                preview.style.display = 'block';
                preview.onerror = () => { preview.style.display = 'none'; };
                zone.classList.add('zone-has-file');
            } else {
                preview.style.display = 'none';
                zone.classList.remove('zone-has-file');
            }

            // Render slot jawaban lama
            document.getElementById('editAnswersContainer').innerHTML = '';
            if (Array.isArray(jawabanArr)) {
                jawabanArr.forEach((url, i) => addAnswerSlot('edit', url, i === jawabanBenar));
            }
            setCorrect('edit', jawabanBenar);

            document.getElementById('editModal').classList.add('active');
        }

        function openDeleteModal(id, num) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteNamaDisplay').textContent = 'Soal #' + num;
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
        /* ── Summary row ── */
        .soal-summary {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        /* ── Soal Grid ── */
        .soal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }

        /* ── Soal Card ── */
        .soal-card {
            background: var(--bg-card);
            backdrop-filter: blur(20px);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .soal-card:hover {
            transform: translateY(-4px);
            border-color: rgba(99, 102, 241, .3);
            box-shadow: 0 16px 40px rgba(0, 0, 0, .3);
        }

        .soal-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px 10px;
            border-bottom: 1px solid var(--border-glass);
        }

        .soal-number {
            font-size: 12px;
            font-weight: 700;
            color: var(--text-muted);
            background: var(--bg-glass);
            padding: 4px 10px;
            border-radius: 50px;
        }

        /* Gambar soal */
        .soal-img-wrap {
            padding: 14px 16px 8px;
        }

        .soal-img-label,
        .soal-answers-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .6px;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .soal-img {
            width: 100%;
            height: 170px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid var(--border-glass);
            background: var(--bg-glass);
            display: block;
            transition: transform .3s;
        }

        .soal-card:hover .soal-img {
            transform: scale(1.02);
        }

        .img-error-placeholder {
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            color: var(--text-muted);
            background: var(--bg-glass);
            border-radius: 10px;
            border: 1px solid var(--border-glass);
        }

        /* Pilihan jawaban */
        .soal-answers {
            padding: 10px 16px;
            flex: 1;
        }

        .soal-answers-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 6px;
        }

        .soal-answer-item {
            position: relative;
            border-radius: 8px;
            border: 1px solid var(--border-glass);
            overflow: hidden;
            background: var(--bg-glass);
        }

        .soal-answer-item.answer-correct {
            border-color: rgba(34, 197, 94, .5);
            box-shadow: 0 0 10px rgba(34, 197, 94, .15);
        }

        .answer-badge {
            position: absolute;
            top: 5px;
            left: 5px;
            background: rgba(0, 0, 0, .6);
            backdrop-filter: blur(4px);
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 6px;
            z-index: 2;
            color: #fff;
            line-height: 1.6;
        }

        .soal-answer-item.answer-correct .answer-badge {
            background: rgba(34, 197, 94, .8);
        }

        .answer-img {
            width: 100%;
            height: 75px;
            object-fit: cover;
            display: block;
        }

        /* Card footer */
        .soal-card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 16px 14px;
            border-top: 1px solid var(--border-glass);
            gap: 8px;
            flex-wrap: wrap;
        }

        /* ── Upload Zone (large) ── */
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
            position: relative;
            overflow: hidden;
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
            display: block;
        }

        /* ── Upload Zone (small, for answer slots) ── */
        .upload-zone-sm {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 14px;
            border: 1.5px dashed var(--border-glass);
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: var(--transition);
            background: var(--bg-glass);
            font-size: 13px;
            color: var(--text-muted);
            margin-top: 8px;
            gap: 8px;
        }

        .upload-zone-sm:hover {
            border-color: var(--accent-primary);
            color: var(--text-primary);
        }

        .upload-zone-sm-text {
            font-size: 12px;
        }

        .upload-preview-sm {
            max-height: 60px;
            max-width: 80px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid var(--border-glass);
        }

        /* ── Existing image (edit mode) ── */
        .existing-img-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
            padding: 8px;
            background: var(--bg-glass);
            border-radius: 8px;
            border: 1px solid var(--border-glass);
        }

        .existing-img-thumb {
            height: 50px;
            width: 70px;
            object-fit: cover;
            border-radius: 6px;
        }

        .existing-label {
            font-size: 11px;
            color: var(--text-muted);
            font-style: italic;
        }

        /* ── Hidden file input ── */
        .file-input-hidden {
            display: none !important;
        }

        /* ── Form hint ── */
        .form-hint {
            font-size: 11px;
            color: var(--text-muted);
            font-weight: 400;
            margin-left: 6px;
        }

        /* ── Answer Slot Row ── */
        .answer-slot {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 12px;
            padding: 12px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            transition: border-color .2s;
        }

        .answer-slot:has(.correct-active) {
            border-color: rgba(34, 197, 94, .4);
            background: rgba(34, 197, 94, .04);
        }

        .answer-slot-letter {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: rgba(99, 102, 241, .2);
            color: #a5b4fc;
            font-weight: 800;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 4px;
        }

        /* ── Correct / Remove buttons ── */
        .correct-btn {
            flex-shrink: 0;
            padding: 7px 12px;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-glass);
            background: var(--bg-glass);
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: var(--transition);
            white-space: nowrap;
            margin-top: 4px;
        }

        .correct-btn:hover {
            border-color: rgba(34, 197, 94, .4);
            color: var(--green);
        }

        .correct-btn.correct-active {
            background: rgba(34, 197, 94, .15);
            border-color: rgba(34, 197, 94, .5);
            color: var(--green);
        }

        .remove-answer-btn {
            flex-shrink: 0;
            width: 30px;
            height: 30px;
            border-radius: 8px;
            border: 1px solid var(--border-glass);
            background: var(--bg-glass);
            color: var(--text-muted);
            cursor: pointer;
            font-size: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            margin-top: 4px;
        }

        .remove-answer-btn:hover {
            background: var(--red-bg);
            border-color: rgba(239, 68, 68, .4);
            color: var(--red);
        }

        /* ── Modal variants ── */
        .modal-lg {
            max-width: 680px;
        }

        .modal-scroll-body {
            max-height: 68vh;
            overflow-y: auto;
            padding: 4px 0;
            scrollbar-width: thin;
            scrollbar-color: var(--border-glass) transparent;
        }

        .modal-scroll-body::-webkit-scrollbar {
            width: 5px;
        }

        .modal-scroll-body::-webkit-scrollbar-thumb {
            background: var(--border-glass);
            border-radius: 3px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 16px;
        }

        /* ── Responsive ── */
        @media (max-width:700px) {
            .soal-grid {
                grid-template-columns: 1fr;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .modal-lg {
                max-width: 96vw;
            }
        }
    </style>
</body>

</html>