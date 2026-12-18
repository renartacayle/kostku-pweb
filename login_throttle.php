<?php
declare(strict_types=1);

/*
 * Pembatasan percobaan login (fitur tambahan v3).
 *  - Maks. 5 kali gagal per kombinasi IP + username dalam 10 menit.
 *  - Maks. 20 kali gagal per IP (semua username) dalam 10 menit.
 * Tabel `login_attempt` dibuat otomatis. Hanya memakai REMOTE_ADDR (tidak mempercayai header X-Forwarded-For).
 */

const LOGIN_MAKS_GAGAL_USER = 5;
const LOGIN_MAKS_GAGAL_IP = 20;
const LOGIN_JENDELA_MENIT = 10;

function login_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function login_ensure_table(mysqli $conn): void
{
    static $sudah = false;
    if ($sudah) {
        return;
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `login_attempt` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `ip` varchar(45) NOT NULL,
        `username` varchar(50) NOT NULL DEFAULT '',
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_login_ip` (`ip`, `created_at`),
        KEY `idx_login_user` (`ip`, `username`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $sudah = true;
}

/** Mengembalikan sisa menit penguncian (0 = boleh mencoba login). */
function login_terkunci(mysqli $conn, string $username): int
{
    login_ensure_table($conn);
    $ip = login_ip();
    $username = substr($username, 0, 50);
    $menit = LOGIN_JENDELA_MENIT;

    $sisa = 0;
    $cek = [
        ["SELECT COUNT(*) AS jml, MIN(created_at) AS tertua FROM login_attempt WHERE ip = ? AND username = ? AND created_at > (NOW() - INTERVAL $menit MINUTE)", LOGIN_MAKS_GAGAL_USER, true],
        ["SELECT COUNT(*) AS jml, MIN(created_at) AS tertua FROM login_attempt WHERE ip = ? AND created_at > (NOW() - INTERVAL $menit MINUTE)", LOGIN_MAKS_GAGAL_IP, false],
    ];
    foreach ($cek as [$sql, $batas, $denganUser]) {
        $stmt = $conn->prepare($sql);
        if ($denganUser) {
            $stmt->bind_param('ss', $ip, $username);
        } else {
            $stmt->bind_param('s', $ip);
        }
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ((int) $r['jml'] >= $batas && $r['tertua'] !== null) {
            $q = $conn->prepare("SELECT GREATEST(1, CEIL(TIMESTAMPDIFF(SECOND, NOW(), ? + INTERVAL $menit MINUTE) / 60)) AS menit");
            $q->bind_param('s', $r['tertua']);
            $q->execute();
            $sisa = max($sisa, (int) $q->get_result()->fetch_assoc()['menit']);
            $q->close();
        }
    }
    return $sisa;
}

function login_catat_gagal(mysqli $conn, string $username): void
{
    login_ensure_table($conn);
    $ip = login_ip();
    $username = substr($username, 0, 50);
    $stmt = $conn->prepare("INSERT INTO login_attempt (ip, username) VALUES (?, ?)");
    $stmt->bind_param('ss', $ip, $username);
    $stmt->execute();
    $stmt->close();
    // Bersihkan catatan lama agar tabel tidak membengkak.
    $conn->query("DELETE FROM login_attempt WHERE created_at < (NOW() - INTERVAL 1 DAY)");
}

function login_bersihkan(mysqli $conn, string $username): void
{
    login_ensure_table($conn);
    $ip = login_ip();
    $username = substr($username, 0, 50);
    $stmt = $conn->prepare("DELETE FROM login_attempt WHERE ip = ? AND username = ?");
    $stmt->bind_param('ss', $ip, $username);
    $stmt->execute();
    $stmt->close();
}
