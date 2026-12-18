<?php
if (!isset($_SESSION['username'])) {
    header('Location: login.php'); exit;
}
// Data penghuni untuk pengelola (admin) dan pemilik kost (pengisi), bukan pencari.
if (is_pencari()) {
    header('Location: pemesanan_saya.php'); exit;
}
$uid = current_uid();
$isAdmin = is_admin();

function sync_kamar_status(mysqli $conn, ?int $kamarId): void
{
    if (!$kamarId) return;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM penghuni WHERE kamar_id=? AND status_sewa='Aktif'");
    $stmt->bind_param('i', $kamarId); $stmt->execute();
    $count = (int)($stmt->get_result()->fetch_row()[0] ?? 0); $stmt->close();
    $status = $count > 0 ? 'Terisi' : 'Tersedia';
    $stmt = $conn->prepare("UPDATE kamar SET status=? WHERE id=? AND (status <> 'Perbaikan' OR ?='Terisi')");
    $stmt->bind_param('sis', $status, $kamarId, $status); $stmt->execute(); $stmt->close();
}

if (isset($_POST['simpan'])) {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $nama = trim((string)($_POST['nama'] ?? ''));
    $noHp = trim((string)($_POST['no_hp'] ?? ''));
    $nik = trim((string)($_POST['nik'] ?? ''));
    $catatan = trim((string)($_POST['catatan'] ?? ''));
    $status = (string)($_POST['status_sewa'] ?? 'Aktif');
    if ($id <= 0 || $nama === '' || $noHp === '' || !in_array($status, ['Aktif','Keluar'], true)) {
        js_alert_redirect('Data edit tidak valid.', 'admin.php?page=penghuni');
    }
    $scopeEdit = $isAdmin ? '1=1' : "(ko.user_id = $uid OR p.owner_id = $uid)";
    $cek = $conn->prepare("SELECT p.id, p.kamar_id FROM penghuni p LEFT JOIN kamar k ON k.id=p.kamar_id LEFT JOIN kost ko ON ko.id=k.kost_id WHERE p.id=? AND $scopeEdit LIMIT 1");
    $cek->bind_param('i', $id); $cek->execute();
    $lama = $cek->get_result()->fetch_assoc(); $cek->close();
    if (!$lama) js_alert_redirect('Anda tidak berhak mengubah data penghuni ini.', 'admin.php?page=penghuni');

    $stmt = $conn->prepare('UPDATE penghuni SET nama=?, no_hp=?, nik=?, catatan=?, status_sewa=? WHERE id=?');
    $stmt->bind_param('sssssi', $nama, $noHp, $nik, $catatan, $status, $id);
    $stmt->execute(); $stmt->close();
    sync_kamar_status($conn, (int)$lama['kamar_id']);
    js_alert_redirect('Data penghuni berhasil diperbarui.', 'admin.php?page=penghuni');
}

$keyword = trim((string)($_GET['q'] ?? ''));
$filterStatus = (string)($_GET['status'] ?? 'semua');
$whereScope = $isAdmin ? '1=1' : '(ko.user_id = ? OR p.owner_id = ?)';
$sql = "SELECT p.*, k.kode_kamar, k.tipe_kamar, ko.nama_kost, pm.status AS status_pemesanan, pm.durasi_bulan, pm.tanggal_keluar, pm.status_penghuni, pm.total_harga, COALESCE(pb.jumlah_tagihan,0) AS jumlah_tagihan, COALESCE(pb.total_lunas,0) AS total_lunas, COALESCE(pb.total_belum,0) AS total_belum, pb.riwayat_bayar FROM penghuni p
        LEFT JOIN kamar k ON k.id=p.kamar_id LEFT JOIN kost ko ON ko.id=k.kost_id
        LEFT JOIN pemesanan pm ON pm.id=p.pemesanan_id
        LEFT JOIN (SELECT penghuni_id, COUNT(*) AS jumlah_tagihan, SUM(CASE WHEN status='Lunas' THEN nominal ELSE 0 END) AS total_lunas, SUM(CASE WHEN status='Belum Bayar' THEN nominal ELSE 0 END) AS total_belum, GROUP_CONCAT(CONCAT(periode, ': ', status, ' (', nominal, ')') ORDER BY periode SEPARATOR ' | ') AS riwayat_bayar FROM tagihan GROUP BY penghuni_id) pb ON pb.penghuni_id=p.id
        WHERE $whereScope";
$params = $isAdmin ? [] : [$uid, $uid]; $types = $isAdmin ? '' : 'ii';
if ($keyword !== '') {
    $sql .= ' AND (p.nama LIKE ? OR p.no_hp LIKE ? OR p.nik LIKE ? OR k.kode_kamar LIKE ?)';
    $like = '%' . $keyword . '%'; array_push($params, $like, $like, $like, $like); $types .= 'ssss';
}
if (in_array($filterStatus, ['Aktif','Keluar'], true)) {
    $sql .= ' AND p.status_sewa=?'; $params[] = $filterStatus; $types .= 's';
}
$sql .= " ORDER BY (p.status_sewa='Aktif') DESC, p.id DESC";
$stmt = $conn->prepare($sql); if ($types !== '') { $stmt->bind_param($types, ...$params); } $stmt->execute();
$penghunis = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
?>
<div class="container px-0">
    <div class="alert alert-info small mb-3"><i class="bi bi-info-circle me-1"></i> Data penghuni dibuat otomatis dari pemesanan yang telah dikonfirmasi. Penambahan dan penghapusan manual tidak tersedia.</div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <form method="get" action="admin.php" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="page" value="penghuni">
            <input type="text" name="q" class="form-control form-control-sm kostku-input" style="width:220px" placeholder="Cari nama / HP / NIK / kamar..." value="<?= esc($keyword) ?>">
            <select name="status" class="form-select form-select-sm kostku-input" style="min-width:165px;width:auto">
                <option value="semua" <?= $filterStatus==='semua'?'selected':'' ?>>Semua Status</option>
                <option value="Aktif" <?= $filterStatus==='Aktif'?'selected':'' ?>>Aktif</option>
                <option value="Keluar" <?= $filterStatus==='Keluar'?'selected':'' ?>>Keluar</option>
            </select>
            <button class="btn btn-sm btn-kostku-ghost" type="submit">Filter</button>
            <?php if ($keyword!=='' || $filterStatus!=='semua'): ?><a href="admin.php?page=penghuni" class="btn btn-sm btn-kostku-ghost">Reset</a><?php endif; ?>
        </form>
    </div>
    <div class="kostku-table-card"><div class="table-responsive">
        <table class="table kostku-table table-hover align-middle mb-0">
            <thead><tr><th>No</th><th>Nama Penghuni</th><th>Kontak &amp; NIK</th><th>Kamar / Kost</th><th>Pekerja / Mahasiswa</th><th>Tanggal Masuk / Keluar</th><th>Status Pemesanan</th><th>Status Kontrak</th><th>Riwayat Pembayaran</th><th>Catatan</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php if (!$penghunis): ?><tr><td colspan="11" class="text-center py-4" style="color:var(--text-secondary)">Belum ada penghuni. Data akan muncul setelah pemesanan dikonfirmasi.</td></tr>
            <?php else: $no=1; foreach ($penghunis as $p): $pid=(int)$p['id']; $aktif=$p['status_sewa']==='Aktif'; ?>
                <tr>
                    <td class="mono-num"><?= $no++ ?></td><td class="fw-bold"><?= esc($p['nama']) ?></td>
                    <td><div class="mono-num"><i class="bi bi-telephone me-1 text-electric"></i><?= esc($p['no_hp']) ?></div><?php if (!empty($p['nik'])): ?><small class="mono-num text-secondary">NIK: <?= esc($p['nik']) ?></small><?php endif; ?></td>
                    <td><span class="badge text-bg-primary mono-num"><?= esc($p['kode_kamar'] ?? '-') ?></span><div class="small mt-1 text-secondary"><?= esc($p['tipe_kamar'] ?? 'Kamar dihapus') ?> · <?= esc($p['nama_kost'] ?? '-') ?></div></td>
                    <td><?= esc($p['status_penghuni'] ?? '-') ?></td>
                    <td class="mono-num text-nowrap"><?= esc($p['tanggal_masuk']) ?><div class="small text-secondary">Keluar: <?php $keluar = new DateTime($p['tanggal_masuk']); if (!empty($p['durasi_bulan'])) $keluar->modify('+' . (int)$p['durasi_bulan'] . ' months'); echo esc($p['tanggal_keluar'] ?? ($p['status_sewa']==='Keluar' ? '-' : ($p['durasi_bulan'] ? $keluar->format('Y-m-d') : '-'))); ?></div></td>
                    <td><?= esc($p['status_pemesanan'] ?? '-') ?></td>
                    <td><span class="status-pill <?= $aktif?'status-tersedia':'status-terisi' ?>"><?= esc($p['status_sewa']) ?></span></td>
                    <td class="small"><div>Lunas: <?= esc(rupiah($p['total_lunas'])) ?></div><div>Belum: <?= esc(rupiah($p['total_belum'])) ?></div><div class="text-secondary"><?= esc($p['riwayat_bayar'] ?: 'Belum ada pembayaran') ?></div></td>
                    <td class="small text-secondary"><?= esc($p['catatan'] ?: '-') ?></td>
                    <td><button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#editPenghuni<?= $pid ?>" title="Edit data"><i class="bi bi-pencil"></i></button>
                        <div class="modal fade" id="editPenghuni<?= $pid ?>" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
                            <div class="modal-header"><h5 class="modal-title">Edit Data Penghuni</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <form method="post" action="admin.php?page=penghuni"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>">
                                <div class="row g-3">
                                    <div class="col-md-6"><label class="form-label">Nama Lengkap</label><input class="form-control" name="nama" maxlength="100" required value="<?= esc($p['nama']) ?>"></div>
                                    <div class="col-md-6"><label class="form-label">No. HP / WhatsApp</label><input class="form-control" name="no_hp" maxlength="25" required value="<?= esc($p['no_hp']) ?>"></div>
                                    <div class="col-md-6"><label class="form-label">NIK</label><input class="form-control" name="nik" maxlength="20" value="<?= esc($p['nik'] ?? '') ?>"></div>
                                    <div class="col-md-6"><label class="form-label">Status Sewa</label><select class="form-select" name="status_sewa"><option value="Aktif" <?= $aktif?'selected':'' ?>>Aktif</option><option value="Keluar" <?= !$aktif?'selected':'' ?>>Keluar (Akhiri Kontrak)</option></select></div>
                                    <div class="col-12"><label class="form-label">Catatan</label><textarea class="form-control" name="catatan" rows="2"><?= esc($p['catatan'] ?? '') ?></textarea></div>
                                </div>
                            </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" name="simpan" class="btn btn-kostku-primary">Simpan Perubahan</button></div></form>
                        </div></div></div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div></div>
</div>
