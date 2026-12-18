<?php
// Dashboard pemesanan kamar. Admin: semua kost. Pemilik: hanya pemesanan di kost miliknya.
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

const STATUS_PEMESANAN = ['Menunggu', 'Dikonfirmasi', 'Ditolak', 'Dibatalkan', 'Selesai'];

function pill_pemesanan(string $s): string
{
    $kelas = match ($s) {
        'Menunggu' => 'text-bg-warning',
        'Dikonfirmasi' => 'text-bg-primary',
        'Selesai' => 'text-bg-success',
        default => 'text-bg-secondary',
    };
    return '<span class="badge ' . $kelas . '">' . esc($s) . '</span>';
}

$scope = scope_kost('ko');

/** Ambil pemesanan hanya jika kost-nya boleh diakses user ini. */
function ambil_pemesanan(mysqli $conn, int $id, string $scope): ?array
{
    $stmt = $conn->prepare("SELECT pm.* FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id WHERE pm.id = ? AND $scope LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** Kamar dikembalikan ke Tersedia jika tidak ada penghuni aktif. */
function bebaskan_kamar(mysqli $conn, int $kamarId): void
{
    $stmt = $conn->prepare("UPDATE kamar SET status = 'Tersedia' WHERE id = ? AND status = 'Terisi'
        AND NOT EXISTS (SELECT 1 FROM penghuni p WHERE p.kamar_id = kamar.id AND p.status_sewa = 'Aktif')");
    $stmt->bind_param('i', $kamarId);
    $stmt->execute();
    $stmt->close();
}

$kembali = 'admin.php?page=pemesanan';

if (isset($_POST['ubah_status'])) {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $baru = (string) ($_POST['status'] ?? '');
    $pm = ambil_pemesanan($conn, $id, $scope);
    if ($pm === null || !in_array($baru, ['Dikonfirmasi', 'Ditolak', 'Dibatalkan', 'Selesai'], true)) {
        js_alert_redirect('Pemesanan tidak ditemukan atau bukan milik kost Anda.', $kembali);
    }
    $lama = (string) $pm['status'];
    $boleh = [
        'Menunggu' => ['Dikonfirmasi', 'Ditolak'],
        'Dikonfirmasi' => ['Selesai', 'Dibatalkan'],
    ];
    if (!in_array($baru, $boleh[$lama] ?? [], true)) {
        js_alert_redirect('Status "' . $lama . '" tidak bisa diubah menjadi "' . $baru . '".', $kembali);
    }
    $kamarId = (int) $pm['kamar_id'];
    $conn->begin_transaction();
    try {
        if ($baru === 'Dikonfirmasi') {
            $cek = $conn->prepare("SELECT status FROM kamar WHERE id = ? FOR UPDATE");
            $cek->bind_param('i', $kamarId); $cek->execute();
            $stKamar = (string)($cek->get_result()->fetch_row()[0] ?? ''); $cek->close();
            if ($stKamar !== 'Tersedia') {
                throw new RuntimeException('Kamar tidak lagi tersedia. Pemesanan tidak bisa dikonfirmasi.');
            }
            $pemilik = $conn->prepare('SELECT user_id FROM kost WHERE id=? LIMIT 1');
            $pemilik->bind_param('i', $pm['kost_id']); $pemilik->execute();
            $ownerId = (int)($pemilik->get_result()->fetch_row()[0] ?? 0); $pemilik->close();
            if ($ownerId <= 0) throw new RuntimeException('Pemilik kost tidak ditemukan.');

            // Buat data penghuni otomatis dan tautkan ke pemesanan (unik, anti-duplikasi).
            $cekPenghuni = $conn->prepare('SELECT id FROM penghuni WHERE pemesanan_id=? LIMIT 1');
            $cekPenghuni->bind_param('i', $id); $cekPenghuni->execute();
            $sudahAda = $cekPenghuni->get_result()->fetch_assoc(); $cekPenghuni->close();
            if (!$sudahAda) {
                $nama = (string)$pm['nama_pemesan'];
                $noHp = (string)$pm['no_hp'];
                $tanggalMasuk = (string)$pm['tanggal_masuk'];
                $tanggalKeluar = !empty($pm['tanggal_keluar']) ? (string)$pm['tanggal_keluar'] : null;
                $statusPenghuni = (string)($pm['status_penghuni'] ?? 'Pekerja');
                $catatan = (string)($pm['catatan'] ?? '');
                $ins = $conn->prepare("INSERT INTO penghuni (nama,no_hp,kamar_id,owner_id,pemesanan_id,tanggal_masuk,tanggal_keluar,status_penghuni,status_sewa,catatan) VALUES (?,?,?,?,?,?,?,?,'Aktif',?)");
                $ins->bind_param('ssiiissss', $nama, $noHp, $kamarId, $ownerId, $id, $tanggalMasuk, $tanggalKeluar, $statusPenghuni, $catatan);
                $ins->execute(); $ins->close();
            }
            $upRoom = $conn->prepare("UPDATE kamar SET status='Terisi' WHERE id=?");
            $upRoom->bind_param('i', $kamarId); $upRoom->execute(); $upRoom->close();
        } elseif ($lama === 'Dikonfirmasi') {
            // Saat pemesanan dibatalkan/ditutup, kontrak penghuni juga diakhiri.
            $keluar = $conn->prepare("UPDATE penghuni SET status_sewa='Keluar' WHERE pemesanan_id=?");
            $keluar->bind_param('i', $id); $keluar->execute(); $keluar->close();
            bebaskan_kamar($conn, $kamarId);
        }
        $stmt = $conn->prepare('UPDATE pemesanan SET status = ?, updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('si', $baru, $id); $stmt->execute(); $stmt->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        js_alert_redirect($e instanceof RuntimeException ? $e->getMessage() : 'Gagal memperbarui pemesanan dan data penghuni.', $kembali);
    }
    js_alert_redirect('Status pemesanan diubah menjadi ' . $baru . '.', $kembali);
}

if (isset($_POST['hapus_pemesanan'])) {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $pm = ambil_pemesanan($conn, $id, $scope);
    if ($pm === null || !in_array($pm['status'], ['Ditolak', 'Dibatalkan', 'Selesai'], true)) {
        js_alert_redirect('Hanya pemesanan berstatus Ditolak, Dibatalkan, atau Selesai yang bisa dihapus.', $kembali);
    }
    $stmt = $conn->prepare("DELETE FROM pemesanan WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    js_alert_redirect('Data pemesanan dihapus.', $kembali);
}

// ---- Statistik ----------------------------------------------------------------
$st = array_fill_keys(STATUS_PEMESANAN, 0);
$res = $conn->query("SELECT pm.status, COUNT(*) c FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id WHERE $scope GROUP BY pm.status");
foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
    $st[$r['status']] = (int) $r['c'];
}
$totalPesan = array_sum($st);
$rowP = $conn->query("SELECT COALESCE(SUM(pm.total_harga),0) FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id WHERE pm.status IN ('Dikonfirmasi','Selesai') AND $scope")->fetch_row();
$nilaiPesan = (int) $rowP[0];
$rowB = $conn->query("SELECT COUNT(*) FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id WHERE pm.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND $scope")->fetch_row();
$bulanIni = (int) $rowB[0];

$perKost = $conn->query("SELECT ko.id, ko.nama_kost,
        SUM(pm.status = 'Menunggu') AS menunggu, SUM(pm.status = 'Dikonfirmasi') AS konfirmasi, COUNT(pm.id) AS total
    FROM kost ko LEFT JOIN pemesanan pm ON pm.kost_id = ko.id
    WHERE $scope GROUP BY ko.id, ko.nama_kost ORDER BY ko.nama_kost")->fetch_all(MYSQLI_ASSOC);

// ---- Daftar + filter -------------------------------------------------------------
$fStatus = (string) ($_GET['status'] ?? 'semua');
$fKost = (int) ($_GET['kost'] ?? 0);
$fCari = trim((string) ($_GET['q'] ?? ''));

$sql = "SELECT pm.*, ko.nama_kost, k.kode_kamar, k.tipe_kamar
        FROM pemesanan pm JOIN kost ko ON ko.id = pm.kost_id JOIN kamar k ON k.id = pm.kamar_id
        WHERE $scope";
$params = [];
$types = '';
if (in_array($fStatus, STATUS_PEMESANAN, true)) {
    $sql .= " AND pm.status = ?";
    $params[] = $fStatus;
    $types .= 's';
}
if ($fKost > 0) {
    $sql .= " AND pm.kost_id = ?";
    $params[] = $fKost;
    $types .= 'i';
}
if ($fCari !== '') {
    $sql .= " AND (pm.nama_pemesan LIKE ? OR pm.no_hp LIKE ? OR k.kode_kamar LIKE ?)";
    $like = '%' . $fCari . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}
$sql .= " ORDER BY FIELD(pm.status,'Menunggu','Dikonfirmasi','Selesai','Ditolak','Dibatalkan'), pm.created_at DESC LIMIT 200";
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$daftar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function kartu_stat(string $label, string $nilai, string $ikon, string $warna = ''): void
{
    echo '<div class="col-6 col-lg-3"><div class="kostku-static-card p-3 h-100"><div class="d-flex justify-content-between align-items-start">'
        . '<div><div class="small fw-semibold" style="color: var(--text-secondary);">' . esc($label) . '</div>'
        . '<div class="fs-3 fw-bold mono-num ' . $warna . '">' . esc($nilai) . '</div></div>'
        . '<i class="bi ' . $ikon . ' fs-3 text-electric"></i></div></div></div>';
}
?>
<div class="container px-0">
    <div class="row g-3 mb-4">
        <?php
        kartu_stat('Menunggu Konfirmasi', (string) $st['Menunggu'], 'bi-hourglass-split', $st['Menunggu'] > 0 ? 'text-warning' : '');
        kartu_stat('Dikonfirmasi', (string) $st['Dikonfirmasi'], 'bi-check2-circle');
        kartu_stat('Pemesanan Bulan Ini', (string) $bulanIni, 'bi-calendar-event');
        kartu_stat('Nilai Terkonfirmasi', rupiah($nilaiPesan), 'bi-cash-coin', 'text-success');
        ?>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="kostku-static-card p-3 h-100">
                <h6 class="fw-bold mb-3">Ringkasan per Usaha Kos</h6>
                <?php if (empty($perKost)): ?>
                    <div class="small" style="color: var(--text-muted);">Belum ada usaha kos.</div>
                <?php else: ?>
                    <?php foreach ($perKost as $pk): ?>
                        <a href="admin.php?page=pemesanan&amp;kost=<?= (int) $pk['id'] ?>" class="d-flex justify-content-between align-items-center py-2 border-bottom text-decoration-none" style="border-color: var(--border-color) !important; color: var(--text-primary);">
                            <span class="small fw-semibold"><?= esc($pk['nama_kost']) ?></span>
                            <span class="small">
                                <?php if ((int) $pk['menunggu'] > 0): ?><span class="badge text-bg-warning"><?= (int) $pk['menunggu'] ?> menunggu</span><?php endif; ?>
                                <span class="mono-num" style="color: var(--text-secondary);"><?= (int) $pk['total'] ?> total</span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="small mt-3" style="color: var(--text-muted);">Total pemesanan: <b class="mono-num"><?= $totalPesan ?></b> (Selesai <?= $st['Selesai'] ?>, Ditolak <?= $st['Ditolak'] ?>, Dibatalkan <?= $st['Dibatalkan'] ?>)</div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="kostku-static-card p-3 h-100">
                <form method="get" action="admin.php" class="row g-2 align-items-end">
                    <input type="hidden" name="page" value="pemesanan" />
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Cari</label>
                        <input type="text" name="q" class="form-control form-control-sm kostku-input" placeholder="Nama, no HP, kode kamar" value="<?= esc($fCari) ?>" />
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select form-select-sm kostku-input">
                            <option value="semua">Semua</option>
                            <?php foreach (STATUS_PEMESANAN as $s): ?><option value="<?= $s ?>" <?= $fStatus === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Usaha Kos</label>
                        <select name="kost" class="form-select form-select-sm kostku-input">
                            <option value="0">Semua</option>
                            <?php foreach ($perKost as $pk): ?><option value="<?= (int) $pk['id'] ?>" <?= $fKost === (int) $pk['id'] ? 'selected' : '' ?>><?= esc($pk['nama_kost']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button class="btn btn-sm btn-kostku-primary flex-grow-1" type="submit">Filter</button>
                        <a href="admin.php?page=pemesanan" class="btn btn-sm btn-kostku-ghost" title="Reset"><i class="bi bi-x-lg"></i></a>
                    </div>
                </form>
                <div class="small mt-3" style="color: var(--text-secondary);">
                    Pemesanan dikirim dan diproses sepenuhnya melalui website. Pemilik dapat menyetujui atau menolak dari halaman ini; tidak ada pengalihan pemesanan ke WhatsApp.
                </div>
            </div>
        </div>
    </div>

    <div class="kostku-table-card">
        <div class="table-responsive">
            <table class="table kostku-table table-hover align-middle mb-0">
                <thead>
                    <tr><th>Masuk / Keluar</th><th>Pemesan</th><th>Kamar</th><th>Durasi</th><th>Pekerja / Mahasiswa</th><th>Total</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                <?php if (empty($daftar)): ?>
                    <tr><td colspan="8" class="text-center py-4" style="color: var(--text-secondary);">Belum ada pemesanan yang cocok.</td></tr>
                <?php else: ?>
                    <?php foreach ($daftar as $p): ?>
                        <?php $pid = (int) $p['id']; ?>
                        <tr>
                            <td class="text-nowrap small mono-num"><?= esc(date('d M Y', strtotime((string) $p['tanggal_masuk']))) ?><div style="color: var(--text-muted); font-size: 0.7rem;">Keluar: <?= esc($p['tanggal_keluar'] ?? '-') ?></div><div style="color: var(--text-muted); font-size: 0.7rem;">dipesan <?= esc(date('d/m H:i', strtotime((string) $p['created_at']))) ?></div></td>
                            <td>
                                <div class="fw-semibold"><?= esc($p['nama_pemesan']) ?></div>
                                <div class="small mono-num" style="color: var(--text-secondary);"><?= esc($p['no_hp']) ?></div>
                                <?php if (!empty($p['catatan'])): ?><div class="small" style="color: var(--text-muted);"><?= esc($p['catatan']) ?></div><?php endif; ?>
                            </td>
                            <td><span class="badge text-bg-primary mono-num"><?= esc($p['kode_kamar']) ?></span> <span class="small"><?= esc($p['tipe_kamar']) ?></span><div class="small" style="color: var(--text-secondary);"><?= esc($p['nama_kost']) ?></div></td>
                            <td class="mono-num"><?= (int) $p['durasi_bulan'] ?> bln</td><td><?= esc($p['status_penghuni'] ?? '-') ?></td>
                            <td class="mono-num fw-semibold text-nowrap"><?= esc(rupiah($p['total_harga'])) ?></td>
                            <td><?= pill_pemesanan((string) $p['status']) ?></td>
                            <td class="text-nowrap">
                                <?php
                                $aksi = match ($p['status']) {
                                    'Menunggu' => [['Dikonfirmasi', 'btn-primary', 'Konfirmasi'], ['Ditolak', 'btn-outline-danger', 'Tolak']],
                                    'Dikonfirmasi' => [['Selesai', 'btn-success', 'Selesai'], ['Dibatalkan', 'btn-outline-danger', 'Batalkan']],
                                    default => [],
                                };
                                foreach ($aksi as [$val, $kls, $lbl]): ?>
                                    <form method="post" action="admin.php?page=pemesanan" class="d-inline" onsubmit="return confirm('<?= esc($lbl) ?> pemesanan ini?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $pid ?>" />
                                        <input type="hidden" name="status" value="<?= $val ?>" />
                                        <button type="submit" name="ubah_status" class="btn btn-sm <?= $kls ?>"><?= $lbl ?></button>
                                    </form>
                                <?php endforeach; ?>
                                <?php if (in_array($p['status'], ['Ditolak', 'Dibatalkan', 'Selesai'], true)): ?>
                                    <form method="post" action="admin.php?page=pemesanan" class="d-inline" onsubmit="return confirm('Hapus data pemesanan ini?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $pid ?>" />
                                        <button type="submit" name="hapus_pemesanan" class="btn btn-sm btn-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
