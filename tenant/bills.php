<?php
require_once __DIR__ . '/../includes/init.php';
require_role('tenant');
$t = my_tenant($pdo);
$st = get('status');
$rows = [];
if ($t) {
    // Kepemilikan dijamin: hanya tagihan dengan tenant_id milik user login
    $sql = 'SELECT b.*, r.room_number FROM bills b JOIN rooms r ON r.id=b.room_id WHERE b.tenant_id=?'; $p = [$t['id']];
    if (isset(BILL_STATUS[$st])) { $sql .= ' AND b.status=?'; $p[] = $st; }
    $s = $pdo->prepare($sql . ' ORDER BY b.period DESC'); $s->execute($p); $rows = $s->fetchAll();
}
$pageTitle = 'Tagihan Saya'; $active = 'bills';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><div class="card-body"><form class="d-flex gap-2" method="get"><select name="status" class="form-select" style="width:210px"><option value="">Semua status</option>
  <?php foreach (BILL_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><button class="btn btn-outline-primary">Filter</button></form></div>
<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>No. tagihan</th><th>Periode</th><th>Kamar</th><th>Jatuh tempo</th><th>Sewa</th><th>Tambahan</th><th>Denda</th><th>Total</th><th>Sisa</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr><td><?= e($b['bill_no']) ?></td><td><?= e(periode($b['period'])) ?></td><td><?= e($b['room_number']) ?></td><td><?= e(tgl($b['due_date'])) ?></td><td><?= rupiah($b['rent_amount']) ?></td>
  <td><?= rupiah($b['extra_fee']) ?><?= $b['extra_note'] ? '<div class="small text-muted">' . e($b['extra_note']) . '</div>' : '' ?></td><td><?= rupiah($b['late_fee']) ?></td><td><strong><?= rupiah($b['total']) ?></strong></td><td><?= rupiah($b['total'] - $b['paid_amount']) ?></td><td><?= badge_bill($b['status']) ?></td>
  <td><?php if ($b['status'] !== 'lunas'): ?><a class="btn btn-sm btn-primary" href="<?= url('tenant/payments.php?bill=' . $b['id']) ?>">Bayar</a><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="11" class="text-center text-muted p-4">Belum ada tagihan.</td></tr><?php endif; ?></tbody></table></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
