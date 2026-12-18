<?php
// Menerima pemesanan kamar dari halaman publik kost_detail.php.
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: daftar_kost.php');
    exit;
}

$kamarId = (int) ($_POST['kamar_id'] ?? 0);
$balik = 'daftar_kost.php';

$stmt = $conn->prepare("SELECT k.id, k.kost_id, k.kode_kamar, k.status, k.harga_bulanan, ko.user_id AS pemilik_id FROM kamar k JOIN kost ko ON ko.id = k.kost_id WHERE k.id = ? LIMIT 1");
$stmt->bind_param('i', $kamarId);
$stmt->execute();
$kamar = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($kamar === null) {
    js_alert_redirect('Kamar tidak ditemukan.', $balik);
}
$balik = 'kost_detail.php?id=' . (int) $kamar['kost_id'] . '#daftar-kamar';

$posted = (string) ($_POST['csrf_token'] ?? '');
$stored = (string) ($_SESSION['csrf_token'] ?? '');
if ($posted === '' || $stored === '' || !hash_equals($stored, $posted)) {
    js_alert_redirect('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.', $balik);
}
if (trim((string) ($_POST['website'] ?? '')) !== '') {
    js_alert_redirect('Pemesanan ditolak.', $balik);
}

$nama = trim((string) ($_POST['nama_pemesan'] ?? ''));
$hp = normalize_wa((string) ($_POST['no_hp'] ?? ''));
$tgl = (string) ($_POST['tanggal_masuk'] ?? '');
$tglKeluar = (string) ($_POST['tanggal_keluar'] ?? '');
$statusPenghuni = (string) ($_POST['status_penghuni'] ?? '');
$durasi = (int) ($_POST['durasi_bulan'] ?? 0);
$catatan = trim((string) ($_POST['catatan'] ?? ''));

$tglObj = DateTime::createFromFormat('Y-m-d', $tgl);
$tglKeluarObj = DateTime::createFromFormat('Y-m-d', $tglKeluar);
$hariIni = new DateTime('today');
$batas = (new DateTime('today'))->modify('+1 year');

if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
    js_alert_redirect('Nama pemesan harus 3-100 karakter.', $balik);
}
if ($hp === '') {
    js_alert_redirect('Nomor HP/WhatsApp tidak valid. Contoh: 081234567890.', $balik);
}
if (!$tglObj || $tglObj->format('Y-m-d') !== $tgl || $tglObj < $hariIni || $tglObj > $batas) {
    js_alert_redirect('Tanggal masuk harus antara hari ini dan 1 tahun ke depan.', $balik);
}
if (!$tglKeluarObj || $tglKeluarObj->format('Y-m-d') !== $tglKeluar || !$tglObj || $tglKeluarObj <= $tglObj) {
    js_alert_redirect('Tanggal keluar harus setelah tanggal masuk.', $balik);
}
$jumlahHari = (int)$tglObj->diff($tglKeluarObj)->days;
$durasi = max(1, (int)ceil($jumlahHari / 30));
if ($durasi > 24) js_alert_redirect('Durasi sewa maksimal 24 bulan.', $balik);
if (!in_array($statusPenghuni, ['Pekerja','Mahasiswa'], true)) js_alert_redirect('Pilih status Pekerja atau Mahasiswa.', $balik);
if (mb_strlen($catatan) > 255) {
    js_alert_redirect('Catatan maksimal 255 karakter.', $balik);
}
if ($kamar['status'] !== 'Tersedia') {
    js_alert_redirect('Maaf, kamar ' . $kamar['kode_kamar'] . ' sedang tidak tersedia.', $balik);
}
if (is_logged_in() && (int) $kamar['pemilik_id'] === current_uid()) {
    js_alert_redirect('Anda tidak bisa memesan kamar di kost milik sendiri.', $balik);
}

// Batasi spam: maksimal 3 pemesanan menunggu dari nomor yang sama.
$cek = $conn->prepare("SELECT COUNT(*) FROM pemesanan WHERE no_hp = ? AND status = 'Menunggu'");
$cek->bind_param('s', $hp);
$cek->execute();
$menunggu = (int) $cek->get_result()->fetch_row()[0];
$cek->close();
if ($menunggu >= 3) {
    js_alert_redirect('Anda masih memiliki 3 pemesanan yang menunggu konfirmasi. Tunggu pemilik kost menanggapi.', $balik);
}

$harga = (int) $kamar['harga_bulanan'];
$total = $harga * $durasi;
$uid = is_logged_in() ? current_uid() : null;
$kostId = (int) $kamar['kost_id'];
$tglSql = $tglObj->format('Y-m-d');

$ins = $conn->prepare("INSERT INTO pemesanan (kamar_id, kost_id, user_id, nama_pemesan, no_hp, tanggal_masuk, tanggal_keluar, durasi_bulan, status_penghuni, harga_bulanan, total_harga, catatan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$tglKeluarSql = $tglKeluarObj->format('Y-m-d');
$ins->bind_param('iiissssisiis', $kamarId, $kostId, $uid, $nama, $hp, $tglSql, $tglKeluarSql, $durasi, $statusPenghuni, $harga, $total, $catatan);
$ins->execute();
$ins->close();

js_alert_redirect('Pemesanan kamar ' . $kamar['kode_kamar'] . ' berhasil dikirim melalui website. Silakan pantau status pemesanan pada akun Anda.', $balik);
