<?php
/**
 * Dashboard - Halaman Utama
 * Menampilkan ringkasan statistik dan aktivitas terbaru
 */
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

Auth::requireLogin();

$client = new SupabaseClient();
$stats = $client->getStatistik();
$recentResults = $client->getAllHasilLevel();
// Urutkan berdasarkan skor_fuzzy dari terbesar ke terkecil
usort($recentResults, function ($a, $b) {
    return ($b['skor_fuzzy'] ?? 0) <=> ($a['skor_fuzzy'] ?? 0);
});
// Ambil 10 teratas saja
$recentResults = array_slice($recentResults, 0, 10);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Dashboard Guru - The Journey of Ayat. Lihat statistik dan riwayat bermain santri.">
    <title>Dashboard | The Journey of Ayat</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/components/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header animate-in">
            <h2>👋 Selamat Datang, Guru!</h2>
            <p>Pantau perkembangan dan riwayat bermain santri Anda dari sini.</p>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card purple animate-in">
                <div class="stat-icon">👥</div>
                <div class="stat-value"><?= $stats['total_siswa'] ?></div>
                <div class="stat-label">Total Santri</div>
            </div>
            <div class="stat-card green animate-in">
                <div class="stat-icon">🎮</div>
                <div class="stat-value"><?= $stats['total_permainan'] ?></div>
                <div class="stat-label">Total Permainan</div>
            </div>
            <div class="stat-card blue animate-in">
                <div class="stat-icon">⭐</div>
                <div class="stat-value"><?= $stats['rata_rata_skor'] ?></div>
                <div class="stat-label">Rata-rata Skor Fuzzy</div>
            </div>
            <div class="stat-card orange animate-in">
                <div class="stat-icon">🏆</div>
                <div class="stat-value"><?= count($stats['kategori_count']) ?></div>
                <div class="stat-label">Kategori Penilaian</div>
            </div>
        </div>

        <!-- Distribusi Kategori -->
        <?php if (!empty($stats['kategori_count'])): ?>
        <div class="card animate-in">
            <div class="card-header">
                <h3>📈 Distribusi Kategori Penilaian</h3>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 12px;">
                <?php foreach ($stats['kategori_count'] as $kat => $count): ?>
                <div style="flex: 1; min-width: 150px; padding: 16px; border-radius: var(--radius-sm); background: var(--bg-glass); border: 1px solid var(--border-glass);">
                    <span class="badge <?= getBadgeClass($kat) ?>"><?= e($kat) ?></span>
                    <div style="margin-top: 10px; font-size: 28px; font-weight: 800;"><?= $count ?></div>
                    <div style="font-size: 12px; color: var(--text-muted);">santri</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Aktivitas Terbaru -->
        <div class="card animate-in">
            <div class="card-header">
                <h3>🏆 Top 10 Skor Tertinggi</h3>
                <a href="riwayat.php" class="btn btn-ghost btn-sm">Lihat Semua →</a>
            </div>

            <?php if (empty($recentResults)): ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <h3>Belum ada aktivitas</h3>
                <p>Data riwayat bermain akan muncul di sini setelah santri memainkan game.</p>
            </div>
            <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Santri</th>
                            <th>Level</th>
                            <th>Skor Fuzzy</th>
                            <th>Kategori</th>
                            <th>Jawaban Benar</th>
                            <th>Waktu</th>
                            <th>Tanggal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentResults as $i => $r): ?>
                        <tr>
                            <td data-label="No" style="color:var(--text-muted); font-size:12px;"><?= $i + 1 ?></td>
                            <td data-label="Santri">
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <div class="profile-avatar"
                                         style="width:34px; height:34px; border-radius:9px; font-size:13px; font-weight:700; flex-shrink:0;">
                                        <?= getInitial($r['santri']['nama'] ?? '?') ?>
                                    </div>
                                    <div>
                                        <strong><?= e($r['santri']['nama'] ?? '-') ?></strong>
                                        <div style="font-size:11px; color:var(--text-muted);"><?= e($r['santri']['kelas'] ?? '') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Level"><span class="badge badge-purple"><?= e($r['nama_level'] ?? '-') ?></span></td>
                            <td data-label="Skor">
                                <strong><?= round($r['skor_fuzzy'] ?? 0, 1) ?></strong>
                                <div class="score-bar" style="width:80px; margin-top:4px;">
                                    <div class="score-bar-fill <?= getScoreBarColor($r['skor_fuzzy'] ?? 0) ?>" style="width:<?= min($r['skor_fuzzy'] ?? 0, 100) ?>%"></div>
                                </div>
                            </td>
                            <td data-label="Kategori"><span class="badge <?= getBadgeClass($r['kategori'] ?? '') ?>"><?= e($r['kategori'] ?? '-') ?></span></td>
                            <td data-label="Jawaban Benar"><?= intval($r['jawaban_benar'] ?? 0) ?></td>
                            <td data-label="Waktu"><?= formatWaktu($r['waktu_penyelesaian'] ?? 0) ?></td>
                            <td data-label="Tanggal" style="font-size:12px; color:var(--text-muted);"><?= formatTanggal($r['created_at'] ?? '') ?></td>
                            <td data-label="Aksi">
                                <a href="detail.php?id=<?= e($r['santri_id'] ?? '') ?>" class="btn btn-primary btn-sm" id="dashboard-detail-<?= e($r['santri_id'] ?? '') ?>">
                                    👁️ Detail
                                </a>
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
</body>
</html>
