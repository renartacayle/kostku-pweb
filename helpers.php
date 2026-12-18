<?php
declare(strict_types=1);

// Cadangan jika ekstensi mbstring tidak aktif di PHP.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s, ?string $encoding = null): int
    {
        $n = preg_match_all('/./us', $s);
        return $n === false ? strlen($s) : $n;
    }
}

/** Escape output HTML. */
function esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Format angka menjadi rupiah, contoh: Rp 1.350.000 */
function rupiah($angka): string
{
    return 'Rp ' . number_format((int) $angka, 0, ',', '.');
}

/** Tampilkan alert lalu pindah halaman (gaya yang sama dengan halaman admin lama). */
function js_alert_redirect(string $pesan, string $url): void
{
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    echo '<script>alert(' . json_encode($pesan, $flags) . '); document.location=' . json_encode($url, $flags) . ';</script>';
    exit;
}

/** Normalisasi nomor WhatsApp ke format 62xxxxxxxxxx. Mengembalikan '' jika tidak valid. */
function normalize_wa(string $no): string
{
    $digits = preg_replace('/\D+/', '', $no) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    if (!str_starts_with($digits, '62') || strlen($digits) < 10 || strlen($digits) > 15) {
        return '';
    }
    return $digits;
}

/** Tampilan nomor WA yang ramah dibaca: 6281234567890 -> 0812 3456 7890 */
function format_wa_tampil(?string $no): string
{
    $n = normalize_wa((string) $no);
    if ($n === '') {
        return '-';
    }
    return '0' . substr($n, 2);
}

/** Pecah teks "A, B, C" / baris baru menjadi array item bersih. */
function pecah_daftar(?string $teks): array
{
    $parts = preg_split('/[,\n\r;]+/', (string) $teks) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') {
            $out[] = $p;
        }
    }
    return $out;
}

/** Pecah teks peraturan per baris. */
function pecah_baris(?string $teks): array
{
    $parts = preg_split('/\r\n|\r|\n/', (string) $teks) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') {
            $out[] = $p;
        }
    }
    return $out;
}

/** URL gambar di folder img/ (null jika file tidak ada). */
function gambar_url(?string $file): ?string
{
    $base = basename((string) $file);
    if ($base === '' || !is_file(__DIR__ . '/img/' . $base)) {
        return null;
    }
    return 'img/' . rawurlencode($base);
}

/** Daftar file bawaan yang tidak boleh dihapus. */
function gambar_bawaan(): array
{
    return [
        'kamar-standard.jpg', 'kamar-ac.jpg', 'kamar-exclusive.jpg', 'kamar-vip.jpg', 'hero-kost.jpg',
        'kamar-standard.svg', 'kamar-ac.svg', 'kamar-exclusive.svg', 'kamar-vip.svg', 'hero-kost.svg',
        'logo.png', 'logo.svg',
    ];
}

/**
 * Hapus file gambar upload jika bukan gambar bawaan dan tidak dipakai kamar/kost/barang lain.
 */
function hapus_gambar_aman(mysqli $conn, ?string $filename): void
{
    $base = basename((string) $filename);
    if ($base === '' || in_array($base, gambar_bawaan(), true)) {
        return;
    }
    foreach (['kamar', 'kost', 'barang'] as $tabel) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM `$tabel` WHERE gambar = ?");
        $stmt->bind_param('s', $base);
        $stmt->execute();
        $dipakai = (int) ($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        if ($dipakai > 0) {
            return;
        }
    }
    $path = __DIR__ . '/img/' . $base;
    if (is_file($path)) {
        @unlink($path);
    }
}

/** URL video di folder video/ (null jika file tidak ada). */
function video_url(?string $file): ?string
{
    $base = basename((string) $file);
    if ($base === '' || !is_file(__DIR__ . '/video/' . $base)) {
        return null;
    }
    return 'video/' . rawurlencode($base);
}

/** Hapus file video upload jika tidak dipakai kost atau kamar lain. */
function hapus_video_aman(mysqli $conn, ?string $filename): void
{
    $base = basename((string) $filename);
    if ($base === '') {
        return;
    }
    foreach (['kamar', 'kost'] as $tabel) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM `$tabel` WHERE video = ?");
        $stmt->bind_param('s', $base);
        $stmt->execute();
        $dipakai = (int) ($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        if ($dipakai > 0) {
            return;
        }
    }
    $path = __DIR__ . '/video/' . $base;
    if (is_file($path)) {
        @unlink($path);
    }
}

/** Ikon kategori barang. */
function ikon_kategori(string $kategori): string
{
    return match ($kategori) {
        'Makanan' => 'bi-egg-fried',
        'Minuman' => 'bi-cup-hot',
        'Galon' => 'bi-droplet-half',
        'Laundry' => 'bi-basket2',
        'Preloved' => 'bi-recycle',
        default => 'bi-bag',
    };
}

const KATEGORI_BARANG = ['Makanan', 'Minuman', 'Galon', 'Laundry', 'Preloved', 'Lainnya'];
const TIPE_KOST = ['Putra', 'Putri', 'Campur'];

function badge_tipe_kost(string $tipe): string
{
    $kelas = match ($tipe) {
        'Putra' => 'text-bg-primary',
        'Putri' => 'text-bg-danger',
        default => 'text-bg-secondary',
    };
    return '<span class="badge ' . $kelas . ' rounded-pill px-2">' . esc($tipe) . '</span>';
}

function pill_status_pesanan(string $status): string
{
    $kelas = match ($status) {
        'Menunggu' => 'status-perbaikan',
        'Diproses' => 'status-terisi',
        'Selesai' => 'status-tersedia',
        default => 'status-terisi',
    };
    return '<span class="status-pill ' . $kelas . '">' . esc($status) . '</span>';
}
