<?php
require_once __DIR__ . '/../../includes/init.php';
require_role('admin');
$st = $pdo->prepare('SELECT t.*, u.email, r.room_number, r.price FROM tenants t JOIN users u ON u.id=t.user_id LEFT JOIN rooms r ON r.id=t.room_id WHERE t.id=?');
$st->execute([(int)get('id')]); $t = $st->fetch();
if (!$t) { flash('danger', 'Penghuni tidak ditemukan.'); redirect('admin/tenants/index.php'); }
$assign = $pdo->prepare('SELECT a.*, r.room_number FROM room_assignments a JOIN rooms r ON r.id=a.room_id WHERE a.tenant_id=? ORDER BY a.start_date DESC, a.id DESC'); $assign->execute([$t['id']]); $assign = $assign->fetchAll();
$pays = $pdo->prepare('SELECT p.*, b.bill_no FROM payments p JOIN bills b ON b.id=p.bill_id WHERE p.tenant_id=? ORDER BY p.id DESC'); $pays->execute([$t['id']]); $pays = $pays->fetchAll();
$bills = $pdo->prepare('SELECT * FROM bills WHERE tenant_id=? ORDER BY period DESC'); $bills->execute([$t['id']]); $bills = $bills->fetchAll();
$pageTitle = 'Detail Penghuni'; $active = 'tenants';
require __DIR__ . '/../../includes/header.php';
?>
<a href="<?= url('admin/tenants/index.php') ?>" class="btn btn-light mb-3"><i class="bi bi-arrow-left"></i> Kembali</a>
<div class="row g-3 mb-3">
  <div class="col-lg-5"><div class="card h-100"><div class="card-header">Profil</div><div class="card-body">
    <h5><?= e($t['full_name']) ?></h5>
    <table class="table table-sm table-borderless mb-0">
      <tr><td class="text-muted">Email</td><td><?= e($t['email']) ?></td></tr><tr><td class="text-muted">Telepon</td><td><?= e($t['phone'] ?? '-') ?></td></tr>
      <tr><td class="text-muted">Alamat</td><td><?= e($t['address'] ?? '-') ?></td></tr><tr><td class="text-muted">No. identitas</td><td><?= e($t['id_number'] ?? '-') ?></td></tr>
      <tr><td class="text-muted">Kamar</td><td><?= e($t['room_number'] ?? '-') ?> <?= $t['price'] ? '(' . rupiah($t['price']) . '/bln)' : '' ?></td></tr>
      <tr><td class="text-muted">Mulai tinggal</td><td><?= e(tgl($t['start_date'])) ?></td></tr><tr><td class="text-muted">Sewa berakhir</td><td><?= e(tgl($t['end_date'])) ?></td></tr>
      <tr><td class="text-muted">Status</td><td><?= e(ucfirst($t['status'])) ?></td></tr></table></div></div></div>
  <div class="col-lg-7"><div class="card h-100"><div class="card-header">Riwayat penempatan kamar</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Kamar</th><th>Mulai</th><th>Selesai</th><th>Harga</th></tr></thead><tbody>
    <?php foreach ($assign as $a): ?><tr><td><?= e($a['room_number']) ?></td><td><?= e(tgl($a['start_date'])) ?></td><td><?= $a['end_date'] ? e(tgl($a['end_date'])) : '<span class="badge text-bg-success">Saat ini</span>' ?></td><td><?= rupiah($a['rent_price']) ?></td></tr>
    <?php endforeach; if (!$assign) echo '<tr><td colspan="4" class="text-center text-muted p-3">Belum ada penempatan.</td></tr>'; ?></tbody></table></div></div></div>
</div>
<div class="card mb-3"><div class="card-header">Tagihan</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>No.</th><th>Periode</th><th>Jatuh tempo</th><th>Total</th><th>Dibayar</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($bills as $b): ?><tr><td><?= e($b['bill_no']) ?></td><td><?= e(periode($b['period'])) ?></td><td><?= e(tgl($b['due_date'])) ?></td><td><?= rupiah($b['total']) ?></td><td><?= rupiah($b['paid_amount']) ?></td><td><?= badge_bill($b['status']) ?></td></tr>
  <?php endforeach; if (!$bills) echo '<tr><td colspan="6" class="text-center text-muted p-3">Belum ada tagihan.</td></tr>'; ?></tbody></table></div></div>
<div class="card"><div class="card-header">Riwayat pembayaran</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>ID</th><th>Tagihan</th><th>Tanggal</th><th>Jumlah</th><th>Metode</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($pays as $p): ?><tr><td><?= e($p['payment_no']) ?></td><td><?= e($p['bill_no']) ?></td><td><?= e(tgl($p['paid_at'])) ?></td><td><?= rupiah($p['amount']) ?></td><td><?= e(METHODS[$p['method']]) ?></td><td><?= badge_pay($p['status']) ?></td>
    <td><?= $p['status'] === 'diterima' ? '<a class="btn btn-sm btn-outline-primary" href="' . url('receipt.php?id=' . $p['id']) . '">Bukti</a>' : '' ?></td></tr>
  <?php endforeach; if (!$pays) echo '<tr><td colspan="7" class="text-center text-muted p-3">Belum ada pembayaran.</td></tr>'; ?></tbody></table></div></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
