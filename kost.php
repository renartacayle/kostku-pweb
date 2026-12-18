<?php
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

include_once "upload_foto.php";

$isAdmin = is_admin();
$uid = current_uid();

// Daftar akun untuk pilihan pemilik (khusus admin).
$daftarPemilik = [];
if ($isAdmin) {
    $daftarPemilik = $conn->query("SELECT id, username, nama_lengkap, role FROM user ORDER BY nama_lengkap ASC")->fetch_all(MYSQLI_ASSOC);
}

/**
 * Validasi & ambil input form kost. Mengembalikan [data, pesanError].
 */
function ambil_input_kost(): array
{
    $d = [
        'nama_kost' => trim((string) ($_POST['nama_kost'] ?? '')),
        'tipe_kost' => (string) ($_POST['tipe_kost'] ?? 'Campur'),
        'kota' => trim((string) ($_POST['kota'] ?? '')),
        'alamat' => trim((string) ($_POST['alamat'] ?? '')),
        'deskripsi' => trim((string) ($_POST['deskripsi'] ?? '')),
        'fasilitas_umum' => trim((string) ($_POST['fasilitas_umum'] ?? '')),
        'peraturan' => trim((string) ($_POST['peraturan'] ?? '')),
        'no_wa' => '',
    ];
    $waInput = trim((string) ($_POST['no_wa'] ?? ''));

    if (mb_strlen($d['nama_kost']) < 3 || mb_strlen($d['nama_kost']) > 120) {
        return [$d, 'Nama kost harus 3-120 karakter.'];
    }
    if (!in_array($d['tipe_kost'], TIPE_KOST, true)) {
        return [$d, 'Tipe kost harus Putra, Putri, atau Campur.'];
    }
    if (mb_strlen($d['kota']) < 2 || mb_strlen($d['kota']) > 80) {
        return [$d, 'Kota wajib diisi (2-80 karakter).'];
    }
    if (mb_strlen($d['alamat']) < 5 || mb_strlen($d['alamat']) > 255) {
        return [$d, 'Alamat wajib diisi (5-255 karakter).'];
    }
    if (mb_strlen($d['deskripsi']) > 2000 || mb_strlen($d['fasilitas_umum']) > 1000 || mb_strlen($d['peraturan']) > 1500) {
        return [$d, 'Deskripsi, fasilitas umum, atau peraturan terlalu panjang.'];
    }
    if ($waInput !== '') {
        $wa = normalize_wa($waInput);
        if ($wa === '') {
            return [$d, 'Nomor WhatsApp tidak valid. Contoh: 081234567890.'];
        }
        $d['no_wa'] = $wa;
    }
    return [$d, ''];
}

function kost_gagal_simpan(string $err, int $id, array $d, int $ownerId, string $waInput): void
{
    $d['user_id'] = $ownerId;
    $d['no_wa'] = $waInput;
    $_SESSION['kost_form_flash'] = [
        'err' => $err,
        'id' => $id,
        'data' => $d,
    ];
    if (!headers_sent()) {
        header('Location: admin.php?page=kost&mode=kelola');
    } else {
        echo '<script>document.location="admin.php?page=kost&mode=kelola";</script>';
    }
    exit;
}

if (isset($_POST['simpan_kost'])) {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $waInput = trim((string) ($_POST['no_wa'] ?? ''));
    [$d, $err] = ambil_input_kost();

    // Pemilik kost: admin boleh memilih, pengisi selalu dirinya sendiri.
    $ownerId = $uid;
    if ($isAdmin) {
        $ownerId = (int) ($_POST['owner_id'] ?? $uid);
    }

    if ($err !== '') {
        kost_gagal_simpan($err, $id, $d, $ownerId, $waInput);
    }

    if ($isAdmin) {
        $cekOwner = $conn->prepare("SELECT id FROM user WHERE id = ? LIMIT 1");
        $cekOwner->bind_param('i', $ownerId);
        $cekOwner->execute();
        $adaOwner = $cekOwner->get_result()->fetch_assoc();
        $cekOwner->close();
        if ($adaOwner === null) {
            kost_gagal_simpan('Pemilik kost tidak ditemukan.', $id, $d, $ownerId, $waInput);
        }
    }

    $gambarBaru = '';
    $namaGambar = (string) ($_FILES['gambar']['name'] ?? '');
    if ($namaGambar !== '') {
        $hasilUpload = upload_foto($_FILES['gambar']);
        if (!$hasilUpload['status']) {
            kost_gagal_simpan($hasilUpload['message'], $id, $d, $ownerId, $waInput);
        }
        $gambarBaru = $hasilUpload['message'];
    }

    $videoBaru = '';
    $namaVideo = (string) ($_FILES['video']['name'] ?? '');
    if ($namaVideo !== '') {
        $hasilVideo = upload_video($_FILES['video']);
        if (!$hasilVideo['status']) {
            if ($gambarBaru !== '') {
                hapus_gambar_aman($conn, $gambarBaru);
            }
            kost_gagal_simpan($hasilVideo['message'], $id, $d, $ownerId, $waInput);
        }
        $videoBaru = $hasilVideo['message'];
    }

    $conn->begin_transaction();
    try {
        if ($id > 0) {
            if (!boleh_kelola_kost($conn, $id)) {
                $conn->rollback();
                if ($gambarBaru !== '') {
                    hapus_gambar_aman($conn, $gambarBaru);
                }
                if ($videoBaru !== '') {
                    hapus_video_aman($conn, $videoBaru);
                }
                js_alert_redirect('Anda tidak berhak mengubah kost ini.', 'admin.php?page=kost&mode=kelola');
            }

            $stmtOld = $conn->prepare("SELECT gambar, video, user_id FROM kost WHERE id = ? LIMIT 1");
            $stmtOld->bind_param('i', $id);
            $stmtOld->execute();
            $old = $stmtOld->get_result()->fetch_assoc();
            $stmtOld->close();
            $gambarLama = (string) ($old['gambar'] ?? '');
            $videoLama = (string) ($old['video'] ?? '');
            $ownerLama = (int) ($old['user_id'] ?? 0);
            $gambar = $gambarBaru !== '' ? $gambarBaru : $gambarLama;
            $video = $videoBaru !== '' ? $videoBaru : ($videoLama !== '' ? $videoLama : null);

            $stmt = $conn->prepare("UPDATE kost SET user_id=?, nama_kost=?, tipe_kost=?, kota=?, alamat=?, deskripsi=?, fasilitas_umum=?, peraturan=?, no_wa=?, gambar=?, video=? WHERE id=?");
            $stmt->bind_param('issssssssssi', $ownerId, $d['nama_kost'], $d['tipe_kost'], $d['kota'], $d['alamat'], $d['deskripsi'], $d['fasilitas_umum'], $d['peraturan'], $d['no_wa'], $gambar, $video, $id);
            $stmt->execute();
            $stmt->close();

            if ($ownerId !== $ownerLama) {
                $u1 = $conn->prepare("UPDATE penghuni p JOIN kamar k ON k.id = p.kamar_id SET p.owner_id = ? WHERE k.kost_id = ?");
                $u1->bind_param('ii', $ownerId, $id);
                $u1->execute();
                $u1->close();
            }
        } else {
            $gambar = $gambarBaru !== '' ? $gambarBaru : null;
            $video = $videoBaru !== '' ? $videoBaru : null;
            $gambarLama = '';
            $videoLama = '';
            $stmt = $conn->prepare("INSERT INTO kost (user_id, nama_kost, tipe_kost, kota, alamat, deskripsi, fasilitas_umum, peraturan, no_wa, gambar, video) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('issssssssss', $ownerId, $d['nama_kost'], $d['tipe_kost'], $d['kota'], $d['alamat'], $d['deskripsi'], $d['fasilitas_umum'], $d['peraturan'], $d['no_wa'], $gambar, $video);
            $stmt->execute();
            $stmt->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        if ($gambarBaru !== '') {
            hapus_gambar_aman($conn, $gambarBaru);
        }
        if ($videoBaru !== '') {
            hapus_video_aman($conn, $videoBaru);
        }
        js_alert_redirect('Gagal menyimpan data kost.', 'admin.php?page=kost&mode=kelola');
    }

    if ($gambarBaru !== '' && $gambarLama !== '') {
        hapus_gambar_aman($conn, $gambarLama);
    }
    if ($videoBaru !== '' && $videoLama !== '') {
        hapus_video_aman($conn, $videoLama);
    }

    $pesan = $id > 0 ? 'Data kost berhasil diperbarui.' : (is_admin() ? 'Kost berhasil ditambahkan. Sekarang tambahkan kamar-kamarnya di menu Kelola Kamar.' : 'Usaha kost berhasil ditambahkan.');
    js_alert_redirect($pesan, $id > 0 || !is_admin() ? 'admin.php?page=kost&mode=kelola' : 'admin.php?page=kamar');
}

if (isset($_POST['hapus_kost'])) {
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    if (!boleh_kelola_kost($conn, $id)) {
        js_alert_redirect('Anda tidak berhak menghapus kost ini.', 'admin.php?page=kost&mode=kelola');
    }

    $stmtCek = $conn->prepare("SELECT COUNT(*) FROM penghuni p JOIN kamar k ON k.id = p.kamar_id WHERE k.kost_id = ? AND p.status_sewa = 'Aktif'");
    $stmtCek->bind_param('i', $id);
    $stmtCek->execute();
    $penghuniAktif = (int) ($stmtCek->get_result()->fetch_row()[0] ?? 0);
    $stmtCek->close();
    if ($penghuniAktif > 0) {
        js_alert_redirect('Kost tidak bisa dihapus karena masih ada penghuni aktif. Keluarkan atau pindahkan penghuni terlebih dahulu.', 'admin.php?page=kost&mode=kelola');
    }

    $stmtCek = $conn->prepare("SELECT COUNT(*) FROM pesanan WHERE kost_id = ? AND status IN ('Menunggu','Diproses')");
    $stmtCek->bind_param('i', $id);
    $stmtCek->execute();
    $pesananAktif = (int) ($stmtCek->get_result()->fetch_row()[0] ?? 0);
    $stmtCek->close();
    if ($pesananAktif > 0) {
        js_alert_redirect('Kost tidak bisa dihapus karena masih ada pesanan yang belum selesai.', 'admin.php?page=kost&mode=kelola');
    }

    $files = [];
    $videos = [];
    $conn->begin_transaction();
    try {
        foreach ([
            ["SELECT gambar, video FROM kost WHERE id = ?", 'kost'],
            ["SELECT gambar, video FROM kamar WHERE kost_id = ?", 'kamar'],
            ["SELECT gambar, NULL AS video FROM barang WHERE kost_id = ?", 'barang'],
        ] as $q) {
            $s = $conn->prepare($q[0]);
            $s->bind_param('i', $id);
            $s->execute();
            foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
                if (!empty($r['gambar'])) {
                    $files[] = (string) $r['gambar'];
                }
                if (!empty($r['video'])) {
                    $videos[] = (string) $r['video'];
                }
            }
            $s->close();
        }

        $d1 = $conn->prepare("DELETE FROM kamar WHERE kost_id = ?");
        $d1->bind_param('i', $id);
        $d1->execute();
        $d1->close();

        $d2 = $conn->prepare("DELETE FROM kost WHERE id = ?");
        $d2->bind_param('i', $id);
        $d2->execute();
        $d2->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        js_alert_redirect('Gagal menghapus kost.', 'admin.php?page=kost&mode=kelola');
    }

    foreach (array_unique($files) as $f) {
        hapus_gambar_aman($conn, $f);
    }
    foreach (array_unique($videos) as $v) {
        hapus_video_aman($conn, $v);
    }
    js_alert_redirect('Kost beserta kamar dan katalog barangnya berhasil dihapus.', 'admin.php?page=kost&mode=kelola');
}

$keyword = trim((string) ($_GET['q'] ?? ''));
$filterTipe = (string) ($_GET['tipe'] ?? 'semua');

$sql = "SELECT ko.*, u.username, u.nama_lengkap AS pemilik,
               (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id) AS total_kamar,
               (SELECT COUNT(*) FROM kamar k WHERE k.kost_id = ko.id AND k.status = 'Tersedia') AS kamar_tersedia
        FROM kost ko
        JOIN user u ON u.id = ko.user_id
        WHERE " . scope_kost('ko');
$params = [];
$types = '';
if ($keyword !== '') {
    $sql .= " AND (ko.nama_kost LIKE ? OR ko.kota LIKE ? OR ko.alamat LIKE ?)";
    $like = '%' . $keyword . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}
if (in_array($filterTipe, TIPE_KOST, true)) {
    $sql .= " AND ko.tipe_kost = ?";
    $params[] = $filterTipe;
    $types .= 's';
}
$sql .= " ORDER BY ko.nama_kost ASC";

$stmtList = $conn->prepare($sql);
if ($types !== '') {
    $stmtList->bind_param($types, ...$params);
}
$stmtList->execute();
$kosts = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtList->close();

$totalKostSaya = (int) $conn->query("SELECT COUNT(*) FROM kost ko WHERE " . scope_kost('ko'))->fetch_row()[0];

/** Render field form kost (dipakai modal tambah & edit). */
function form_kost_fields(?array $k, bool $isAdmin, array $daftarPemilik, int $uid): void
{
    $v = static fn(string $key, string $default = ''): string => esc($k[$key] ?? $default);
    $tipe = (string) ($k['tipe_kost'] ?? 'Campur');
    ?>
    <div class="row g-3">
        <?php if ($isAdmin): ?>
            <div class="col-12">
                <label class="form-label">Pemilik Kost</label>
                <select class="form-select" name="owner_id" required>
                    <?php foreach ($daftarPemilik as $p): ?>
                        <?php $sel = ((int) $p['id'] === (int) ($k['user_id'] ?? $uid)) ? 'selected' : ''; ?>
                        <option value="<?= (int) $p['id'] ?>" <?= $sel ?>><?= esc($p['nama_lengkap']) ?> (<?= esc($p['username']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-8">
            <label class="form-label">Nama Kost</label>
            <input type="text" class="form-control" name="nama_kost" minlength="3" maxlength="120" value="<?= $v('nama_kost') ?>" placeholder="Contoh: Kost Melati Putri" required />
            <div class="invalid-feedback" data-min-msg>Minimal 3 karakter.</div>
        </div>
        <div class="col-md-4">
            <label class="form-label">Tipe Kost</label>
            <select class="form-select" name="tipe_kost" required>
                <?php foreach (TIPE_KOST as $t): ?>
                    <option value="<?= esc($t) ?>" <?= $tipe === $t ? 'selected' : '' ?>><?= esc($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Kota</label>
            <input type="text" class="form-control" name="kota" minlength="2" maxlength="80" value="<?= $v('kota', 'Semarang') ?>" required />
            <div class="invalid-feedback" data-min-msg>Minimal 2 karakter.</div>
        </div>
        <div class="col-md-8">
            <label class="form-label">Alamat Lengkap</label>
            <input type="text" class="form-control" name="alamat" minlength="5" maxlength="255" value="<?= $v('alamat') ?>" placeholder="Jl. ..., Kecamatan ..." required />
            <div class="invalid-feedback" data-min-msg>Minimal 5 karakter.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label">No. HP Pemilik</label>
            <input type="text" class="form-control" name="no_wa" maxlength="20" value="<?= $v('no_wa') ?>" placeholder="081234567890" />
        </div>
        <div class="col-md-6">
            <label class="form-label">Foto Utama Kost (Opsional)</label>
            <input type="file" class="form-control" name="gambar" accept="image/*" />
            <small class="text-secondary">JPG/PNG/WebP, maksimal 2 MB.</small>
        </div>
        <div class="col-md-6">
            <label class="form-label">Video Tur Kost (Opsional)</label>
            <input type="file" class="form-control" name="video" accept="video/mp4,video/webm,video/quicktime" />
            <small class="text-secondary">MP4/WebM/MOV, maksimal 25 MB.</small>
        </div>
        <div class="col-12">
            <label class="form-label">Deskripsi</label>
            <textarea class="form-control" name="deskripsi" rows="3" maxlength="2000" placeholder="Ceritakan lokasi, suasana, dan keunggulan kost Anda..."><?= $v('deskripsi') ?></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label">Fasilitas Umum</label>
            <textarea class="form-control" name="fasilitas_umum" rows="3" maxlength="1000" placeholder="WiFi, Parkir Motor, Dapur Bersama, CCTV..."><?= $v('fasilitas_umum') ?></textarea>
            <small class="text-secondary">Pisahkan dengan koma.</small>
        </div>
        <div class="col-md-6">
            <label class="form-label">Peraturan Kost</label>
            <textarea class="form-control" name="peraturan" rows="3" maxlength="1500" placeholder="Satu peraturan per baris"><?= $v('peraturan') ?></textarea>
            <small class="text-secondary">Satu peraturan per baris.</small>
        </div>
    </div>
    <?php
}

$kostFlash = $_SESSION['kost_form_flash'] ?? null;
unset($_SESSION['kost_form_flash']);
$flashId = is_array($kostFlash) ? (int) ($kostFlash['id'] ?? -1) : -1;
$flashErr = is_array($kostFlash) ? (string) ($kostFlash['err'] ?? '') : '';
$flashData = is_array($kostFlash) && is_array($kostFlash['data'] ?? null) ? $kostFlash['data'] : null;
?>

<div class="container px-0">
    <?php if (!$isAdmin && $totalKostSaya === 0): ?>
        <div class="kostku-static-card p-4 mb-4 d-flex flex-wrap align-items-center gap-3">
            <span class="badge text-bg-primary p-3 rounded-3"><i class="bi bi-buildings fs-3"></i></span>
            <div class="flex-grow-1">
                <h5 class="fw-bold mb-1">Selamat datang, <?= esc($_SESSION['nama_lengkap'] ?? $_SESSION['username']) ?>!</h5>
                <p class="mb-0 small" style="color: var(--text-secondary);">
                    Belum ada usaha kost yang terhubung ke akun Anda. Klik tombol <strong>Tambah Kost</strong> di bawah untuk mendaftarkan kost Anda sendiri.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <button type="button" class="btn btn-kostku-primary" data-bs-toggle="modal" data-bs-target="#modalTambahKost">
            <i class="bi bi-plus-lg me-1"></i> Tambah Kost
        </button>

        <form method="get" action="admin.php" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="page" value="kost" />
            <input type="hidden" name="mode" value="kelola" />
            <input type="text" name="q" class="form-control form-control-sm kostku-input" style="width: 220px;" placeholder="Cari nama / kota / alamat..." value="<?= esc($keyword) ?>" />
            <select name="tipe" class="form-select form-select-sm kostku-input" style="min-width: 150px; width: auto;">
                <option value="semua" <?= $filterTipe === 'semua' ? 'selected' : '' ?>>Semua Tipe</option>
                <?php foreach (TIPE_KOST as $t): ?>
                    <option value="<?= esc($t) ?>" <?= $filterTipe === $t ? 'selected' : '' ?>><?= esc($t) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-kostku-ghost">Filter</button>
            <?php if ($keyword !== '' || $filterTipe !== 'semua'): ?>
                <a href="admin.php?page=kost&mode=kelola" class="btn btn-sm btn-kostku-ghost">Reset</a>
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
                        <th>Nama &amp; Tipe</th>
                        <th>Lokasi</th>
                        <th>Kamar</th>
                        <th>Kontak WA</th>
                        <?php if ($isAdmin): ?><th>Pemilik</th><?php endif; ?>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($kosts)): ?>
                        <tr>
                            <td colspan="<?= $isAdmin ? 8 : 7 ?>" class="text-center py-4" style="color: var(--text-secondary);">
                                Belum ada data kost<?= ($keyword !== '' || $filterTipe !== 'semua') ? ' yang cocok dengan filter' : '' ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($kosts as $row): ?>
                            <?php
                            $id = (int) $row['id'];
                            $img = gambar_url($row['gambar'] ?? null);
                            ?>
                            <tr>
                                <td class="mono-num"><?= $no++ ?></td>
                                <td>
                                    <?php if ($img !== null): ?>
                                        <img src="<?= esc($img) ?>" width="92" class="rounded-3 border" alt="<?= esc($row['nama_kost']) ?>" />
                                    <?php else: ?>
                                        <span class="small" style="color: var(--text-muted);">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-bold"><?= esc($row['nama_kost']) ?></div>
                                    <?= badge_tipe_kost((string) $row['tipe_kost']) ?>
                                </td>
                                <td class="small" style="color: var(--text-secondary); min-width: 200px;">
                                    <div class="fw-semibold" style="color: var(--text-primary);"><i class="bi bi-geo-alt-fill text-electric me-1"></i><?= esc($row['kota']) ?></div>
                                    <?= esc($row['alamat']) ?>
                                </td>
                                <td>
                                    <span class="status-pill status-tersedia mono-num"><?= (int) $row['kamar_tersedia'] ?> tersedia</span>
                                    <div class="small mt-1 mono-num" style="color: var(--text-muted);">dari <?= (int) $row['total_kamar'] ?> kamar</div>
                                </td>
                                <td class="mono-num small text-nowrap"><?= esc(format_wa_tampil($row['no_wa'])) ?></td>
                                <?php if ($isAdmin): ?>
                                    <td class="small">
                                        <div class="fw-semibold"><?= esc($row['pemilik']) ?></div>
                                        <span class="mono-num" style="color: var(--text-muted);"><?= esc($row['username']) ?></span>
                                    </td>
                                <?php endif; ?>
                                <td class="text-nowrap">
                                    <a href="kost_detail.php?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-kostku-ghost" title="Lihat Halaman Publik">
                                        <i class="bi bi-box-arrow-up-right"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-success" title="Edit Kost" data-bs-toggle="modal" data-bs-target="#modalEditKost<?= $id ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-danger" title="Hapus Kost" data-bs-toggle="modal" data-bs-target="#modalHapusKost<?= $id ?>">
                                        <i class="bi bi-trash"></i>
                                    </button>

                                    <!-- Modal Edit Kost -->
                                    <div class="modal fade" id="modalEditKost<?= $id ?>" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Edit Kost: <?= esc($row['nama_kost']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="post" action="" enctype="multipart/form-data">
                                                    <div class="modal-body text-wrap">
                                                        <?php if ($flashErr !== '' && $flashId === $id): ?>
                                                            <div class="alert alert-danger py-2 small"><?= esc($flashErr) ?></div>
                                                        <?php endif; ?>
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= $id ?>" />
                                                        <?php form_kost_fields($flashId === $id && $flashData !== null ? $flashData : $row, $isAdmin, $daftarPemilik, $uid); ?>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" name="simpan_kost" class="btn btn-primary">Simpan Perubahan</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Modal Hapus Kost -->
                                    <div class="modal fade" id="modalHapusKost<?= $id ?>" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Konfirmasi Hapus Kost</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="post" action="">
                                                    <div class="modal-body text-wrap">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= $id ?>" />
                                                        Yakin akan menghapus kost <strong><?= esc($row['nama_kost']) ?></strong>?
                                                        <div class="text-secondary small mt-2">
                                                            Seluruh <strong><?= (int) $row['total_kamar'] ?> kamar</strong> dan katalog barang kost ini ikut terhapus.
                                                            Kost yang masih punya penghuni aktif atau pesanan berjalan tidak bisa dihapus.
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" name="hapus_kost" class="btn btn-danger">Hapus</button>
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

    <!-- Modal Tambah Kost -->
    <div class="modal fade" id="modalTambahKost" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Usaha Kost</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="" enctype="multipart/form-data">
                    <div class="modal-body">
                        <?php if ($flashErr !== '' && $flashId === 0): ?>
                            <div class="alert alert-danger py-2 small"><?= esc($flashErr) ?></div>
                        <?php endif; ?>
                        <?= csrf_field() ?>
                        <?php form_kost_fields($flashId === 0 ? $flashData : null, $isAdmin, $daftarPemilik, $uid); ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="simpan_kost" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php if ($flashErr !== '' && $flashId >= 0): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var targetId = <?= $flashId === 0 ? "'modalTambahKost'" : "'modalEditKost" . $flashId . "'" ?>;
                var el = document.getElementById(targetId);
                if (el && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(el).show();
                }
            });
        </script>
    <?php endif; ?>
</div>