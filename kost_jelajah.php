<?php
// Usaha Kost (tampilan bertingkat): pilih usaha kos -> pilih kamar -> lihat fasilitas.
// Admin melihat semua usaha; pemilik hanya usaha miliknya (scope_kost / scope_kamar).
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

function pill_kamar(string $status): string
{
    $kelas = $status === 'Tersedia' ? 'status-tersedia' : ($status === 'Terisi' ? 'status-terisi' : 'status-perbaikan');
    return '<span class="status-pill ' . $kelas . '">' . esc($status) . '</span>';
}

$kostId = (int) ($_GET['kost'] ?? 0);
$kamarId = (int) ($_GET['kamar'] ?? 0);
$uidSaya = current_uid();

$kostAktif = null;
if ($kostId > 0) {
    $stmt = $conn->prepare("SELECT ko.*, u.nama_lengkap AS pemilik FROM kost ko JOIN user u ON u.id = ko.user_id WHERE ko.id = ? AND " . scope_kost('ko') . " LIMIT 1");
    $stmt->bind_param('i', $kostId);
    $stmt->execute();
    $kostAktif = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($kostAktif === null) {
        js_alert_redirect('Usaha kost tidak ditemukan atau bukan milik Anda.', 'admin.php?page=kost');
    }
}

$kamarAktif = null;
if ($kostAktif !== null && $kamarId > 0) {
    $stmt = $conn->prepare("SELECT * FROM kamar WHERE id = ? AND kost_id = ? LIMIT 1");
    $stmt->bind_param('ii', $kamarId, $kostId);
    $stmt->execute();
    $kamarAktif = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($kamarAktif === null) {
        js_alert_redirect('Kamar tidak ditemukan di usaha kost ini.', 'admin.php?page=kost&kost=' . $kostId);
    }
}
?>
<div class="container px-0">

<?php if ($kostAktif === null): ?>
    <?php
    $res = $conn->query("SELECT ko.*, u.nama_lengkap AS pemilik,
            (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id) AS total_kamar,
            (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id AND k.status = 'Tersedia') AS kamar_tersedia,
            (SELECT COUNT(*) FROM pemesanan pm WHERE pm.kost_id = ko.id AND pm.status = 'Menunggu') AS pesan_menunggu
        FROM kost ko JOIN user u ON u.id = ko.user_id
        WHERE " . scope_kost('ko') . " ORDER BY ko.nama_kost ASC");
    $daftarKost = $res->fetch_all(MYSQLI_ASSOC);
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0">Pilih Usaha Kos</h5>
            <div class="small" style="color: var(--text-secondary);">Klik salah satu usaha untuk melihat kamar-kamarnya.</div>
        </div>
        <a href="admin.php?page=kost&amp;mode=kelola" class="btn btn-kostku-primary">
            <i class="bi bi-gear me-1"></i> Kelola / Tambah Usaha Kos
        </a>
    </div>

    <?php if (empty($daftarKost)): ?>
        <div class="kostku-static-card p-5 text-center">
            <i class="bi bi-buildings display-5 d-block mb-2" style="color: var(--text-muted);"></i>
            <h5 class="fw-bold mb-1">Belum ada usaha kos</h5>
            <p class="small mb-3" style="color: var(--text-secondary);">Daftarkan usaha kos Anda terlebih dahulu.</p>
            <a href="admin.php?page=kost&amp;mode=kelola" class="btn btn-kostku-primary">Tambah Usaha Kos</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($daftarKost as $ko): ?>
                <?php $img = gambar_url($ko['gambar'] ?? null); ?>
                <div class="col-md-6 col-xl-4">
                    <a href="admin.php?page=kost&amp;kost=<?= (int) $ko['id'] ?>" class="text-decoration-none d-block h-100">
                        <article class="kostku-static-card overflow-hidden h-100 d-flex flex-column">
                            <?php if ($img !== null): ?>
                                <img src="<?= esc($img) ?>" alt="<?= esc($ko['nama_kost']) ?>" class="w-100" style="aspect-ratio: 16/9; object-fit: cover;" />
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center" style="aspect-ratio: 16/9; background: var(--bg-secondary); color: var(--text-muted);"><i class="bi bi-buildings display-3"></i></div>
                            <?php endif; ?>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                    <?= badge_tipe_kost((string) $ko['tipe_kost']) ?>
                                    <?php if ((int) $ko['pesan_menunggu'] > 0): ?>
                                        <span class="badge text-bg-danger"><?= (int) $ko['pesan_menunggu'] ?> pemesanan baru</span>
                                    <?php endif; ?>
                                </div>
                                <h6 class="fw-bold mb-1" style="color: var(--text-primary);"><?= esc($ko['nama_kost']) ?></h6>
                                <div class="small mb-2" style="color: var(--text-secondary);">
                                    <i class="bi bi-geo-alt-fill text-electric me-1"></i><?= esc($ko['kota']) ?>
                                    <?php if (is_admin()): ?> &bull; <?= esc($ko['pemilik']) ?><?php endif; ?>
                                </div>
                                <div class="mt-auto pt-2 border-top d-flex justify-content-between small" style="border-color: var(--border-color) !important; color: var(--text-secondary);">
                                    <span><b class="mono-num" style="color: var(--text-primary);"><?= (int) $ko['total_kamar'] ?></b> kamar</span>
                                    <span><b class="mono-num text-success"><?= (int) $ko['kamar_tersedia'] ?></b> tersedia</span>
                                    <span class="text-electric fw-semibold">Buka <i class="bi bi-arrow-right"></i></span>
                                </div>
                            </div>
                        </article>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($kamarAktif === null): ?>
    <?php
    $stmt = $conn->prepare("SELECT * FROM kamar WHERE kost_id = ? ORDER BY lantai ASC, kode_kamar ASC");
    $stmt->bind_param('i', $kostId);
    $stmt->execute();
    $daftarKamar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $fasUmum = pecah_daftar($kostAktif['fasilitas_umum'] ?? '');
    $vKost = video_url($kostAktif['video'] ?? null);
    $milikSaya = (int) $kostAktif['user_id'] === $uidSaya;
    ?>
    <nav class="small mb-3"><a href="admin.php?page=kost" class="text-decoration-none">Usaha Kos</a> <i class="bi bi-chevron-right mx-1"></i> <b><?= esc($kostAktif['nama_kost']) ?></b></nav>

    <div class="kostku-static-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
                <div class="mb-1"><?= badge_tipe_kost((string) $kostAktif['tipe_kost']) ?></div>
                <h4 class="fw-bold mb-1"><?= esc($kostAktif['nama_kost']) ?></h4>
                <div class="small" style="color: var(--text-secondary);"><i class="bi bi-pin-map text-electric me-1"></i><?= esc($kostAktif['alamat']) ?>, <?= esc($kostAktif['kota']) ?></div>
            </div>
            <div class="d-flex gap-2 align-items-start">
                <a href="admin.php?page=kamar&amp;kost=<?= $kostId ?>" class="btn btn-sm btn-kostku-ghost"><i class="bi bi-plus-lg me-1"></i>Tambah / Edit Kamar</a>
                <a href="kost_detail.php?id=<?= $kostId ?>" target="_blank" class="btn btn-sm btn-kostku-ghost">Lihat di web publik</a>
            </div>
        </div>
        <?php if (!empty($fasUmum)): ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <?php foreach ($fasUmum as $f): ?><span class="facility-pill"><i class="bi bi-check2-circle"></i> <?= esc($f) ?></span><?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <h5 class="fw-bold mb-1">Pilih Kamar</h5>
    <div class="small mb-3" style="color: var(--text-secondary);">Klik kamar untuk melihat fasilitasnya.</div>

    <?php if (empty($daftarKamar)): ?>
        <div class="kostku-static-card p-4 text-center small" style="color: var(--text-secondary);">Belum ada kamar di usaha ini. Klik <b>Tambah / Edit Kamar</b>.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($daftarKamar as $k): ?>
                <?php $img = gambar_url($k['gambar'] ?? null); ?>
                <div class="col-sm-6 col-lg-4 col-xl-3">
                    <a href="admin.php?page=kost&amp;kost=<?= $kostId ?>&amp;kamar=<?= (int) $k['id'] ?>" class="text-decoration-none d-block h-100">
                        <article class="kostku-static-card overflow-hidden h-100">
                            <?php if ($img !== null): ?>
                                <img src="<?= esc($img) ?>" alt="Kamar <?= esc($k['kode_kamar']) ?>" class="w-100" style="aspect-ratio: 4/3; object-fit: cover;" />
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center" style="aspect-ratio: 4/3; background: var(--bg-secondary); color: var(--text-muted);"><i class="bi bi-door-open display-4"></i></div>
                            <?php endif; ?>
                            <div class="p-3">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <span class="badge text-bg-primary mono-num"><?= esc($k['kode_kamar']) ?></span>
                                    <?= pill_kamar((string) $k['status']) ?>
                                </div>
                                <div class="fw-semibold" style="color: var(--text-primary);"><?= esc($k['tipe_kamar']) ?></div>
                                <div class="small" style="color: var(--text-secondary);">Lantai <?= (int) $k['lantai'] ?> &bull; <?= esc($k['ukuran']) ?></div>
                                <div class="mono-num fw-bold text-electric mt-1"><?= esc(rupiah($k['harga_bulanan'])) ?><span class="small fw-normal" style="color: var(--text-muted);"> /bln</span></div>
                            </div>
                        </article>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php
    $fasKamar = pecah_daftar($kamarAktif['fasilitas'] ?? '');
    $imgK = gambar_url($kamarAktif['gambar'] ?? null);
    $vidK = video_url($kamarAktif['video'] ?? null);
    $milikSaya = (int) $kostAktif['user_id'] === $uidSaya;
    $stmt = $conn->prepare("SELECT nama_properti, jumlah, kondisi, keterangan FROM kamar_properti WHERE kamar_id = ? ORDER BY nama_properti ASC");
    $stmt->bind_param('i', $kamarId);
    $stmt->execute();
    $propKamar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $stmt = $conn->prepare("SELECT COUNT(*) FROM pemesanan WHERE kamar_id = ? AND status = 'Menunggu'");
    $stmt->bind_param('i', $kamarId);
    $stmt->execute();
    $pesanKamar = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    ?>
    <nav class="small mb-3">
        <a href="admin.php?page=kost" class="text-decoration-none">Usaha Kos</a> <i class="bi bi-chevron-right mx-1"></i>
        <a href="admin.php?page=kost&amp;kost=<?= $kostId ?>" class="text-decoration-none"><?= esc($kostAktif['nama_kost']) ?></a> <i class="bi bi-chevron-right mx-1"></i>
        <b>Kamar <?= esc($kamarAktif['kode_kamar']) ?></b>
    </nav>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="kostku-static-card overflow-hidden mb-3">
                <?php if ($imgK !== null): ?>
                    <img src="<?= esc($imgK) ?>" alt="Kamar <?= esc($kamarAktif['kode_kamar']) ?>" class="w-100" style="aspect-ratio: 16/10; object-fit: cover;" />
                <?php else: ?>
                    <div class="d-flex align-items-center justify-content-center" style="aspect-ratio: 16/10; background: var(--bg-secondary); color: var(--text-muted);"><i class="bi bi-door-open display-1"></i></div>
                <?php endif; ?>
            </div>
            <?php if ($vidK !== null): ?>
                <div class="kostku-static-card p-3 mb-3">
                    <h6 class="fw-bold mb-2"><i class="bi bi-camera-video text-electric me-2"></i>Video Kamar</h6>
                    <video controls playsinline preload="none"<?= $imgK !== null ? ' poster="' . esc($imgK) . '"' : '' ?> class="w-100 rounded-3" style="max-height: 380px; background: #000;"><source src="<?= esc($vidK) ?>" type="video/mp4" /></video>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-5">
            <div class="kostku-static-card p-3 p-md-4 mb-3">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h4 class="fw-bold mb-0">Kamar <?= esc($kamarAktif['kode_kamar']) ?></h4>
                    <?= pill_kamar((string) $kamarAktif['status']) ?>
                </div>
                <div class="mb-3" style="color: var(--text-secondary);"><?= esc($kamarAktif['tipe_kamar']) ?> &bull; Lantai <?= (int) $kamarAktif['lantai'] ?> &bull; <?= esc($kamarAktif['ukuran']) ?></div>
                <div class="mono-num fw-bold text-electric mb-3" style="font-size: 1.6rem;"><?= esc(rupiah($kamarAktif['harga_bulanan'])) ?><span class="small fw-normal" style="color: var(--text-muted);"> /bulan</span></div>

                <h6 class="fw-bold mb-2"><i class="bi bi-stars text-electric me-2"></i>Fasilitas Kamar</h6>
                <?php if (empty($fasKamar)): ?>
                    <div class="small mb-3" style="color: var(--text-muted);">Belum ada fasilitas yang diisi.</div>
                <?php else: ?>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?php foreach ($fasKamar as $f): ?><span class="facility-pill" style="font-size: 0.82rem; padding: 6px 12px;"><i class="bi bi-check2-circle"></i> <?= esc($f) ?></span><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h6 class="fw-bold mb-2"><i class="bi bi-box-seam text-electric me-2"></i>Properti di Dalam Kamar</h6>
                <?php if (empty($propKamar)): ?>
                    <div class="small mb-3" style="color: var(--text-muted);">Belum ada properti yang dicatat.</div>
                <?php else: ?>
                    <ul class="small ps-3 mb-3">
                        <?php foreach ($propKamar as $p): ?>
                            <li><?= esc($p['nama_properti']) ?> &times;<?= (int) $p['jumlah'] ?> <span style="color: var(--text-muted);">(<?= esc($p['kondisi']) ?>)</span><?= !empty($p['keterangan']) ? ' - ' . esc($p['keterangan']) : '' ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 pt-2 border-top" style="border-color: var(--border-color) !important;">
                    <?php if (is_admin() || $milikSaya): ?>
                        <a href="admin.php?page=properti&amp;kamar=<?= $kamarId ?>" class="btn btn-sm btn-primary"><i class="bi bi-box-seam me-1"></i>Kelola Properti</a>
                    <?php endif; ?>
                    <a href="admin.php?page=kamar&amp;kost=<?= $kostId ?>&amp;q=<?= urlencode((string) $kamarAktif['kode_kamar']) ?>" class="btn btn-sm btn-success"><i class="bi bi-pencil me-1"></i>Edit Kamar</a>
                    <a href="admin.php?page=pemesanan&amp;kost=<?= $kostId ?>" class="btn btn-sm btn-kostku-ghost">Pemesanan<?= $pesanKamar > 0 ? ' (' . $pesanKamar . ' baru)' : '' ?></a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

</div>
