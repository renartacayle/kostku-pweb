<?php
/*
 * Ekspor data ke CSV (khusus Pemilik/admin).
 * Pemakaian: export_csv.php?jenis=kamar|penghuni|tagihan
 * Delimiter titik koma (;) dan BOM UTF-8 agar langsung rapi di Excel versi Indonesia.
 */
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit;
}
auth_boot($conn);
if (is_pencari()) {
    http_response_code(403);
    exit('Hanya Pengelola atau Pemilik kost yang dapat mengekspor data.');
}

require_once __DIR__ . '/tagihan_lib.php';
kostku_ensure_tagihan($conn);

$jenis = (string) ($_GET['jenis'] ?? '');
$uidExport = current_uid();
$scopeKost = scope_kost('ko');
$scopePenghuni = is_admin() ? '1=1' : "(ko.user_id = $uidExport OR p.owner_id = $uidExport)";

$daftar = [
    'kamar' => [
        'judul' => ['Kode Kamar', 'Kost', 'Tipe', 'Lantai', 'Ukuran', 'Harga Bulanan', 'Status', 'Fasilitas'],
        'sql' => "SELECT k.kode_kamar, ko.nama_kost, k.tipe_kamar, k.lantai, k.ukuran, k.harga_bulanan, k.status, k.fasilitas
                  FROM kamar k LEFT JOIN kost ko ON ko.id = k.kost_id WHERE $scopeKost ORDER BY ko.nama_kost, k.kode_kamar",
    ],
    'penghuni' => [
        'judul' => ['Nama', 'No HP', 'Kamar', 'Kost', 'Tanggal Masuk', 'Status Sewa', 'Catatan'],
        'sql' => "SELECT p.nama, p.no_hp, k.kode_kamar, ko.nama_kost, p.tanggal_masuk, p.status_sewa, p.catatan
                  FROM penghuni p LEFT JOIN kamar k ON k.id = p.kamar_id LEFT JOIN kost ko ON ko.id = k.kost_id
                  WHERE $scopePenghuni ORDER BY p.status_sewa, p.nama",
    ],
    'tagihan' => [
        'judul' => ['Periode', 'Penghuni', 'Kamar', 'Kost', 'Nominal', 'Jatuh Tempo', 'Status', 'Tanggal Bayar', 'Metode', 'Catatan'],
        'sql' => "SELECT t.periode, p.nama, k.kode_kamar, ko.nama_kost, t.nominal, t.jatuh_tempo, t.status, t.tanggal_bayar, t.metode, t.catatan
                  FROM tagihan t JOIN penghuni p ON p.id = t.penghuni_id
                  LEFT JOIN kamar k ON k.id = COALESCE(t.kamar_id, p.kamar_id) LEFT JOIN kost ko ON ko.id = k.kost_id
                  WHERE $scopePenghuni ORDER BY t.periode DESC, p.nama",
    ],
];

if (!isset($daftar[$jenis])) {
    http_response_code(400);
    exit('Jenis ekspor tidak dikenal. Pilih: kamar, penghuni, atau tagihan.');
}

/** Cegah CSV injection: sel yang diawali = + - @ diberi tanda petik di depan. */
function csv_aman($nilai): string
{
    $s = (string) ($nilai ?? '');
    if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s) === 1) {
        return "'" . $s;
    }
    return $s;
}

$namaFile = 'kostku_' . $jenis . '_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $daftar[$jenis]['judul'], ';');

$hasil = $conn->query($daftar[$jenis]['sql']);
while ($baris = $hasil->fetch_row()) {
    fputcsv($out, array_map('csv_aman', $baris), ';');
}
fclose($out);
