<?php
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$keyword = trim((string) ($_GET['q'] ?? ''));
$tipe = (string) ($_GET['tipe'] ?? 'semua');
$kota = trim((string) ($_GET['kota'] ?? ''));
$urut = (string) ($_GET['urut'] ?? 'terbaru');
$hal = max(1, (int) ($_GET['hal'] ?? 1));
$perHal = 9;

$daftarKota = $conn->query("SELECT DISTINCT kota FROM kost ORDER BY kota ASC")->fetch_all(MYSQLI_ASSOC);

$where = "WHERE 1=1";
$params = [];
$types = '';
if ($keyword !== '') {
    $where .= " AND (ko.nama_kost LIKE ? OR ko.alamat LIKE ? OR ko.kota LIKE ? OR ko.fasilitas_umum LIKE ?)";
    $like = '%' . $keyword . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
if (in_array($tipe, TIPE_KOST, true)) {
    $where .= " AND ko.tipe_kost = ?";
    $params[] = $tipe;
    $types .= 's';
}
if ($kota !== '') {
    $where .= " AND ko.kota = ?";
    $params[] = $kota;
    $types .= 's';
}

$stmt = $conn->prepare("SELECT COUNT(*) FROM kost ko $where");
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

$jmlHal = max(1, (int) ceil($total / $perHal));
$hal = min($hal, $jmlHal);
$offset = ($hal - 1) * $perHal;

$order = match ($urut) {
    'termurah' => 'harga_min IS NULL, harga_min ASC',
    'tersedia' => 'kamar_tersedia DESC',
    'nama' => 'ko.nama_kost ASC',
    default => 'ko.id DESC',
};

$sql = "SELECT ko.*,
               (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id) AS total_kamar,
               (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id AND k.status = 'Tersedia') AS kamar_tersedia,
               (SELECT MIN(k.harga_bulanan) FROM kamar k WHERE k.kost_id = ko.id) AS harga_min
        FROM kost ko $where ORDER BY $order LIMIT $perHal OFFSET $offset";
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$kosts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function url_hal(int $h): string
{
    $q = $_GET;
    $q['hal'] = $h;
    return 'daftar_kost.php?' . http_build_query($q);
}

public_head('Daftar Kost', 'kost');
?>
<main class="container-fluid px-3 px-md-4 py-4" style="max-width: 1280px;">
    <div class="mb-4">
        <h1 class="fw-bold mb-1" style="font-size: clamp(1.5rem, 3vw, 2rem); letter-spacing: -0.025em;">Daftar Kost</h1>
        <p class="mb-0 small" style="color: var(--text-secondary);">Jelajahi <span class="mono-num fw-semibold"><?= $total ?></span> kost yang dikelola langsung oleh pemiliknya.</p>
    </div>

    <form method="get" action="daftar_kost.php" class="kostku-static-card p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Cari</label>
                <input type="text" name="q" class="form-control kostku-input" placeholder="Nama, alamat, atau fasilitas..." value="<?= esc($keyword) ?>" />
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Tipe</label>
                <select name="tipe" class="form-select kostku-input">
                    <option value="semua">Semua</option>
                    <?php foreach (TIPE_KOST as $t): ?>
                        <option value="<?= esc($t) ?>" <?= $tipe === $t ? 'selected' : '' ?>><?= esc($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Kota</label>
                <select name="kota" class="form-select kostku-input">
                    <option value="">Semua</option>
                    <?php foreach ($daftarKota as $kt): ?>
                        <option value="<?= esc($kt['kota']) ?>" <?= $kota === $kt['kota'] ? 'selected' : '' ?>><?= esc($kt['kota']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Urutkan</label>
                <select name="urut" class="form-select kostku-input">
                    <option value="terbaru" <?= $urut === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
                    <option value="termurah" <?= $urut === 'termurah' ? 'selected' : '' ?>>Harga Termurah</option>
                    <option value="tersedia" <?= $urut === 'tersedia' ? 'selected' : '' ?>>Kamar Tersedia</option>
                    <option value="nama" <?= $urut === 'nama' ? 'selected' : '' ?>>Nama A-Z</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-kostku-emerald flex-grow-1"><i class="bi bi-search me-1"></i> Cari</button>
                <a href="daftar_kost.php" class="btn btn-kostku-ghost" title="Reset"><i class="bi bi-x-lg"></i></a>
            </div>
        </div>
    </form>

    <?php if (empty($kosts)): ?>
        <div class="kostku-static-card p-5 text-center">
            <i class="bi bi-search display-5 mb-2 d-block" style="color: var(--text-muted);"></i>
            <h5 class="fw-bold mb-1">Tidak ada kost yang cocok</h5>
            <p class="small mb-3" style="color: var(--text-secondary);">Coba ubah kata kunci atau reset filter.</p>
            <a href="daftar_kost.php" class="btn btn-sm btn-kostku-primary px-3 py-2">Reset Filter</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($kosts as $ko): ?>
                <?php
                $img = gambar_url($ko['gambar'] ?? null);
                $fas = array_slice(pecah_daftar($ko['fasilitas_umum'] ?? ''), 0, 3);
                $tersedia = (int) $ko['kamar_tersedia'];
                ?>
                <div class="col-sm-6 col-lg-4">
                    <article class="kostku-card d-flex flex-column h-100">
                        <a href="kost_detail.php?id=<?= (int) $ko['id'] ?>" class="kostku-card-img-wrap d-block">
                            <?php if ($img !== null): ?>
                                <img src="<?= esc($img) ?>" class="kostku-room-img" alt="<?= esc($ko['nama_kost']) ?>" />
                            <?php else: ?>
                                <div class="w-100 h-100 d-flex align-items-center justify-content-center" style="color: var(--text-muted);"><i class="bi bi-buildings fs-1"></i></div>
                            <?php endif; ?>
                            <span class="position-absolute top-0 start-0 m-2"><?= badge_tipe_kost((string) $ko['tipe_kost']) ?></span>
                            <span class="position-absolute top-0 end-0 m-2 status-pill <?= $tersedia > 0 ? 'status-tersedia' : 'status-terisi' ?>" style="background: var(--bg-glass); backdrop-filter: blur(8px);">
                                <?= $tersedia > 0 ? $tersedia . ' kamar tersedia' : 'Penuh' ?>
                            </span>
                        </a>
                        <div class="p-3 d-flex flex-column flex-grow-1">
                            <h6 class="fw-bold mb-1"><?= esc($ko['nama_kost']) ?></h6>
                            <div class="small mb-2 text-truncate" style="color: var(--text-muted);"><i class="bi bi-geo-alt-fill text-electric me-1"></i><?= esc($ko['kota']) ?> &bull; <?= esc($ko['alamat']) ?></div>
                            <div class="d-flex flex-wrap gap-1 mb-3">
                                <?php foreach ($fas as $f): ?>
                                    <span class="facility-pill"><?= esc($f) ?></span>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center gap-2" style="border-color: var(--border-color) !important;">
                                <div>
                                    <?php if ($ko['harga_min'] !== null): ?>
                                        <div style="font-size: 0.68rem; color: var(--text-muted);">mulai dari</div>
                                        <div class="mono-num fw-bold text-electric"><?= esc(rupiah($ko['harga_min'])) ?></div>
                                    <?php else: ?>
                                        <div class="small" style="color: var(--text-muted);">Belum ada kamar</div>
                                    <?php endif; ?>
                                </div>
                                <a href="kost_detail.php?id=<?= (int) $ko['id'] ?>" class="btn btn-sm btn-kostku-primary px-3 py-1" style="font-size: 0.78rem; border-radius: 9px;">Lihat Detail</a>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($jmlHal > 1): ?>
            <nav class="mt-4 d-flex justify-content-center" aria-label="Halaman">
                <ul class="pagination mb-0">
                    <li class="page-item <?= $hal <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= esc(url_hal($hal - 1)) ?>">&laquo;</a></li>
                    <?php for ($i = 1; $i <= $jmlHal; $i++): ?>
                        <li class="page-item <?= $i === $hal ? 'active' : '' ?>"><a class="page-link" href="<?= esc(url_hal($i)) ?>"><?= $i ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item <?= $hal >= $jmlHal ? 'disabled' : '' ?>"><a class="page-link" href="<?= esc(url_hal($hal + 1)) ?>">&raquo;</a></li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php public_foot(); ?>
