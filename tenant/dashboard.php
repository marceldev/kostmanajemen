<?php
require_once __DIR__ . '/../includes/init.php';
$user = require_role('tenant');
$t = my_tenant($pdo);
$pageTitle = 'Dashboard'; $active = 'dashboard';
$bill = null; $last = [];
if ($t) {
    // Tagihan aktif: tagihan belum lunas terlama; jika semua lunas, tagihan terbaru
    $s = $pdo->prepare("SELECT * FROM bills WHERE tenant_id=? AND status<>'lunas' ORDER BY period ASC LIMIT 1"); $s->execute([$t['id']]); $bill = $s->fetch();
    if (!$bill) { $s = $pdo->prepare('SELECT * FROM bills WHERE tenant_id=? ORDER BY period DESC LIMIT 1'); $s->execute([$t['id']]); $bill = $s->fetch(); }
    $s = $pdo->prepare('SELECT p.*, b.bill_no FROM payments p JOIN bills b ON b.id=p.bill_id WHERE p.tenant_id=? ORDER BY p.id DESC LIMIT 5'); $s->execute([$t['id']]); $last = $s->fetchAll();
}
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$t || !$t['room_id']): ?>
  <div class="alert alert-info">Halo, <strong><?= e($user['name']) ?></strong>. Akun Anda belum dihubungkan dengan kamar. Hubungi pemilik kost agar kamar dan tagihan Anda dapat ditampilkan di sini.</div>
<?php else: ?>
<div class="row g-3 mb-3">
  <div class="col-lg-7"><div class="big-bill h-100">
    <?php if ($bill): $sisa = $bill['total'] - $bill['paid_amount']; ?>
      <div class="d-flex justify-content-between"><div>Tagihan <?= e(periode($bill['period'])) ?></div><div><?= badge_bill($bill['status']) ?></div></div>
      <div class="amount my-1"><?= rupiah($bill['status'] === 'lunas' ? $bill['total'] : $sisa) ?></div>
      <div class="small opacity-75"><?= $bill['status'] === 'lunas' ? 'Lunas - terima kasih.' : 'Sisa yang harus dibayar' ?> &middot; No. <?= e($bill['bill_no']) ?></div>
      <div class="mt-2">Jatuh tempo: <strong><?= e(tgl($bill['due_date'])) ?></strong></div>
      <?php if ($bill['status'] !== 'lunas'): ?><a class="btn btn-accent mt-3" href="<?= url('tenant/payments.php?bill=' . $bill['id']) ?>"><i class="bi bi-cash-coin"></i> Bayar tagihan</a><?php endif; ?>
    <?php else: ?><div class="fs-5">Belum ada tagihan.</div><div class="small opacity-75">Tagihan bulan ini akan muncul otomatis.</div><?php endif; ?>
  </div></div>
  <div class="col-lg-5"><div class="card h-100"><div class="card-header">Informasi hunian</div><div class="card-body">
    <table class="table table-sm table-borderless mb-0">
      <tr><td class="text-muted">Nama</td><td><?= e($t['full_name']) ?></td></tr>
      <tr><td class="text-muted">Kamar</td><td><strong><?= e($t['room_number']) ?></strong> (<?= e($t['room_type']) ?>)</td></tr>
      <tr><td class="text-muted">Sewa bulanan</td><td><?= rupiah($t['price']) ?></td></tr>
      <tr><td class="text-muted">Mulai tinggal</td><td><?= e(tgl($t['start_date'])) ?></td></tr>
      <tr><td class="text-muted">Status hunian</td><td><span class="badge text-bg-<?= $t['status'] === 'aktif' ? 'success' : 'secondary' ?>"><?= e(ucfirst($t['status'])) ?></span></td></tr></table></div></div></div>
</div>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-primary" href="<?= url('tenant/payments.php') ?>"><i class="bi bi-cash-coin"></i> Bayar Tagihan</a>
  <a class="btn btn-outline-primary" href="<?= url('tenant/bills.php') ?>"><i class="bi bi-receipt"></i> Lihat Semua Tagihan</a>
  <a class="btn btn-outline-primary" href="<?= url('tenant/history.php') ?>"><i class="bi bi-clock-history"></i> Riwayat Pembayaran</a>
  <a class="btn btn-outline-primary" href="<?= url('tenant/history.php?status=diterima') ?>"><i class="bi bi-download"></i> Unduh Bukti Pembayaran</a>
  <a class="btn btn-outline-primary" href="<?= url('tenant/profile.php') ?>"><i class="bi bi-person"></i> Profil Saya</a>
</div>
<div class="card"><div class="card-header">Transaksi terakhir</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>ID</th><th>Tagihan</th><th>Tanggal</th><th>Jumlah</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($last as $p): ?><tr><td><?= e($p['payment_no']) ?></td><td><?= e($p['bill_no']) ?></td><td><?= e(tgl($p['paid_at'])) ?></td><td><?= rupiah($p['amount']) ?></td><td><?= badge_pay($p['status']) ?></td></tr>
  <?php endforeach; if (!$last): ?><tr><td colspan="5" class="text-center text-muted p-4">Belum ada transaksi.</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; require __DIR__ . '/../includes/footer.php'; ?>
