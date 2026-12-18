<?php
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';

if (isset($_SESSION['username'])) {
    header("Location: " . halaman_awal());
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

$error = '';
$username = '';
$nama_lengkap = '';
$tipeAkun = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $nama_lengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $konfirmasi = (string) ($_POST['konfirmasi_password'] ?? '');
    $honeypot = trim((string) ($_POST['website'] ?? ''));
    $tipeAkun = (string) ($_POST['tipe_akun'] ?? '');

    $posted = (string) ($_POST['csrf_token'] ?? '');
    if ($posted === '' || !hash_equals((string) $_SESSION['csrf_token'], $posted)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($honeypot !== '') {
        $error = 'Pendaftaran ditolak.';
    } elseif ($username === '' || $nama_lengkap === '' || $password === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username) !== 1) {
        $error = 'Username 3-30 karakter, hanya huruf, angka, titik, dan underscore.';
    } elseif (mb_strlen($nama_lengkap) < 3 || mb_strlen($nama_lengkap) > 100) {
        $error = 'Nama lengkap harus 3-100 karakter.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif (!in_array($tipeAkun, ['pemilik', 'pencari'], true)) {
        $error = 'Pilih jenis akun: pemilik kost atau pencari kost.';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $cek = $conn->prepare("SELECT id FROM user WHERE username = ? LIMIT 1");
        $cek->bind_param("s", $username);
        $cek->execute();
        $ada = $cek->get_result()->fetch_assoc();
        $cek->close();

        if ($ada !== null) {
            $error = 'Username sudah digunakan, pilih username lain.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $role = $tipeAkun === 'pencari' ? 'pencari' : 'pengisi';
            $ins = $conn->prepare("INSERT INTO user (username, nama_lengkap, role, password) VALUES (?, ?, ?, ?)");
            $ins->bind_param("ssss", $username, $nama_lengkap, $role, $hash);
            $ins->execute();
            $newId = (int) $conn->insert_id;
            $ins->close();

            session_regenerate_id(true);
            $_SESSION['username'] = $username;
            $_SESSION['nama_lengkap'] = $nama_lengkap;
            $_SESSION['user_id'] = $newId;
            $_SESSION['role'] = $role;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(24));

            if ($role === 'pencari') {
                js_alert_redirect('Akun pencari kost berhasil dibuat! Silakan cari kost yang Anda inginkan.', 'daftar_kost.php');
            }
            js_alert_redirect('Akun pemilik kost berhasil dibuat! Silakan tambahkan data kost Anda terlebih dahulu.', 'admin.php?page=kost');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Daftar Akun | KostKu</title>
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
<body class="kostku-auth-bg">
    <div class="container py-4">
        <div class="mx-auto" style="max-width: 460px;">
            <div class="auth-panel-static">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <a href="index.php" class="btn btn-sm btn-kostku-ghost d-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-arrow-left"></i>
                        <span>Kembali</span>
                    </a>
                    <button type="button" id="themeToggle" class="btn btn-sm btn-kostku-ghost px-2 py-2" title="Ganti Tema">
                        <i id="themeIcon" class="bi bi-moon-stars-fill text-warning"></i>
                    </button>
                </div>

                <div class="text-center mb-3">
                    <?php if (is_file(__DIR__ . '/img/logo.png')): ?>
                        <img src="img/logo.png" alt="Logo KostKu" width="64" height="64" class="mb-3" style="border-radius: 18px; object-fit: contain; box-shadow: var(--shadow-glow);" />
                    <?php else: ?>
                        <i class="bi bi-house-heart-fill display-4 text-electric"></i>
                    <?php endif; ?>
                    <h2 class="fw-bold mb-1" style="letter-spacing: -0.025em; font-size: 1.6rem;">Daftar Akun KostKu</h2>
                    <p class="small mb-0" style="color: var(--text-secondary);">
                        Buat akun pemilik atau pencari kost untuk mengelola atau memesan kamar dengan mudah.
                    </p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger py-2 small rounded-3 mt-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <?= esc($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="" class="mt-4" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>" />
                    <div style="position:absolute; left:-9999px;" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold d-block">Saya mendaftar sebagai</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="tipe_akun" id="tipePemilik" value="pemilik" <?= ($tipeAkun ?? '') === 'pemilik' ? 'checked' : '' ?> required />
                                <label class="btn btn-outline-primary w-100 py-2" for="tipePemilik"><i class="bi bi-buildings d-block fs-4"></i>Pemilik Kost<span class="d-block small fw-normal">Kelola usaha kost</span></label>
                            </div>
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="tipe_akun" id="tipePencari" value="pencari" <?= ($tipeAkun ?? '') === 'pencari' ? 'checked' : '' ?> />
                                <label class="btn btn-outline-primary w-100 py-2" for="tipePencari"><i class="bi bi-search d-block fs-4"></i>Pencari Kost<span class="d-block small fw-normal">Cari &amp; pesan kamar</span></label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="nama_lengkap" class="form-label small fw-semibold">Nama Lengkap</label>
                        <input type="text" id="nama_lengkap" name="nama_lengkap" class="form-control kostku-input py-2" placeholder="Nama lengkap Anda" maxlength="100" value="<?= esc($nama_lengkap) ?>" autocomplete="off" required />
                    </div>
                    <div class="mb-3">
                        <label for="username" class="form-label small fw-semibold">Username</label>
                        <input type="text" id="username" name="username" class="form-control kostku-input py-2" placeholder="contoh: kost.melati" maxlength="30" pattern="[A-Za-z0-9_.]{3,30}" value="<?= esc($username) ?>" autocomplete="off" required />
                        <div class="form-text small">3-30 karakter: huruf, angka, titik, underscore.</div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label small fw-semibold">Password</label>
                        <input type="password" id="password" name="password" class="form-control kostku-input py-2" placeholder="Minimal 6 karakter" minlength="6" required />
                    </div>
                    <div class="mb-3">
                        <label for="konfirmasi_password" class="form-label small fw-semibold">Konfirmasi Password</label>
                        <input type="password" id="konfirmasi_password" name="konfirmasi_password" class="form-control kostku-input py-2" placeholder="Ulangi password" minlength="6" required />
                    </div>
                    <div class="d-grid gap-2 mt-4">
                        <button type="submit" class="btn btn-kostku-primary py-2">
                            <i class="bi bi-person-plus-fill me-1"></i> Daftar Sekarang
                        </button>
                    </div>
                </form>

                <p class="text-center small mt-3 mb-0" style="color: var(--text-secondary);">
                    Sudah punya akun? <a href="login.php" class="fw-semibold text-electric text-decoration-none">Masuk di sini</a>
                </p>
            </div>
        </div>
    </div>

    <script>
        function syncThemeUI() {
            const theme = document.documentElement.getAttribute("data-theme") || "light";
            document.getElementById("themeIcon").className =
                theme === "dark" ? "bi bi-sun-fill text-warning" : "bi bi-moon-stars-fill text-warning";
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
    </script>
</body>
</html>
