<?php
require_once __DIR__ . '/keamanan.php';
kostku_session_start();
include "koneksi.php";
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

$id = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT ko.*, u.nama_lengkap AS pemilik FROM kost ko JOIN user u ON u.id = ko.user_id WHERE ko.id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$kost = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($kost === null) {
    js_alert_redirect('Kost tidak ditemukan.', 'daftar_kost.php');
}

$filterStatus = (string) ($_GET['status'] ?? 'semua');
if (!in_array($filterStatus, ['semua', 'Tersedia', 'Terisi', 'Perbaikan'], true)) {
    $filterStatus = 'semua';
}

$stmt = $conn->prepare("SELECT * FROM kamar WHERE kost_id = ? ORDER BY lantai ASC, kode_kamar ASC");
$stmt->bind_param('i', $id);
$stmt->execute();
$semuaKamar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$totalKamar = count($semuaKamar);
$tersedia = 0;
$hargaMin = null;
$hargaMax = null;
foreach ($semuaKamar as $k) {
    if ($k['status'] === 'Tersedia') {
        $tersedia++;
    }
    $h = (int) $k['harga_bulanan'];
    $hargaMin = $hargaMin === null ? $h : min($hargaMin, $h);
    $hargaMax = $hargaMax === null ? $h : max($hargaMax, $h);
}
$kamarTampil = array_values(array_filter($semuaKamar, static fn($k) => $filterStatus === 'semua' || $k['status'] === $filterStatus));

$gambarKost = gambar_url($kost['gambar'] ?? null) ?? (is_file(__DIR__ . '/img/hero-kost.jpg') ? 'img/hero-kost.jpg' : null);
$videoKost = video_url($kost['video'] ?? null);
$fasilitasUmum = pecah_daftar($kost['fasilitas_umum'] ?? '');
$peraturan = pecah_baris($kost['peraturan'] ?? '');
$mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($kost['nama_kost'] . ' ' . $kost['alamat'] . ' ' . $kost['kota']);

public_head($kost['nama_kost'], 'kost');
?>
<main class="container-fluid px-3 px-md-4 py-4" style="max-width: 1240px;">
    <nav aria-label="breadcrumb" class="small mb-3">
        <a href="index.php" class="text-decoration-none text-electric">Beranda</a>
        <span style="color: var(--text-muted);"> / </span>
        <a href="daftar_kost.php" class="text-decoration-none text-electric">Daftar Kost</a>
        <span style="color: var(--text-muted);"> / </span>
        <span style="color: var(--text-secondary);"><?= esc($kost['nama_kost']) ?></span>
    </nav>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="kostku-static-card overflow-hidden mb-4">
                <?php if ($gambarKost !== null): ?>
                    <img src="<?= esc($gambarKost) ?>" alt="<?= esc($kost['nama_kost']) ?>" class="w-100" style="aspect-ratio: 16/8; object-fit: cover;" />
                <?php else: ?>
                    <div class="d-flex align-items-center justify-content-center" style="aspect-ratio: 16/8; background: var(--bg-secondary); color: var(--text-muted);">
                        <i class="bi bi-buildings display-1"></i>
                    </div>
                <?php endif; ?>
                <div class="p-3 p-md-4">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <?= badge_tipe_kost((string) $kost['tipe_kost']) ?>
                        <span class="small" style="color: var(--text-secondary);"><i class="bi bi-geo-alt-fill text-electric me-1"></i><?= esc($kost['kota']) ?></span>
                        <span class="small" style="color: var(--text-secondary);"><i class="bi bi-person-badge text-electric me-1"></i>Dikelola <?= esc($kost['pemilik']) ?></span>
                    </div>
                    <h1 class="fw-bold mb-2" style="font-size: clamp(1.5rem, 3vw, 2.1rem); letter-spacing: -0.025em;"><?= esc($kost['nama_kost']) ?></h1>
                    <p class="mb-3" style="color: var(--text-secondary);">
                        <i class="bi bi-pin-map text-electric me-1"></i><?= esc($kost['alamat']) ?>
                        <a href="<?= esc($mapsUrl) ?>" target="_blank" rel="noopener" class="ms-2 small text-decoration-none text-electric fw-semibold">Lihat di Peta <i class="bi bi-box-arrow-up-right"></i></a>
                    </p>
                    <?php if (!empty($kost['deskripsi'])): ?>
                        <p class="mb-0" style="color: var(--text-primary); line-height: 1.7; white-space: pre-line;"><?= esc($kost['deskripsi']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($videoKost !== null): ?>
                <div class="kostku-static-card p-3 p-md-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-camera-video text-electric me-2"></i>Video Tur Kost</h5>
                    <video controls playsinline preload="none"<?= $gambarKost !== null ? ' poster="' . esc($gambarKost) . '"' : '' ?> class="w-100 rounded-3" style="max-height: 440px; background: #000;">
                        <source src="<?= esc($videoKost) ?>" type="video/mp4" />
                        Browser Anda tidak mendukung pemutar video HTML5.
                    </video>
                </div>
            <?php endif; ?>

            <?php if (!empty($fasilitasUmum)): ?>
                <div class="kostku-static-card p-3 p-md-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-stars text-electric me-2"></i>Fasilitas Umum</h5>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($fasilitasUmum as $f): ?>
                            <span class="facility-pill" style="font-size: 0.82rem; padding: 6px 12px;"><i class="bi bi-check2-circle"></i> <?= esc($f) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="mb-4" id="daftar-kamar">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-door-open text-electric me-2"></i>Daftar Kamar <span class="mono-num small" style="color: var(--text-muted);">(<?= $totalKamar ?>)</span></h5>
                    <div class="d-inline-flex p-1 rounded-3" style="background: var(--bg-card); border: 1px solid var(--border-color);">
                        <?php foreach (['semua' => 'Semua', 'Tersedia' => 'Tersedia', 'Terisi' => 'Terisi'] as $val => $lbl): ?>
                            <a href="kost_detail.php?id=<?= $id ?>&status=<?= esc($val) ?>#daftar-kamar" class="btn btn-sm <?= $filterStatus === $val ? 'btn-kostku-primary' : 'border-0' ?>" style="<?= $filterStatus !== $val ? 'color: var(--text-secondary);' : '' ?> border-radius: 8px;"><?= esc($lbl) ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if (empty($kamarTampil)): ?>
                    <div class="kostku-static-card p-4 text-center small" style="color: var(--text-secondary);">
                        <?= $totalKamar === 0 ? 'Pengelola belum menambahkan kamar di kost ini.' : 'Tidak ada kamar dengan status tersebut.' ?>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($kamarTampil as $k): ?>
                            <?php
                            $status = (string) $k['status'];
                            $statusClass = $status === 'Tersedia' ? 'status-tersedia' : ($status === 'Terisi' ? 'status-terisi' : 'status-perbaikan');
                            $img = gambar_url($k['gambar'] ?? null);
                            $vid = video_url($k['video'] ?? null);
                            $fasKamar = pecah_daftar($k['fasilitas']);
                            ?>
                            <div class="col-sm-6">
                                <article class="kostku-card d-flex flex-column h-100">
                                    <div class="kostku-card-img-wrap">
                                        <?php if ($vid !== null): ?>
                                            <video controls playsinline preload="none"<?= $img !== null ? ' poster="' . esc($img) . '"' : '' ?> class="kostku-room-img" style="object-fit: cover; background: #000;">
                                                <source src="<?= esc($vid) ?>" type="video/mp4" />
                                            </video>
                                        <?php elseif ($img !== null): ?>
                                            <img src="<?= esc($img) ?>" class="kostku-room-img" alt="Kamar <?= esc($k['kode_kamar']) ?>" />
                                        <?php else: ?>
                                            <div class="w-100 h-100 d-flex align-items-center justify-content-center" style="color: var(--text-muted);"><i class="bi bi-door-closed fs-1"></i></div>
                                        <?php endif; ?>
                                        <span class="position-absolute top-0 start-0 m-2 badge text-bg-dark mono-num rounded-pill px-2 py-1" style="opacity: 0.9;"><?= esc($k['kode_kamar']) ?></span>
                                        <span class="position-absolute top-0 end-0 m-2 status-pill <?= $statusClass ?>" style="background: var(--bg-glass); backdrop-filter: blur(8px);"><?= esc($status) ?></span>
                                    </div>
                                    <div class="p-3 d-flex flex-column flex-grow-1">
                                        <h6 class="fw-bold mb-1"><?= esc($k['tipe_kamar']) ?></h6>
                                        <div class="small mb-2" style="color: var(--text-muted);">
                                            <i class="bi bi-layers text-electric me-1"></i>Lantai <?= (int) $k['lantai'] ?> &bull; <span class="mono-num"><?= esc($k['ukuran']) ?></span>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1 mb-3">
                                            <?php foreach (array_slice($fasKamar, 0, 6) as $f): ?>
                                                <span class="facility-pill"><?= esc($f) ?></span>
                                            <?php endforeach; ?>
                                            <?php if (count($fasKamar) > 6): ?>
                                                <span class="facility-pill">+<?= count($fasKamar) - 6 ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center gap-2" style="border-color: var(--border-color) !important;">
                                            <div>
                                                <div class="mono-num fw-bold text-electric"><?= esc(rupiah($k['harga_bulanan'])) ?></div>
                                                <div style="font-size: 0.68rem; color: var(--text-muted);">per bulan</div>
                                            </div>
                                            <?php if ($status === 'Tersedia'): ?>
                                                <button type="button" class="btn btn-sm btn-primary rounded-3 fw-semibold btn-pesan"
                                                    data-kamar="<?= (int) $k['id'] ?>" data-label="<?= esc('Kamar ' . $k['kode_kamar'] . ' - ' . $k['tipe_kamar']) ?>"
                                                    data-harga="<?= (int) $k['harga_bulanan'] ?>" data-bs-toggle="modal" data-bs-target="#modalPesan">
                                                    <i class="bi bi-calendar-check me-1"></i> Pesan
                                                </button>
                                            <?php else: ?>
                                                <span class="small" style="color: var(--text-muted);">Tidak tersedia</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="kostku-static-card p-3 p-md-4 mb-4" style="position: sticky; top: 84px;">
                <div class="small fw-semibold" style="color: var(--text-secondary);">Harga sewa mulai dari</div>
                <?php if ($hargaMin !== null): ?>
                    <div class="mono-num fw-bold text-electric" style="font-size: 1.7rem;"><?= esc(rupiah($hargaMin)) ?></div>
                    <div class="small mb-3" style="color: var(--text-muted);">per bulan<?= $hargaMax !== null && $hargaMax !== $hargaMin ? ' &bull; hingga ' . esc(rupiah($hargaMax)) : '' ?></div>
                <?php else: ?>
                    <div class="fw-bold mb-3">Belum ada kamar</div>
                <?php endif; ?>

                <div class="d-flex justify-content-between py-2 border-top" style="border-color: var(--border-color) !important;">
                    <span style="color: var(--text-secondary);">Total Kamar</span>
                    <strong class="mono-num"><?= $totalKamar ?></strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-top" style="border-color: var(--border-color) !important;">
                    <span style="color: var(--text-secondary);">Kamar Tersedia</span>
                    <strong class="mono-num <?= $tersedia > 0 ? 'text-success' : '' ?>"><?= $tersedia ?></strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-top mb-3" style="border-color: var(--border-color) !important;">
                    <span style="color: var(--text-secondary);">Tipe Kost</span>
                    <strong><?= esc($kost['tipe_kost']) ?></strong>
                </div>

                <div class="d-grid gap-2">
                    <a href="<?= esc($mapsUrl) ?>" target="_blank" rel="noopener" class="btn btn-kostku-ghost py-2">
                        <i class="bi bi-map text-electric me-1"></i> Buka Peta
                    </a>
                    <button type="button" class="btn btn-kostku-ghost py-2" id="btnSalin">
                        <i class="bi bi-link-45deg text-electric me-1"></i> <span id="btnSalinLabel">Salin Tautan</span>
                    </button>
                </div>
            </div>

            <?php if (!empty($peraturan)): ?>
                <div class="kostku-static-card p-3 p-md-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-journal-check text-electric me-2"></i>Peraturan Kost</h5>
                    <ol class="small mb-0 ps-3 d-grid gap-1" style="color: var(--text-secondary); line-height: 1.6;">
                        <?php foreach ($peraturan as $p): ?>
                            <li><?= esc($p) ?></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<script>
    document.getElementById("btnSalin").addEventListener("click", function () {
        var url = window.location.href.split("#")[0];
        var label = document.getElementById("btnSalinLabel");
        function ok() { label.textContent = "Tautan disalin!"; setTimeout(function () { label.textContent = "Salin Tautan"; }, 1800); }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(ok);
        } else {
            var t = document.createElement("textarea"); t.value = url; document.body.appendChild(t); t.select();
            try { document.execCommand("copy"); ok(); } catch (e) {} document.body.removeChild(t);
        }
    });
</script>
<div class="modal fade" id="modalPesan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="pesan_kamar.php">
                <div class="modal-header">
                    <h5 class="modal-title">Pesan <span id="pesanLabel"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="kamar_id" id="pesanKamarId" />
                    <input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;" aria-hidden="true" />
                    <div class="mb-3">
                        <label class="form-label">Nama Lengkap</label>
                        <input type="text" name="nama_pemesan" class="form-control" maxlength="100" value="" autocomplete="name" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nomor WhatsApp</label>
                        <input type="tel" name="no_hp" class="form-control" placeholder="081234567890" required />
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6"><label class="form-label">Tanggal Masuk</label><input type="date" name="tanggal_masuk" id="pesanMasuk" class="form-control" min="<?= date('Y-m-d') ?>" required /></div>
                        <div class="col-md-6"><label class="form-label">Tanggal Keluar</label><input type="date" name="tanggal_keluar" id="pesanKeluar" class="form-control" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required /></div>
                        <div class="col-md-6"><label class="form-label">Durasi Sewa</label><input type="text" id="pesanDurasiTampil" class="form-control" value="Otomatis dihitung dari tanggal" readonly /><input type="hidden" name="durasi_bulan" id="pesanDurasi" value="1" /></div>
                        <div class="col-md-6"><label class="form-label">Pekerja / Mahasiswa</label><select name="status_penghuni" class="form-select" required><option value="">Pilih status</option><option value="Pekerja">Pekerja</option><option value="Mahasiswa">Mahasiswa</option></select></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan (opsional)</label>
                        <input type="text" name="catatan" class="form-control" maxlength="255" />
                    </div>
                    <div class="small" style="color: var(--text-secondary);">Perkiraan total: <b class="mono-num" id="pesanTotal">-</b>. Pemesanan baru berlaku setelah dikonfirmasi pemilik kost.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Kirim Pemesanan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    (function () {
        var harga = 0, dur = document.getElementById("pesanDurasi"), tot = document.getElementById("pesanTotal");
        var masuk = document.getElementById("pesanMasuk"), keluar = document.getElementById("pesanKeluar"), durTampil = document.getElementById("pesanDurasiTampil");
        function hitung() {
            var n = 1;
            if (masuk.value && keluar.value) { var a = new Date(masuk.value+'T00:00:00'), b = new Date(keluar.value+'T00:00:00'); var days = Math.ceil((b-a)/86400000); n = Math.max(1, Math.ceil(days/30)); durTampil.value = days > 0 ? (Math.floor(days/30) ? Math.floor(days/30)+' bulan ' : '') + (days%30 ? days%30+' hari' : '') : 'Tanggal keluar harus setelah masuk'; }
            dur.value = n; tot.textContent = "Rp " + (harga * n).toLocaleString("id-ID");
        }
        masuk.addEventListener('change', function(){ keluar.min = masuk.value ? new Date(new Date(masuk.value+'T00:00:00').getTime()+86400000).toISOString().slice(0,10) : ''; hitung(); });
        keluar.addEventListener('change', hitung);
        document.querySelectorAll(".btn-pesan").forEach(function (b) {
            b.addEventListener("click", function () {
                document.getElementById("pesanKamarId").value = b.dataset.kamar;
                document.getElementById("pesanLabel").textContent = b.dataset.label;
                harga = parseInt(b.dataset.harga, 10) || 0; hitung();
            });
        });
        hitung();
    })();
</script>
<?php public_foot(); ?>
