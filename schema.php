<?php
declare(strict_types=1);

/**
 * Migrasi otomatis KostKu (v2).
 *
 * Dipanggil dari koneksi.php. Aman dijalankan berulang kali: jika database sudah
 * versi terbaru (tabel app_meta berisi schema_version >= 2) fungsi ini langsung selesai.
 * Database lama (hanya user/kamar/penghuni) akan di-upgrade tanpa menghapus data:
 *   - user.role (akun lama otomatis menjadi 'admin' supaya hak aksesnya tidak berubah)
 *   - tabel kost + kamar.kost_id (kamar lama masuk ke kost bawaan "KostKu Residence Semarang")
 *   - penghuni.owner_id
 *   - tabel barang, pesanan, detail_pesanan
 *   - (v4) tabel kamar_properti dan pemesanan (booking kamar oleh pencari kost)
 */

const KOSTKU_SCHEMA_VERSION = 7;

function kostku_scalar(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return (int) ($row[0] ?? 0);
}

function kostku_table_exists(mysqli $conn, string $table): bool
{
    return kostku_scalar(
        $conn,
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
        's',
        [$table]
    ) > 0;
}

function kostku_column_exists(mysqli $conn, string $table, string $column): bool
{
    return kostku_scalar(
        $conn,
        "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
        'ss',
        [$table, $column]
    ) > 0;
}

function kostku_index_exists(mysqli $conn, string $table, string $index): bool
{
    return kostku_scalar(
        $conn,
        "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?",
        'ss',
        [$table, $index]
    ) > 0;
}

function kostku_fk_exists(mysqli $conn, string $table, string $constraint): bool
{
    return kostku_scalar(
        $conn,
        "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
        'ss',
        [$table, $constraint]
    ) > 0;
}

function kostku_schema_version(mysqli $conn): int
{
    try {
        if (!kostku_table_exists($conn, 'app_meta')) {
            return 0;
        }
        $res = $conn->query("SELECT v FROM app_meta WHERE k = 'schema_version' LIMIT 1");
        $row = $res ? $res->fetch_assoc() : null;
        return (int) ($row['v'] ?? 0);
    } catch (mysqli_sql_exception $e) {
        return 0;
    }
}

function kostku_ensure_schema(mysqli $conn): void
{
    if (kostku_schema_version($conn) >= KOSTKU_SCHEMA_VERSION) {
        return;
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `app_meta` (
        `k` varchar(50) NOT NULL,
        `v` varchar(255) NOT NULL,
        PRIMARY KEY (`k`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- 1. user.role ------------------------------------------------------
    if (!kostku_column_exists($conn, 'user', 'role')) {
        $conn->query("ALTER TABLE `user` ADD COLUMN `role` ENUM('admin','pengisi') NOT NULL DEFAULT 'pengisi' AFTER `nama_lengkap`");
        // Semua akun lama adalah admin, jadi hak aksesnya tetap sama seperti sebelumnya.
        $conn->query("UPDATE `user` SET `role` = 'admin'");
    }

    // ---- 2. tabel kost -----------------------------------------------------
    $conn->query("CREATE TABLE IF NOT EXISTS `kost` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `nama_kost` varchar(120) NOT NULL,
        `tipe_kost` enum('Putra','Putri','Campur') NOT NULL DEFAULT 'Campur',
        `kota` varchar(80) NOT NULL DEFAULT 'Semarang',
        `alamat` varchar(255) NOT NULL,
        `deskripsi` text DEFAULT NULL,
        `fasilitas_umum` text DEFAULT NULL,
        `peraturan` text DEFAULT NULL,
        `no_wa` varchar(20) DEFAULT NULL,
        `gambar` varchar(255) DEFAULT NULL,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_kost_user` (`user_id`),
        CONSTRAINT `fk_kost_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!kostku_column_exists($conn, 'kost', 'peraturan')) {
        $conn->query("ALTER TABLE `kost` ADD COLUMN `peraturan` text DEFAULT NULL AFTER `fasilitas_umum`");
    }
    if (!kostku_column_exists($conn, 'kost', 'video')) {
        $conn->query("ALTER TABLE `kost` ADD COLUMN `video` varchar(255) DEFAULT NULL AFTER `gambar`");
    }

    $firstAdmin = kostku_scalar($conn, "SELECT id FROM `user` WHERE role = 'admin' ORDER BY id ASC LIMIT 1");
    if ($firstAdmin <= 0) {
        $firstAdmin = kostku_scalar($conn, "SELECT id FROM `user` ORDER BY id ASC LIMIT 1");
    }

    // Kost bawaan untuk kamar-kamar lama (hanya dibuat jika belum ada kost sama sekali).
    $defaultKostId = kostku_scalar($conn, "SELECT id FROM kost ORDER BY id ASC LIMIT 1");
    if ($defaultKostId <= 0 && $firstAdmin > 0) {
        $stmt = $conn->prepare("INSERT INTO kost (user_id, nama_kost, tipe_kost, kota, alamat, deskripsi, fasilitas_umum, peraturan, no_wa, gambar) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $nama = 'KostKu Residence Semarang';
        $tipe = 'Campur';
        $kota = 'Semarang';
        $alamat = 'Jl. Imam Bonjol No. 207, Semarang';
        $desk = 'Kost nyaman dan terkelola rapi di tengah kota Semarang, dekat kampus dan pusat kuliner. Kamar bersih, foto asli, harga transparan tanpa biaya siluman.';
        $fas = 'WiFi 100 Mbps, Parkir Motor, Dapur Bersama, CCTV 24 Jam, Ruang Tamu, Laundry';
        $atur = "Dilarang membawa tamu menginap tanpa izin pengelola.\nJaga kebersihan kamar dan area bersama.\nJam malam pukul 23.00 WIB.\nPembayaran sewa paling lambat tanggal 5 setiap bulan.";
        $wa = '6281234567890';
        $gbr = is_file(__DIR__ . '/img/hero-kost.jpg') ? 'hero-kost.jpg' : 'hero-kost.svg';
        $stmt->bind_param('isssssssss', $firstAdmin, $nama, $tipe, $kota, $alamat, $desk, $fas, $atur, $wa, $gbr);
        $stmt->execute();
        $defaultKostId = (int) $conn->insert_id;
        $stmt->close();
    }

    // ---- 3. kamar.kost_id --------------------------------------------------
    if (!kostku_column_exists($conn, 'kamar', 'kost_id')) {
        $conn->query("ALTER TABLE `kamar` ADD COLUMN `kost_id` int(11) NULL AFTER `id`");
    }
    if ($defaultKostId > 0) {
        $stmt = $conn->prepare("UPDATE kamar SET kost_id = ? WHERE kost_id IS NULL");
        $stmt->bind_param('i', $defaultKostId);
        $stmt->execute();
        $stmt->close();
    }
    if (kostku_index_exists($conn, 'kamar', 'uq_kamar_kode')) {
        // Kode kamar kini unik per kost (K-101 boleh ada di kost yang berbeda).
        $conn->query("ALTER TABLE `kamar` DROP INDEX `uq_kamar_kode`");
    }
    if (!kostku_index_exists($conn, 'kamar', 'uq_kamar_kost_kode')) {
        $conn->query("ALTER TABLE `kamar` ADD UNIQUE KEY `uq_kamar_kost_kode` (`kost_id`, `kode_kamar`)");
    }
    if (kostku_scalar($conn, "SELECT COUNT(*) FROM kamar WHERE kost_id IS NULL") === 0) {
        if (kostku_fk_exists($conn, 'kamar', 'fk_kamar_kost')) {
            $conn->query("ALTER TABLE `kamar` DROP FOREIGN KEY `fk_kamar_kost`");
        }
        $conn->query("ALTER TABLE `kamar` MODIFY `kost_id` int(11) NOT NULL");
    }
    if (!kostku_fk_exists($conn, 'kamar', 'fk_kamar_kost')) {
        $conn->query("ALTER TABLE `kamar` ADD CONSTRAINT `fk_kamar_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE");
    }
    if (!kostku_column_exists($conn, 'kamar', 'video')) {
        $conn->query("ALTER TABLE `kamar` ADD COLUMN `video` varchar(255) DEFAULT NULL AFTER `gambar`");
    }

    // ---- 4. penghuni.owner_id ---------------------------------------------
    if (!kostku_column_exists($conn, 'penghuni', 'owner_id')) {
        $conn->query("ALTER TABLE `penghuni` ADD COLUMN `owner_id` int(11) NULL AFTER `kamar_id`");
    }
    $conn->query("UPDATE penghuni p JOIN kamar k ON p.kamar_id = k.id JOIN kost ko ON ko.id = k.kost_id SET p.owner_id = ko.user_id WHERE p.owner_id IS NULL");
    if ($firstAdmin > 0) {
        $stmt = $conn->prepare("UPDATE penghuni SET owner_id = ? WHERE owner_id IS NULL");
        $stmt->bind_param('i', $firstAdmin);
        $stmt->execute();
        $stmt->close();
    }
    if (!kostku_index_exists($conn, 'penghuni', 'idx_penghuni_owner')) {
        $conn->query("ALTER TABLE `penghuni` ADD KEY `idx_penghuni_owner` (`owner_id`)");
    }
    if (!kostku_fk_exists($conn, 'penghuni', 'fk_penghuni_owner')) {
        $conn->query("ALTER TABLE `penghuni` ADD CONSTRAINT `fk_penghuni_owner` FOREIGN KEY (`owner_id`) REFERENCES `user` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
    }

    // ---- 5. katalog barang, keranjang & pesanan ---------------------------
    $barangBaru = !kostku_table_exists($conn, 'barang');
    $conn->query("CREATE TABLE IF NOT EXISTS `barang` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `kost_id` int(11) NOT NULL,
        `nama_barang` varchar(120) NOT NULL,
        `kategori` enum('Makanan','Minuman','Galon','Laundry','Preloved','Lainnya') NOT NULL DEFAULT 'Lainnya',
        `harga` int(11) NOT NULL,
        `stok` int(11) NOT NULL DEFAULT 0,
        `gambar` varchar(255) DEFAULT NULL,
        `deskripsi` text DEFAULT NULL,
        `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_barang_kost` (`kost_id`),
        KEY `idx_barang_user` (`user_id`),
        CONSTRAINT `fk_barang_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_barang_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `pesanan` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `kode_pesanan` varchar(30) DEFAULT NULL,
        `user_id` int(11) NOT NULL,
        `kost_id` int(11) DEFAULT NULL,
        `nama_kost` varchar(120) DEFAULT NULL,
        `nama_pemesan` varchar(100) NOT NULL,
        `no_hp` varchar(25) NOT NULL,
        `kamar_tujuan` varchar(30) DEFAULT NULL,
        `catatan` varchar(255) DEFAULT NULL,
        `total_harga` int(11) NOT NULL DEFAULT 0,
        `status` enum('Menunggu','Diproses','Selesai','Dibatalkan') NOT NULL DEFAULT 'Menunggu',
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_pesanan_kode` (`kode_pesanan`),
        KEY `idx_pesanan_user` (`user_id`),
        KEY `idx_pesanan_kost` (`kost_id`),
        CONSTRAINT `fk_pesanan_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_pesanan_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `detail_pesanan` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `pesanan_id` int(11) NOT NULL,
        `barang_id` int(11) DEFAULT NULL,
        `nama_barang` varchar(120) NOT NULL,
        `harga_satuan` int(11) NOT NULL,
        `qty` int(11) NOT NULL,
        `subtotal` int(11) NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_detail_pesanan` (`pesanan_id`),
        KEY `idx_detail_barang` (`barang_id`),
        CONSTRAINT `fk_detail_pesanan` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_detail_barang` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Contoh data katalog agar halaman katalog tidak kosong saat pertama kali dicoba.
    if ($barangBaru && $defaultKostId > 0 && $firstAdmin > 0) {
        $seed = [
            ['Air Galon Isi Ulang 19L', 'Galon', 6000, 40, 'Air mineral isi ulang 19 liter, diantar sampai depan kamar.'],
            ['Laundry Kiloan Express', 'Laundry', 7000, 999, 'Cuci + setrika per kilogram, selesai 1 hari. Harga per kg.'],
            ['Mie Instan Goreng (Dus)', 'Makanan', 105000, 12, 'Satu dus isi 40 bungkus mie instan goreng.'],
            ['Kopi Susu Gula Aren', 'Minuman', 15000, 30, 'Kopi susu gula aren dingin, cup 350 ml.'],
            ['Kipas Angin Meja (Bekas)', 'Preloved', 85000, 2, 'Kipas angin meja kondisi baik, bekas penghuni sebelumnya.'],
            ['Paket Sabun Mandi & Sampo', 'Lainnya', 28000, 20, 'Paket kebutuhan mandi harian untuk anak kost.'],
        ];
        $stmt = $conn->prepare("INSERT INTO barang (user_id, kost_id, nama_barang, kategori, harga, stok, deskripsi) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($seed as $s) {
            $stmt->bind_param('iissiis', $firstAdmin, $defaultKostId, $s[0], $s[1], $s[2], $s[3], $s[4]);
            $stmt->execute();
        }
        $stmt->close();
    }

    // ---- v4: properti per kamar + pemesanan kamar ---------------------------
    $conn->query("CREATE TABLE IF NOT EXISTS `kamar_properti` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `kamar_id` int(11) NOT NULL,
        `nama_properti` varchar(80) NOT NULL,
        `jumlah` int(11) NOT NULL DEFAULT 1,
        `kondisi` enum('Baik','Perlu Perbaikan','Rusak') NOT NULL DEFAULT 'Baik',
        `keterangan` varchar(255) DEFAULT NULL,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_properti_kamar` (`kamar_id`),
        CONSTRAINT `fk_properti_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `kamar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `pemesanan` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `kamar_id` int(11) NOT NULL,
        `kost_id` int(11) NOT NULL,
        `user_id` int(11) DEFAULT NULL,
        `nama_pemesan` varchar(100) NOT NULL,
        `no_hp` varchar(20) NOT NULL,
        `tanggal_masuk` date NOT NULL,
        `durasi_bulan` int(11) NOT NULL DEFAULT 1,
        `harga_bulanan` int(11) NOT NULL DEFAULT 0,
        `total_harga` bigint(20) NOT NULL DEFAULT 0,
        `catatan` varchar(255) DEFAULT NULL,
        `status` enum('Menunggu','Dikonfirmasi','Ditolak','Dibatalkan','Selesai') NOT NULL DEFAULT 'Menunggu',
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_pemesanan_kost` (`kost_id`),
        KEY `idx_pemesanan_kamar` (`kamar_id`),
        KEY `idx_pemesanan_status` (`status`),
        CONSTRAINT `fk_pemesanan_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `kamar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_pemesanan_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---- v6: tautkan penghuni ke pemesanan agar tidak dibuat dua kali ---------
    if (!kostku_column_exists($conn, 'penghuni', 'pemesanan_id')) {
        $conn->query("ALTER TABLE `penghuni` ADD COLUMN `pemesanan_id` int(11) NULL AFTER `owner_id`");
    }
    if (!kostku_index_exists($conn, 'penghuni', 'uq_penghuni_pemesanan')) {
        $conn->query("ALTER TABLE `penghuni` ADD UNIQUE KEY `uq_penghuni_pemesanan` (`pemesanan_id`)");
    }

    // ---- v7: tanggal keluar dan kategori penghuni pada pemesanan -------------
    if (!kostku_column_exists($conn, 'pemesanan', 'tanggal_keluar')) $conn->query("ALTER TABLE `pemesanan` ADD COLUMN `tanggal_keluar` date NULL AFTER `tanggal_masuk`");
    if (!kostku_column_exists($conn, 'pemesanan', 'status_penghuni')) $conn->query("ALTER TABLE `pemesanan` ADD COLUMN `status_penghuni` enum('Pekerja','Mahasiswa') NOT NULL DEFAULT 'Pekerja' AFTER `durasi_bulan`");
    if (!kostku_column_exists($conn, 'penghuni', 'tanggal_keluar')) $conn->query("ALTER TABLE `penghuni` ADD COLUMN `tanggal_keluar` date NULL AFTER `tanggal_masuk`");
    if (!kostku_column_exists($conn, 'penghuni', 'status_penghuni')) $conn->query("ALTER TABLE `penghuni` ADD COLUMN `status_penghuni` enum('Pekerja','Mahasiswa') NOT NULL DEFAULT 'Pekerja' AFTER `tanggal_keluar`");
    $conn->query("UPDATE pemesanan SET tanggal_keluar = DATE_ADD(tanggal_masuk, INTERVAL durasi_bulan MONTH) WHERE tanggal_keluar IS NULL");

    // ---- v5: role "pencari" (orang yang mencari kost) ------------------------
    $tipeRole = $conn->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'role'")->fetch_row();
    if ($tipeRole && !str_contains((string) $tipeRole[0], 'pencari')) {
        $conn->query("ALTER TABLE `user` MODIFY `role` ENUM('admin','pengisi','pencari') NOT NULL DEFAULT 'pengisi'");
    }

    $ver = (string) KOSTKU_SCHEMA_VERSION;
    $stmt = $conn->prepare("INSERT INTO app_meta (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    $stmt->bind_param('s', $ver);
    $stmt->execute();
    $stmt->close();
}
