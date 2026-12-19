<?php
require_once __DIR__ . '/../includes/init.php';
require_role('tenant');
$t = my_tenant($pdo);
$st = get('status'); $from = get('from'); $to = get('to'); $q = get('q');
$rows = [];
if ($t) {
    $sql = 'SELECT p.*, b.bill_no, b.period FROM payments p JOIN bills b ON b.id=p.bill_id WHERE p.tenant_id=?'; $p = [$t['id']]; // hanya milik sendiri
    if (isset(PAY_STATUS[$st])) { $sql .= ' AND p.status=?'; $p[] = $st; }
    if (valid_date($from)) { $sql .= ' AND p.paid_at>=?'; $p[] = $from; }
    if (valid_date($to)) { $sql .= ' AND p.paid_at<=?'; $p[] = $to; }
    if ($q !== '') { $sql .= ' AND (p.payment_no LIKE ? OR b.bill_no LIKE ?)'; array_push($p, "%$q%", "%$q%"); }
    $s = $pdo->prepare($sql . ' ORDER BY p.id DESC'); $s->execute($p); $rows = $s->fetchAll();
}
$pageTitle = 'Riwayat Pembayaran'; $active = 'history';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><div class="card-body"><form class="row g-2" method="get">
  <div class="col-md-3"><input name="q" class="form-control" placeholder="Cari ID / no. tagihan" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="status" class="form-select"><option value="">Semua status</option><?php foreach (PAY_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4 d-flex gap-2"><input type="date" name="from" class="form-control" value="<?= e($from) ?>"><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-primary w-100">Filter</button></div></form></div>
<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>ID transaksi</th><th>Tagihan</th><th>Tanggal</th><th>Jumlah</th><th>Metode</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['payment_no']) ?></td><td><?= e($r['bill_no']) ?><div class="small text-muted"><?= e(periode($r['period'])) ?></div></td><td><?= e(tgl($r['paid_at'])) ?></td><td><?= rupiah($r['amount']) ?></td><td><?= e(METHODS[$r['method']]) ?></td>
  <td><?= badge_pay($r['status']) ?><?= $r['status'] === 'ditolak' && $r['note'] ? '<div class="small text-danger">' . e($r['note']) . '</div>' : '' ?></td>
  <td class="text-end"><?php if ($r['status'] === 'diterima'): ?><a class="btn btn-sm btn-outline-primary" href="<?= url('receipt.php?id=' . $r['id']) ?>"><i class="bi bi-printer"></i> Bukti</a>
    <?php elseif ($r['status'] === 'ditolak'): ?><a class="btn btn-sm btn-outline-danger" href="<?= url('tenant/payments.php?bill=' . $r['bill_id']) ?>">Kirim ulang</a><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted p-4">Belum ada riwayat pembayaran.</td></tr><?php endif; ?></tbody></table></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
