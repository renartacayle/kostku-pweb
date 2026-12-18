<?php
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}

$current_user = (string) $_SESSION['username'];
$isAdmin = is_admin();
$uidSaya = current_uid();

if (isset($_POST['ganti_password'])) {
    verify_csrf();

    $password_lama = (string) ($_POST['password_lama'] ?? '');
    $password_baru = (string) ($_POST['password_baru'] ?? '');
    $konfirmasi = (string) ($_POST['konfirmasi_password'] ?? '');

    if ($password_baru === '' || strlen($password_baru) < 4 || $password_baru !== $konfirmasi) {
        echo "<script>alert('Password baru minimal 4 karakter dan harus cocok dengan konfirmasi!'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $stmt = $conn->prepare("SELECT id, password FROM user WHERE username=? LIMIT 1");
    $stmt->bind_param("s", $current_user);
    $stmt->execute();
    $user_row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $validOld = false;
    if ($user_row !== null) {
        $stored = (string) $user_row['password'];
        if (password_verify($password_lama, $stored) || hash_equals($stored, md5($password_lama))) {
            $validOld = true;
        }
    }

    if (!$validOld) {
        echo "<script>alert('Password lama salah!'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $newHash = password_hash($password_baru, PASSWORD_DEFAULT);
    $stmtUpd = $conn->prepare("UPDATE user SET password=? WHERE username=?");
    $stmtUpd->bind_param("ss", $newHash, $current_user);
    $ok = $stmtUpd->execute();
    $stmtUpd->close();

    $msg = $ok ? 'Password berhasil diubah!' : 'Gagal mengubah password!';
    echo "<script>alert('$msg'); document.location='admin.php?page=profile';</script>";
    exit;
}

if (isset($_POST['tambah_user'])) {
    verify_csrf();

    if (!$isAdmin) {
        echo "<script>alert('Hanya pengelola utama yang dapat menambah akun.'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $new_username = trim((string) ($_POST['username'] ?? ''));
    $nama_lengkap = trim((string) ($_POST['nama_lengkap'] ?? 'Pengisi Kost'));
    $new_password = (string) ($_POST['password'] ?? '');
    $new_role = 'pengisi';

    if ($new_username === '' || strlen($new_password) < 4) {
        echo "<script>alert('Username wajib diisi dan password minimal 4 karakter!'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $cek = $conn->prepare("SELECT id FROM user WHERE username=? LIMIT 1");
    $cek->bind_param("s", $new_username);
    $cek->execute();
    $exists = $cek->get_result()->fetch_assoc();
    $cek->close();

    if ($exists !== null) {
        echo "<script>alert('Username sudah digunakan!'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $hash = password_hash($new_password, PASSWORD_DEFAULT);
    $ins = $conn->prepare("INSERT INTO user (username, nama_lengkap, role, password) VALUES (?, ?, ?, ?)");
    $ins->bind_param("ssss", $new_username, $nama_lengkap, $new_role, $hash);
    $ok = $ins->execute();
    $ins->close();

    $msg = $ok ? 'Akun baru berhasil ditambahkan!' : 'Gagal menambahkan akun!';
    echo "<script>alert('$msg'); document.location='admin.php?page=profile';</script>";
    exit;
}

if (isset($_POST['hapus_user'])) {
    verify_csrf();

    if (!$isAdmin) {
        echo "<script>alert('Hanya pengelola utama yang dapat menghapus akun.'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $del_id = (int) ($_POST['id'] ?? 0);
    $del_user = (string) ($_POST['username'] ?? '');

    if ($del_user === $current_user) {
        echo "<script>alert('Tidak dapat menghapus akun yang sedang login!'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $cekKost = $conn->prepare("SELECT COUNT(*) FROM kost WHERE user_id=?");
    $cekKost->bind_param("i", $del_id);
    $cekKost->execute();
    $punyaKost = (int) ($cekKost->get_result()->fetch_row()[0] ?? 0);
    $cekKost->close();
    if ($punyaKost > 0) {
        echo "<script>alert('Akun ini masih memiliki usaha kost. Hapus atau pindahkan kepemilikan kost-nya terlebih dahulu (menu Usaha Kost).'); document.location='admin.php?page=profile';</script>";
        exit;
    }

    $del = $conn->prepare("DELETE FROM user WHERE id=?");
    $del->bind_param("i", $del_id);
    $ok = $del->execute();
    $del->close();

    $msg = $ok ? 'Akun admin berhasil dihapus.' : 'Gagal menghapus akun admin.';
    echo "<script>alert('$msg'); document.location='admin.php?page=profile';</script>";
    exit;
}

if (isset($_POST['ubah_nama'])) {
    verify_csrf();

    $namaBaru = trim((string) ($_POST['nama_lengkap'] ?? ''));
    if (mb_strlen($namaBaru) < 3 || mb_strlen($namaBaru) > 100) {
        echo "<script>alert('Nama lengkap harus 3-100 karakter.'); document.location='admin.php?page=profile';</script>";
        exit;
    }
    $updNama = $conn->prepare("UPDATE user SET nama_lengkap=? WHERE id=?");
    $updNama->bind_param("si", $namaBaru, $uidSaya);
    $ok = $updNama->execute();
    $updNama->close();
    if ($ok) {
        $_SESSION['nama_lengkap'] = $namaBaru;
    }
    $msg = $ok ? 'Nama berhasil diperbarui.' : 'Gagal memperbarui nama.';
    echo "<script>alert('$msg'); document.location='admin.php?page=profile';</script>";
    exit;
}

// FIX 2: handler "ubah_role" DIHAPUS — peran akun tidak bisa diubah-ubah lagi
// dari halaman Daftar Akun (tidak ada lagi pilihan Admin / Pengisi Kost).

// FIX 3: handler "reset_password" DIHAPUS — pemilik kost tidak bisa lagi
// mengganti password akun lain. Password hanya bisa diganti oleh pemilik
// akunnya sendiri lewat form "Ganti Password" di atas (wajib memasukkan
// password lama, jadi selain akun itu sendiri tidak ada yang bisa mengubahnya).

$users = $conn->query("SELECT u.id, u.username, u.nama_lengkap, u.role, u.created_at, (SELECT COUNT(*) FROM kost ko WHERE ko.user_id = u.id) AS jumlah_kost FROM user u ORDER BY u.id ASC")->fetch_all(MYSQLI_ASSOC);
$saya = null;
foreach ($users as $uRow) {
    if ((int) $uRow['id'] === $uidSaya) {
        $saya = $uRow;
    }
}
?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="kostku-static-card overflow-hidden mb-4">
            <div class="p-3 fw-bold border-bottom" style="border-color: var(--border-color) !important;">
                <i class="bi bi-key text-electric me-1"></i> Ganti Password (<span class="mono-num"><?= htmlspecialchars($current_user, ENT_QUOTES, 'UTF-8') ?></span>)
            </div>
            <div class="p-3 p-sm-4">
                <form method="post" action="">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password Lama</label>
                        <input type="password" name="password_lama" class="form-control kostku-input" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password Baru</label>
                        <input type="password" name="password_baru" class="form-control kostku-input" minlength="4" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Konfirmasi Password Baru</label>
                        <input type="password" name="konfirmasi_password" class="form-control kostku-input" minlength="4" required />
                    </div>
                    <div class="small mb-3" style="color: var(--text-muted);">
                        Setiap akun hanya bisa mengganti password miliknya sendiri dan wajib memasukkan password lama.
                    </div>
                    <button type="submit" name="ganti_password" class="btn btn-kostku-primary">
                        <i class="bi bi-save me-1"></i> Simpan Password
                    </button>
                </form>
            </div>
        </div>

        <?php if ($isAdmin): ?>
        <div class="kostku-static-card overflow-hidden">
            <div class="p-3 fw-bold border-bottom" style="border-color: var(--border-color) !important;">
                <i class="bi bi-person-plus text-electric me-1"></i> Tambah Akun Pengisi Kost
            </div>
            <div class="p-3 p-sm-4">
                <form method="post" action="">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Username</label>
                        <input type="text" name="username" class="form-control kostku-input" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" class="form-control kostku-input" placeholder="Nama pengisi kost" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control kostku-input" minlength="4" required />
                    </div>
                    <div class="small mb-3" style="color: var(--text-muted);">
                    </div>
                    <button type="submit" name="tambah_user" class="btn btn-kostku-ghost">
                        <i class="bi bi-plus-circle me-1 text-electric"></i> Tambah Akun
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-7">
        <?php if (!$isAdmin): ?>
            <div class="kostku-static-card overflow-hidden">
                <div class="p-3 fw-bold border-bottom" style="border-color: var(--border-color) !important;">
                    <i class="bi bi-person-badge text-electric me-1"></i> Profil Saya
                </div>
                <div class="p-3 p-sm-4">
                    <div class="d-flex flex-column gap-2 mb-4 small">
                        <div class="d-flex justify-content-between border-bottom pb-2" style="border-color: var(--border-color) !important;">
                            <span style="color: var(--text-secondary);">Username</span>
                            <strong class="mono-num"><?= esc($current_user) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between border-bottom pb-2" style="border-color: var(--border-color) !important;">
                            <span style="color: var(--text-secondary);">Peran</span>
                            <strong><?= esc(role_label()) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between border-bottom pb-2" style="border-color: var(--border-color) !important;">
                            <span style="color: var(--text-secondary);">Usaha Kost</span>
                            <strong class="mono-num"><?= (int) ($saya['jumlah_kost'] ?? 0) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span style="color: var(--text-secondary);">Terdaftar Sejak</span>
                            <strong class="mono-num"><?= esc($saya['created_at'] ?? '-') ?></strong>
                        </div>
                    </div>
                    <form method="post" action="">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Nama Lengkap</label>
                            <input type="text" name="nama_lengkap" class="form-control kostku-input" maxlength="100" value="<?= esc($saya['nama_lengkap'] ?? '') ?>" required />
                        </div>
                        <button type="submit" name="ubah_nama" class="btn btn-kostku-primary">
                            <i class="bi bi-save me-1"></i> Simpan Nama
                        </button>
                    </form>
                    <div class="small mt-4" style="color: var(--text-muted);">
                        Sebagai Pengisi Kost, Anda hanya dapat melihat dan mengubah data kost, kamar, penghuni, barang, dan pesanan milik Anda sendiri.
                    </div>
                </div>
            </div>
        <?php else: ?>
        <div class="kostku-table-card">
            <div class="p-3 fw-bold border-bottom" style="border-color: var(--border-color) !important;">
                <i class="bi bi-people-fill text-electric me-1"></i> Daftar Akun
            </div>
            <div class="table-responsive">
                <table class="table kostku-table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Username</th>
                            <th>Nama Lengkap</th>
                            <th>Peran</th>
                            <th>Kost</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($users as $u): ?>
                            <?php
                            $uid = (int) $u['id'];
                            $uname = (string) $u['username'];
                            $uRole = (string) $u['role'];
                            ?>
                            <tr>
                                <td class="mono-num"><?= $no++ ?></td>
                                <td class="fw-bold mono-num">
                                    <?= htmlspecialchars($uname, ENT_QUOTES, 'UTF-8') ?>
                                    <?php if ($uname === $current_user): ?>
                                        <span class="badge text-bg-primary ms-1">Anda</span>
                                    <?php endif; ?>
                                    <div class="small fw-normal" style="color: var(--text-muted);"><?= htmlspecialchars((string) $u['created_at'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td><?= htmlspecialchars((string) $u['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></td>
                                <!-- FIX 4: dropdown Admin/Pengisi Kost diganti badge statis — peran tidak bisa diganti dari tabel -->
                                <td><span class="badge text-bg-primary"><?= esc(role_label($uRole)) ?></span></td>
                                <td class="mono-num"><?= (int) $u['jumlah_kost'] ?></td>
                                <td class="text-nowrap">
                                    <?php if ($uname !== $current_user): ?>
                                        <!-- FIX 5: tombol & modal "Reset Password" dihapus —
                                             password akun lain tidak bisa diganti dari Daftar Akun -->
                                        <form method="post" action="" class="d-inline" onsubmit="return confirm('Hapus akun <?= htmlspecialchars($uname, ENT_QUOTES, 'UTF-8') ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $uid ?>" />
                                            <input type="hidden" name="username" value="<?= htmlspecialchars($uname, ENT_QUOTES, 'UTF-8') ?>" />
                                            <button type="submit" name="hapus_user" class="btn btn-sm btn-outline-danger" title="Hapus akun">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="small" style="color: var(--text-muted);">Aktif</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
