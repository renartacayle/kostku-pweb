<?php
/*
 * Kartu ringkasan tagihan untuk dashboard admin (di-include dari admin.php, khusus admin).
 */
require_once __DIR__ . '/tagihan_lib.php';
kostku_ensure_tagihan($conn);

$uidKT = current_uid();
$scopeKT = is_admin() ? '1=1' : "(ko.user_id = $uidKT OR p.owner_id = $uidKT)";
$kt = $conn->query("SELECT COUNT(*) AS jumlah, COALESCE(SUM(t.nominal), 0) AS total, COALESCE(SUM(t.jatuh_tempo < CURDATE()), 0) AS terlambat
    FROM tagihan t
    JOIN penghuni p ON p.id = t.penghuni_id
    LEFT JOIN kamar k ON k.id = COALESCE(t.kamar_id, p.kamar_id)
    LEFT JOIN kost ko ON ko.id = k.kost_id
    WHERE t.status = 'Belum Bayar' AND $scopeKT")->fetch_assoc();
?>
<div class="col">
    <div class="kostku-card p-3 h-100" style="border-left: 4px solid #f97316 !important;">
        <div class="small fw-semibold" style="color: var(--text-secondary);">Tagihan Belum Lunas</div>
        <div class="fs-3 fw-bold mono-num"><?= (int) $kt['jumlah'] ?></div>
        <div class="small" style="color: var(--text-muted);">
            <?= rupiah($kt['total']) ?><?= (int) $kt['terlambat'] > 0 ? ' &middot; ' . (int) $kt['terlambat'] . ' terlambat' : '' ?>
        </div>
        <a href="admin.php?page=tagihan&amp;periode=semua&amp;status=belum" class="small text-decoration-none text-electric fw-semibold">Kelola tagihan &rarr;</a>
    </div>
</div>
