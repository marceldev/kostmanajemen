<?php
require_once __DIR__ . '/../../includes/init.php';
require_role('admin');
$q = get('q'); $st = get('status'); $from = get('from'); $to = get('to'); $tid = (int)get('tenant'); $mt = get('method');
$sql = "SELECT p.*, b.bill_no, t.full_name, r.room_number FROM payments p JOIN bills b ON b.id=p.bill_id JOIN tenants t ON t.id=p.tenant_id JOIN rooms r ON r.id=b.room_id WHERE 1=1"; $p = [];
if ($q !== '') { $sql .= ' AND (p.payment_no LIKE ? OR b.bill_no LIKE ? OR t.full_name LIKE ? OR r.room_number LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
if (isset(PAY_STATUS[$st])) { $sql .= ' AND p.status=?'; $p[] = $st; }
if (isset(METHODS[$mt])) { $sql .= ' AND p.method=?'; $p[] = $mt; }
if (valid_date($from)) { $sql .= ' AND p.paid_at>=?'; $p[] = $from; }
if (valid_date($to)) { $sql .= ' AND p.paid_at<=?'; $p[] = $to; }
if ($tid) { $sql .= ' AND p.tenant_id=?'; $p[] = $tid; }
$stmt = $pdo->prepare($sql . ' ORDER BY p.paid_at DESC, p.id DESC LIMIT 1000'); $stmt->execute($p); $rows = $stmt->fetchAll();
$total = array_sum(array_map(fn($r) => $r['status'] === 'diterima' ? $r['amount'] : 0, $rows));

if (get('export') === 'xls') {
    export_xls('riwayat-transaksi-' . date('Ymd'), 'Riwayat Transaksi KOSTIFY', ['ID Transaksi', 'No. Tagihan', 'Penghuni', 'Kamar', 'Tanggal', 'Jumlah', 'Metode', 'Status'],
        array_map(fn($r) => [$r['payment_no'], $r['bill_no'], $r['full_name'], $r['room_number'], $r['paid_at'], $r['amount'], METHODS[$r['method']], PAY_STATUS[$r['status']][0]], $rows));
}
$tenants = $pdo->query('SELECT id, full_name FROM tenants ORDER BY full_name')->fetchAll();
$pageTitle = 'Riwayat Transaksi'; $active = 'history';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card mb-3 no-print"><div class="card-body"><form class="row g-2" method="get">
  <div class="col-md-3"><input name="q" class="form-control" placeholder="Cari ID / tagihan / nama / kamar" value="<?= e($q) ?>"></div>
  <div class="col-md-2"><select name="tenant" class="form-select"><option value="">Semua penghuni</option><?php foreach ($tenants as $t): ?><option value="<?= $t['id'] ?>" <?= $tid === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['full_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><select name="status" class="form-select"><option value="">Semua status</option><?php foreach (PAY_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><select name="method" class="form-select"><option value="">Semua metode</option><?php foreach (METHODS as $k => $l): ?><option value="<?= $k ?>" <?= $mt === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3 d-flex gap-2"><input type="date" name="from" class="form-control" value="<?= e($from) ?>" title="Dari"><input type="date" name="to" class="form-control" value="<?= e($to) ?>" title="Sampai"></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-funnel"></i> Terapkan</button><a class="btn btn-light" href="?">Reset</a>
    <a class="btn btn-outline-success ms-auto" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'xls']))) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
    <button type="button" class="btn btn-outline-danger" onclick="window.print()"><i class="bi bi-file-earmark-pdf"></i> PDF / Cetak</button></div>
</form></div></div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
  <thead><tr><th>ID transaksi</th><th>No. tagihan</th><th>Penghuni</th><th>Kamar</th><th>Tanggal</th><th>Jumlah</th><th>Metode</th><th>Status</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><?= e($r['payment_no']) ?></td><td><?= e($r['bill_no']) ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['room_number']) ?></td><td><?= e(tgl($r['paid_at'])) ?></td>
    <td><?= rupiah($r['amount']) ?></td><td><?= e(METHODS[$r['method']]) ?></td><td><?= badge_pay($r['status']) ?><?= $r['status'] === 'ditolak' && $r['note'] ? '<div class="small text-muted">' . e($r['note']) . '</div>' : '' ?></td>
    <td class="no-print text-end text-nowrap"><?php if ($r['proof']): ?><a target="_blank" class="btn btn-sm btn-outline-secondary" href="<?= url('file.php?type=proof&id=' . $r['id']) ?>"><i class="bi bi-image"></i></a> <?php endif; ?>
      <?php if ($r['status'] === 'diterima'): ?><a class="btn btn-sm btn-outline-primary" href="<?= url('receipt.php?id=' . $r['id']) ?>"><i class="bi bi-printer"></i> Bukti</a><?php endif; ?></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="text-center text-muted p-4">Tidak ada transaksi yang sesuai filter.</td></tr><?php endif; ?>
  </tbody><tfoot><tr><th colspan="5" class="text-end">Total diterima (sesuai filter)</th><th colspan="4"><?= rupiah($total) ?></th></tr></tfoot></table></div></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
