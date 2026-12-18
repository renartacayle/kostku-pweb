<?php
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

// Sinkronkan akun & hak akses (admin = semua data, pengisi = hanya kost miliknya).
auth_boot($conn);
$isAdmin = is_admin();
$uidSaya = current_uid();

if (is_pencari()) {
    header('Location: pemesanan_saya.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

$allowed_pages = ['dashboard', 'kost', 'kamar', 'penghuni', 'tagihan', 'profile', 'properti', 'pemesanan'];
$page = (string) ($_GET['page'] ?? 'dashboard');
if (!in_array($page, $allowed_pages, true)) {
    $page = 'dashboard';
}

$jmlMenunggu = 0;
{
    $qm = $conn->query("SELECT COUNT(*) FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id WHERE pm.status = 'Menunggu' AND " . scope_kost('ko'));
    $jmlMenunggu = (int) ($qm->fetch_row()[0] ?? 0);
}

$stats = [
    'total_kamar' => 0,
    'kamar_tersedia' => 0,
    'kamar_terisi' => 0,
    'penghuni_aktif' => 0,
    'potensi_bulanan' => 0,
];
$recentPenghuni = [];
$availableKamars = [];
$extra = ['total_kost' => 0, 'total_akun' => 0];
$whereKamar = scope_kamar('kamar');
$wherePenghuni = $isAdmin ? '1=1' : 'owner_id = ' . $uidSaya;
$wherePenghuniP = $isAdmin ? '1=1' : 'p.owner_id = ' . $uidSaya;

if ($page === 'dashboard') {
    $resKamar = $conn->query("SELECT COUNT(*) AS total, SUM(status = 'Tersedia') AS tersedia, SUM(status = 'Terisi') AS terisi, COALESCE(SUM(CASE WHEN status = 'Terisi' THEN harga_bulanan ELSE 0 END), 0) AS pendapatan FROM kamar WHERE $whereKamar");
    if ($resKamar) {
        $rowK = $resKamar->fetch_assoc();
        $stats['total_kamar'] = (int) ($rowK['total'] ?? 0);
        $stats['kamar_tersedia'] = (int) ($rowK['tersedia'] ?? 0);
        $stats['kamar_terisi'] = (int) ($rowK['terisi'] ?? 0);
        $stats['potensi_bulanan'] = (int) ($rowK['pendapatan'] ?? 0);
    }

    $resPenghuni = $conn->query("SELECT COUNT(*) AS total FROM penghuni WHERE status_sewa = 'Aktif' AND $wherePenghuni");
    if ($resPenghuni) {
        $stats['penghuni_aktif'] = (int) ($resPenghuni->fetch_assoc()['total'] ?? 0);
    }

    $resAvail = $conn->query("SELECT kode_kamar, tipe_kamar, lantai, harga_bulanan FROM kamar WHERE status = 'Tersedia' AND $whereKamar ORDER BY kode_kamar ASC LIMIT 5");
    if ($resAvail) {
        while ($r = $resAvail->fetch_assoc()) {
            $availableKamars[] = $r;
        }
    }

    $resRecent = $conn->query("SELECT p.nama, p.no_hp, p.tanggal_masuk, k.kode_kamar FROM penghuni p LEFT JOIN kamar k ON p.kamar_id = k.id WHERE p.status_sewa = 'Aktif' AND $wherePenghuniP ORDER BY p.id DESC LIMIT 5");
    if ($resRecent) {
        while ($r = $resRecent->fetch_assoc()) {
            $recentPenghuni[] = $r;
        }
    }

    $extra['total_kost'] = (int) $conn->query("SELECT COUNT(*) FROM kost ko WHERE " . scope_kost('ko'))->fetch_row()[0];
    if ($isAdmin) {
        $extra['total_akun'] = (int) $conn->query("SELECT COUNT(*) FROM user")->fetch_row()[0];
    }
}

$pageTitles = [
    'dashboard' => 'Kamar & Overview',
    'kost' => 'Usaha Kost',
    'properti' => 'Properti Kamar',
    'pemesanan' => 'Dashboard Pemesanan',
    'kamar' => 'Kelola Data Kamar',
    'penghuni' => 'Data Penghuni',
    'tagihan' => 'Tagihan & Pembayaran Sewa',
    'profile' => 'Pengaturan Akun',
];
?>
<!DOCTYPE html>
<html lang="id" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Admin | KostKu Lokal</title>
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
    <link rel="stylesheet" href="css/tambahan.css" />
</head>
<body>
    <div class="admin-shell">
        <!-- Left Sidebar (exact Sidebar.jsx from kostku.riuph.me) -->
        <aside class="admin-sidebar">
            <a href="index.php" class="d-flex align-items-center gap-3 text-decoration-none mb-4 px-1">
                <?php if (is_file(__DIR__ . '/img/logo.png')): ?>
                    <img src="img/logo.png" alt="Logo KostKu" width="40" height="40" style="border-radius: 12px; object-fit: contain; box-shadow: var(--shadow-glow);" />
                <?php endif; ?>
                <div>
                    <div class="fw-bold" style="font-size: 1.25rem; line-height: 1.1; color: var(--text-primary); letter-spacing: -0.02em;">KostKu</div>
                    <div class="mono-num fw-semibold text-electric" style="font-size: 0.72rem;">PWEB Lokal v1.0</div>
                </div>
            </a>

            <nav class="d-flex flex-column gap-1 flex-grow-1">
                <a class="admin-nav-link <?= $page === 'dashboard' ? 'active' : '' ?>" href="admin.php?page=dashboard">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Kamar &amp; Overview</span>
                </a>
                <a class="admin-nav-link <?= $page === 'kost' ? 'active' : '' ?>" href="admin.php?page=kost">
                    <i class="bi bi-buildings-fill"></i>
                    <span>Usaha Kost</span>
                </a>
                <a class="admin-nav-link <?= $page === 'kamar' ? 'active' : '' ?>" href="admin.php?page=kamar">
                    <i class="bi bi-door-open-fill"></i>
                    <span>Kelola Kamar</span>
                </a>
                <a class="admin-nav-link <?= $page === 'pemesanan' ? 'active' : '' ?>" href="admin.php?page=pemesanan">
                    <i class="bi bi-calendar-check-fill"></i>
                    <span>Pemesanan</span>
                    <?php if ($jmlMenunggu > 0): ?><span class="badge text-bg-danger ms-auto"><?= $jmlMenunggu ?></span><?php endif; ?>
                </a>
                <a class="admin-nav-link <?= $page === 'penghuni' ? 'active' : '' ?>" href="admin.php?page=penghuni">
                    <i class="bi bi-people-fill"></i>
                    <span>Data Penghuni</span>
                </a>
                <a class="admin-nav-link <?= $page === 'tagihan' ? 'active' : '' ?>" href="admin.php?page=tagihan">
                    <i class="bi bi-receipt"></i>
                    <span>Tagihan Sewa</span>
                </a>
                <a class="admin-nav-link <?= $page === 'profile' ? 'active' : '' ?>" href="admin.php?page=profile">
                    <i class="bi bi-gear-fill"></i>
                    <span>Pengaturan Akun</span>
                </a>
                <a class="admin-nav-link" href="index.php" target="_blank">
                    <i class="bi bi-box-arrow-up-right"></i>
                    <span>Lihat Web Publik</span>
                </a>
            </nav>

            <div class="pt-3 mt-3 border-top" style="border-color: var(--border-color) !important;">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2 px-2 py-2 rounded-3" style="background: var(--bg-card-hover); border: 1px solid var(--border-color);">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <i class="bi bi-person-circle fs-5 text-electric"></i>
                        <div class="min-w-0">
                            <div class="fw-bold small text-truncate"><?= htmlspecialchars((string) $_SESSION['username'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div style="font-size: 0.68rem; color: var(--text-muted);"><?= esc(role_label()) ?></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-kostku-ghost px-2 py-1 theme-toggle-btn" title="Ganti Tema">
                        <i class="bi bi-moon-stars-fill text-warning theme-toggle-icon"></i>
                    </button>
                </div>
                <a href="logout.php" class="btn btn-sm btn-outline-danger w-100 rounded-3 fw-semibold">
                    <i class="bi bi-box-arrow-right me-1"></i> Keluar
                </a>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div class="admin-main">
            <!-- Mobile Header -->
            <header class="kostku-nav d-lg-none px-3 py-2">
                <div class="d-flex align-items-center justify-content-between">
                    <a href="admin.php" class="d-flex align-items-center gap-2 text-decoration-none">
                        <img src="img/logo.png" alt="Logo" width="30" height="30" style="border-radius: 8px;" />
                        <span class="fw-bold" style="color: var(--text-primary);">KostKu Admin</span>
                    </a>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-kostku-ghost px-2 py-1 theme-toggle-btn">
                            <i class="bi bi-moon-stars-fill text-warning theme-toggle-icon"></i>
                        </button>
                        <button class="btn btn-sm btn-kostku-ghost" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar">
                            <i class="bi bi-list fs-5"></i>
                        </button>
                    </div>
                </div>
            </header>

            <main class="p-3 p-md-4 flex-grow-1" style="max-width: 1220px; width: 100%;">
                <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-4 border-bottom" style="border-color: var(--border-color) !important;">
                    <div class="d-flex align-items-center gap-3">
                        <button type="button" class="btn btn-kostku-ghost admin-back-btn" onclick="kostkuGoBack()" aria-label="Kembali ke halaman sebelumnya" title="Kembali">
                            <i class="bi bi-arrow-left fs-5"></i>
                        </button>
                        <div>
                            <div class="text-uppercase fw-bold small text-electric" style="letter-spacing: 0.08em;">PANEL PENGELOLA KOSTKU</div>
                            <h3 class="fw-bold mb-0" style="letter-spacing: -0.025em;">
                                <?= htmlspecialchars($pageTitles[$page], ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                        </div>
                    </div>
                    <div class="d-none d-lg-flex align-items-center gap-2">
                        <a href="index.php" target="_blank" class="btn btn-sm btn-kostku-ghost px-3 py-2">
                            <i class="bi bi-globe me-1 text-electric"></i> Portal Publik
                        </a>
                    </div>
                </div>

                <?php if ($page === 'dashboard'): ?>
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
                        <div class="col">
                            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #2563eb !important;">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <div class="small fw-semibold" style="color: var(--text-secondary);">Total Kamar</div>
                                        <div class="fs-2 fw-bold mono-num"><?= $stats['total_kamar'] ?></div>
                                        <a href="admin.php?page=kamar" class="small text-decoration-none text-electric fw-semibold">Kelola kamar &rarr;</a>
                                    </div>
                                    <span class="badge text-bg-primary p-3 rounded-3"><i class="bi bi-door-open fs-4"></i></span>
                                </div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #10b981 !important;">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <div class="small fw-semibold" style="color: var(--text-secondary);">Kamar Tersedia</div>
                                        <div class="fs-2 fw-bold mono-num" style="color: var(--accent-emerald);"><?= $stats['kamar_tersedia'] ?></div>
                                        <span class="small" style="color: var(--text-muted);"><?= $stats['kamar_terisi'] ?> unit terisi</span>
                                    </div>
                                    <span class="badge text-bg-success p-3 rounded-3"><i class="bi bi-check-circle fs-4"></i></span>
                                </div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #0ea5e9 !important;">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <div class="small fw-semibold" style="color: var(--text-secondary);">Penghuni Aktif</div>
                                        <div class="fs-2 fw-bold mono-num text-electric"><?= $stats['penghuni_aktif'] ?></div>
                                        <a href="admin.php?page=penghuni" class="small text-decoration-none text-electric fw-semibold">Kelola penghuni &rarr;</a>
                                    </div>
                                    <span class="badge text-bg-info p-3 rounded-3"><i class="bi bi-people fs-4"></i></span>
                                </div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #f59e0b !important;">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div class="min-w-0">
                                        <div class="small fw-semibold" style="color: var(--text-secondary);">Omzet Sewa / Bulan</div>
                                        <div class="fs-5 fw-bold mono-num text-nowrap my-1">Rp <?= number_format($stats['potensi_bulanan'], 0, ',', '.') ?></div>
                                        <span class="small" style="color: var(--text-muted);">Dari kamar terisi</span>
                                    </div>
                                    <span class="badge text-bg-warning p-3 rounded-3 flex-shrink-0"><i class="bi bi-cash-stack fs-4"></i></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
                        <div class="col">
                            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #8b5cf6 !important;">
                                <div class="small fw-semibold" style="color: var(--text-secondary);"><?= $isAdmin ? 'Total Usaha Kost' : 'Usaha Kost Saya' ?></div>
                                <div class="fs-3 fw-bold mono-num"><?= $extra['total_kost'] ?></div>
                                <a href="admin.php?page=kost" class="small text-decoration-none text-electric fw-semibold">Kelola kost &rarr;</a>
                            </div>
                        </div>
                        <?php if ($isAdmin): ?>
                            <div class="col">
                                <div class="kostku-card p-3 h-100" style="border-left: 4px solid #64748b !important;">
                                    <div class="small fw-semibold" style="color: var(--text-secondary);">Akun Terdaftar</div>
                                    <div class="fs-3 fw-bold mono-num"><?= $extra['total_akun'] ?></div>
                                    <a href="admin.php?page=profile" class="small text-decoration-none text-electric fw-semibold">Kelola akun &rarr;</a>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php include __DIR__ . '/kartu_tagihan.php'; ?>
                    </div>

                    <?php if (!$isAdmin && $extra['total_kost'] === 0): ?>
                        <div class="kostku-static-card p-4 mb-4 d-flex flex-wrap align-items-center gap-3">
                            <i class="bi bi-buildings fs-1 text-electric"></i>
                            <div class="flex-grow-1">
                                <div class="fw-bold">Belum ada usaha kost di akun Anda</div>
                                <div class="small" style="color: var(--text-secondary);">Tambahkan usaha kost Anda sendiri untuk mulai mengelola kamar dan penghuni.</div>
                            </div>
                            <a href="admin.php?page=kost" class="btn btn-kostku-primary btn-sm">Tambah Kost Sekarang</a>
                        </div>
                    <?php endif; ?>

                    <div class="row g-4">
                        <div class="col-lg-6">
                            <div class="kostku-table-card h-100">
                                <div class="p-3 d-flex justify-content-between align-items-center border-bottom" style="border-color: var(--border-color) !important;">
                                    <span class="fw-bold"><i class="bi bi-door-open text-success me-1"></i> Kamar Siap Huni</span>
                                    <a href="admin.php?page=kamar" class="btn btn-sm btn-kostku-ghost">Semua Kamar</a>
                                </div>
                                <?php if (empty($availableKamars)): ?>
                                    <div class="p-4 small" style="color: var(--text-secondary);">Semua kamar saat ini sedang terisi atau dalam perbaikan.</div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table kostku-table table-hover mb-0 align-middle">
                                            <thead>
                                                <tr>
                                                    <th>Kode</th>
                                                    <th>Tipe</th>
                                                    <th>Lantai</th>
                                                    <th>Harga/Bln</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($availableKamars as $ak): ?>
                                                    <tr>
                                                        <td><span class="status-pill status-tersedia mono-num"><?= htmlspecialchars((string) $ak['kode_kamar'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                                        <td class="fw-semibold"><?= htmlspecialchars((string) $ak['tipe_kamar'], ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td class="mono-num">Lt. <?= (int) $ak['lantai'] ?></td>
                                                        <td class="mono-num fw-semibold text-electric text-nowrap">Rp <?= number_format((int) $ak['harga_bulanan'], 0, ',', '.') ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-lg-6">
                            <div class="kostku-table-card h-100">
                                <div class="p-3 d-flex justify-content-between align-items-center border-bottom" style="border-color: var(--border-color) !important;">
                                    <span class="fw-bold"><i class="bi bi-people text-electric me-1"></i> Penghuni Aktif Terbaru</span>
                                    <a href="admin.php?page=penghuni" class="btn btn-sm btn-kostku-ghost">Semua Penghuni</a>
                                </div>
                                <?php if (empty($recentPenghuni)): ?>
                                    <div class="p-4 small" style="color: var(--text-secondary);">Belum ada penghuni aktif terdaftar.</div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table kostku-table table-hover mb-0 align-middle">
                                            <thead>
                                                <tr>
                                                    <th>Nama</th>
                                                    <th>Kamar</th>
                                                    <th>No. HP</th>
                                                    <th>Masuk</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recentPenghuni as $rp): ?>
                                                    <tr>
                                                        <td class="fw-semibold"><?= htmlspecialchars((string) $rp['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td><span class="badge text-bg-primary mono-num"><?= htmlspecialchars((string) ($rp['kode_kamar'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                        <td class="mono-num"><?= htmlspecialchars((string) $rp['no_hp'], ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td class="mono-num small"><?= htmlspecialchars((string) $rp['tanggal_masuk'], ENT_QUOTES, 'UTF-8') ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php
                    if ($page === 'kost' && ($_GET['mode'] ?? '') !== 'kelola' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
                        include __DIR__ . '/kost_jelajah.php';
                    } else {
                        include $page . ".php";
                    }
                    ?>
                <?php endif; ?>
            </main>

            <footer class="kostku-footer text-center p-3 mt-auto">
                <div class="small">KostKu Lokal (PWEB Edition) &copy; <?= date('Y') ?></div>
            </footer>
        </div>
    </div>

    <!-- Mobile Offcanvas Sidebar -->
    <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar" style="background: var(--bg-primary); color: var(--text-primary); width: 270px;">
        <div class="offcanvas-header border-bottom" style="border-color: var(--border-color) !important;">
            <h5 class="offcanvas-title fw-bold">KostKu Admin</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column gap-1">
            <a class="admin-nav-link <?= $page === 'dashboard' ? 'active' : '' ?>" href="admin.php?page=dashboard">Kamar &amp; Overview</a>
            <a class="admin-nav-link <?= $page === 'kost' ? 'active' : '' ?>" href="admin.php?page=kost">Usaha Kost</a>
            <a class="admin-nav-link <?= $page === 'kamar' ? 'active' : '' ?>" href="admin.php?page=kamar">Kelola Kamar</a>
            <a class="admin-nav-link <?= $page === 'pemesanan' ? 'active' : '' ?>" href="admin.php?page=pemesanan">Pemesanan<?= $jmlMenunggu > 0 ? ' (' . $jmlMenunggu . ')' : '' ?></a>
            <a class="admin-nav-link <?= $page === 'penghuni' ? 'active' : '' ?>" href="admin.php?page=penghuni">Data Penghuni</a>
            <a class="admin-nav-link <?= $page === 'tagihan' ? 'active' : '' ?>" href="admin.php?page=tagihan">Tagihan Sewa</a>
            <a class="admin-nav-link <?= $page === 'profile' ? 'active' : '' ?>" href="admin.php?page=profile">Pengaturan Akun</a>
            <a class="admin-nav-link" href="index.php" target="_blank">Lihat Web Publik</a>
            <hr />
            <a class="btn btn-outline-danger btn-sm" href="logout.php">Keluar</a>
        </div>
    </div>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"
    ></script>
    <script>
        function kostkuGoBack() {
            try {
                if (document.referrer && new URL(document.referrer).origin === window.location.origin && history.length > 1) {
                    history.back();
                    return;
                }
            } catch (e) {}
            window.location.href = 'admin.php?page=dashboard';
        }
        function syncThemeUI() {
            const theme = document.documentElement.getAttribute("data-theme") || "light";
            document.querySelectorAll(".theme-toggle-icon").forEach(function (icon) {
                icon.className = theme === "dark"
                    ? "bi bi-sun-fill text-warning theme-toggle-icon"
                    : "bi bi-moon-stars-fill text-warning theme-toggle-icon";
            });
        }
        syncThemeUI();
        document.querySelectorAll(".theme-toggle-btn").forEach(function (btn) {
            btn.addEventListener("click", function () {
                const current = document.documentElement.getAttribute("data-theme") || "light";
                const next = current === "dark" ? "light" : "dark";
                document.documentElement.setAttribute("data-theme", next);
                document.documentElement.setAttribute("data-bs-theme", next);
                try { localStorage.setItem("kostku_theme", next); } catch (e) {}
                syncThemeUI();
            });
        });

        // Live validasi merah untuk input/textarea dengan minlength atau min di dalam modal admin.
        (function () {
            function cekMinField(el, force) {
                var minLen = parseInt(el.getAttribute('minlength') || '0', 10);
                var minNum = el.type === 'number' && el.hasAttribute('min') ? parseFloat(el.getAttribute('min')) : null;
                var val = (el.value || '').trim();
                var parent = el.parentElement;

                if (minLen > 0) {
                    var msg = parent ? parent.querySelector('[data-min-msg]') : null;
                    if (val.length === 0 && !force) {
                        el.classList.remove('is-invalid', 'is-valid');
                        return true;
                    }
                    if (val.length < minLen) {
                        el.classList.add('is-invalid');
                        el.classList.remove('is-valid');
                        if (msg) {
                            msg.textContent = 'Minimal ' + minLen + ' karakter (kurang ' + (minLen - val.length) + ' karakter lagi).';
                        }
                        return false;
                    }
                    el.classList.remove('is-invalid');
                    el.classList.add('is-valid');
                    return true;
                }

                if (minNum !== null) {
                    var numMsg = parent ? parent.querySelector('[data-num-msg]') : null;
                    if (val === '' && !force) {
                        el.classList.remove('is-invalid', 'is-valid');
                        return true;
                    }
                    var num = parseFloat(val);
                    if (isNaN(num) || num < minNum) {
                        el.classList.add('is-invalid');
                        el.classList.remove('is-valid');
                        if (numMsg) {
                            numMsg.textContent = 'Minimal ' + minNum.toLocaleString('id-ID') + '.';
                        }
                        return false;
                    }
                    el.classList.remove('is-invalid');
                    el.classList.add('is-valid');
                    return true;
                }

                return true;
            }

            document.querySelectorAll('.modal [minlength], .modal input[type="number"][min]').forEach(function (el) {
                if ((el.value || '').trim().length > 0) {
                    cekMinField(el, false);
                }
                el.addEventListener('input', function () { cekMinField(el, true); });
                el.addEventListener('blur', function () { cekMinField(el, true); });
                var form = el.closest('form');
                if (form && !form.dataset.minBound) {
                    form.dataset.minBound = '1';
                    form.addEventListener('submit', function (e) {
                        var ok = true;
                        form.querySelectorAll('[minlength], input[type="number"][min]').forEach(function (f) {
                            if (!cekMinField(f, true)) ok = false;
                        });
                        if (!ok) e.preventDefault();
                    });
                }
            });
        })();
    </script>
</body>
</html>