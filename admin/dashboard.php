<?php
require_once __DIR__ . '/../includes/init.php';
$user = require_role('admin');
$pageTitle = 'Dashboard'; $active = 'dashboard';
$q = fn($sql, $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); })();
$month = date('Y-m-01');
$rooms = $pdo->query("SELECT COUNT(*) total, SUM(status='tersedia') tersedia, SUM(status='terisi') terisi, SUM(status='perbaikan') perbaikan FROM rooms")->fetch();
$stat = [
    'tenants' => $q("SELECT COUNT(*) FROM tenants WHERE status='aktif' AND room_id IS NOT NULL"),
    'bill_month' => $q('SELECT COALESCE(SUM(total),0) FROM bills WHERE period=?', [$month]),
    'received' => $q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='diterima' AND paid_at BETWEEN ? AND LAST_DAY(?)", [$month, $month]),
    'unpaid' => $q("SELECT COALESCE(SUM(total-paid_amount),0) FROM bills WHERE status<>'lunas'"),
    'unpaid_n' => $q("SELECT COUNT(*) FROM bills WHERE status<>'lunas'"),
    'pending' => $q("SELECT COUNT(*) FROM payments WHERE status='menunggu'"),
];
// Pendapatan 6 bulan terakhir (hanya pembayaran diterima)
$labels = $income = $expense = [];
for ($i = 5; $i >= 0; $i--) {
    $m = date('Y-m-01', strtotime("-$i month"));
    $labels[] = substr(BULAN[(int)date('n', strtotime($m))], 0, 3) . ' ' . date('y', strtotime($m));
    $income[] = (float)$q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='diterima' AND paid_at BETWEEN ? AND LAST_DAY(?)", [$m, $m]);
    $expense[] = (float)$q('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND LAST_DAY(?)', [$m, $m]);
}
$recent = $pdo->query("SELECT p.*, t.full_name, r.room_number FROM payments p JOIN tenants t ON t.id=p.tenant_id JOIN bills b ON b.id=p.bill_id JOIN rooms r ON r.id=b.room_id ORDER BY p.id DESC LIMIT 6")->fetchAll();
$due = $pdo->query("SELECT b.*, t.full_name, r.room_number FROM bills b JOIN tenants t ON t.id=b.tenant_id JOIN rooms r ON r.id=b.room_id WHERE b.status<>'lunas' AND b.due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) ORDER BY b.due_date LIMIT 6")->fetchAll();
$act = $pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 6'); $act->execute([$user['id']]); $act = $act->fetchAll();
$occ = $rooms['total'] ? round($rooms['terisi'] / $rooms['total'] * 100) : 0;
require __DIR__ . '/../includes/header.php';
function stat_card($icon, $cls, $val, $lbl) { echo '<div class="col-6 col-xl-3"><div class="card stat"><div class="ico ' . $cls . '"><i class="bi ' . $icon . '"></i></div><div><div class="val">' . $val . '</div><div class="lbl">' . $lbl . '</div></div></div></div>'; }
?>
<div class="row g-3 mb-3">
  <?php stat_card('bi-door-open', '', (int)$rooms['total'], 'Total kamar');
        stat_card('bi-door-closed', 'ok', (int)$rooms['tersedia'], 'Kamar tersedia');
        stat_card('bi-key', '', (int)$rooms['terisi'], 'Kamar terisi (' . $occ . '%)');
        stat_card('bi-people', '', (int)$stat['tenants'], 'Penghuni aktif');
        stat_card('bi-receipt', '', rupiah($stat['bill_month']), 'Tagihan bulan ini');
        stat_card('bi-cash-stack', 'ok', rupiah($stat['received']), 'Pembayaran diterima bulan ini');
        stat_card('bi-exclamation-circle', 'bad', rupiah($stat['unpaid']), 'Belum dibayar (' . (int)$stat['unpaid_n'] . ' tagihan)');
        stat_card('bi-hourglass-split', 'warn', (int)$stat['pending'], 'Menunggu verifikasi'); ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-header">Pendapatan &amp; pengeluaran 6 bulan terakhir</div><div class="card-body"><canvas id="cIncome" height="110"></canvas></div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header">Tingkat keterisian kamar</div><div class="card-body"><canvas id="cOcc" height="200"></canvas></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between">Pembayaran terbaru <a class="small" href="<?= url('admin/payments/history.php') ?>">Semua</a></div>
    <div class="table-responsive"><table class="table mb-0"><tbody>
    <?php foreach ($recent as $p): ?><tr><td><strong><?= e($p['full_name']) ?></strong><div class="small text-muted">Kamar <?= e($p['room_number']) ?> &middot; <?= e(tgl($p['paid_at'])) ?></div></td><td class="text-end"><?= rupiah($p['amount']) ?><div><?= badge_pay($p['status']) ?></div></td></tr>
    <?php endforeach; if (!$recent): ?><tr><td class="text-center text-muted p-4">Belum ada pembayaran.</td></tr><?php endif; ?></tbody></table></div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between">Tagihan mendekati jatuh tempo <a class="small" href="<?= url('admin/bills/index.php') ?>">Semua</a></div>
    <div class="table-responsive"><table class="table mb-0"><tbody>
    <?php foreach ($due as $b): ?><tr><td><strong><?= e($b['full_name']) ?></strong><div class="small text-muted">Kamar <?= e($b['room_number']) ?> &middot; jatuh tempo <?= e(tgl($b['due_date'])) ?></div></td><td class="text-end"><?= rupiah($b['total'] - $b['paid_amount']) ?><div><?= badge_bill($b['status']) ?></div></td></tr>
    <?php endforeach; if (!$due): ?><tr><td class="text-center text-muted p-4">Tidak ada tagihan yang mendekati jatuh tempo.</td></tr><?php endif; ?></tbody></table></div></div></div>
  <div class="col-12"><div class="card"><div class="card-header">Aktivitas terbaru penghuni</div><div class="list-group list-group-flush">
    <?php foreach ($act as $n): ?><a href="<?= url('notifications.php?go=' . $n['id']) ?>" class="list-group-item list-group-item-action"><strong><?= e($n['title']) ?></strong> <span class="text-muted">- <?= e($n['message']) ?></span> <small class="text-muted float-end"><?= e(date('d M H:i', strtotime($n['created_at']))) ?></small></a>
    <?php endforeach; if (!$act): ?><div class="p-4 text-center text-muted">Belum ada aktivitas.</div><?php endif; ?></div></div></div>
</div>
<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script><script>
const rp=v=>"Rp "+Number(v).toLocaleString("id-ID");
new Chart(document.getElementById("cIncome"),{type:"bar",data:{labels:' . json_encode($labels) . ',datasets:[{label:"Pendapatan",data:' . json_encode($income) . ',backgroundColor:"#1E3A5F"},{label:"Pengeluaran",data:' . json_encode($expense) . ',backgroundColor:"#38BDF8"}]},options:{plugins:{tooltip:{callbacks:{label:c=>c.dataset.label+": "+rp(c.parsed.y)}}},scales:{y:{ticks:{callback:rp}}}}});
new Chart(document.getElementById("cOcc"),{type:"doughnut",data:{labels:["Terisi","Tersedia","Perbaikan"],datasets:[{data:[' . (int)$rooms['terisi'] . ',' . (int)$rooms['tersedia'] . ',' . (int)$rooms['perbaikan'] . '],backgroundColor:["#1E3A5F","#22c55e","#f97316"]}]},options:{cutout:"62%"}});
</script>';
require __DIR__ . '/../includes/footer.php'; ?>
