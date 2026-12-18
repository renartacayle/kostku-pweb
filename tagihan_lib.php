<?php
declare(strict_types=1);

/*
 * Modul Tagihan & Pembayaran Sewa (fitur tambahan v3, khusus Pemilik/admin).
 * File ini berdiri sendiri: tabel `tagihan` dibuat otomatis, tidak mengubah schema.php.
 */

/** Buat tabel tagihan bila belum ada (aman dipanggil berulang kali). */
function kostku_ensure_tagihan(mysqli $conn): void
{
    static $sudah = false;
    if ($sudah) {
        return;
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `tagihan` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `penghuni_id` int(11) NOT NULL,
        `kamar_id` int(11) DEFAULT NULL,
        `periode` char(7) NOT NULL,
        `nominal` int(11) NOT NULL DEFAULT 0,
        `jatuh_tempo` date NOT NULL,
        `status` enum('Belum Bayar','Lunas') NOT NULL DEFAULT 'Belum Bayar',
        `tanggal_bayar` date DEFAULT NULL,
        `metode` varchar(30) DEFAULT NULL,
        `catatan` varchar(255) DEFAULT NULL,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_tagihan_penghuni_periode` (`penghuni_id`, `periode`),
        KEY `idx_tagihan_periode` (`periode`),
        KEY `idx_tagihan_status` (`status`),
        CONSTRAINT `fk_tagihan_penghuni` FOREIGN KEY (`penghuni_id`) REFERENCES `penghuni` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $sudah = true;
}

/** Periode harus berformat YYYY-MM (contoh: 2026-12). */
function tagihan_periode_valid(string $periode): bool
{
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) === 1;
}

/** Contoh: 2026-12 -> "Desember 2026". */
function periode_label(string $periode): string
{
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    if (!tagihan_periode_valid($periode)) {
        return $periode;
    }
    return $bulan[(int) substr($periode, 5, 2)] . ' ' . substr($periode, 0, 4);
}

/** Tanggal jatuh tempo = tanggal masuk penghuni pada bulan periode (disesuaikan jika bulan lebih pendek). */
function tagihan_jatuh_tempo(string $periode, string $tanggalMasuk): string
{
    $hari = (int) date('j', strtotime($tanggalMasuk) ?: time());
    $maks = (int) date('t', strtotime($periode . '-01'));
    return $periode . '-' . str_pad((string) min($hari, $maks), 2, '0', STR_PAD_LEFT);
}

/** Pill status tagihan: Lunas / Belum Bayar / Terlambat. */
function pill_status_tagihan(string $status, string $jatuhTempo): string
{
    if ($status === 'Lunas') {
        return '<span class="status-pill status-tersedia">Lunas</span>';
    }
    if ($jatuhTempo < date('Y-m-d')) {
        return '<span class="status-pill status-terisi">Terlambat</span>';
    }
    return '<span class="status-pill status-perbaikan">Belum Bayar</span>';
}

/** Daftar 6 periode terakhir (terbaru di akhir), untuk grafik laporan. */
function tagihan_enam_periode(): array
{
    $hasil = [];
    for ($i = 5; $i >= 0; $i--) {
        $hasil[] = date('Y-m', strtotime('first day of -' . $i . ' month'));
    }
    return $hasil;
}
