<?php
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';
$sudahLogin = isset($_SESSION['username']);

$filterStatus = (string) ($_GET['status'] ?? 'semua');
$keyword = trim((string) ($_GET['q'] ?? ''));
$allowedFilter = ['semua', 'Tersedia', 'Terisi', 'Perbaikan'];
if (!in_array($filterStatus, $allowedFilter, true)) {
    $filterStatus = 'semua';
}

$kostHasil = [];
$sedangCari = ($keyword !== '' || $filterStatus !== 'semua');

if ($sedangCari) {
    $sql = "SELECT DISTINCT ko.id, ko.nama_kost, ko.tipe_kost, ko.kota, ko.alamat, ko.gambar,
                   (SELECT COUNT(*) FROM kamar k2 WHERE k2.kost_id = ko.id AND k2.status = 'Tersedia') AS tersedia,
                   (SELECT MIN(k2.harga_bulanan) FROM kamar k2 WHERE k2.kost_id = ko.id) AS harga_min
            FROM kost ko
            LEFT JOIN kamar k ON k.kost_id = ko.id
            WHERE 1=1";
    $params = [];
    $types = '';

    if ($filterStatus !== 'semua') {
        $sql .= " AND k.status=?";
        $params[] = $filterStatus;
        $types .= 's';
    }
    if ($keyword !== '') {
        $sql .= " AND (k.kode_kamar LIKE ? OR k.tipe_kamar LIKE ? OR k.fasilitas LIKE ? OR ko.nama_kost LIKE ? OR ko.kota LIKE ? OR ko.alamat LIKE ? OR ko.fasilitas_umum LIKE ?)";
        $like = '%' . $keyword . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
        $types .= 'sssssss';
    }
    $sql .= " ORDER BY tersedia DESC, ko.nama_kost ASC";

    $stmtList = $conn->prepare($sql);
    if ($types !== '') {
        $stmtList->bind_param($types, ...$params);
    }
    $stmtList->execute();
    $kostHasil = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtList->close();
}

$kostPilihan = $conn->query("SELECT ko.id, ko.nama_kost, ko.tipe_kost, ko.kota, ko.alamat, ko.gambar,
        (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id AND k.status = 'Tersedia') AS tersedia,
        (SELECT MIN(k.harga_bulanan) FROM kamar k WHERE k.kost_id = ko.id) AS harga_min
        FROM kost ko ORDER BY tersedia DESC, ko.id DESC LIMIT 4")->fetch_all(MYSQLI_ASSOC);
$totalKost = (int) $conn->query("SELECT COUNT(*) FROM kost")->fetch_row()[0];

$summary = ['total' => 0, 'tersedia' => 0, 'terisi' => 0, 'perbaikan' => 0];
$resSum = $conn->query("SELECT COUNT(*) AS total, SUM(status = 'Tersedia') AS tersedia, SUM(status = 'Terisi') AS terisi, SUM(status = 'Perbaikan') AS perbaikan FROM kamar");
if ($resSum) {
    $rowSum = $resSum->fetch_assoc();
    $summary['total'] = (int) ($rowSum['total'] ?? 0);
    $summary['tersedia'] = (int) ($rowSum['tersedia'] ?? 0);
    $summary['terisi'] = (int) ($rowSum['terisi'] ?? 0);
    $summary['perbaikan'] = (int) ($rowSum['perbaikan'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>KostKu - Platform Manajemen Hunian &amp; Kos Pintar Lokal</title>
    <link rel="icon" href="img/logo.png" />
    <script>
        (function () {
            try {
                var t = localStorage.getItem('kostku_theme') || 'light';
                document.documentElement.setAttribute('data-theme', t);
                document.documentElement.setAttribute('data-bs-theme', t);
            } catch (e) {}
        })();
    </script>
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN"
        crossorigin="anonymous"
    />
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    />
    <link rel="stylesheet" href="css/kostku.css" />
</head>
<body>
    <!-- Glass Sticky Navbar (exact kostku.riuph.me) -->
    <header class="kostku-nav">
        <div class="container-fluid px-3 px-md-4 py-2" style="max-width: 1320px;">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <a class="d-flex align-items-center gap-2 text-decoration-none" href="index.php">
                    <?php if (is_file(__DIR__ . '/img/logo.png')): ?>
                        <img src="img/logo.png" alt="Logo KostKu" class="kostku-brand-logo" />
                    <?php else: ?>
                        <span class="badge text-bg-primary p-2 rounded-3"><i class="bi bi-house-heart-fill"></i></span>
                    <?php endif; ?>
                    <span class="kostku-brand-text">KostKu</span>
                </a>

                <div class="d-flex align-items-center gap-2">
                    <button
                        type="button"
                        id="themeToggle"
                        class="btn btn-sm btn-kostku-ghost d-inline-flex align-items-center gap-1 px-2 px-sm-3 py-2"
                        title="Beralih Tema"
                    >
                        <i id="themeIcon" class="bi bi-moon-stars-fill text-warning"></i>
                        <span id="themeLabel" class="d-none d-sm-inline small">Gelap</span>
                    </button>

                    <a href="#kamar" class="btn btn-sm btn-kostku-ghost d-none d-md-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-search text-electric"></i>
                        <span>Cari Kost</span>
                    </a>

                    <a href="daftar_kost.php" class="btn btn-sm btn-kostku-ghost d-none d-md-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-buildings text-electric"></i>
                        <span>Daftar Kost</span>
                    </a>

                    <a href="<?= $sudahLogin ? esc(halaman_awal()) : 'login.php' ?>" class="btn btn-sm btn-kostku-ghost d-none d-md-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-plus-circle text-electric"></i>
                        <span><?= $sudahLogin && is_pencari() ? 'Pemesanan Saya' : 'Kelola Kost' ?></span>
                    </a>

                    <?php if ($sudahLogin): ?>
                        <a href="<?= esc(halaman_awal()) ?>" class="btn btn-sm btn-kostku-primary d-inline-flex align-items-center gap-1 px-3 py-2">
                            <i class="bi bi-speedometer2"></i>
                            <span><?= is_pencari() ? 'Akun Saya' : 'Panel' ?></span>
                        </a>
                    <?php else: ?>
                        <a href="register.php" class="btn btn-sm btn-kostku-ghost d-none d-sm-inline-flex align-items-center gap-1 px-3 py-2">
                            <i class="bi bi-person-plus text-electric"></i>
                            <span>Daftar</span>
                        </a>
                        <a href="login.php" class="btn btn-sm btn-kostku-primary d-inline-flex align-items-center gap-1 px-3 py-2">
                            <i class="bi bi-box-arrow-in-right"></i>
                            <span>Masuk</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <!-- Section 1: Search-First Hero (exact kostku.riuph.me) -->
    <section id="hero" class="kostku-hero">
        <div class="kostku-hero-glow"></div>
        <div class="container position-relative text-center" style="z-index: 1; max-width: 1120px;">
            <h1 class="kostku-hero-title mb-3">
                Cari Kosan Nyaman Dekat Kampus <br class="d-none d-md-inline" />
                <span class="text-electric">Bebas Calo, Foto Asli Tanpa Tipu-Tipu</span>
            </h1>

            <p class="mx-auto mb-4" style="color: var(--text-secondary); max-width: 680px; font-size: clamp(0.88rem, 1.8vw, 1.02rem); line-height: 1.55;">
                Temukan kamar kosan bersih dan terpercaya di Semarang &amp; kota kampus ternama.
                Terkelola langsung dengan data kamar real-time, harga transparan tanpa biaya siluman, dan pemesanan dapat dilakukan langsung melalui website.
            </p>

            <!-- Pill Search Cockpit -->
            <form method="get" action="index.php#kamar" class="home-search-cockpit">
                <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus, ENT_QUOTES, 'UTF-8') ?>" />
                <div class="home-search-field">
                    <i class="bi bi-search text-electric fs-5 flex-shrink-0"></i>
                    <div class="flex-grow-1 min-w-0">
                        <label for="heroSearchInput">Cari Kosan</label>
                        <input
                            id="heroSearchInput"
                            type="text"
                            name="q"
                            placeholder="Area, tipe kamar, kode (K-102), atau fasilitas..."
                            value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>"
                        />
                    </div>
                </div>
                <div class="home-search-actions">
                    <button
                        type="button"
                        class="btn btn-kostku-ghost d-inline-flex align-items-center justify-content-center gap-2 px-3 py-2"
                        style="border-radius: 16px; height: 46px;"
                        data-bs-toggle="modal"
                        data-bs-target="#modalFilterStatus"
                    >
                        <i class="bi bi-sliders"></i>
                        <span>Filter</span>
                    </button>
                    <button
                        type="submit"
                        class="btn btn-kostku-emerald d-inline-flex align-items-center justify-content-center gap-2 px-4 py-2"
                        style="height: 46px;"
                    >
                        <i class="bi bi-search"></i>
                        <span>Cari</span>
                    </button>
                </div>
            </form>

            <!-- 3 Marketing Value Prop Cards -->
            <div class="hero-marketing-desktop">
                <div class="hero-marketing-banner-card" style="border-left: 4px solid #10b981;">
                    <div style="font-size: 0.7rem; font-weight: 800; color: #10b981; letter-spacing: 0.08em; text-transform: uppercase;">
                        VERIFIKASI FISIK &amp; FOTO
                    </div>
                    <div class="fw-bold mt-1 mb-1" style="font-size: 1.45rem; color: var(--text-primary);">
                        100% <span style="color: #10b981; font-size: 1.15rem;">Asli</span>
                    </div>
                    <p class="mb-0 small" style="color: var(--text-secondary); line-height: 1.5;">
                        Foto kamar langsung dan status ketersediaan tersinkron otomatis dari data penghuni aktif.
                    </p>
                </div>

                <div class="hero-marketing-banner-card" style="border-left: 4px solid #2563eb;">
                    <div style="font-size: 0.7rem; font-weight: 800; color: #2563eb; letter-spacing: 0.08em; text-transform: uppercase;">
                        BIAYA TRANSPARAN
                    </div>
                    <div class="fw-bold mt-1 mb-1" style="font-size: 1.45rem; color: var(--text-primary);">
                        &lt; 1K <span class="text-electric" style="font-size: 1.15rem;">Biaya Admin</span>
                    </div>
                    <p class="mb-0 small" style="color: var(--text-secondary); line-height: 1.5;">
                        Bebas komisi perantara &amp; anti biaya siluman. Tarif bulanan tampil jelas untuk setiap kamar.
                    </p>
                </div>

                <div class="hero-marketing-banner-card" style="border-left: 4px solid #f59e0b;">
                    <div style="font-size: 0.7rem; font-weight: 800; color: #d97706; letter-spacing: 0.08em; text-transform: uppercase;">
                        KEPUASAN PENGHUNI
                    </div>
                    <div class="fw-bold mt-1 mb-1 mono-num" style="font-size: 1.45rem; color: var(--text-primary);">
                        4.9 <span style="color: #f59e0b; font-size: 1.15rem;">/ 5.0</span>
                    </div>
                    <p class="mb-0 small" style="color: var(--text-secondary); line-height: 1.5;">
                        Hunian mahasiswa dan profesional muda strategis di Semarang yang terkelola rapi setiap hari.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Section 2: Jelajahi Kost / Hasil Pencarian Kost -->
    <main id="kamar" class="container-fluid px-3 px-md-4 py-5" style="max-width: 1280px;">
        <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
            <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill small fw-semibold" style="background: var(--bg-card); border: 1px solid var(--border-color); color: var(--text-secondary);">
                <i class="bi bi-geo-alt-fill text-electric"></i>
                <span>Semarang, Indonesia</span>
            </div>
            <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill small fw-semibold" style="background: var(--bg-card); border: 1px solid var(--border-color); color: var(--text-secondary);">
                <i class="bi bi-clock text-electric"></i>
                <span id="liveClock" class="mono-num"><?= esc(date('d M Y • H:i:s')) ?> WIB</span>
            </div>
        </div>
        <?php if ($sedangCari): ?>
        <section id="hasil-pencarian" class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="fw-bold mb-0" style="font-size: clamp(1.3rem, 3vw, 1.7rem); letter-spacing: -0.02em;">Hasil Pencarian Kost</h2>
                    <div class="small" style="color: var(--text-secondary);">
                        Ditemukan <b class="mono-num"><?= count($kostHasil) ?></b> kost<?= $keyword !== '' ? ' untuk "' . esc($keyword) . '"' : '' ?><?= $filterStatus !== 'semua' ? ' (status kamar: ' . esc($filterStatus) . ')' : '' ?>.
                    </div>
                </div>
                <a href="index.php#kamar" class="btn btn-sm btn-kostku-ghost px-3 py-2">Reset Pencarian</a>
            </div>
            <?php if (empty($kostHasil)): ?>
                <div class="kostku-static-card p-4 text-center small" style="color: var(--text-secondary);">
                    Tidak ada kost yang cocok dengan kata kunci atau filter status tersebut.
                </div>
            <?php else: ?>
                <div class="koleksi-grid-4x2">
                    <?php foreach ($kostHasil as $ko): ?>
                        <?php $imgKost = gambar_url($ko['gambar'] ?? null); ?>
                        <article class="kostku-card d-flex flex-column h-100">
                            <a href="kost_detail.php?id=<?= (int) $ko['id'] ?>" class="kostku-card-img-wrap d-block">
                                <?php if ($imgKost !== null): ?>
                                    <img src="<?= esc($imgKost) ?>" class="kostku-room-img" alt="<?= esc($ko['nama_kost']) ?>" />
                                <?php else: ?>
                                    <div class="w-100 h-100 d-flex align-items-center justify-content-center" style="color: var(--text-muted);"><i class="bi bi-buildings fs-1"></i></div>
                                <?php endif; ?>
                                <span class="position-absolute top-0 start-0 m-2"><?= badge_tipe_kost((string) $ko['tipe_kost']) ?></span>
                            </a>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <h6 class="fw-bold mb-1"><?= esc($ko['nama_kost']) ?></h6>
                                <div class="small mb-3 text-truncate" style="color: var(--text-muted);"><i class="bi bi-geo-alt-fill text-electric me-1"></i><?= esc($ko['kota']) ?> &bull; <?= esc($ko['alamat']) ?></div>
                                <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center gap-2" style="border-color: var(--border-color) !important;">
                                    <div>
                                        <div class="mono-num fw-bold text-electric" style="font-size: 0.95rem;"><?= $ko['harga_min'] !== null ? esc(rupiah($ko['harga_min'])) : '-' ?></div>
                                        <div style="font-size: 0.68rem; color: var(--text-muted);"><?= (int) $ko['tersedia'] ?> kamar tersedia</div>
                                    </div>
                                    <a href="kost_detail.php?id=<?= (int) $ko['id'] ?>" class="btn btn-sm btn-kostku-primary px-3 py-1" style="font-size: 0.78rem; border-radius: 9px;">Detail</a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php elseif (!empty($kostPilihan)): ?>
        <!-- Section: Kost -->
        <section id="properti-kost">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="fw-bold mb-0" style="font-size: clamp(1.3rem, 3vw, 1.7rem); letter-spacing: -0.02em;">Jelajahi Kost</h2>
                <a href="daftar_kost.php" class="btn btn-sm btn-kostku-ghost px-3 py-2">Lihat Semua (<?= $totalKost ?>) &rarr;</a>
            </div>
            <div class="koleksi-grid-4x2">
                <?php foreach ($kostPilihan as $ko): ?>
                    <?php $imgKost = gambar_url($ko['gambar'] ?? null); ?>
                    <article class="kostku-card d-flex flex-column h-100">
                        <a href="kost_detail.php?id=<?= (int) $ko['id'] ?>" class="kostku-card-img-wrap d-block">
                            <?php if ($imgKost !== null): ?>
                                <img src="<?= esc($imgKost) ?>" class="kostku-room-img" alt="<?= esc($ko['nama_kost']) ?>" />
                            <?php else: ?>
                                <div class="w-100 h-100 d-flex align-items-center justify-content-center" style="color: var(--text-muted);"><i class="bi bi-buildings fs-1"></i></div>
                            <?php endif; ?>
                            <span class="position-absolute top-0 start-0 m-2"><?= badge_tipe_kost((string) $ko['tipe_kost']) ?></span>
                        </a>
                        <div class="p-3 d-flex flex-column flex-grow-1">
                            <h6 class="fw-bold mb-1"><?= esc($ko['nama_kost']) ?></h6>
                            <div class="small mb-3 text-truncate" style="color: var(--text-muted);"><i class="bi bi-geo-alt-fill text-electric me-1"></i><?= esc($ko['kota']) ?> &bull; <?= esc($ko['alamat']) ?></div>
                            <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center gap-2" style="border-color: var(--border-color) !important;">
                                <div>
                                    <div class="mono-num fw-bold text-electric" style="font-size: 0.95rem;"><?= $ko['harga_min'] !== null ? esc(rupiah($ko['harga_min'])) : '-' ?></div>
                                    <div style="font-size: 0.68rem; color: var(--text-muted);"><?= (int) $ko['tersedia'] ?> kamar tersedia</div>
                                </div>
                                <a href="kost_detail.php?id=<?= (int) $ko['id'] ?>" class="btn btn-sm btn-kostku-primary px-3 py-1" style="font-size: 0.78rem; border-radius: 9px;">Detail</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Section 3: Showcase Card (matching SpatialBentoShowcase.jsx in ref_kostku_riuph_full.png) -->
        <section class="mt-5 pt-3">
            <div class="text-center mb-4">
                <span class="d-inline-flex align-items-center gap-1 px-3 py-1 rounded-pill small fw-bold mb-2" style="background: rgba(37, 99, 235, 0.1); color: var(--accent-primary); border: 1px solid rgba(37, 99, 235, 0.22);">
                    <i class="bi bi-stars"></i> SOLUSI TERLENGKAP KOSTKU
                </span>
                <h2 class="fw-bold" style="font-size: clamp(1.5rem, 3.2vw, 2.2rem); letter-spacing: -0.025em;">
                    Fitur Cerdas untuk <span class="text-electric">Pencari &amp; Pemilik Kost</span>
                </h2>
            </div>

            <div class="showcase-card">
                <div class="row g-0 align-items-stretch">
                    <div class="col-lg-6 p-4 p-md-5 d-flex flex-column justify-content-center">
                        <span class="d-inline-block align-self-start px-3 py-1 rounded-pill small fw-bold mb-3" style="background: rgba(16, 185, 129, 0.14); color: #059669; font-size: 0.72rem; letter-spacing: 0.06em;">
                            FOTO ASLI &amp; DATA REAL-TIME
                        </span>
                        <h3 class="fw-bold mb-3" style="letter-spacing: -0.02em;">
                            100% Transparan &amp; Terkelola Rapi
                        </h3>
                        <p class="small mb-3" style="color: var(--text-secondary); line-height: 1.65;">
                            Status setiap kamar selalu diperbarui langsung oleh pengelola ketika ada penghuni baru masuk atau selesai sewa.
                        </p>
                        <ul class="list-unstyled small mb-4 d-grid gap-2" style="color: var(--text-secondary);">
                            <li><i class="bi bi-check-circle text-success me-2"></i>Ketersediaan kamar langsung sinkron antara data penghuni &amp; unit</li>
                            <li><i class="bi bi-check-circle text-success me-2"></i>Tarif bulanan &amp; fasilitas tertera jelas tanpa biaya tambahan</li>
                            <li><i class="bi bi-check-circle text-success me-2"></i>Ringan berjalan lokal di XAMPP (PHP 8.2 + MySQL)</li>
                        </ul>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <a href="login.php" class="btn btn-kostku-primary px-4 py-2">
                                Kelola di Admin Panel &rarr;
                            </a>
                            <div class="text-end">
                                <div class="fw-bold fs-4 mono-num text-success mb-0">100%</div>
                                <div style="font-size: 0.72rem; color: var(--text-muted);">Sinkronisasi Lokal</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6 position-relative" style="min-height: 290px;">
                        <?php if (is_file(__DIR__ . '/img/hero-kost.jpg')): ?>
                            <img src="img/hero-kost.jpg" class="w-100 h-100" style="object-fit: cover; min-height: 290px;" alt="Gedung KostKu Residence" />
                        <?php endif; ?>
                        <span class="position-absolute top-0 end-0 m-3 px-3 py-1 rounded-pill small fw-bold shadow-sm" style="background: var(--bg-glass); color: var(--text-primary); backdrop-filter: blur(8px); border: 1px solid var(--border-light);">
                            <i class="bi bi-patch-check-fill text-electric me-1"></i> KostKu Residence Semarang
                        </span>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- Modal Filter Status -->
    <div class="modal fade" id="modalFilterStatus" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background: var(--bg-primary); color: var(--text-primary); border: 1px solid var(--border-light); border-radius: 20px;">
                <div class="modal-header" style="border-color: var(--border-color);">
                    <h5 class="modal-title fw-bold"><i class="bi bi-sliders text-electric me-2"></i>Filter Pencarian Kamar</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="get" action="index.php#kamar">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Kata Kunci</label>
                            <input type="text" name="q" class="form-control kostku-input" placeholder="Kode kamar, AC, WiFi..." value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>" />
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Status Ketersediaan</label>
                            <select name="status" class="form-select kostku-input">
                                <option value="semua" <?= $filterStatus === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                                <option value="Tersedia" <?= $filterStatus === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                <option value="Terisi" <?= $filterStatus === 'Terisi' ? 'selected' : '' ?>>Terisi</option>
                                <option value="Perbaikan" <?= $filterStatus === 'Perbaikan' ? 'selected' : '' ?>>Perbaikan</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-color: var(--border-color);">
                        <a href="index.php#kamar" class="btn btn-sm btn-kostku-ghost px-3 py-2">Reset</a>
                        <button type="submit" class="btn btn-sm btn-kostku-primary px-4 py-2">Terapkan Filter</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Minimalist Footer (exact Footer.jsx) -->
    <footer class="kostku-footer py-4 mt-4">
        <div class="container text-center" style="max-width: 860px;">
            <div class="d-flex align-items-center justify-content-center gap-2 mb-2 flex-wrap">
                <?php if (is_file(__DIR__ . '/img/logo.png')): ?>
                    <img src="img/logo.png" alt="KostKu" width="24" height="24" style="border-radius: 6px; object-fit: contain;" />
                <?php endif; ?>
                <span class="fw-bold" style="font-size: 1.05rem; color: var(--text-primary);">KostKu</span>
                <span style="color: var(--text-muted);">&bull;</span>
                <span class="small fw-semibold text-electric">Smart Co-Living Platform</span>
            </div>
            <div class="d-flex justify-content-center flex-wrap gap-3 small fw-semibold mb-2">
                <a href="#kamar" class="text-decoration-none" style="color: var(--text-secondary);">Daftar Kamar</a>
                <span style="color: var(--text-muted);">&bull;</span>
                <a href="login.php" class="text-decoration-none" style="color: var(--text-secondary);">Panel Pengelola</a>
                <span style="color: var(--text-muted);">&bull;</span>
            </div>
            <div style="font-size: 0.78rem; color: var(--text-muted);">
                KostKu Lokal (PWEB Edition) &copy; <?= date('Y') ?> &bull; Jl. Imam Bonjol No. 207, Semarang
            </div>
        </div>
    </footer>

    <button type="button" id="scrollTopBtn" class="btn btn-kostku-primary rounded-circle shadow" title="Kembali ke atas">
        <i class="bi bi-arrow-up"></i>
    </button>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"
    ></script>
    <script>
        const scrollTopBtn = document.getElementById("scrollTopBtn");
        window.addEventListener("scroll", function () {
            scrollTopBtn.style.display = window.scrollY > 250 ? "inline-flex" : "none";
            scrollTopBtn.style.alignItems = "center";
            scrollTopBtn.style.justifyContent = "center";
        });
        scrollTopBtn.addEventListener("click", function () {
            window.scrollTo({ top: 0, behavior: "smooth" });
        });

        function syncThemeUI() {
            const theme = document.documentElement.getAttribute("data-theme") || "light";
            const icon = document.getElementById("themeIcon");
            const label = document.getElementById("themeLabel");
            if (theme === "dark") {
                icon.className = "bi bi-sun-fill text-warning";
                label.textContent = "Terang";
            } else {
                icon.className = "bi bi-moon-stars-fill text-warning";
                label.textContent = "Gelap";
            }
        }
        syncThemeUI();

        document.getElementById("themeToggle").addEventListener("click", function () {
            const current = document.documentElement.getAttribute("data-theme") || "light";
            const next = current === "dark" ? "light" : "dark";
            document.documentElement.setAttribute("data-theme", next);
            document.documentElement.setAttribute("data-bs-theme", next);
            try { localStorage.setItem("kostku_theme", next); } catch (e) {}
            syncThemeUI();
        });

        (function () {
            const el = document.getElementById("liveClock");
            if (!el) return;
            function updateClock() {
                const now = new Date();
                const tgl = now.toLocaleDateString("id-ID", { weekday: "long", day: "2-digit", month: "short", year: "numeric" });
                const jam = now.toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit", second: "2-digit", hour12: false }).replace(/\./g, ":");
                el.textContent = tgl + " \u2022 " + jam + " WIB";
            }
            updateClock();
            setInterval(updateClock, 1000);
        })();
    </script>
</body>
</html>
