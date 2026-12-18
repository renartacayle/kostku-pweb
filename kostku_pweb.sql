/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.6.23-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: kostku_pweb
-- ------------------------------------------------------
-- Server version	10.6.23-MariaDB-0ubuntu0.22.04.1

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `kostku_pweb`
--

/*!40000 DROP DATABASE IF EXISTS `kostku_pweb`*/;

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `kostku_pweb` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;

USE `kostku_pweb`;

--
-- Table structure for table `app_meta`
--

DROP TABLE IF EXISTS `app_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_meta` (
  `k` varchar(50) NOT NULL,
  `v` varchar(255) NOT NULL,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `app_meta`
--

LOCK TABLES `app_meta` WRITE;
/*!40000 ALTER TABLE `app_meta` DISABLE KEYS */;
INSERT INTO `app_meta` VALUES ('schema_version','7');
/*!40000 ALTER TABLE `app_meta` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `barang`
--

DROP TABLE IF EXISTS `barang`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `barang` (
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
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_barang_kost` (`kost_id`),
  KEY `idx_barang_user` (`user_id`),
  CONSTRAINT `fk_barang_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_barang_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `barang`
--

LOCK TABLES `barang` WRITE;
/*!40000 ALTER TABLE `barang` DISABLE KEYS */;
/*!40000 ALTER TABLE `barang` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `detail_pesanan`
--

DROP TABLE IF EXISTS `detail_pesanan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `detail_pesanan` (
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
  CONSTRAINT `fk_detail_barang` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_detail_pesanan` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `detail_pesanan`
--

LOCK TABLES `detail_pesanan` WRITE;
/*!40000 ALTER TABLE `detail_pesanan` DISABLE KEYS */;
/*!40000 ALTER TABLE `detail_pesanan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kamar`
--

DROP TABLE IF EXISTS `kamar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kamar` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kost_id` int(11) NOT NULL,
  `kode_kamar` varchar(20) NOT NULL,
  `tipe_kamar` varchar(80) NOT NULL,
  `lantai` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `ukuran` varchar(30) NOT NULL DEFAULT '3 x 4 m',
  `harga_bulanan` int(11) NOT NULL,
  `fasilitas` text NOT NULL,
  `status` enum('Tersedia','Terisi','Perbaikan') NOT NULL DEFAULT 'Tersedia',
  `gambar` varchar(255) DEFAULT NULL,
  `video` varchar(255) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kamar_kost_kode` (`kost_id`,`kode_kamar`),
  KEY `idx_kamar_kost` (`kost_id`),
  CONSTRAINT `fk_kamar_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kamar`
--

LOCK TABLES `kamar` WRITE;
/*!40000 ALTER TABLE `kamar` DISABLE KEYS */;
INSERT INTO `kamar` VALUES (7,3,'K-105','Standard Non-AC (WC Luar)',1,'3 x 3.5 m',400000,'Kasur Springbed, Non-AC, WC Luar, Jendela','Tersedia','grace-kamar-105.jpg','grace-kamar-105.mp4','2026-12-16 21:51:02'),(8,3,'K-101','Standard Non-AC (KM Dalam)',1,'3.5 x 4 m',550000,'Kasur, Lemari Pakaian Kayu, KM Dalam (Shower), Jendela & Tirai, Non-AC','Tersedia','grace-kamar-lt1.jpg','grace-kamar-lt1.mp4','2026-12-16 21:53:54'),(9,3,'K-201','Standard Lantai 2 Non-AC',2,'3.5 x 4 m',450000,'Kasur, Lemari Pakaian, Jendela Balkon, Akses Jemuran & Dapur Bersama','Tersedia','grace-kamar-lt2.jpg','grace-kamar-lt2.mp4','2026-12-16 21:53:54'),(10,4,'A-01','Exclusive KM Dalam (Pintu Geser)',1,'3.5 x 4 m',1100000,'Kasur Laci Hitam, Lemari Loker 2 Pintu, KM Dalam (Kloset Duduk & Shower), Jendela Tirai, WiFi, Dapur Bersama','Tersedia','adenium-kamar-1.jpg','adenium-kamar.mp4','2026-12-16 22:18:18'),(11,4,'A-02','Standard KM Dalam (Lantai Marmer)',1,'3 x 4 m',950000,'Kasur Laci, Lemari Loker Besi, KM Dalam (Kloset Duduk), Jendela Halaman, WiFi, Dapur Bersama','Tersedia','adenium-kamar-2.jpg',NULL,'2026-12-16 22:18:18'),(12,4,'A-03','Standard KM Dalam (Akses Teras)',1,'3.5 x 4 m',1000000,'Kasur Laci, Lemari Loker 2 Pintu, KM Dalam, Akses Teras & Taman, WiFi, Dapur Bersama','Tersedia','adenium-kamar-3.jpg',NULL,'2026-12-16 22:22:33');
/*!40000 ALTER TABLE `kamar` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kamar_properti`
--

DROP TABLE IF EXISTS `kamar_properti`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kamar_properti` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kamar_id` int(11) NOT NULL,
  `nama_properti` varchar(80) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `kondisi` enum('Baik','Perlu Perbaikan','Rusak') NOT NULL DEFAULT 'Baik',
  `keterangan` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_properti_kamar` (`kamar_id`),
  CONSTRAINT `fk_properti_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `kamar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kamar_properti`
--

LOCK TABLES `kamar_properti` WRITE;
/*!40000 ALTER TABLE `kamar_properti` DISABLE KEYS */;
/*!40000 ALTER TABLE `kamar_properti` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kost`
--

DROP TABLE IF EXISTS `kost`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kost` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `nama_kost` varchar(120) NOT NULL,
  `tipe_kost` enum('Putra','Putri','Campur') NOT NULL DEFAULT 'Campur',
  `kota` varchar(80) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `fasilitas_umum` text DEFAULT NULL,
  `peraturan` text DEFAULT NULL,
  `no_wa` varchar(20) DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `video` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kost_user` (`user_id`),
  CONSTRAINT `fk_kost_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kost`
--

LOCK TABLES `kost` WRITE;
/*!40000 ALTER TABLE `kost` DISABLE KEYS */;
INSERT INTO `kost` VALUES (3,5,'Kost Putri Grace','Putri','Ambarawa','Jl. RA. Kartini No. 29 B, Ambarawa (4 mnt / 300 m dari RSUD dr. Gunawan Mangunkusumo)','Kost Putri nyaman dan bersih 2 lantai di Ambarawa, hanya 4 menit (300 meter) jalan kaki dari RSUD dr. Gunawan Mangunkusumo. Halaman luas dengan parkir motor & mobil, lingkungan aman dan tenang.','Jemuran Bersama Lantai Atas, Dapur Bersama, Kulkas Bersama, Parkir Motor & Mobil, Halaman Luas, Kamar Mandi Luar','Khusus Putri.\nJaga kebersihan kamar dan area bersama.\nParkir kendaraan di area yang disediakan.','','kost-grace.jpg','kost-grace-tour.mp4','2026-12-16 21:47:42'),(4,5,'Kost Putri Adenium','Putri','Ungaran Timur','No. 6, Jl. Halmahera, Gg. Mushola 2, RT.01/RW.03, Pundung Putih, Ungaran Timur, Kab. Semarang','Kost Putri modern dan estetik di Pundung Putih, Ungaran Timur. Bangunan baru dengan lantai marmer, kamar mandi dalam pintu geser & kloset duduk, dapur bersama marmer lengkap, serta WiFi kencang.','WiFi, Dapur Bersama (Kompor & Rice Cooker), Jemuran Dinding, Kotak Paket, Parkir Motor, Area Taman Paving','Khusus Putri.\nPaket silakan diletakkan di kotak paket depan gerbang.\nJaga kebersihan kamar dan dapur bersama.','','kost-adenium.jpg','kost-adenium-tour.mp4','2026-12-16 22:18:18');
/*!40000 ALTER TABLE `kost` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempt`
--

DROP TABLE IF EXISTS `login_attempt`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `username` varchar(50) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_login_ip` (`ip`,`created_at`),
  KEY `idx_login_user` (`ip`,`username`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempt`
--

LOCK TABLES `login_attempt` WRITE;
/*!40000 ALTER TABLE `login_attempt` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempt` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pemesanan`
--

DROP TABLE IF EXISTS `pemesanan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pemesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kamar_id` int(11) NOT NULL,
  `kost_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `nama_pemesan` varchar(100) NOT NULL,
  `no_hp` varchar(20) NOT NULL,
  `tanggal_masuk` date NOT NULL,
  `tanggal_keluar` date DEFAULT NULL,
  `durasi_bulan` int(11) NOT NULL DEFAULT 1,
  `status_penghuni` enum('Pekerja','Mahasiswa') NOT NULL DEFAULT 'Pekerja',
  `harga_bulanan` int(11) NOT NULL DEFAULT 0,
  `total_harga` bigint(20) NOT NULL DEFAULT 0,
  `catatan` varchar(255) DEFAULT NULL,
  `status` enum('Menunggu','Dikonfirmasi','Ditolak','Dibatalkan','Selesai') NOT NULL DEFAULT 'Menunggu',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pemesanan_kost` (`kost_id`),
  KEY `idx_pemesanan_kamar` (`kamar_id`),
  KEY `idx_pemesanan_status` (`status`),
  CONSTRAINT `fk_pemesanan_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `kamar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pemesanan_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pemesanan`
--

LOCK TABLES `pemesanan` WRITE;
/*!40000 ALTER TABLE `pemesanan` DISABLE KEYS */;
/*!40000 ALTER TABLE `pemesanan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `penghuni`
--

DROP TABLE IF EXISTS `penghuni`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `penghuni` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `no_hp` varchar(25) NOT NULL,
  `nik` varchar(20) DEFAULT NULL,
  `kamar_id` int(11) DEFAULT NULL,
  `owner_id` int(11) DEFAULT NULL,
  `pemesanan_id` int(11) DEFAULT NULL,
  `tanggal_masuk` date NOT NULL,
  `tanggal_keluar` date DEFAULT NULL,
  `status_penghuni` enum('Pekerja','Mahasiswa') NOT NULL DEFAULT 'Pekerja',
  `status_sewa` enum('Aktif','Keluar') NOT NULL DEFAULT 'Aktif',
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_penghuni_pemesanan` (`pemesanan_id`),
  KEY `idx_penghuni_kamar` (`kamar_id`),
  KEY `idx_penghuni_owner` (`owner_id`),
  CONSTRAINT `fk_penghuni_kamar` FOREIGN KEY (`kamar_id`) REFERENCES `kamar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_penghuni_owner` FOREIGN KEY (`owner_id`) REFERENCES `user` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `penghuni`
--

LOCK TABLES `penghuni` WRITE;
/*!40000 ALTER TABLE `penghuni` DISABLE KEYS */;
/*!40000 ALTER TABLE `penghuni` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pesanan`
--

DROP TABLE IF EXISTS `pesanan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pesanan` (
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
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pesanan_kode` (`kode_pesanan`),
  KEY `idx_pesanan_user` (`user_id`),
  KEY `idx_pesanan_kost` (`kost_id`),
  CONSTRAINT `fk_pesanan_kost` FOREIGN KEY (`kost_id`) REFERENCES `kost` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pesanan_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pesanan`
--

LOCK TABLES `pesanan` WRITE;
/*!40000 ALTER TABLE `pesanan` DISABLE KEYS */;
/*!40000 ALTER TABLE `pesanan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tagihan`
--

DROP TABLE IF EXISTS `tagihan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tagihan` (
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
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tagihan_penghuni_periode` (`penghuni_id`,`periode`),
  KEY `idx_tagihan_periode` (`periode`),
  KEY `idx_tagihan_status` (`status`),
  CONSTRAINT `fk_tagihan_penghuni` FOREIGN KEY (`penghuni_id`) REFERENCES `penghuni` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tagihan`
--

LOCK TABLES `tagihan` WRITE;
/*!40000 ALTER TABLE `tagihan` DISABLE KEYS */;
/*!40000 ALTER TABLE `tagihan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL DEFAULT 'Pemilik Kost',
  `role` enum('admin','pengisi','pencari') NOT NULL DEFAULT 'pengisi',
  `password` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user`
--

LOCK TABLES `user` WRITE;
/*!40000 ALTER TABLE `user` DISABLE KEYS */;
INSERT INTO `user` VALUES (1,'admin','Pengelola KostKu','admin','$2y$10$BAqcctuh3OX3HwYzo8DXH.53/1bN7tAesQzAfem5NWJuB2MMN042K','2026-12-12 17:28:08'),(2,'rena','Rena','admin','$2y$10$8xxN59U791QjnY0H4EM44OqZbdQO0LWRZKEqXjlSy.F2OvjC0FTAm','2026-12-12 17:28:49'),(4,'123456','123456','pengisi','$2y$10$IQ509CBk6dQMc51y.UPxyuYDGbd6voyQN0WmAIKYeqbdO3O7KjLYy','2026-12-16 21:14:20'),(5,'novi','Novi','pengisi','$2y$10$T8u2Q/4FdV6GSEDFduv7a.rKqe1sdCmVfy0awGCxfJzqIa6MKDIZO','2026-12-16 21:47:42');
/*!40000 ALTER TABLE `user` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-19  6:44:31
