<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/*
 * Hak akses KostKu
 * ----------------
 * admin   : Pemilik/Pengelola utama. Melihat & mengelola SEMUA kost, kamar, penghuni, barang,
 *           pesanan, serta mengelola akun pengguna.
 * pengisi : Pengisi kost (akun hasil register). Hanya bisa melihat & mengubah kost miliknya sendiri
 *           beserta kamar, penghuni, barang, dan pesanan yang terhubung ke kost tersebut.
 */

/** Sinkronkan data sesi dengan database (user masih ada? role terbaru?). */
function auth_boot(mysqli $conn): void
{
    if (!isset($_SESSION['username'])) {
        return;
    }

    $stmt = $conn->prepare("SELECT id, username, nama_lengkap, role FROM user WHERE username = ? LIMIT 1");
    $uname = (string) $_SESSION['username'];
    $stmt->bind_param('s', $uname);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row === null) {
        // Akun sudah dihapus: akhiri sesi.
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['role'] = (string) $row['role'];
    $_SESSION['nama_lengkap'] = (string) $row['nama_lengkap'];
}

function is_logged_in(): bool
{
    return isset($_SESSION['username']);
}

function is_pencari(): bool
{
    return ($_SESSION['role'] ?? '') === 'pencari';
}

/** Halaman tujuan setelah login sesuai jenis akun. */
function halaman_awal(): string
{
    return is_pencari() ? 'pemesanan_saya.php' : 'admin.php';
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

function current_uid(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function role_label(?string $role = null): string
{
    $role = $role ?? (string) ($_SESSION['role'] ?? '');
    return match ($role) {
        'admin' => 'Pengelola Kost',
        'pencari' => 'Pencari Kost',
        default => 'Pemilik Kost',
    };
}

/** Wajib login; kembali ke halaman asal setelah login lewat parameter ?next= */
function require_login(string $next = ''): void
{
    if (!is_logged_in()) {
        $url = 'login.php';
        if ($next !== '') {
            $url .= '?next=' . rawurlencode($next);
        }
        header('Location: ' . $url);
        exit;
    }
}

/** Validasi target redirect ?next= (hanya halaman internal yang diizinkan). */
function safe_next(?string $next): string
{
    $next = (string) $next;
    if ($next !== '' && preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9=&_%\-]*)?(#[A-Za-z0-9_\-]*)?$/', $next) === 1) {
        return $next;
    }
    return '';
}

/** Kondisi SQL untuk membatasi kamar milik user (admin: semua). */
function scope_kamar(string $alias = 'k'): string
{
    if (is_admin()) {
        return '1=1';
    }
    return $alias . '.kost_id IN (SELECT id FROM kost WHERE user_id = ' . current_uid() . ')';
}

/** Kondisi SQL untuk membatasi kost milik user (admin: semua). */
function scope_kost(string $alias = 'ko'): string
{
    return is_admin() ? '1=1' : $alias . '.user_id = ' . current_uid();
}

/** Daftar kost yang boleh dikelola user saat ini. */
function kost_milik_user(mysqli $conn): array
{
    $sql = "SELECT ko.id, ko.user_id, ko.nama_kost, ko.kota, ko.tipe_kost, u.nama_lengkap AS pemilik
            FROM kost ko JOIN user u ON u.id = ko.user_id
            WHERE " . scope_kost('ko') . " ORDER BY ko.nama_kost ASC";
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

/** Apakah user saat ini boleh mengelola kost tertentu? */
function boleh_kelola_kost(mysqli $conn, int $kostId): bool
{
    if ($kostId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("SELECT user_id FROM kost WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $kostId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row === null) {
        return false;
    }
    return is_admin() || (int) $row['user_id'] === current_uid();
}

/** Apakah user saat ini boleh mengelola kamar tertentu? */
function boleh_kelola_kamar(mysqli $conn, int $kamarId): bool
{
    if ($kamarId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("SELECT ko.user_id FROM kamar k JOIN kost ko ON ko.id = k.kost_id WHERE k.id = ? LIMIT 1");
    $stmt->bind_param('i', $kamarId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row === null) {
        return false;
    }
    return is_admin() || (int) $row['user_id'] === current_uid();
}

/** Pemilik (user_id) dari sebuah kost, atau 0. */
function pemilik_kost(mysqli $conn, int $kostId): int
{
    $stmt = $conn->prepare("SELECT user_id FROM kost WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $kostId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return (int) ($row[0] ?? 0);
}

// CSRF (admin.php sudah punya versinya sendiri; fungsi ini dipakai halaman mandiri).
if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
        }
        return '<input type="hidden" name="csrf_token" value="' . esc($_SESSION['csrf_token']) . '" />';
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(): void
    {
        $posted = (string) ($_POST['csrf_token'] ?? '');
        $stored = (string) ($_SESSION['csrf_token'] ?? '');
        if ($posted === '' || $stored === '' || !hash_equals($stored, $posted)) {
            js_alert_redirect('Sesi formulir tidak valid. Silakan coba lagi.', basename($_SERVER['PHP_SELF'] ?? 'index.php'));
        }
    }
}
