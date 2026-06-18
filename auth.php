<?php
/**
 * Authentication Helper
 * Menangani login, register, dan session via Supabase Auth (GoTrue API)
 */

require_once __DIR__ . '/config.php';

// Mulai session jika belum
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Auth
{
    private $url;
    private $key;

    public function __construct()
    {
        $this->url = SUPABASE_URL;
        $this->key = SUPABASE_KEY;
    }

    /**
     * Login dengan email & password
     * @return array ['success' => bool, 'message' => string, 'user' => array|null]
     */
    public function login($email, $password)
    {
        $endpoint = $this->url . '/auth/v1/token?grant_type=password';

        $payload = json_encode([
            'email'    => $email,
            'password' => $password,
        ]);

        $response = $this->request($endpoint, 'POST', $payload);

        if (isset($response['access_token'])) {
            // Ambil nama dari user_metadata (disimpan saat registrasi)
            $userMeta = $response['user']['user_metadata'] ?? [];
            $nama = $userMeta['nama'] ?? $userMeta['name'] ?? '';

            // Simpan di session
            $_SESSION['user'] = [
                'id'           => $response['user']['id'] ?? '',
                'email'        => $response['user']['email'] ?? $email,
                'nama'         => $nama,
                'access_token' => $response['access_token'],
                'refresh_token'=> $response['refresh_token'] ?? '',
            ];

            return [
                'success' => true,
                'message' => 'Login berhasil!',
                'user'    => $_SESSION['user'],
            ];
        }

        // Error dari Supabase
        $msg = $response['error_description'] ?? $response['msg'] ?? $response['message'] ?? 'Email atau password salah.';
        return [
            'success' => false,
            'message' => $msg,
            'user'    => null,
        ];
    }

    /**
     * Register akun baru
     * @return array ['success' => bool, 'message' => string]
     */
    public function register($email, $password, $nama = '')
    {
        $endpoint = $this->url . '/auth/v1/signup';

        $payload = json_encode([
            'email'    => $email,
            'password' => $password,
            'data'     => [
                'nama' => $nama,
            ],
        ]);

        $response = $this->request($endpoint, 'POST', $payload);

        // Supabase mengembalikan user object saat berhasil
        if (isset($response['id']) || isset($response['user'])) {
            // Cek apakah email confirmation diperlukan
            $identities = $response['identities'] ?? ($response['user']['identities'] ?? []);
            if (empty($identities)) {
                return [
                    'success' => false,
                    'message' => 'Email sudah terdaftar. Silakan login.',
                ];
            }

            return [
                'success' => true,
                'message' => 'Registrasi berhasil! Silakan cek email untuk verifikasi, lalu login.',
            ];
        }

        $msg = $response['error_description'] ?? $response['msg'] ?? $response['message'] ?? 'Gagal registrasi. Coba lagi.';
        return [
            'success' => false,
            'message' => $msg,
        ];
    }

    /**
     * Logout — hapus session
     */
    public function logout()
    {
        // Opsional: panggil Supabase logout endpoint
        if (!empty($_SESSION['user']['access_token'])) {
            $endpoint = $this->url . '/auth/v1/logout';
            $this->request($endpoint, 'POST', '{}', $_SESSION['user']['access_token']);
        }

        unset($_SESSION['user']);
        session_destroy();
    }

    /**
     * Cek apakah user sudah login
     */
    public static function check()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return !empty($_SESSION['user']['access_token']);
    }

    /**
     * Ambil data user yang sedang login
     */
    public static function user()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['user'] ?? null;
    }

    /**
     * Redirect ke login jika belum autentikasi
     */
    public static function requireLogin()
    {
        if (!self::check()) {
            header('Location: login.php');
            exit;
        }
    }

    /**
     * Internal: kirim HTTP request ke Supabase Auth
     */
    private function request($url, $method = 'POST', $body = '', $bearerToken = null)
    {
        $headers = [
            'apikey: ' . $this->key,
            'Content-Type: application/json',
        ];

        if ($bearerToken) {
            $headers[] = 'Authorization: Bearer ' . $bearerToken;
        } else {
            $headers[] = 'Authorization: Bearer ' . $this->key;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response  = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log('[Auth] cURL error: ' . $curlError);
            return ['message' => 'Koneksi gagal. Coba lagi.'];
        }

        return json_decode($response, true) ?? ['message' => 'Respons tidak valid.'];
    }
}
