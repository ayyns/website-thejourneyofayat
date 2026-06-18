<?php
/**
 * Debug script — tampilkan respons mentah dari Supabase
 */
require_once __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

$url = SUPABASE_URL . '/rest/v1/siswa?select=*&order=' . urlencode('nama.asc');

$headers = [
    'apikey: ' . SUPABASE_KEY,
    'Authorization: Bearer ' . SUPABASE_KEY,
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

echo "=== HTTP Code: $httpCode ===\n\n";

if ($curlError) {
    echo "cURL Error: $curlError\n";
} else {
    echo "=== Raw Response ===\n";
    echo $response . "\n\n";

    echo "=== Decoded ===\n";
    $data = json_decode($response, true);
    print_r($data);

    if (is_array($data) && !empty($data)) {
        echo "\n=== Kolom pada row pertama ===\n";
        echo implode(', ', array_keys($data[0])) . "\n";
    }
}
