<?php
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/login_throttle.php';
require_once __DIR__ . '/auth.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

$nextUrl = safe_next($_GET['next'] ?? ($_POST['next'] ?? ''));

if (isset($_SESSION['username'])) {
    header("Location: " . ($nextUrl !== '' ? $nextUrl : halaman_awal()));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $storedCsrf = (string) ($_SESSION['csrf_token'] ?? '');
    if ($postedCsrf === '' || $storedCsrf === '' || !hash_equals($storedCsrf, $postedCsrf)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $username = trim((string) ($_POST['user'] ?? ''));
        $password = (string) ($_POST['pass'] ?? '');

        // Pembatasan percobaan login: jika terkunci, lewati proses login di bawah.
        $menitKunci = login_terkunci($conn, $username);
        if ($menitKunci > 0) {
            $pesanKunci = 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . $menitKunci . ' menit.';
            $username = '';
            $password = '';
        }

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $stmt = $conn->prepare("SELECT id, username, nama_lengkap, role, password FROM user WHERE username=? LIMIT 1");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $valid = false;
            if ($row !== null) {
                $storedHash = (string) $row['password'];
                if (password_verify($password, $storedHash)) {
                    $valid = true;
                } elseif (hash_equals($storedHash, md5($password))) {
                    $valid = true;
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $upd = $conn->prepare("UPDATE user SET password=? WHERE id=?");
                    $uid = (int) $row['id'];
                    $upd->bind_param("si", $newHash, $uid);
                    $upd->execute();
                    $upd->close();
                }
            }

            if ($valid) {
                login_bersihkan($conn, $username);
                session_regenerate_id(true);
                $_SESSION['username'] = $row['username'];
                $_SESSION['nama_lengkap'] = $row['nama_lengkap'] ?? $row['username'];
                $_SESSION['user_id'] = (int) $row['id'];
                $_SESSION['role'] = (string) $row['role'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
                header("Location: " . ($nextUrl !== '' ? $nextUrl : halaman_awal()));
                exit;
            }
            login_catat_gagal($conn, $username);
            $error = 'Username atau password salah.';
        }
    }
}

if (!empty($pesanKunci)) {
    $error = $pesanKunci;
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Masuk ke KostKu | Admin Lokal</title>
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
        <div class="mx-auto" style="max-width: 440px;">
            <div class="auth-panel-static">
                <!-- Top Back & Theme Bar (matching Login.jsx) -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <a href="index.php" class="btn btn-sm btn-kostku-ghost d-inline-flex align-items-center gap-1 px-3 py-2">
                        <i class="bi bi-arrow-left"></i>
                        <span>Kembali</span>
                    </a>
                    <button type="button" id="themeToggle" class="btn btn-sm btn-kostku-ghost px-2 py-2" title="Ganti Tema">
                        <i id="themeIcon" class="bi bi-moon-stars-fill text-warning"></i>
                    </button>
                </div>

                <!-- Brand Logo -->
                <div class="text-center mb-3">
                    <?php if (is_file(__DIR__ . '/img/logo.png')): ?>
                        <img
                            src="img/logo.png"
                            alt="Logo KostKu"
                            width="64"
                            height="64"
                            class="mb-3"
                            style="border-radius: 18px; object-fit: contain; box-shadow: var(--shadow-glow);"
                        />
                    <?php else: ?>
                        <i class="bi bi-house-heart-fill display-4 text-electric"></i>
                    <?php endif; ?>
                    <h2 class="fw-bold mb-1" style="letter-spacing: -0.025em; font-size: 1.6rem;">Masuk ke KostKu</h2>
                    <p class="small mb-0" style="color: var(--text-secondary);">
                        Portal Manajemen Kamar &amp; Penghuni Kos Lokal
                    </p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger py-2 small rounded-3 mt-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="" class="mt-4">
                    <?= csrf_field() ?>
                    <?php if ($nextUrl !== ''): ?>
                        <input type="hidden" name="next" value="<?= htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8') ?>" />
                    <?php endif; ?>
                    <div class="mb-3">
                        <label for="user" class="form-label small fw-semibold">Username</label>
                        <input
                            type="text"
                            id="user"
                            name="user"
                            class="form-control kostku-input py-2"
                            placeholder="Masukkan username"
                            required
                            autofocus
                        />
                    </div>
                    <div class="mb-3">
                        <label for="pass" class="form-label small fw-semibold">Password</label>
                        <input
                            type="password"
                            id="pass"
                            name="pass"
                            class="form-control kostku-input py-2"
                            placeholder="Masukkan password"
                            required
                        />
                    </div>
                    <div class="d-grid gap-2 mt-4">
                        <button type="submit" class="btn btn-kostku-primary py-2">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                        </button>
                    </div>
                </form>
            </div>

            <p class="text-center small mt-3 mb-1" style="color: var(--text-secondary);">
                Belum punya akun? <a href="register.php" class="fw-semibold text-electric text-decoration-none">Daftar sebagai pengisi kost</a>
            </p>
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
