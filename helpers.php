<?php
/**
 * Helper functions untuk website guru
 */

/**
 * Menentukan badge class berdasarkan kategori
 */
function getBadgeClass($kategori)
{
    $kategori = strtolower($kategori);
    if (strpos($kategori, 'sangat baik') !== false || strpos($kategori, 'mumtaz') !== false) {
        return 'badge-green';
    } elseif (strpos($kategori, 'baik') !== false || strpos($kategori, 'jayyid') !== false) {
        return 'badge-blue';
    } elseif (strpos($kategori, 'cukup') !== false || strpos($kategori, 'maqbul') !== false) {
        return 'badge-yellow';
    } elseif (strpos($kategori, 'kurang') !== false || strpos($kategori, 'belum') !== false) {
        return 'badge-red';
    }
    return 'badge-purple';
}

/**
 * Menentukan warna score bar
 */
function getScoreBarColor($score)
{
    if ($score >= 70) return 'green';
    if ($score >= 40) return 'yellow';
    return 'red';
}

/**
 * Format waktu penyelesaian
 */
function formatWaktu($detik)
{
    if ($detik < 60) {
        return round($detik, 1) . ' dtk';
    }
    $menit = floor($detik / 60);
    $sisa = round(intval($detik) % 60);
    return $menit . ' mnt ' . $sisa . ' dtk';
}

/**
 * Format tanggal Indonesia
 */
function formatTanggal($timestamp)
{
    if (empty($timestamp)) return '-';
    $date = new DateTime($timestamp);
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];
    $b = intval($date->format('n'));
    return $date->format('d') . ' ' . $bulan[$b] . ' ' . $date->format('Y, H:i');
}

/**
 * Mendapatkan inisial dari nama
 */
function getInitial($nama)
{
    $parts = explode(' ', trim($nama));
    $initial = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $initial .= strtoupper(substr(end($parts), 0, 1));
    }
    return $initial;
}

/**
 * Sanitize output
 */
function e($str)
{
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
