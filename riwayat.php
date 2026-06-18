<?php
/**
 * Halaman Riwayat Bermain
 * Menampilkan semua riwayat bermain santri dengan filter
 */
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

Auth::requireLogin();

$client = new SupabaseClient();

// Filter parameters
$filterKelas = $_GET['kelas'] ?? '';
$filterKategori = $_GET['kategori'] ?? '';
$search = $_GET['search'] ?? '';

$allHasil = $client->getAllHasilLevel();
$kelasList = $client->getKelasList();

// Kumpulkan kategori unik
$kategoriList = [];
foreach ($allHasil as $h) {
    $kat = $h['kategori'] ?? '';
    if (!empty($kat) && !in_array($kat, $kategoriList)) {
        $kategoriList[] = $kat;
    }
}
sort($kategoriList);

// Terapkan filter di sisi server (karena Supabase query sudah pakai join)
$filtered = array_filter($allHasil, function ($h) use ($filterKelas, $filterKategori, $search) {
    $santri = $h['santri'] ?? [];

    if (!empty($filterKelas) && ($santri['kelas'] ?? '') !== $filterKelas) {
        return false;
    }
    if (!empty($filterKategori) && ($h['kategori'] ?? '') !== $filterKategori) {
        return false;
    }
    if (!empty($search)) {
        $nama = strtolower($santri['nama'] ?? '');
        if (strpos($nama, strtolower($search)) === false) {
            return false;
        }
    }
    return true;
});
$filtered = array_values($filtered);

// Urutkan berdasarkan skor_fuzzy dari terbesar ke terkecil
usort($filtered, function ($a, $b) {
    return ($b['skor_fuzzy'] ?? 0) <=> ($a['skor_fuzzy'] ?? 0);
});

// Hitung ringkasan cepat untuk header
$totalData = count($filtered);
$rataFuzzy = $totalData > 0
    ? round(array_sum(array_column($filtered, 'skor_fuzzy')) / $totalData, 1)
    : 0;
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Riwayat Bermain Santri - The Journey of Ayat">
    <title>Riwayat Bermain | The Journey of Ayat</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .summary-bar {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .summary-chip {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: 50px;
            font-size: 13px;
            font-weight: 600;
        }

        .summary-chip span {
            color: var(--text-muted);
            font-weight: 400;
        }

        .no-results {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .no-results .icon {
            font-size: 48px;
            margin-bottom: 12px;
        }

        .no-results h3 {
            color: var(--text-secondary);
            margin-bottom: 6px;
            font-size: 16px;
        }

        .hp-dots {
            display: flex;
            gap: 3px;
            align-items: center;
        }

        .hp-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--red);
        }

        .hp-dot.active {
            background: var(--green);
        }

        .sort-link {
            cursor: pointer;
            user-select: none;
            white-space: nowrap;
        }

        .sort-link:hover {
            color: var(--accent-primary);
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include __DIR__ . '/components/sidebar.php'; ?>

        <main class="main-content">
            <div class="page-header animate-in">
                <h2>🎮 Riwayat Bermain</h2>
                <p>Seluruh riwayat permainan santri beserta hasil skor</p>
            </div>

            <!-- Ringkasan Cepat -->
            <div class="summary-bar animate-in">
                <div class="summary-chip">
                    📋 <span>Total data:</span> <strong><?= $totalData ?></strong>
                </div>
                <div class="summary-chip">
                    ⭐ <span>Rata-rata skor fuzzy:</span> <strong><?= $rataFuzzy ?></strong>
                </div>
                <?php if (!empty($filterKelas) || !empty($filterKategori) || !empty($search)): ?>
                    <div class="summary-chip" style="border-color: rgba(99,102,241,0.3); color: var(--accent-primary);">
                        🔍 Filter aktif
                    </div>
                <?php endif; ?>
            </div>

            <!-- Filter Bar -->
            <form method="GET" class="filter-bar animate-in" id="filterForm">
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input type="text" name="search" placeholder="Cari nama santri..." value="<?= e($search) ?>"
                        id="searchInput">
                </div>

                <select name="kelas" onchange="this.form.submit()">
                    <option value="">Semua Kelas</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= e($k) ?>" <?= $filterKelas === $k ? 'selected' : '' ?>>
                            <?= e($k) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="kategori" onchange="this.form.submit()">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($kategoriList as $kat): ?>
                        <option value="<?= e($kat) ?>" <?= $filterKategori === $kat ? 'selected' : '' ?>>
                            <?= e($kat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-primary btn-sm">Cari</button>

                <?php if (!empty($search) || !empty($filterKelas) || !empty($filterKategori)): ?>
                    <a href="riwayat.php" class="btn btn-ghost btn-sm">Reset</a>
                <?php endif; ?>
            </form>

            <!-- Tabel Riwayat -->
            <div class="card animate-in">
                <div class="card-header">
                    <h3>📊 Data Riwayat (<?= $totalData ?>)</h3>
                    <?php if ($totalData > 0): ?>
                        <span style="font-size:12px; color:var(--text-muted);">
                            Diurutkan dari skor tertinggi
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (empty($filtered)): ?>
                    <div class="no-results">
                        <div class="icon">📭</div>
                        <h3>Tidak ada data ditemukan</h3>
                        <p>Coba ubah filter atau kata kunci pencarian.</p>
                        <?php if (!empty($search) || !empty($filterKelas) || !empty($filterKategori)): ?>
                            <a href="riwayat.php" class="btn btn-ghost btn-sm" style="margin-top:16px;">Reset Filter</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Santri</th>
                                    <th>Kelas</th>
                                    <th>Level</th>
                                    <th>Skor Fuzzy</th>
                                    <th>Kategori</th>
                                    <th>Jawaban Benar</th>
                                    <th>Waktu</th>
                                    <th>HP Tersisa</th>
                                    <th>Tanggal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($filtered as $i => $r):
                                    $santri = $r['santri'] ?? [];
                                    $skor = round($r['skor_fuzzy'] ?? 0, 1);
                                    $hp = intval($r['hp_tersisa'] ?? 0);
                                    $maxHp = intval($r['hp_maksimal'] ?? 3);  // default 3 jika kolom tidak ada
                                    $maxHp = max($maxHp, $hp, 1);        // pastikan tidak 0
                                    ?>
                                    <tr>
                                        <td data-label="No" style="color:var(--text-muted); font-size:12px;"><?= $i + 1 ?></td>

                                        <td data-label="Santri">
                                            <div style="display:flex; align-items:center; gap:10px;">
                                                <div class="profile-avatar"
                                                    style="width:34px; height:34px; border-radius:9px; font-size:13px; font-weight:700; flex-shrink:0;">
                                                    <?= getInitial($santri['nama'] ?? '?') ?>
                                                </div>
                                                <a href="detail.php?id=<?= e($r['santri_id'] ?? '') ?>"
                                                    style="font-weight:600; color:var(--text-primary);">
                                                    <?= e($santri['nama'] ?? '-') ?>
                                                </a>
                                            </div>
                                        </td>

                                        <td data-label="Kelas">
                                            <span class="badge badge-purple"><?= e($santri['kelas'] ?? '-') ?></span>
                                        </td>

                                        <td data-label="Level">
                                            <span class="badge" style="background:rgba(6,182,212,0.12); color:var(--cyan);">
                                                <?= e($r['nama_level'] ?? '-') ?>
                                            </span>
                                        </td>

                                        <td data-label="Skor">
                                            <strong style="font-size:15px;"><?= $skor ?></strong>
                                            <div class="score-bar" style="width:80px; margin-top:4px;">
                                                <div class="score-bar-fill <?= getScoreBarColor($skor) ?>"
                                                    style="width:<?= min($skor, 100) ?>%"></div>
                                            </div>
                                        </td>

                                        <td data-label="Kategori">
                                            <span class="badge <?= getBadgeClass($r['kategori'] ?? '') ?>">
                                                <?= e($r['kategori'] ?? '-') ?>
                                            </span>
                                        </td>

                                        <td data-label="Jawaban Benar">
                                            <?php $correct = intval($r['jawaban_benar'] ?? 0); ?>
                                            <span
                                                style="color: <?= $correct >= 5 ? 'var(--green)' : ($correct === 0 ? 'var(--red)' : 'var(--yellow)') ?>; font-weight:600;">
                                                <?= $correct ?>
                                            </span>
                                        </td>

                                        <td data-label="Waktu">
                                            <?= formatWaktu($r['waktu_penyelesaian'] ?? 0) ?>
                                        </td>

                                        <td data-label="HP">
                                            <?php if ($hp > 0 && isset($r['hp_tersisa'])): ?>
                                                <div class="hp-dots">
                                                    <?php for ($d = 0; $d < $maxHp; $d++): ?>
                                                        <div class="hp-dot <?= $d < $hp ? 'active' : '' ?>"></div>
                                                    <?php endfor; ?>
                                                    <span
                                                        style="margin-left:4px; font-size:12px; color:var(--text-muted);"><?= $hp ?>/<?= $maxHp ?></span>
                                                </div>
                                            <?php else: ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>

                                        <td data-label="Tanggal"
                                            style="font-size:12px; color:var(--text-muted); white-space:nowrap;">
                                            <?= formatTanggal($r['created_at'] ?? '') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Footer ringkasan -->
                    <div style="padding:16px 0 0; border-top:1px solid var(--border-glass); margin-top:8px;
                        display:flex; gap:24px; flex-wrap:wrap; font-size:13px; color:var(--text-muted);">
                        <span>Total: <strong style="color:var(--text-primary);"><?= $totalData ?> permainan</strong></span>
                        <span>Rata-rata skor: <strong style="color:var(--text-primary);"><?= $rataFuzzy ?></strong></span>
                        <?php
                        // Distribusi kategori dari data terfilter
                        $katDist = [];
                        foreach ($filtered as $h) {
                            $kat = $h['kategori'] ?? 'Unknown';
                            $katDist[$kat] = ($katDist[$kat] ?? 0) + 1;
                        }
                        arsort($katDist);
                        foreach ($katDist as $kat => $cnt):
                            ?>
                            <span>
                                <span class="badge <?= getBadgeClass($kat) ?>" style="padding:2px 8px; font-size:11px;">
                                    <?= e($kat) ?>
                                </span>
                                <strong style="color:var(--text-primary);"> <?= $cnt ?></strong>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>

</html>