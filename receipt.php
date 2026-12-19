<?php
// Bukti pembayaran (cetak / simpan sebagai PDF melalui dialog cetak browser)
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$st = $pdo->prepare("SELECT p.*, b.bill_no, b.period, b.total, b.paid_amount, t.full_name, t.user_id, r.room_number, v.name verifier
  FROM payments p JOIN bills b ON b.id=p.bill_id JOIN tenants t ON t.id=p.tenant_id JOIN rooms r ON r.id=b.room_id LEFT JOIN users v ON v.id=p.verified_by WHERE p.id=?");
$st->execute([(int)get('id')]); $p = $st->fetch();
if (!$p || ($user['role'] !== 'admin' && (int)$p['user_id'] !== (int)$user['id'])) { http_response_code(404); exit('Bukti pembayaran tidak ditemukan.'); }
if ($p['status'] !== 'diterima') { flash('warning', 'Bukti pembayaran hanya tersedia untuk pembayaran yang sudah diterima.'); redirect(home_for($user['role'])); }
$pageTitle = 'Bukti Pembayaran'; $active = '';
require __DIR__ . '/includes/header.php';
?>
<div class="no-print mb-3"><button onclick="window.print()" class="btn btn-primary"><i class="bi bi-printer"></i> Cetak / Simpan PDF</button>
  <a href="javascript:history.back()" class="btn btn-light">Kembali</a></div>
<div class="receipt">
  <div class="d-flex justify-content-between border-bottom pb-3 mb-3">
    <div><div class="fs-4 fw-bold"><?= e(setting('kost_name', 'KOSTIFY')) ?></div><div class="text-muted small"><?= e(setting('kost_address')) ?> &middot; <?= e(setting('kost_phone')) ?></div></div>
    <div class="text-end"><div class="fw-bold">BUKTI PEMBAYARAN</div><div class="small"><?= e($p['payment_no']) ?></div></div>
  </div>
  <table class="table table-sm table-borderless mb-3">
    <tr><td width="38%" class="text-muted">Nama penghuni</td><td><?= e($p['full_name']) ?></td></tr>
    <tr><td class="text-muted">Kamar</td><td><?= e($p['room_number']) ?></td></tr>
    <tr><td class="text-muted">No. tagihan</td><td><?= e($p['bill_no']) ?> (<?= e(periode($p['period'])) ?>)</td></tr>
    <tr><td class="text-muted">Tanggal pembayaran</td><td><?= e(tgl($p['paid_at'])) ?></td></tr>
    <tr><td class="text-muted">Metode</td><td><?= e(METHODS[$p['method']]) ?></td></tr>
    <tr><td class="text-muted">Diverifikasi oleh</td><td><?= e($p['verifier'] ?? '-') ?> <?= $p['verified_at'] ? '(' . e(date('d M Y H:i', strtotime($p['verified_at']))) . ')' : '' ?></td></tr>
  </table>
  <div class="big-bill d-flex justify-content-between align-items-center"><div>Jumlah dibayar</div><div class="amount"><?= rupiah($p['amount']) ?></div></div>
  <div class="small text-muted mt-3">Total tagihan <?= rupiah($p['total']) ?> &middot; Telah dibayar <?= rupiah($p['paid_amount']) ?> &middot; Sisa <?= rupiah(max(0, $p['total'] - $p['paid_amount'])) ?></div>
  <div class="text-center text-muted small mt-4">Dokumen ini dibuat otomatis oleh sistem KOSTIFY pada <?= date('d M Y H:i') ?>.</div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
