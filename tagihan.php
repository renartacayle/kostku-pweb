<?php
/*
 * Tagihan & Pembayaran Sewa (khusus Pemilik/admin). Di-include dari admin.php?page=tagihan.
 */
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}
if (is_pencari()) {
    header("Location: pemesanan_saya.php");
    exit;
}

require_once __DIR__ . '/tagihan_lib.php';
kostku_ensure_tagihan($conn);

$periodeSekarang = date('Y-m');
$metodeBoleh = ['Tunai', 'Transfer', 'E-Wallet'];
$uidSaya = current_uid();
$scopeTagihan = is_admin() ? '1=1' : "(ko.user_id = $uidSaya OR p.owner_id = $uidSaya)";

/* ---------------- Aksi (POST) ---------------- */

if (isset($_POST['buat_tagihan'])) {
    verify_csrf();
    $periode = (string) ($_POST['periode'] ?? '');
    if (!tagihan_periode_valid($periode)) {
        js_alert_redirect('Periode tidak valid.', 'admin.php?page=tagihan');
    }

    $awal = $periode . '-01';
    $stmt = $conn->prepare("SELECT p.id, p.kamar_id, p.tanggal_masuk, k.harga_bulanan
        FROM penghuni p JOIN kamar k ON k.id = p.kamar_id JOIN kost ko ON ko.id = k.kost_id
        WHERE p.status_sewa = 'Aktif' AND p.tanggal_masuk <= LAST_DAY(?) AND " . scope_kost('ko'));
    $stmt->bind_param('s', $awal);
    $stmt->execute();
    $daftar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $baru = 0;
    $ins = $conn->prepare("INSERT IGNORE INTO tagihan (penghuni_id, kamar_id, periode, nominal, jatuh_tempo) VALUES (?, ?, ?, ?, ?)");
    foreach ($daftar as $d) {
        $pid = (int) $d['id'];
        $kid = (int) $d['kamar_id'];
        $nominal = (int) $d['harga_bulanan'];
        $tempo = tagihan_jatuh_tempo($periode, (string) $d['tanggal_masuk']);
        $ins->bind_param('iisis', $pid, $kid, $periode, $nominal, $tempo);
        $ins->execute();
        $baru += max(0, $ins->affected_rows);
    }
    $ins->close();

    $pesan = $baru > 0
        ? "$baru tagihan periode " . periode_label($periode) . ' berhasil dibuat.'
        : 'Tidak ada tagihan baru. Semua penghuni aktif sudah punya tagihan periode ini (atau belum ada penghuni aktif).';
    js_alert_redirect($pesan, 'admin.php?page=tagihan&periode=' . $periode);
}

if (isset($_POST['bayar_tagihan'])) {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $metode = (string) ($_POST['metode'] ?? 'Tunai');
    $tgl = (string) ($_POST['tanggal_bayar'] ?? '');
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    $kembali = 'admin.php?page=tagihan&periode=' . rawurlencode((string) ($_POST['kembali_periode'] ?? 'semua'));

    $dt = DateTime::createFromFormat('Y-m-d', $tgl);
    if ($id <= 0 || !in_array($metode, $metodeBoleh, true) || !$dt || $dt->format('Y-m-d') !== $tgl) {
        js_alert_redirect('Data pembayaran tidak valid.', $kembali);
    }
    if (mb_strlen($catatan) > 255) {
        js_alert_redirect('Catatan maksimal 255 karakter.', $kembali);
    }
    $catatan = $catatan === '' ? null : $catatan;

    $stmt = $conn->prepare("UPDATE tagihan t
        JOIN penghuni p ON p.id = t.penghuni_id
        LEFT JOIN kamar k ON k.id = COALESCE(t.kamar_id, p.kamar_id)
        LEFT JOIN kost ko ON ko.id = k.kost_id
        SET t.status = 'Lunas', t.tanggal_bayar = ?, t.metode = ?, t.catatan = ?
        WHERE t.id = ? AND $scopeTagihan");
    $stmt->bind_param('sssi', $tgl, $metode, $catatan, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();
    js_alert_redirect($ok ? 'Pembayaran dicatat sebagai Lunas.' : 'Tagihan tidak ditemukan atau bukan milik Anda.', $kembali);
}

if (isset($_POST['batal_bayar'])) {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $kembali = 'admin.php?page=tagihan&periode=' . rawurlencode((string) ($_POST['kembali_periode'] ?? 'semua'));
    $stmt = $conn->prepare("UPDATE tagihan t
        JOIN penghuni p ON p.id = t.penghuni_id
        LEFT JOIN kamar k ON k.id = COALESCE(t.kamar_id, p.kamar_id)
        LEFT JOIN kost ko ON ko.id = k.kost_id
        SET t.status = 'Belum Bayar', t.tanggal_bayar = NULL, t.metode = NULL
        WHERE t.id = ? AND $scopeTagihan");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    js_alert_redirect('Status dikembalikan ke Belum Bayar.', $kembali);
}

if (isset($_POST['hapus_tagihan'])) {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $kembali = 'admin.php?page=tagihan&periode=' . rawurlencode((string) ($_POST['kembali_periode'] ?? 'semua'));
    $stmt = $conn->prepare("DELETE t FROM tagihan t
        JOIN penghuni p ON p.id = t.penghuni_id
        LEFT JOIN kamar k ON k.id = COALESCE(t.kamar_id, p.kamar_id)
        LEFT JOIN kost ko ON ko.id = k.kost_id
        WHERE t.id = ? AND $scopeTagihan");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    js_alert_redirect('Tagihan dihapus.', $kembali);
}

/* ---------------- Filter & data ---------------- */

$filterPeriode = (string) ($_GET['periode'] ?? $periodeSekarang);
if ($filterPeriode !== 'semua' && !tagihan_periode_valid($filterPeriode)) {
    $filterPeriode = $periodeSekarang;
}
$filterStatus = (string) ($_GET['status'] ?? 'semua');
if (!in_array($filterStatus, ['semua', 'belum', 'lunas', 'terlambat'], true)) {
    $filterStatus = 'semua';
}
$keyword = trim((string) ($_GET['q'] ?? ''));

$where = [$scopeTagihan];
$tipe = '';
$param = [];
if ($filterPeriode !== 'semua') {
    $where[] = 't.periode = ?';
    $tipe .= 's';
    $param[] = $filterPeriode;
}
if ($filterStatus === 'lunas') {
    $where[] = "t.status = 'Lunas'";
} elseif ($filterStatus === 'belum') {
    $where[] = "t.status = 'Belum Bayar'";
} elseif ($filterStatus === 'terlambat') {
    $where[] = "t.status = 'Belum Bayar' AND t.jatuh_tempo < CURDATE()";
}
if ($keyword !== '') {
    $where[] = '(p.nama LIKE ? OR k.kode_kamar LIKE ? OR ko.nama_kost LIKE ?)';
    $tipe .= 'sss';
    $like = '%' . $keyword . '%';
    array_push($param, $like, $like, $like);
}

$sql = "SELECT t.*, p.nama, p.no_hp, k.kode_kamar, ko.nama_kost
        FROM tagihan t
        JOIN penghuni p ON p.id = t.penghuni_id
        LEFT JOIN kamar k ON k.id = t.kamar_id
        LEFT JOIN kost ko ON ko.id = k.kost_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY t.periode DESC, t.status ASC, t.jatuh_tempo ASC, p.nama ASC
        LIMIT 300";
$stmt = $conn->prepare($sql);
if ($tipe !== '') {
    $stmt->bind_param($tipe, ...$param);
}
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Ringkasan untuk periode yang dipilih (tanpa memandang filter status/kata kunci).
$fromRingkas = "FROM tagihan t JOIN penghuni p ON p.id = t.penghuni_id LEFT JOIN kamar k ON k.id = COALESCE(t.kamar_id, p.kamar_id) LEFT JOIN kost ko ON ko.id = k.kost_id";
if ($filterPeriode === 'semua') {
    $rs = $conn->query("SELECT COUNT(*) jml, COALESCE(SUM(CASE WHEN t.status='Lunas' THEN t.nominal END),0) lunas, COALESCE(SUM(CASE WHEN t.status='Belum Bayar' THEN t.nominal END),0) belum, COALESCE(SUM(t.status='Belum Bayar' AND t.jatuh_tempo < CURDATE()),0) telat $fromRingkas WHERE $scopeTagihan");
} else {
    $st = $conn->prepare("SELECT COUNT(*) jml, COALESCE(SUM(CASE WHEN t.status='Lunas' THEN t.nominal END),0) lunas, COALESCE(SUM(CASE WHEN t.status='Belum Bayar' THEN t.nominal END),0) belum, COALESCE(SUM(t.status='Belum Bayar' AND t.jatuh_tempo < CURDATE()),0) telat $fromRingkas WHERE t.periode = ? AND $scopeTagihan");
    $st->bind_param('s', $filterPeriode);
    $st->execute();
    $rs = $st->get_result();
}
$ringkas = $rs->fetch_assoc();
$totalNominal = (int) $ringkas['lunas'] + (int) $ringkas['belum'];
$persenLunas = $totalNominal > 0 ? (int) round(((int) $ringkas['lunas'] / $totalNominal) * 100) : 0;

$kembaliPeriode = esc($filterPeriode);
?>

<div class="container px-0">
    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
        <div class="col">
            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #2563eb !important;">
                <div class="small fw-semibold" style="color: var(--text-secondary);">Jumlah Tagihan</div>
                <div class="fs-3 fw-bold mono-num"><?= (int) $ringkas['jml'] ?></div>
                <span class="small" style="color: var(--text-muted);"><?= $filterPeriode === 'semua' ? 'Semua periode' : esc(periode_label($filterPeriode)) ?></span>
            </div>
        </div>
        <div class="col">
            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #10b981 !important;">
                <div class="small fw-semibold" style="color: var(--text-secondary);">Terkumpul (Lunas)</div>
                <div class="fs-5 fw-bold mono-num text-nowrap my-1"><?= rupiah($ringkas['lunas']) ?></div>
                <span class="small" style="color: var(--text-muted);"><?= $persenLunas ?>% dari total tagihan</span>
            </div>
        </div>
        <div class="col">
            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #f59e0b !important;">
                <div class="small fw-semibold" style="color: var(--text-secondary);">Belum Dibayar</div>
                <div class="fs-5 fw-bold mono-num text-nowrap my-1"><?= rupiah($ringkas['belum']) ?></div>
                <span class="small" style="color: var(--text-muted);">Menunggu pembayaran</span>
            </div>
        </div>
        <div class="col">
            <div class="kostku-card p-3 h-100" style="border-left: 4px solid #ef4444 !important;">
                <div class="small fw-semibold" style="color: var(--text-secondary);">Terlambat</div>
                <div class="fs-3 fw-bold mono-num"><?= (int) $ringkas['telat'] ?></div>
                <span class="small" style="color: var(--text-muted);">Lewat jatuh tempo</span>
            </div>
        </div>
    </div>

    <div class="kostku-static-card p-3 mb-3">
        <form method="post" action="" class="d-flex flex-wrap gap-2 align-items-end">
            <?= csrf_field() ?>
            <div>
                <label class="form-label small fw-semibold mb-1" for="periodeBaru">Buat tagihan bulanan untuk semua penghuni aktif</label>
                <input type="month" id="periodeBaru" name="periode" class="form-control form-control-sm kostku-input" value="<?= esc($periodeSekarang) ?>" required />
            </div>
            <button type="submit" name="buat_tagihan" class="btn btn-kostku-primary btn-sm">
                <i class="bi bi-receipt me-1"></i> Buat Tagihan
            </button>
            <span class="small" style="color: var(--text-muted);">Aman diulang: tagihan yang sudah ada tidak digandakan.</span>
        </form>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="export_csv.php?jenis=tagihan" class="btn btn-sm btn-kostku-ghost"><i class="bi bi-download me-1"></i> Ekspor CSV</a>
        <form method="get" action="admin.php" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="page" value="tagihan" />
            <input type="month" name="periode" class="form-control form-control-sm kostku-input" style="width: auto;" value="<?= $filterPeriode === 'semua' ? '' : esc($filterPeriode) ?>" />
            <input type="text" name="q" class="form-control form-control-sm kostku-input" style="width: 200px;" placeholder="Cari nama / kamar / kost..." value="<?= esc($keyword) ?>" />
            <select name="status" class="form-select form-select-sm kostku-input" style="min-width: 150px; width: auto;">
                <option value="semua" <?= $filterStatus === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                <option value="belum" <?= $filterStatus === 'belum' ? 'selected' : '' ?>>Belum Bayar</option>
                <option value="terlambat" <?= $filterStatus === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
                <option value="lunas" <?= $filterStatus === 'lunas' ? 'selected' : '' ?>>Lunas</option>
            </select>
            <button type="submit" class="btn btn-sm btn-kostku-ghost">Filter</button>
            <a href="admin.php?page=tagihan&amp;periode=semua" class="btn btn-sm btn-kostku-ghost">Semua Periode</a>
        </form>
    </div>

    <div class="kostku-table-card">
        <div class="table-responsive">
            <table class="table kostku-table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Periode</th>
                        <th>Penghuni</th>
                        <th>Kamar</th>
                        <th class="text-end">Nominal</th>
                        <th>Jatuh Tempo</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4" style="color: var(--text-secondary);">
                                Belum ada tagihan untuk filter ini. Klik <strong>Buat Tagihan</strong> untuk membuat tagihan bulan ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $lunas = $r['status'] === 'Lunas';
                        ?>
                        <tr>
                            <td class="mono-num small"><?= esc(periode_label((string) $r['periode'])) ?></td>
                            <td>
                                <div class="fw-semibold"><?= esc($r['nama']) ?></div>
                                <div class="small" style="color: var(--text-muted);"><?= esc($r['nama_kost'] ?? '-') ?></div>
                            </td>
                            <td><span class="badge text-bg-primary mono-num"><?= esc($r['kode_kamar'] ?? '-') ?></span></td>
                            <td class="text-end mono-num fw-semibold text-nowrap"><?= rupiah($r['nominal']) ?></td>
                            <td class="mono-num small"><?= esc(date('d-m-Y', strtotime((string) $r['jatuh_tempo']))) ?></td>
                            <td>
                                <?= pill_status_tagihan((string) $r['status'], (string) $r['jatuh_tempo']) ?>
                                <?php if ($lunas): ?>
                                    <div class="small mt-1" style="color: var(--text-muted);">
                                        <?= esc(date('d-m-Y', strtotime((string) $r['tanggal_bayar']))) ?> &middot; <?= esc($r['metode'] ?? '-') ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if (!$lunas): ?>
                                    <button type="button" class="btn btn-sm btn-success btn-bayar" title="Catat pembayaran"
                                        data-bs-toggle="modal" data-bs-target="#modalBayar"
                                        data-id="<?= (int) $r['id'] ?>"
                                        data-nama="<?= esc($r['nama']) ?>"
                                        data-info="<?= esc(periode_label((string) $r['periode']) . ' - ' . rupiah($r['nominal'])) ?>">
                                        <i class="bi bi-cash-coin"></i>
                                    </button>
                                <?php else: ?>
                                    <form method="post" action="" class="d-inline" onsubmit="return confirm('Kembalikan tagihan ini ke Belum Bayar?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>" />
                                        <input type="hidden" name="kembali_periode" value="<?= $kembaliPeriode ?>" />
                                        <button type="submit" name="batal_bayar" class="btn btn-sm btn-warning" title="Batalkan pembayaran"><i class="bi bi-arrow-counterclockwise"></i></button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="" class="d-inline" onsubmit="return confirm('Hapus tagihan ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>" />
                                    <input type="hidden" name="kembali_periode" value="<?= $kembaliPeriode ?>" />
                                    <button type="submit" name="hapus_tagihan" class="btn btn-sm btn-danger" title="Hapus tagihan"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if (count($rows) >= 300): ?>
        <div class="small mt-2" style="color: var(--text-muted);">Menampilkan 300 tagihan terbaru. Persempit dengan filter periode atau pencarian.</div>
    <?php endif; ?>

    <!-- Modal catat pembayaran (dipakai bersama oleh semua baris) -->
    <div class="modal fade" id="modalBayar" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Catat Pembayaran</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" id="bayarId" value="" />
                        <input type="hidden" name="kembali_periode" value="<?= $kembaliPeriode ?>" />
                        <p class="mb-3"><strong id="bayarNama"></strong><br /><span class="small" id="bayarInfo" style="color: var(--text-secondary);"></span></p>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tanggal Bayar</label>
                            <input type="date" name="tanggal_bayar" class="form-control kostku-input" value="<?= esc(date('Y-m-d')) ?>" required />
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Metode</label>
                            <select name="metode" class="form-select kostku-input">
                                <?php foreach ($metodeBoleh as $m): ?>
                                    <option value="<?= esc($m) ?>"><?= esc($m) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-semibold">Catatan (Opsional)</label>
                            <input type="text" name="catatan" maxlength="255" class="form-control kostku-input" placeholder="Contoh: transfer BCA a.n. ..." />
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="bayar_tagihan" class="btn btn-success">Simpan sebagai Lunas</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.querySelectorAll('.btn-bayar').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('bayarId').value = b.dataset.id;
            document.getElementById('bayarNama').textContent = b.dataset.nama;
            document.getElementById('bayarInfo').textContent = b.dataset.info;
        });
    });
</script>
