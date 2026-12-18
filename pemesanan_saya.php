<?php
// Halaman "Pemesanan Saya" untuk pencari kost (juga bisa dibuka akun pemilik).
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_login('pemesanan_saya.php');
auth_boot($conn);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}
$uid = current_uid();

if (isset($_POST['batalkan'])) {
    $posted = (string) ($_POST['csrf_token'] ?? '');
    if ($posted === '' || !hash_equals((string) $_SESSION['csrf_token'], $posted)) {
        js_alert_redirect('Sesi formulir tidak valid. Silakan coba lagi.', 'pemesanan_saya.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $conn->prepare("UPDATE pemesanan SET status = 'Dibatalkan', updated_at = NOW() WHERE id = ? AND user_id = ? AND status = 'Menunggu'");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
    $berhasil = $stmt->affected_rows > 0;
    $stmt->close();
    js_alert_redirect($berhasil ? 'Pemesanan dibatalkan.' : 'Pemesanan tidak bisa dibatalkan (sudah diproses pemilik atau bukan milik Anda).', 'pemesanan_saya.php');
}

$stmt = $conn->prepare("SELECT pm.*, ko.nama_kost, ko.no_wa, k.kode_kamar, k.tipe_kamar
    FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id JOIN kamar k ON k.id = pm.kamar_id
    WHERE pm.user_id = ? ORDER BY pm.created_at DESC");
$stmt->bind_param('i', $uid);
$stmt->execute();
$daftar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function badge_status_saya(string $s): string
{
    $kelas = match ($s) {
        'Menunggu' => 'text-bg-warning',
        'Dikonfirmasi' => 'text-bg-primary',
        'Selesai' => 'text-bg-success',
        default => 'text-bg-secondary',
    };
    return '<span class="badge ' . $kelas . '">' . esc($s) . '</span>';
}

public_head('Pemesanan Saya', 'pemesanan');
?>
<main class="container-fluid px-3 px-md-4 py-4" style="max-width: 960px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="fw-bold mb-1" style="font-size: clamp(1.5rem, 3vw, 2rem);">Pemesanan Saya</h1>
            <p class="mb-0 small" style="color: var(--text-secondary);">Halo, <?= esc($_SESSION['nama_lengkap'] ?? $_SESSION['username']) ?> (<?= esc(role_label()) ?>)</p>
        </div>
        <div class="d-flex gap-2">
            <a href="daftar_kost.php" class="btn btn-kostku-primary"><i class="bi bi-search me-1"></i> Cari Kost</a>
            <a href="logout.php" class="btn btn-outline-danger">Keluar</a>
        </div>
    </div>

    <?php if (empty($daftar)): ?>
        <div class="kostku-static-card p-5 text-center">
            <i class="bi bi-calendar-check display-5 d-block mb-2" style="color: var(--text-muted);"></i>
            <h5 class="fw-bold mb-1">Belum ada pemesanan</h5>
            <p class="small mb-3" style="color: var(--text-secondary);">Pilih kost, buka kamar yang tersedia, lalu klik <b>Pesan</b>.</p>
            <a href="daftar_kost.php" class="btn btn-kostku-primary">Cari Kost Sekarang</a>
        </div>
    <?php else: ?>
        <div class="d-grid gap-3">
            <?php foreach ($daftar as $p): ?>
                <article class="kostku-static-card p-3 p-md-4">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <div class="fw-bold"><?= esc($p['nama_kost']) ?></div>
                            <div class="small" style="color: var(--text-secondary);">Kamar <b><?= esc($p['kode_kamar']) ?></b> &bull; <?= esc($p['tipe_kamar']) ?></div>
                        </div>
                        <div><?= badge_status_saya((string) $p['status']) ?></div>
                    </div>
                    <div class="row g-2 small mt-2" style="color: var(--text-secondary);">
                        <div class="col-6 col-md-3">Masuk<br><b class="mono-num" style="color: var(--text-primary);"><?= esc(date('d M Y', strtotime((string) $p['tanggal_masuk']))) ?></b></div>
                        <div class="col-6 col-md-3">Durasi<br><b class="mono-num" style="color: var(--text-primary);"><?= (int) $p['durasi_bulan'] ?> bulan</b></div>
                        <div class="col-6 col-md-3">Total<br><b class="mono-num text-electric"><?= esc(rupiah($p['total_harga'])) ?></b></div>
                        <div class="col-6 col-md-3">Dipesan<br><b class="mono-num" style="color: var(--text-primary);"><?= esc(date('d M Y', strtotime((string) $p['created_at']))) ?></b></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <a href="kost_detail.php?id=<?= (int) $p['kost_id'] ?>" class="btn btn-sm btn-kostku-ghost">Lihat Kost</a>
                        <?php if ($p['status'] === 'Menunggu'): ?>
                            <form method="post" action="pemesanan_saya.php" class="d-inline" onsubmit="return confirm('Batalkan pemesanan ini?');">
                                <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>" />
                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>" />
                                <button type="submit" name="batalkan" class="btn btn-sm btn-outline-danger">Batalkan</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php public_foot(); ?>
