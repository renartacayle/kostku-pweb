<?php
// Properti per kamar (AC, kasur, lemari, dll). Hanya pemilik kost yang bersangkutan
// yang boleh menambah/mengubah/menghapus - kost milik orang lain tidak bisa diubah.
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

const KONDISI_PROPERTI = ['Baik', 'Perlu Perbaikan', 'Rusak'];

$kamarId = (int) ($_GET['kamar'] ?? $_POST['kamar_id'] ?? 0);

/** Ambil kamar + kost-nya hanya jika boleh dikelola user yang login (admin atau pemilik kost). */
$stmtK = $conn->prepare("SELECT k.id, k.kode_kamar, k.tipe_kamar, ko.nama_kost FROM kamar k JOIN kost ko ON ko.id = k.kost_id WHERE k.id = ? AND " . scope_kost('ko') . " LIMIT 1");
$stmtK->bind_param('i', $kamarId);
$stmtK->execute();
$kamar = $stmtK->get_result()->fetch_assoc();
$stmtK->close();

if ($kamar === null) {
    js_alert_redirect('Kamar tidak ditemukan atau bukan milik kost Anda. Properti hanya bisa dikelola oleh pemilik kost tersebut.', 'admin.php?page=kamar');
}

$kembali = 'admin.php?page=properti&kamar=' . $kamarId;

function ambil_input_properti(): array
{
    $nama = trim((string) ($_POST['nama_properti'] ?? ''));
    $jumlah = (int) ($_POST['jumlah'] ?? 0);
    $kondisi = (string) ($_POST['kondisi'] ?? 'Baik');
    $ket = trim((string) ($_POST['keterangan'] ?? ''));
    $err = '';
    if (mb_strlen($nama) < 2 || mb_strlen($nama) > 80) {
        $err = 'Nama properti harus 2-80 karakter.';
    } elseif ($jumlah < 1 || $jumlah > 999) {
        $err = 'Jumlah harus antara 1 dan 999.';
    } elseif (!in_array($kondisi, KONDISI_PROPERTI, true)) {
        $err = 'Kondisi tidak valid.';
    } elseif (mb_strlen($ket) > 255) {
        $err = 'Keterangan maksimal 255 karakter.';
    }
    return [[$nama, $jumlah, $kondisi, $ket], $err];
}

if (isset($_POST['simpan_properti'])) {
    verify_csrf();
    $pid = (int) ($_POST['id'] ?? 0);
    [$d, $err] = ambil_input_properti();
    if ($err !== '') {
        js_alert_redirect($err, $kembali);
    }
    [$nama, $jumlah, $kondisi, $ket] = $d;
    if ($pid > 0) {
        // Pastikan properti memang milik kamar ini (dan kamar ini milik user).
        $stmt = $conn->prepare("UPDATE kamar_properti SET nama_properti=?, jumlah=?, kondisi=?, keterangan=? WHERE id=? AND kamar_id=?");
        $stmt->bind_param('sissii', $nama, $jumlah, $kondisi, $ket, $pid, $kamarId);
    } else {
        $stmt = $conn->prepare("INSERT INTO kamar_properti (kamar_id, nama_properti, jumlah, kondisi, keterangan) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('isiss', $kamarId, $nama, $jumlah, $kondisi, $ket);
    }
    $stmt->execute();
    $stmt->close();
    js_alert_redirect($pid > 0 ? 'Properti kamar berhasil diperbarui.' : 'Properti kamar berhasil ditambahkan.', $kembali);
}

if (isset($_POST['hapus_properti'])) {
    verify_csrf();
    $pid = (int) ($_POST['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM kamar_properti WHERE id=? AND kamar_id=?");
    $stmt->bind_param('ii', $pid, $kamarId);
    $stmt->execute();
    $stmt->close();
    js_alert_redirect('Properti kamar dihapus.', $kembali);
}

$stmtL = $conn->prepare("SELECT * FROM kamar_properti WHERE kamar_id = ? ORDER BY nama_properti ASC");
$stmtL->bind_param('i', $kamarId);
$stmtL->execute();
$daftar = $stmtL->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtL->close();

function opsi_kondisi(string $pilih = 'Baik'): string
{
    $h = '';
    foreach (KONDISI_PROPERTI as $kd) {
        $h .= '<option value="' . esc($kd) . '"' . ($kd === $pilih ? ' selected' : '') . '>' . esc($kd) . '</option>';
    }
    return $h;
}

function field_properti(?array $p): void
{
    $v = static fn(string $k, string $def = ''): string => esc($p[$k] ?? $def);
    ?>
    <div class="row g-3">
        <div class="col-md-8">
            <label class="form-label">Nama Properti</label>
            <input type="text" name="nama_properti" class="form-control" maxlength="80" placeholder="contoh: AC, Kasur, Lemari" value="<?= $v('nama_properti') ?>" required />
        </div>
        <div class="col-md-4">
            <label class="form-label">Jumlah</label>
            <input type="number" name="jumlah" class="form-control" min="1" max="999" value="<?= $v('jumlah', '1') ?>" required />
        </div>
        <div class="col-md-5">
            <label class="form-label">Kondisi</label>
            <select name="kondisi" class="form-select"><?= opsi_kondisi((string) ($p['kondisi'] ?? 'Baik')) ?></select>
        </div>
        <div class="col-md-7">
            <label class="form-label">Keterangan (opsional)</label>
            <input type="text" name="keterangan" class="form-control" maxlength="255" value="<?= $v('keterangan') ?>" />
        </div>
    </div>
    <?php
}
?>

<div class="container px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <a href="admin.php?page=kamar" class="small text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Kembali ke Kelola Kamar</a>
            <h5 class="fw-bold mb-0 mt-1">Properti Kamar <?= esc($kamar['kode_kamar']) ?> <span class="small fw-normal" style="color: var(--text-secondary);">(<?= esc($kamar['tipe_kamar']) ?> &bull; <?= esc($kamar['nama_kost']) ?>)</span></h5>
        </div>
        <button type="button" class="btn btn-kostku-primary" data-bs-toggle="modal" data-bs-target="#modalTambahProperti">
            <i class="bi bi-plus-lg me-1"></i> Tambah Properti
        </button>
    </div>

    <div class="kostku-table-card">
        <div class="table-responsive">
            <table class="table kostku-table table-hover align-middle mb-0">
                <thead>
                    <tr><th>No</th><th>Properti</th><th>Jumlah</th><th>Kondisi</th><th>Keterangan</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                <?php if (empty($daftar)): ?>
                    <tr><td colspan="6" class="text-center py-4" style="color: var(--text-secondary);">Belum ada properti di kamar ini.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($daftar as $p): ?>
                        <?php $pid = (int) $p['id']; $kelas = $p['kondisi'] === 'Baik' ? 'status-tersedia' : ($p['kondisi'] === 'Rusak' ? 'status-terisi' : 'status-perbaikan'); ?>
                        <tr>
                            <td class="mono-num"><?= $no++ ?></td>
                            <td class="fw-semibold"><?= esc($p['nama_properti']) ?></td>
                            <td class="mono-num"><?= (int) $p['jumlah'] ?></td>
                            <td><span class="status-pill <?= $kelas ?>"><?= esc($p['kondisi']) ?></span></td>
                            <td class="small" style="color: var(--text-secondary);"><?= esc($p['keterangan'] ?? '') ?: '-' ?></td>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-sm btn-success" title="Edit" data-bs-toggle="modal" data-bs-target="#modalEditProperti<?= $pid ?>"><i class="bi bi-pencil"></i></button>
                                <form method="post" action="" class="d-inline" onsubmit="return confirm('Hapus properti ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="kamar_id" value="<?= $kamarId ?>" />
                                    <input type="hidden" name="id" value="<?= $pid ?>" />
                                    <button type="submit" name="hapus_properti" class="btn btn-sm btn-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                </form>

                                <div class="modal fade text-start" id="modalEditProperti<?= $pid ?>" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Edit Properti</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <form method="post" action="">
                                                <div class="modal-body">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="kamar_id" value="<?= $kamarId ?>" />
                                                    <input type="hidden" name="id" value="<?= $pid ?>" />
                                                    <?php field_properti($p); ?>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                    <button type="submit" name="simpan_properti" class="btn btn-primary">Simpan</button>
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

    <div class="modal fade" id="modalTambahProperti" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Properti Kamar <?= esc($kamar['kode_kamar']) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="">
                    <div class="modal-body">
                        <?= csrf_field() ?>
                        <input type="hidden" name="kamar_id" value="<?= $kamarId ?>" />
                        <?php field_properti(null); ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="simpan_properti" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
