<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

/**
 * Kerangka halaman publik (navbar, footer, tema gelap/terang) yang meniru index.php,
 * dipakai oleh register, daftar_kost, kost_detail, katalog, keranjang, dan pesanan_saya.
 */

function public_head(string $title, string $active = '', bool $withNav = true): void
{
    $loggedIn = isset($_SESSION['username']);
    ?>
<!DOCTYPE html>
<html lang="id" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= esc($title) ?> | KostKu</title>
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
<?php if ($withNav): ?>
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
                    <button type="button" id="themeToggle" class="btn btn-sm btn-kostku-ghost d-inline-flex align-items-center gap-1 px-2 px-sm-3 py-2" title="Beralih Tema">
                        <i id="themeIcon" class="bi bi-moon-stars-fill text-warning"></i>
                        <span id="themeLabel" class="d-none d-sm-inline small">Gelap</span>
                    </button>

                    <a href="index.php#kamar" class="btn btn-sm btn-kostku-ghost d-none d-lg-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-search text-electric"></i><span>Cari Kamar</span>
                    </a>
                    <a href="daftar_kost.php" class="btn btn-sm <?= $active === 'kost' ? 'btn-kostku-primary' : 'btn-kostku-ghost' ?> d-none d-md-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-buildings <?= $active === 'kost' ? '' : 'text-electric' ?>"></i><span>Daftar Kost</span>
                    </a>

                    <?php if ($loggedIn): ?>
                        <a href="<?= esc(halaman_awal()) ?>" class="btn btn-sm btn-kostku-primary d-inline-flex align-items-center gap-1 px-3 py-2">
                            <?php if (is_pencari()): ?>
                                <i class="bi bi-calendar-check"></i><span class="d-none d-sm-inline">Pemesanan Saya</span>
                            <?php else: ?>
                                <i class="bi bi-speedometer2"></i><span class="d-none d-sm-inline">Panel</span>
                            <?php endif; ?>
                        </a>
                    <?php else: ?>
                        <a href="register.php" class="btn btn-sm <?= $active === 'register' ? 'btn-kostku-primary' : 'btn-kostku-ghost' ?> d-none d-sm-inline-flex align-items-center gap-1 px-3 py-2">
                            <i class="bi bi-person-plus <?= $active === 'register' ? '' : 'text-electric' ?>"></i><span>Daftar</span>
                        </a>
                        <a href="login.php" class="btn btn-sm btn-kostku-primary d-inline-flex align-items-center gap-1 px-3 py-2">
                            <i class="bi bi-box-arrow-in-right"></i><span>Masuk</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>
<?php endif;
}

function public_foot(bool $withFooter = true): void
{
    if ($withFooter): ?>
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
                <a href="index.php#kamar" class="text-decoration-none" style="color: var(--text-secondary);">Daftar Kamar</a>
                <span style="color: var(--text-muted);">&bull;</span>
                <a href="daftar_kost.php" class="text-decoration-none" style="color: var(--text-secondary);">Daftar Kost</a>
                <span style="color: var(--text-muted);">&bull;</span>
                <a href="login.php" class="text-decoration-none" style="color: var(--text-secondary);">Panel Pengelola</a>
            </div>
            <div style="font-size: 0.78rem; color: var(--text-muted);">
                KostKu Lokal (PWEB Edition) &copy; <?= date('Y') ?> &bull; Jl. Imam Bonjol No. 207, Semarang
            </div>
        </div>
    </footer>
<?php endif; ?>
    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"
    ></script>
    <script>
        function syncThemeUI() {
            var theme = document.documentElement.getAttribute("data-theme") || "light";
            var icon = document.getElementById("themeIcon");
            var label = document.getElementById("themeLabel");
            if (!icon) { return; }
            if (theme === "dark") {
                icon.className = "bi bi-sun-fill text-warning";
                if (label) { label.textContent = "Terang"; }
            } else {
                icon.className = "bi bi-moon-stars-fill text-warning";
                if (label) { label.textContent = "Gelap"; }
            }
        }
        syncThemeUI();
        var themeBtn = document.getElementById("themeToggle");
        if (themeBtn) {
            themeBtn.addEventListener("click", function () {
                var current = document.documentElement.getAttribute("data-theme") || "light";
                var next = current === "dark" ? "light" : "dark";
                document.documentElement.setAttribute("data-theme", next);
                document.documentElement.setAttribute("data-bs-theme", next);
                try { localStorage.setItem("kostku_theme", next); } catch (e) {}
                syncThemeUI();
            });
        }
    </script>
</body>
</html>
<?php
}
