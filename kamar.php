<?php
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

// Admin: semua kamar. Pemilik kost (pengisi): hanya kamar di kost miliknya (lihat scope_kamar).

include_once "upload_foto.php";

$defaultSeeds = ['kamar-standard.jpg', 'kamar-ac.jpg', 'kamar-exclusive.jpg', 'kamar-vip.jpg', 'hero-kost.jpg', 'kamar-standard.svg', 'kamar-ac.svg', 'kamar-exclusive.svg', 'kamar-vip.svg', 'hero-kost.svg', 'logo.png', 'logo.svg'];

/**
 * Remove an uploaded room image file safely if it is not a bundled asset or shared by another room.
 */
function safe_delete_room_image(mysqli $conn, string $filename, int $excludeId, array $defaultSeeds): void
{
    $base = basename($filename);
    if ($base === '' || in_array($base, $defaultSeeds, true)) {
        return;
    }

    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM kamar WHERE gambar=? AND id<>?");
    $stmt->bind_param("si", $base, $excludeId);
    $stmt->execute();
    $cnt = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();

    if ($cnt === 0) {
        $path = __DIR__ . '/img/' . $base;
        if (is_file($path)) {
            unlink($path);
        }
    }
}

function kamar_gagal_simpan(string $err, int $id, array $d): void
{
    $_SESSION['kamar_form_flash'] = [
        'err' => $err,
        'id' => $id,
        'data' => $d,
    ];
    if (!headers_sent()) {
        header('Location: admin.php?page=kamar');
    } else {
        echo '<script>document.location="admin.php?page=kamar";</script>';
    }
    exit;
}

if (isset($_POST['simpan'])) {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $kost_id = (int) ($_POST['kost_id'] ?? 0);
    $kode_kamar = strtoupper(trim((string) ($_POST['kode_kamar'] ?? '')));
    $tipe_kamar = trim((string) ($_POST['tipe_kamar'] ?? ''));
    $lantai = max(1, (int) ($_POST['lantai'] ?? 1));
    $ukuran = trim((string) ($_POST['ukuran'] ?? '3 x 4 m'));
    $harga_bulanan = (int) ($_POST['harga_bulanan'] ?? 0);
    $fasilitas = trim((string) ($_POST['fasilitas'] ?? ''));
    $status = (string) ($_POST['status'] ?? 'Tersedia');
    $allowedStatus = ['Tersedia', 'Terisi', 'Perbaikan'];

    $flashInput = [
        'kost_id' => $kost_id,
        'kode_kamar' => $kode_kamar,
        'tipe_kamar' => $tipe_kamar,
        'lantai' => $lantai,
        'ukuran' => $ukuran,
        'harga_bulanan' => $harga_bulanan,
        'fasilitas' => $fasilitas,
        'status' => $status,
    ];

    if ($kode_kamar === '' || $tipe_kamar === '' || $harga_bulanan <= 0 || $fasilitas === '' || !in_array($status, $allowedStatus, true)) {
        kamar_gagal_simpan('Semua field wajib diisi dengan benar dan harga harus lebih dari 0.', $id, $flashInput);
    }

    // Hak akses: kost tujuan harus milik user (admin: bebas), dan kamar yang diedit juga harus miliknya.
    if (!boleh_kelola_kost($conn, $kost_id)) {
        kamar_gagal_simpan('Pilih kost yang valid. Anda hanya bisa mengelola kost milik sendiri.', $id, $flashInput);
    }
    if ($id > 0 && !boleh_kelola_kamar($conn, $id)) {
        kamar_gagal_simpan('Anda tidak berhak mengubah kamar ini.', $id, $flashInput);
    }

    // Check duplicate kode_kamar (unik per kost)
    $cek = $conn->prepare("SELECT id FROM kamar WHERE kode_kamar=? AND kost_id=? AND id<>? LIMIT 1");
    $cek->bind_param("sii", $kode_kamar, $kost_id, $id);
    $cek->execute();
    $dup = $cek->get_result()->fetch_assoc();
    $cek->close();
    if ($dup !== null) {
        kamar_gagal_simpan('Kode kamar sudah digunakan kamar lain di kost ini!', $id, $flashInput);
    }

    $gambar = '';
    $nama_gambar = (string) ($_FILES['gambar']['name'] ?? '');
    if ($nama_gambar !== '') {
        $cek_upload = upload_foto($_FILES['gambar']);
        if ($cek_upload['status']) {
            $gambar = $cek_upload['message'];
        } else {
            kamar_gagal_simpan($cek_upload['message'], $id, $flashInput);
        }
    }

    $videoBaru = '';
    $nama_video = (string) ($_FILES['video']['name'] ?? '');
    if ($nama_video !== '') {
        $cek_video = upload_video($_FILES['video']);
        if ($cek_video['status']) {
            $videoBaru = $cek_video['message'];
        } else {
            if ($gambar !== '') {
                hapus_gambar_aman($conn, $gambar);
            }
            kamar_gagal_simpan($cek_video['message'], $id, $flashInput);
        }
    }

    if ($id > 0) {
        $gambar_lama = (string) ($_POST['gambar_lama'] ?? '');
        $video_lama = (string) ($_POST['video_lama'] ?? '');
        if ($nama_gambar === '') {
            $gambar = $gambar_lama;
        } else {
            safe_delete_room_image($conn, $gambar_lama, $id, $defaultSeeds);
        }
        $video = $videoBaru !== '' ? $videoBaru : ($video_lama !== '' ? $video_lama : null);

        $stmt = $conn->prepare("UPDATE kamar SET kost_id=?, kode_kamar=?, tipe_kamar=?, lantai=?, ukuran=?, harga_bulanan=?, fasilitas=?, status=?, gambar=?, video=? WHERE id=?");
        $stmt->bind_param("issisissssi", $kost_id, $kode_kamar, $tipe_kamar, $lantai, $ukuran, $harga_bulanan, $fasilitas, $status, $gambar, $video, $id);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok && $videoBaru !== '' && $video_lama !== '') {
            hapus_video_aman($conn, $video_lama);
        }

        // Jika kamar dipindah ke kost lain, kepemilikan penghuninya ikut disesuaikan.
        $ownerBaru = pemilik_kost($conn, $kost_id);
        if ($ok && $ownerBaru > 0) {
            $updOwner = $conn->prepare("UPDATE penghuni SET owner_id=? WHERE kamar_id=?");
            $updOwner->bind_param("ii", $ownerBaru, $id);
            $updOwner->execute();
            $updOwner->close();
        }
    } else {
        if ($gambar === '') {
            $gambar = 'kamar-standard.jpg';
        }
        $video = $videoBaru !== '' ? $videoBaru : null;
        $stmt = $conn->prepare("INSERT INTO kamar (kost_id, kode_kamar, tipe_kamar, lantai, ukuran, harga_bulanan, fasilitas, status, gambar, video) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issisissss", $kost_id, $kode_kamar, $tipe_kamar, $lantai, $ukuran, $harga_bulanan, $fasilitas, $status, $gambar, $video);
        $ok = $stmt->execute();
        $stmt->close();
    }

    $msg = $ok ? 'Data kamar berhasil disimpan.' : 'Gagal menyimpan data kamar.';
    echo "<script>alert('$msg'); document.location='admin.php?page=kamar';</script>";
    exit;
}

if (isset($_POST['hapus'])) {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $gambar = (string) ($_POST['gambar'] ?? '');

    if ($id > 0 && !boleh_kelola_kamar($conn, $id)) {
        echo "<script>alert('Anda tidak berhak menghapus kamar ini.'); document.location='admin.php?page=kamar';</script>";
        exit;
    }

    if ($id > 0) {
        $cekAktif = $conn->prepare("SELECT COUNT(*) AS cnt FROM penghuni WHERE kamar_id=? AND status_sewa='Aktif'");
        $cekAktif->bind_param("i", $id);
        $cekAktif->execute();
        $masihAda = (int) ($cekAktif->get_result()->fetch_assoc()['cnt'] ?? 0);
        $cekAktif->close();

        if ($masihAda > 0) {
            echo "<script>alert('Kamar tidak bisa dihapus karena masih ditempati penghuni aktif. Pindahkan atau keluarkan penghuni terlebih dahulu.'); document.location='admin.php?page=kamar';</script>";
            exit;
        }

        $stmtVid = $conn->prepare("SELECT video FROM kamar WHERE id=? LIMIT 1");
        $stmtVid->bind_param("i", $id);
        $stmtVid->execute();
        $videoHapus = (string) ($stmtVid->get_result()->fetch_row()[0] ?? '');
        $stmtVid->close();

        safe_delete_room_image($conn, $gambar, $id, $defaultSeeds);

        $stmt = $conn->prepare("DELETE FROM kamar WHERE id=?");
        $stmt->bind_param("i", $id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok && $videoHapus !== '') {
            hapus_video_aman($conn, $videoHapus);
        }

        $msg = $ok ? 'Data kamar berhasil dihapus.' : 'Gagal menghapus data kamar.';
        echo "<script>alert('$msg'); document.location='admin.php?page=kamar';</script>";
        exit;
    }
}

$keyword = trim((string) ($_GET['q'] ?? ''));
$filterStatus = (string) ($_GET['status'] ?? 'semua');
$filterKost = (int) ($_GET['kost'] ?? 0);
$kostOptions = kost_milik_user($conn);

$sql = "SELECT k.*, ko.nama_kost, ko.user_id AS pemilik_id, (SELECT COUNT(*) FROM kamar_properti kp WHERE kp.kamar_id = k.id) AS jml_properti, GROUP_CONCAT(CASE WHEN p.status_sewa = 'Aktif' THEN p.nama END SEPARATOR ', ') AS nama_penghuni
        FROM kamar k
        LEFT JOIN penghuni p ON p.kamar_id = k.id
        LEFT JOIN kost ko ON ko.id = k.kost_id
        WHERE " . scope_kamar('k');
$params = [];
$types = '';

if ($keyword !== '') {
    $sql .= " AND (k.kode_kamar LIKE ? OR k.tipe_kamar LIKE ? OR k.fasilitas LIKE ? OR ko.nama_kost LIKE ?)";
    $like = '%' . $keyword . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}
if ($filterKost > 0) {
    $sql .= " AND k.kost_id = ?";
    $params[] = $filterKost;
    $types .= 'i';
}
if (in_array($filterStatus, ['Tersedia', 'Terisi', 'Perbaikan'], true)) {
    $sql .= " AND k.status = ?";
    $params[] = $filterStatus;
    $types .= 's';
}
$sql .= " GROUP BY k.id, ko.nama_kost, ko.user_id ORDER BY ko.nama_kost ASC, k.kode_kamar ASC";

$stmtList = $conn->prepare($sql);
if ($types !== '') {
    $stmtList->bind_param($types, ...$params);
}
$stmtList->execute();
$kamars = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtList->close();

/** Pilihan <option> kost yang boleh dikelola user. */
function opsi_kost_html(array $kostOptions, int $selected = 0): string
{
    $html = '';
    foreach ($kostOptions as $ko) {
        $sel = ((int) $ko['id'] === $selected) ? ' selected' : '';
        $label = $ko['nama_kost'] . ' - ' . $ko['kota'];
        if (is_admin()) {
            $label .= ' (' . $ko['pemilik'] . ')';
        }
        $html .= '<option value="' . (int) $ko['id'] . '"' . $sel . '>' . esc($label) . '</option>';
    }
    return $html;
}
$kamarFlash = $_SESSION['kamar_form_flash'] ?? null;
unset($_SESSION['kamar_form_flash']);
$flashId = is_array($kamarFlash) ? (int) ($kamarFlash['id'] ?? -1) : -1;
$flashErr = is_array($kamarFlash) ? (string) ($kamarFlash['err'] ?? '') : '';
$flashData = is_array($kamarFlash) && is_array($kamarFlash['data'] ?? null) ? $kamarFlash['data'] : null;
?>

<div class="container px-0">
    <?php if (empty($kostOptions)): ?>
        <div class="kostku-static-card p-4 mb-3 d-flex flex-wrap align-items-center gap-3">
            <i class="bi bi-buildings fs-1 text-electric"></i>
            <div class="flex-grow-1">
                <div class="fw-bold">Belum ada usaha kost</div>
                <div class="small" style="color: var(--text-secondary);">Kamar harus terhubung ke sebuah kost. Tambahkan usaha kost terlebih dahulu.</div>
            </div>
            <a href="admin.php?page=kost" class="btn btn-kostku-primary">Tambah Kost</a>
        </div>
    <?php endif; ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <?php if (!empty($kostOptions)): ?>
        <button
            type="button"
            class="btn btn-kostku-primary"
            data-bs-toggle="modal"
            data-bs-target="#modalTambahKamar"
        >
            <i class="bi bi-plus-lg me-1"></i> Tambah Kamar
        </button>
        <?php else: ?>
        <span></span>
        <?php endif; ?>

        <form method="get" action="admin.php" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="page" value="kamar" />
            <input
                type="text"
                name="q"
                class="form-control form-control-sm kostku-input"
                style="width: 220px;"
                placeholder="Cari kode / tipe / fasilitas..."
                value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>"
            />
            <?php if (count($kostOptions) > 1): ?>
                <select name="kost" class="form-select form-select-sm kostku-input" style="min-width: 165px; width: auto;">
                    <option value="0">Semua Kost</option>
                    <?= opsi_kost_html($kostOptions, $filterKost) ?>
                </select>
            <?php endif; ?>
            <select name="status" class="form-select form-select-sm kostku-input" style="min-width: 165px; width: auto;">
                <option value="semua" <?= $filterStatus === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                <option value="Tersedia" <?= $filterStatus === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                <option value="Terisi" <?= $filterStatus === 'Terisi' ? 'selected' : '' ?>>Terisi</option>
                <option value="Perbaikan" <?= $filterStatus === 'Perbaikan' ? 'selected' : '' ?>>Perbaikan</option>
            </select>
            <button type="submit" class="btn btn-sm btn-kostku-ghost">Filter</button>
            <?php if ($keyword !== '' || $filterStatus !== 'semua' || $filterKost > 0): ?>
                <a href="admin.php?page=kamar" class="btn btn-sm btn-kostku-ghost">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="kostku-table-card">
        <div class="table-responsive">
            <table class="table kostku-table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Foto</th>
                        <th>Kode</th>
                        <th>Tipe &amp; Ukuran</th>
                        <th>Harga / Bulan</th>
                        <th style="min-width: 220px;">Fasilitas</th>
                        <th>Status &amp; Penghuni</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($kamars)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4" style="color: var(--text-secondary);">Tidak ada data kamar ditemukan.</td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($kamars as $row): ?>
                            <?php
                            $id = (int) $row['id'];
                            $kode = htmlspecialchars((string) $row['kode_kamar'], ENT_QUOTES, 'UTF-8');
                            $tipe = htmlspecialchars((string) $row['tipe_kamar'], ENT_QUOTES, 'UTF-8');
                            $lantai = (int) $row['lantai'];
                            $ukuran = htmlspecialchars((string) $row['ukuran'], ENT_QUOTES, 'UTF-8');
                            $hargaRaw = (int) $row['harga_bulanan'];
                            $hargaFmt = number_format($hargaRaw, 0, ',', '.');
                            $fasilitas = htmlspecialchars((string) $row['fasilitas'], ENT_QUOTES, 'UTF-8');
                            $status = (string) $row['status'];
                            $gambar = basename((string) ($row['gambar'] ?? ''));
                            $penghuniAktif = htmlspecialchars((string) ($row['nama_penghuni'] ?? ''), ENT_QUOTES, 'UTF-8');
                            $pillClass = $status === 'Tersedia' ? 'status-tersedia' : ($status === 'Terisi' ? 'status-terisi' : 'status-perbaikan');
                            ?>
                            <tr>
                                <td class="mono-num"><?= $no++ ?></td>
                                <td>
                                    <?php if ($gambar !== '' && is_file(__DIR__ . '/img/' . $gambar)): ?>
                                        <img src="img/<?= htmlspecialchars($gambar, ENT_QUOTES, 'UTF-8') ?>" width="92" class="rounded-3 border" alt="<?= $kode ?>" />
                                    <?php else: ?>
                                        <span class="small" style="color: var(--text-muted);">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge text-bg-primary mono-num fs-6 px-2 py-1"><?= $kode ?></span></td>
                                <td>
                                    <div class="fw-bold"><?= $tipe ?></div>
                                    <small class="mono-num" style="color: var(--text-muted);">Lt. <?= $lantai ?> &bull; <?= $ukuran ?></small>
                                    <?php if (!empty($row['nama_kost'])): ?>
                                        <div class="small" style="color: var(--text-secondary);"><i class="bi bi-building text-electric"></i> <?= esc($row['nama_kost']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold text-electric mono-num text-nowrap">Rp <?= $hargaFmt ?></td>
                                <td class="small" style="color: var(--text-secondary);"><?= $fasilitas ?></td>
                                <td>
                                    <span class="status-pill <?= $pillClass ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if ($penghuniAktif !== ''): ?>
                                        <div class="small mt-1" style="color: var(--text-secondary);">
                                            <i class="bi bi-person-fill text-electric"></i> <?= $penghuniAktif ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <td class="text-nowrap">
                                <?php if (is_admin() || (int) $row['pemilik_id'] === current_uid()): ?>
                                <a href="admin.php?page=properti&amp;kamar=<?= $id ?>" class="btn btn-sm btn-primary" title="Properti Kamar">
                                    <i class="bi bi-box-seam"></i> <span class="mono-num"><?= (int) $row['jml_properti'] ?></span>
                                </a>
                                <?php endif; ?>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-success"
                                    title="Edit Kamar"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditKamar<?= $id ?>"
                                >
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-danger"
                                    title="Hapus Kamar"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalHapusKamar<?= $id ?>"
                                >
                                    <i class="bi bi-trash"></i>
                                </button>

                                <!-- Modal Edit Kamar -->
                                <div class="modal fade" id="modalEditKamar<?= $id ?>" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-lg">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Edit Kamar <?= $kode ?></h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <form method="post" action="" enctype="multipart/form-data">
                                                <?php
                                                $ed = ($flashId === $id && $flashData !== null) ? $flashData : [];
                                                $edKostId = (int) ($ed['kost_id'] ?? $row['kost_id']);
                                                $edKode = htmlspecialchars((string) ($ed['kode_kamar'] ?? $row['kode_kamar']), ENT_QUOTES, 'UTF-8');
                                                $edTipe = htmlspecialchars((string) ($ed['tipe_kamar'] ?? $row['tipe_kamar']), ENT_QUOTES, 'UTF-8');
                                                $edLantai = (int) ($ed['lantai'] ?? $row['lantai']);
                                                $edUkuran = htmlspecialchars((string) ($ed['ukuran'] ?? $row['ukuran']), ENT_QUOTES, 'UTF-8');
                                                $edHarga = (int) ($ed['harga_bulanan'] ?? $row['harga_bulanan']);
                                                $edStatus = (string) ($ed['status'] ?? $row['status']);
                                                $edFasilitas = htmlspecialchars((string) ($ed['fasilitas'] ?? $row['fasilitas']), ENT_QUOTES, 'UTF-8');
                                                ?>
                                                <div class="modal-body text-wrap">
                                                    <?php if ($flashErr !== '' && $flashId === $id): ?>
                                                        <div class="alert alert-danger py-2 small"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></div>
                                                    <?php endif; ?>
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $id ?>" />
                                                    <input type="hidden" name="gambar_lama" value="<?= htmlspecialchars($gambar, ENT_QUOTES, 'UTF-8') ?>" />
                                                    <input type="hidden" name="video_lama" value="<?= htmlspecialchars((string) ($row['video'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
                                                    <div class="row g-3">
                                                        <div class="col-12">
                                                            <label class="form-label">Kost</label>
                                                            <select class="form-select" name="kost_id" required>
                                                                <?= opsi_kost_html($kostOptions, $edKostId) ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label">Kode Kamar</label>
                                                            <input type="text" class="form-control" name="kode_kamar" minlength="2" maxlength="20" value="<?= $edKode ?>" required />
                                                            <div class="invalid-feedback" data-min-msg>Minimal 2 karakter.</div>
                                                        </div>
                                                        <div class="col-md-8">
                                                            <label class="form-label">Tipe Kamar</label>
                                                            <input type="text" class="form-control" name="tipe_kamar" minlength="3" maxlength="80" value="<?= $edTipe ?>" required />
                                                            <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <label class="form-label">Lantai</label>
                                                            <input type="number" min="1" max="20" class="form-control" name="lantai" value="<?= $edLantai ?>" required />
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label">Ukuran</label>
                                                            <input type="text" class="form-control" name="ukuran" minlength="3" maxlength="30" value="<?= $edUkuran ?>" required />
                                                            <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
                                                        </div>
                                                        <div class="col-md-5">
                                                            <label class="form-label">Harga Bulanan (Rp)</label>
                                                            <input type="number" min="100000" step="50000" class="form-control" name="harga_bulanan" value="<?= $edHarga ?>" required />
                                                            <div class="invalid-feedback" data-num-msg>Minimal Rp 100.000.</div>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Status Kamar</label>
                                                            <select class="form-select" name="status" required>
                                                                <option value="Tersedia" <?= $edStatus === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                                                <option value="Terisi" <?= $edStatus === 'Terisi' ? 'selected' : '' ?>>Terisi</option>
                                                                <option value="Perbaikan" <?= $edStatus === 'Perbaikan' ? 'selected' : '' ?>>Perbaikan</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Ganti Foto Kamar (Opsional)</label>
                                                            <input type="file" class="form-control" name="gambar" accept="image/*" />
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label">Ganti Video Kamar (Opsional)</label>
                                                            <input type="file" class="form-control" name="video" accept="video/mp4,video/webm,video/quicktime" />
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label">Fasilitas</label>
                                                            <textarea class="form-control" name="fasilitas" rows="3" minlength="3" required><?= $edFasilitas ?></textarea>
                                                            <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" name="simpan" class="btn btn-primary">Simpan Perubahan</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>

                                <!-- Modal Hapus Kamar -->
                                <div class="modal fade" id="modalHapusKamar<?= $id ?>" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Konfirmasi Hapus Kamar</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <form method="post" action="">
                                                <div class="modal-body text-wrap">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $id ?>" />
                                                    <input type="hidden" name="gambar" value="<?= htmlspecialchars($gambar, ENT_QUOTES, 'UTF-8') ?>" />
                                                    Yakin akan menghapus kamar <strong><?= $kode ?> (<?= $tipe ?>)</strong>?
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" name="hapus" class="btn btn-danger">Hapus</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah Kamar -->
    <div class="modal fade" id="modalTambahKamar" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Kamar Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="" enctype="multipart/form-data">
                    <?php
                    $tk = ($flashId === 0 && $flashData !== null) ? $flashData : [];
                    $tkKostId = (int) ($tk['kost_id'] ?? ($filterKost > 0 ? $filterKost : ($kostOptions[0]['id'] ?? 0)));
                    $tkKode = htmlspecialchars((string) ($tk['kode_kamar'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $tkTipe = htmlspecialchars((string) ($tk['tipe_kamar'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $tkLantai = (int) ($tk['lantai'] ?? 1);
                    $tkUkuran = htmlspecialchars((string) ($tk['ukuran'] ?? '3.5 x 4 m'), ENT_QUOTES, 'UTF-8');
                    $tkHarga = isset($tk['harga_bulanan']) && (int) $tk['harga_bulanan'] > 0 ? (string) (int) $tk['harga_bulanan'] : '';
                    $tkStatus = (string) ($tk['status'] ?? 'Tersedia');
                    $tkFasilitas = htmlspecialchars((string) ($tk['fasilitas'] ?? ''), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="modal-body">
                        <?php if ($flashErr !== '' && $flashId === 0): ?>
                            <div class="alert alert-danger py-2 small"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Kost</label>
                                <select class="form-select" name="kost_id" required>
                                    <?= opsi_kost_html($kostOptions, $tkKostId) ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Kode Kamar</label>
                                <input type="text" class="form-control" name="kode_kamar" minlength="2" maxlength="20" value="<?= $tkKode ?>" placeholder="Contoh: K-302" required />
                                <div class="invalid-feedback" data-min-msg>Minimal 2 karakter.</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Tipe Kamar</label>
                                <input type="text" class="form-control" name="tipe_kamar" minlength="3" maxlength="80" value="<?= $tkTipe ?>" placeholder="Contoh: Exclusive KM Dalam" required />
                                <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Lantai</label>
                                <input type="number" min="1" max="20" class="form-control" name="lantai" value="<?= $tkLantai ?>" required />
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Ukuran</label>
                                <input type="text" class="form-control" name="ukuran" minlength="3" maxlength="30" value="<?= $tkUkuran ?>" required />
                                <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Harga Bulanan (Rp)</label>
                                <input type="number" min="100000" step="50000" class="form-control" name="harga_bulanan" value="<?= $tkHarga ?>" placeholder="1250000" required />
                                <div class="invalid-feedback" data-num-msg>Minimal Rp 100.000.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status Awal</label>
                                <select class="form-select" name="status" required>
                                    <option value="Tersedia" <?= $tkStatus === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                    <option value="Terisi" <?= $tkStatus === 'Terisi' ? 'selected' : '' ?>>Terisi</option>
                                    <option value="Perbaikan" <?= $tkStatus === 'Perbaikan' ? 'selected' : '' ?>>Perbaikan</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Foto Kamar (Opsional)</label>
                                <input type="file" class="form-control" name="gambar" accept="image/*" />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Video Kamar (Opsional)</label>
                                <input type="file" class="form-control" name="video" accept="video/mp4,video/webm,video/quicktime" />
                            </div>
                            <div class="col-12">
                                <label class="form-label">Fasilitas</label>
                                <textarea class="form-control" name="fasilitas" rows="3" minlength="3" placeholder="AC, Kasur Springbed, Lemari, WiFi, KM Dalam..." required><?= $tkFasilitas ?></textarea>
                                <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="simpan" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php if ($flashErr !== '' && $flashId >= 0): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var targetId = <?= $flashId === 0 ? "'modalTambahKamar'" : "'modalEditKamar" . $flashId . "'" ?>;
                var el = document.getElementById(targetId);
                if (el && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(el).show();
                }
            });
        </script>
    <?php endif; ?>
</div>