<?php
/**
 * Halaman Detail Santri
 * Menampilkan profil santri dan seluruh riwayat bermain
 */
require_once __DIR__ . '/supabase.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

Auth::requireLogin();
$client = new SupabaseClient();

$id = $_GET['id'] ?? '';
if (empty($id)) {
    header('Location: siswa.php');
    exit;
}

$siswa = $client->getSiswaById($id);
if (!$siswa) {
    header('Location: siswa.php');
    exit;
}

$hasilLevel = $client->getHasilLevel($id);

// Urutkan berdasarkan skor_fuzzy dari terbesar ke terkecil
usort($hasilLevel, function ($a, $b) {
    return ($b['skor_fuzzy'] ?? 0) <=> ($a['skor_fuzzy'] ?? 0);
});

// Hitung statistik siswa
$totalPermainan = count($hasilLevel);
$totalSkor      = 0;
$totalJawabanBenar = 0;
$totalWaktu     = 0;
$kategoriCount  = [];
$bestScore      = 0;

foreach ($hasilLevel as $h) {
    $skor = floatval($h['skor_fuzzy'] ?? 0);
    $totalSkor += $skor;
    $totalJawabanBenar += intval($h['jawaban_benar'] ?? 0);
    $totalWaktu += floatval($h['waktu_penyelesaian'] ?? 0);
    $kategori = !empty($h['kategori']) ? $h['kategori'] : 'Unknown';
    $kategoriCount[$kategori] = ($kategoriCount[$kategori] ?? 0) + 1;
    if ($skor > $bestScore) $bestScore = $skor;
}

$rataRataSkor = $totalPermainan > 0 ? round($totalSkor / $totalPermainan, 1) : 0;
$rataRataJawabanBenar = $totalPermainan > 0 ? round($totalJawabanBenar / $totalPermainan, 1) : 0;
$rataRataWaktu = $totalPermainan > 0 ? round($totalWaktu / $totalPermainan, 1) : 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Detail Santri - <?= e($siswa['nama'] ?? '') ?>. The Journey of Ayat.">
    <title>Detail <?= e($siswa['nama'] ?? 'Santri') ?> | The Journey of Ayat</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .detail-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }
        .detail-stat {
            padding: 20px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            text-align: center;
            transition: var(--transition);
        }
        .detail-stat:hover {
            border-color: rgba(255,255,255,0.12);
            transform: translateY(-2px);
        }
        .detail-stat .stat-emoji {
            font-size: 24px;
            margin-bottom: 8px;
        }
        .detail-stat .stat-num {
            font-size: 28px;
            font-weight: 800;
            line-height: 1.2;
        }
        .detail-stat .stat-lbl {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
            font-weight: 500;
        }
        .kategori-chips {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 28px;
        }
        .kategori-chip {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: 50px;
            font-size: 13px;
        }
        .kategori-chip .chip-count {
            font-weight: 800;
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
        .hp-dot.active { background: var(--green); }
        .progress-timeline {
            position: relative;
            padding-left: 28px;
        }
        .progress-timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--border-glass);
        }
        .timeline-item {
            position: relative;
            padding: 20px;
            margin-bottom: 16px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            transition: var(--transition);
        }
        .timeline-item:hover {
            border-color: rgba(255,255,255,0.1);
            background: rgba(255,255,255,0.04);
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -22px;
            top: 26px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: var(--accent-primary);
            box-shadow: 0 0 8px var(--accent-glow);
        }
        .timeline-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }
        .timeline-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px;
        }
        .meta-item {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .meta-item .meta-label {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }
        .meta-item .meta-value {
            font-size: 14px;
            font-weight: 600;
        }
    </style>
</head>
<body>
<div class="layout">
    <?php include __DIR__ . '/components/sidebar.php'; ?>

    <main class="main-content">
        <!-- Back Link -->
        <a href="siswa.php" class="back-link animate-in" id="backToSiswa">
            ← Kembali ke Data Santri
        </a>

        <!-- Profile Header -->
        <div class="profile-header animate-in">
            <div class="profile-avatar">
                <?= getInitial($siswa['nama'] ?? '?') ?>
            </div>
            <div class="profile-info">
                <h2><?= e($siswa['nama'] ?? '-') ?></h2>
                <div class="meta">
                    <span>🏫 <?= e($siswa['kelas'] ?? '-') ?></span>
                    <span>📅 Terdaftar: <?= formatTanggal($siswa['created_at'] ?? '') ?></span>
                    <span>🎮 <?= $totalPermainan ?> permainan</span>
                </div>
            </div>
        </div>

        <!-- Statistik Ringkasan -->
        <div class="detail-stats animate-in">
            <div class="detail-stat">
                <div class="stat-emoji">🎮</div>
                <div class="stat-num"><?= $totalPermainan ?></div>
                <div class="stat-lbl">Total Permainan</div>
            </div>
            <div class="detail-stat">
                <div class="stat-emoji">⭐</div>
                <div class="stat-num"><?= $rataRataSkor ?></div>
                <div class="stat-lbl">Rata-rata Skor</div>
            </div>
            <div class="detail-stat">
                <div class="stat-emoji">🏆</div>
                <div class="stat-num"><?= round($bestScore, 1) ?></div>
                <div class="stat-lbl">Skor Tertinggi</div>
            </div>
            <div class="detail-stat">
                <div class="stat-emoji">✅</div>
                <div class="stat-num"><?= $rataRataJawabanBenar ?></div>
                <div class="stat-lbl">Rata-rata Jawaban Benar</div>
            </div>
            <div class="detail-stat">
                <div class="stat-emoji">⏱️</div>
                <div class="stat-num"><?= formatWaktu($rataRataWaktu) ?></div>
                <div class="stat-lbl">Rata-rata Waktu</div>
            </div>
        </div>

        <!-- Distribusi Kategori -->
        <?php if (!empty($kategoriCount)): ?>
        <div class="card animate-in">
            <div class="card-header">
                <h3>📊 Distribusi Kategori</h3>
            </div>
            <div class="kategori-chips">
                <?php arsort($kategoriCount); foreach ($kategoriCount as $kat => $cnt): ?>
                <div class="kategori-chip">
                    <span class="badge <?= getBadgeClass($kat) ?>"><?= e($kat) ?></span>
                    <span class="chip-count"><?= $cnt ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Riwayat Bermain -->
        <div class="card animate-in">
            <div class="card-header">
                <h3>📋 Riwayat Bermain</h3>
                <span style="font-size:12px; color:var(--text-muted);">
                    <?= $totalPermainan ?> permainan — diurutkan dari skor tertinggi
                </span>
            </div>

            <?php if (empty($hasilLevel)): ?>
            <div class="empty-state">
                <div class="empty-icon">🎮</div>
                <h3>Belum ada riwayat bermain</h3>
                <p>Data akan muncul setelah santri memainkan game The Journey of Ayat.</p>
            </div>
            <?php else: ?>

            <!-- Table View -->
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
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
                        <?php foreach ($hasilLevel as $i => $r):
                            $skor  = round($r['skor_fuzzy'] ?? 0, 1);
                            $hp    = intval($r['hp_tersisa'] ?? 0);
                            $maxHp = intval($r['hp_maksimal'] ?? 3);
                            $maxHp = max($maxHp, $hp, 1);
                        ?>
                        <tr>
                            <td data-label="No" style="color:var(--text-muted); font-size:12px;"><?= $i + 1 ?></td>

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
                                <span style="color: <?= $correct >= 5 ? 'var(--green)' : ($correct === 0 ? 'var(--red)' : 'var(--yellow)') ?>; font-weight:600;">
                                    <?= $correct ?>
                                </span>
                            </td>

                            <td data-label="Waktu"><?= formatWaktu($r['waktu_penyelesaian'] ?? 0) ?></td>

                            <td data-label="HP">
                                <?php if ($hp > 0 && isset($r['hp_tersisa'])): ?>
                                <div class="hp-dots">
                                    <?php for ($d = 0; $d < $maxHp; $d++): ?>
                                    <div class="hp-dot <?= $d < $hp ? 'active' : '' ?>"></div>
                                    <?php endfor; ?>
                                    <span style="margin-left:4px; font-size:12px; color:var(--text-muted);"><?= $hp ?>/<?= $maxHp ?></span>
                                </div>
                                <?php else: ?>
                                <span style="color:var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Tanggal" style="font-size:12px; color:var(--text-muted); white-space:nowrap;">
                                <?= formatTanggal($r['created_at'] ?? '') ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Footer Ringkasan -->
            <div style="padding:16px 0 0; border-top:1px solid var(--border-glass); margin-top:8px;
                        display:flex; gap:24px; flex-wrap:wrap; font-size:13px; color:var(--text-muted);">
                <span>Total: <strong style="color:var(--text-primary);"><?= $totalPermainan ?> permainan</strong></span>
                <span>Rata-rata skor: <strong style="color:var(--text-primary);"><?= $rataRataSkor ?></strong></span>
                <span>Skor tertinggi: <strong style="color:var(--text-primary);"><?= round($bestScore, 1) ?></strong></span>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>
