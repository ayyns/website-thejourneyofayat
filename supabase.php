<?php
/**
 * Supabase REST API Client untuk PHP
 * Menggunakan cURL untuk berkomunikasi dengan Supabase REST API
 */

require_once __DIR__ . '/config.php';

class SupabaseClient
{
    private $url;
    private $key;

    public function __construct()
    {
        $this->url = SUPABASE_URL;
        $this->key = SUPABASE_KEY;
    }

    /**
     * Melakukan request ke Supabase REST API
     *
     * @param string $endpoint  Nama tabel, misal 'santri' atau 'hasil_level'
     * @param array  $filters   Filter kolom, misal ['kelas' => 'eq.Kelas3']
     * @param string $select    Kolom yang dipilih
     * @param string|null $order  Misal 'nama.asc' atau 'created_at.desc'
     */
    private function request($endpoint, $filters = [], $select = '*', $order = null)
    {
        // Mulai URL dengan select
        $url = $this->url . '/rest/v1/' . $endpoint . '?select=' . urlencode($select);

        // Tambah order jika ada
        if ($order) {
            $url .= '&order=' . urlencode($order);
        }

        // Tambah filter — TIDAK pakai http_build_query agar karakter seperti * tidak di-encode ganda
        foreach ($filters as $col => $val) {
            $url .= '&' . rawurlencode($col) . '=' . rawurlencode($val);
        }

        $headers = [
            'apikey: ' . $this->key,
            'Authorization: Bearer ' . $this->key,
            'Content-Type: application/json',
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log('[SupabaseClient] cURL error: ' . $curlError);
            return [];
        }

        $data = json_decode($response, true);

        // Supabase mengembalikan object error jika ada masalah (bukan array of rows)
        if (!is_array($data) || (isset($data['code']) && isset($data['message']))) {
            error_log('[SupabaseClient] API error HTTP ' . $httpCode . ': ' . $response);
            return [];
        }

        return $data;
    }

    /**
     * Melakukan write request (POST / PATCH / DELETE) ke Supabase REST API
     *
     * @param string $method   HTTP method: POST, PATCH, DELETE
     * @param string $endpoint Nama tabel, misal 'santri'
     * @param array  $body     Data body (untuk POST/PATCH)
     * @param array  $filters  Filter kolom (untuk PATCH/DELETE), misal ['id' => 'eq.123']
     * @return array|bool      Decoded response or true on success, false on failure
     */
    private function requestWrite($method, $endpoint, $body = [], $filters = [])
    {
        $url = $this->url . '/rest/v1/' . $endpoint;

        // Tambah filter untuk PATCH / DELETE
        if (!empty($filters)) {
            $parts = [];
            foreach ($filters as $col => $val) {
                $parts[] = rawurlencode($col) . '=' . rawurlencode($val);
            }
            $url .= '?' . implode('&', $parts);
        }

        $headers = [
            'apikey: ' . $this->key,
            'Authorization: Bearer ' . $this->key,
            'Content-Type: application/json',
            'Prefer: return=minimal',
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        if (!empty($body)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log('[SupabaseClient] cURL write error: ' . $curlError);
            return false;
        }

        // 2xx = success
        if ($httpCode >= 200 && $httpCode < 300) {
            return true;
        }

        error_log('[SupabaseClient] Write error HTTP ' . $httpCode . ': ' . $response);
        return false;
    }

    /**
     * Membuat santri baru
     */
    public function createSiswa($nama, $kelas)
    {
        return $this->requestWrite('POST', 'santri', [
            'nama'  => $nama,
            'kelas' => $kelas,
        ]);
    }

    /**
     * Mengupdate data santri berdasarkan ID
     */
    public function updateSiswa($id, $nama, $kelas)
    {
        return $this->requestWrite('PATCH', 'santri', [
            'nama'  => $nama,
            'kelas' => $kelas,
        ], ['id' => 'eq.' . $id]);
    }

    /**
     * Menghapus santri berdasarkan ID
     */
    public function deleteSiswa($id)
    {
        return $this->requestWrite('DELETE', 'santri', [], ['id' => 'eq.' . $id]);
    }

    /**
     * Mengambil semua santri, dengan opsional filter pencarian & kelas
     */
    public function getSiswa($search = '', $kelas = '')
    {
        $filters = [];

        if (!empty($search)) {
            $filters['nama'] = 'ilike.*' . $search . '*';
        }

        if (!empty($kelas)) {
            $filters['kelas'] = 'eq.' . $kelas;
        }

        return $this->request('santri', $filters, '*', 'nama.asc');
    }

    /**
     * Mengambil data satu santri berdasarkan ID
     */
    public function getSiswaById($id)
    {
        $data = $this->request('santri', ['id' => 'eq.' . $id], '*');
        return (!empty($data) && is_array($data)) ? $data[0] : null;
    }

    /**
     * Mengambil riwayat bermain satu santri berdasarkan santri_id
     */
    public function getHasilLevel($siswaId)
    {
        return $this->request(
            'hasil_level',
            ['santri_id' => 'eq.' . $siswaId],
            '*',
            'created_at.desc'
        );
    }

    /**
     * Mengambil semua hasil level + join nama & kelas santri
     * Kolom disesuaikan dengan struktur tabel aktual di Supabase
     */
    public function getAllHasilLevel()
    {
        $select = implode(',', [
            'id',
            'santri_id',
            'nama_level',
            'jawaban_benar',
            'waktu_penyelesaian',
            'hp_tersisa',
            'hp_maksimal',
            'skor_fuzzy',
            'kategori',
            'created_at',
            'santri:santri_id(nama,kelas)',   // join relasi ke tabel santri
        ]);

        return $this->request('hasil_level', [], $select, 'created_at.desc');
    }

    /**
     * Mengambil daftar kelas unik dari tabel santri
     */
    public function getKelasList()
    {
        $data = $this->request('santri', [], 'kelas', 'kelas.asc');

        $kelasList = [];
        foreach ($data as $item) {
            if (!is_array($item)) continue;
            $kelas = $item['kelas'] ?? null;
            if (!empty($kelas) && !in_array($kelas, $kelasList)) {
                $kelasList[] = $kelas;
            }
        }
        return $kelasList;
    }

    /**
     * Upload file ke Supabase Storage dan kembalikan public URL-nya.
     *
     * @param string $bucket      Nama bucket, misal 'quiz-images'
     * @param string $storagePath Path di dalam bucket, misal 'kelas3/level1/soal_abc.png'
     * @param string $filePath    Path file lokal (dari $_FILES['tmp_name'])
     * @param string $mimeType    MIME type file, misal 'image/png'
     * @return string|false       Public URL atau false jika gagal
     */
    public function uploadToStorage($bucket, $storagePath, $filePath, $mimeType)
    {
        $url = $this->url . '/storage/v1/object/' . $bucket . '/' . ltrim($storagePath, '/');

        $headers = [
            'apikey: ' . $this->key,
            'Authorization: Bearer ' . $this->key,
            'Content-Type: ' . $mimeType,
            'x-upsert: true',   // overwrite jika sudah ada
        ];

        $fileData = file_get_contents($filePath);
        if ($fileData === false) {
            error_log('[SupabaseClient] Cannot read file: ' . $filePath);
            return false;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fileData);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log('[SupabaseClient] Storage upload cURL error: ' . $curlError);
            return false;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            error_log('[SupabaseClient] Storage upload HTTP ' . $httpCode . ': ' . $response);
            return false;
        }

        // Kembalikan public URL
        return $this->url . '/storage/v1/object/public/' . $bucket . '/' . ltrim($storagePath, '/');
    }

    /**
     * Hapus file dari Supabase Storage berdasarkan path di dalam bucket.
     *
     * @param string $bucket      Nama bucket
     * @param string $storagePath Path di dalam bucket
     * @return bool
     */
    public function deleteFromStorage($bucket, $storagePath)
    {
        $url = $this->url . '/storage/v1/object/' . $bucket;

        $headers = [
            'apikey: ' . $this->key,
            'Authorization: Bearer ' . $this->key,
            'Content-Type: application/json',
        ];

        $body = json_encode(['prefixes' => [ltrim($storagePath, '/')]]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode >= 200 && $httpCode < 300;
    }

    /**
     * Mengambil semua soal, dengan opsional filter kelas & level
     */
    public function getSoal($kelas = '', $level = '')
    {
        $filters = [];
        if (!empty($kelas)) {
            $filters['kelas'] = 'eq.' . $kelas;
        }
        if (!empty($level)) {
            $filters['level'] = 'eq.' . $level;
        }
        return $this->request('soal', $filters, '*', 'created_at.desc');
    }

    /**
     * Mengambil satu soal berdasarkan ID
     */
    public function getSoalById($id)
    {
        $data = $this->request('soal', ['id' => 'eq.' . $id], '*');
        return (!empty($data) && is_array($data)) ? $data[0] : null;
    }

    /**
     * Membuat soal baru
     * @param string $kelas
     * @param string $level
     * @param string $gambar_soal      URL gambar soal
     * @param array  $gambar_jawaban   Array URL gambar jawaban
     * @param int    $jawaban_benar    Index jawaban benar (0-based)
     */
    public function createSoal($kelas, $level, $gambar_soal, $gambar_jawaban, $jawaban_benar)
    {
        return $this->requestWrite('POST', 'soal', [
            'kelas'           => $kelas,
            'level'           => $level,
            'gambar_soal'     => $gambar_soal,
            'gambar_jawaban'  => $gambar_jawaban,
            'jawaban_benar'   => (int) $jawaban_benar,
        ]);
    }

    /**
     * Mengupdate data soal berdasarkan ID
     */
    public function updateSoal($id, $kelas, $level, $gambar_soal, $gambar_jawaban, $jawaban_benar)
    {
        return $this->requestWrite('PATCH', 'soal', [
            'kelas'           => $kelas,
            'level'           => $level,
            'gambar_soal'     => $gambar_soal,
            'gambar_jawaban'  => $gambar_jawaban,
            'jawaban_benar'   => (int) $jawaban_benar,
        ], ['id' => 'eq.' . $id]);
    }

    /**
     * Menghapus soal berdasarkan ID
     */
    public function deleteSoal($id)
    {
        return $this->requestWrite('DELETE', 'soal', [], ['id' => 'eq.' . $id]);
    }

    /**
     * Mengambil semua materi, dengan opsional filter kelas
     */
    public function getMateri($kelas = '')
    {
        $filters = [];
        if (!empty($kelas)) {
            $filters['kelas'] = 'eq.' . $kelas;
        }
        return $this->request('materi', $filters, '*', 'nama_surat.asc');
    }

    /**
     * Mengambil satu materi berdasarkan ID
     */
    public function getMateriById($id)
    {
        $data = $this->request('materi', ['id' => 'eq.' . $id], '*');
        return (!empty($data) && is_array($data)) ? $data[0] : null;
    }

    /**
     * Membuat materi baru
     */
    public function createMateri($kelas, $nama_surat, $gambar_url)
    {
        return $this->requestWrite('POST', 'materi', [
            'kelas'      => $kelas,
            'nama_surat' => $nama_surat,
            'gambar'     => $gambar_url,
        ]);
    }

    /**
     * Mengupdate materi berdasarkan ID
     */
    public function updateMateri($id, $kelas, $nama_surat, $gambar_url)
    {
        return $this->requestWrite('PATCH', 'materi', [
            'kelas'      => $kelas,
            'nama_surat' => $nama_surat,
            'gambar'     => $gambar_url,
        ], ['id' => 'eq.' . $id]);
    }

    /**
     * Menghapus materi berdasarkan ID
     */
    public function deleteMateri($id)
    {
        return $this->requestWrite('DELETE', 'materi', [], ['id' => 'eq.' . $id]);
    }

    /**
     * Mengambil statistik ringkasan untuk dashboard
     */
    public function getStatistik()
    {
        $siswa      = $this->getSiswa();
        $hasilLevel = $this->getAllHasilLevel();

        $totalSiswa     = count($siswa);
        $totalPermainan = count($hasilLevel);
        $totalSkor      = 0;
        $kategoriCount  = [];

        foreach ($hasilLevel as $hasil) {
            if (!is_array($hasil)) continue;
            $totalSkor += floatval($hasil['skor_fuzzy'] ?? 0);
            $kategori   = !empty($hasil['kategori']) ? $hasil['kategori'] : 'Unknown';
            $kategoriCount[$kategori] = ($kategoriCount[$kategori] ?? 0) + 1;
        }

        $rataRataSkor = $totalPermainan > 0
            ? round($totalSkor / $totalPermainan, 2)
            : 0;

        return [
            'total_siswa'     => $totalSiswa,
            'total_permainan' => $totalPermainan,
            'rata_rata_skor'  => $rataRataSkor,
            'kategori_count'  => $kategoriCount,
        ];
    }
}