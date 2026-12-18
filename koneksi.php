<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = '127.0.0.1';
$dbUser = 'root';
$dbPass = '';
$dbName = 'kostku_pweb';

try {
    $conn = new mysqli($host, $dbUser, $dbPass, $dbName);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Pastikan MySQL aktif dan database kostku_pweb sudah di-import.');
}

// Upgrade struktur database otomatis (aman dijalankan berulang kali, data lama tidak hilang).
require_once __DIR__ . '/schema.php';
try {
    kostku_ensure_schema($conn);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Upgrade struktur database gagal: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
