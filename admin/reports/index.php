<?php
require_once __DIR__ . '/../../includes/init.php';
require_role('admin');
$type = in_array(get('type'), ['harian', 'mingguan', 'bulanan', 'tahunan'], true) ? get('type') : 'bulanan';
$defaults = ['harian' => [date('Y-m-01'), date('Y-m-d')], 'mingguan' => [date('Y-m-d', strtotime('-83 days')), date('Y-m-d')], 'bulanan' => [date('Y-01-01'), date('Y-m-d')], 'tahunan' => [(date('Y') - 3) . '-01-01', date('Y-m-d')]];
$from = valid_date(get('from')) ? get('from') : $defaults[$type][0];
$to = valid_date(get('to')) ? get('to') : $defaults[$type][1];
if ($to < $from) [$from, $to] = [$to, $from];

// Ekspresi pengelompokan periode (SQL) untuk kolom tanggal
$grp = fn($c) => ['harian' => "DATE($c)", 'mingguan' => "DATE_SUB(DATE($c), INTERVAL WEEKDAY($c) DAY)", 'bulanan' => "DATE_FORMAT($c,'%Y-%m')", 'tahunan' => "YEAR($c)"][$type];
$inc = $pdo->prepare("SELECT {$grp('paid_at')} k, SUM(amount) v FROM payments WHERE status='diterima' AND paid_at BETWEEN ? AND ? GROUP BY k"); $inc->execute([$from, $to]); $inc = $inc->fetchAll(PDO::FETCH_KEY_PAIR);
$exp = $pdo->prepare("SELECT {$grp('expense_date')} k, SUM(amount) v FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY k"); $exp->execute([$from, $to]); $exp = $exp->fetchAll(PDO::FETCH_KEY_PAIR);
$keys = array_unique(array_merge(array_keys($inc), array_keys($exp))); sort($keys);
$label = function ($k) use ($type) {
    return match ($type) { 'harian' => tgl($k), 'mingguan' => 'Mgg ' . tgl($k), 'bulanan' => periode($k . '-01'), default => (string)$k };
};
$rowsT = [];
foreach ($keys as $k) $rowsT[] = [$label($k), (float)($inc[$k] ?? 0), (float)($exp[$k] ?? 0), (float)($inc[$k] ?? 0) - (float)($exp[$k] ?? 0)];
$income = array_sum(array_column($rowsT, 1)); $expense = array_sum(array_column($rowsT, 2));
$ou = $pdo->prepare("SELECT COALESCE(SUM(total-paid_amount),0) FROM bills WHERE status<>'lunas' AND due_date BETWEEN ? AND ?"); $ou->execute([$from, $to]); $unpaid = (float)$ou->fetchColumn();
$ol = $pdo->prepare("SELECT COALESCE(SUM(total-paid_amount),0) FROM bills WHERE status='terlambat' AND due_date BETWEEN ? AND ?"); $ol->execute([$from, $to]); $late = (float)$ol->fetchColumn();

if (get('export') === 'xls') {
    $out = array_map(fn($r) => [$r[0], $r[1], $r[2], $r[3]], $rowsT);
    $out[] = ['TOTAL', $income, $expense, $income - $expense];
    export_xls('laporan-keuangan-' . $type . '-' . date('Ymd'), "Laporan Keuangan $type ($from s/d $to)", ['Periode', 'Pendapatan', 'Pengeluaran', 'Laba Bersih'], $out);
}
$pageTitle = 'Laporan Keuangan'; $active = 'reports';
require __DIR__ . '/../../includes/header.php';
function rcard($lbl, $val, $cls = '') { echo '<div class="col-6 col-xl"><div class="card stat"><div><div class="val ' . $cls . '">' . rupiah($val) . '</div><div class="lbl">' . $lbl . '</div></div></div></div>'; }
?>
<div class="card mb-3 no-print"><div class="card-body"><form class="row g-2 align-items-end" method="get">
  <div class="col-md-2"><label class="form-label">Jenis laporan</label><select name="type" class="form-select"><?php foreach (['harian', 'mingguan', 'bulanan', 'tahunan'] as $t): ?><option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label">Dari</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
  <div class="col-md-2"><label class="form-label">Sampai</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
  <div class="col-md-6 d-flex gap-2 flex-wrap"><button class="btn btn-primary"><i class="bi bi-funnel"></i> Tampilkan</button>
    <a class="btn btn-outline-success" href="?<?= e(http_build_query(array_merge($_GET, ['type' => $type, 'from' => $from, 'to' => $to, 'export' => 'xls']))) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
    <button type="button" class="btn btn-outline-danger" onclick="window.print()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
    <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Cetak</button></div>
</form></div></div>
<div class="mb-3"><h5 class="mb-0"><?= e(setting('kost_name')) ?> - Laporan <?= e(ucfirst($type)) ?></h5><div class="text-muted small">Periode <?= e(tgl($from)) ?> s/d <?= e(tgl($to)) ?>. Pendapatan = pembayaran berstatus diterima.</div></div>
<div class="row g-3 mb-3">
  <?php rcard('Total pendapatan', $income, 'text-success'); rcard('Total pengeluaran', $expense, 'text-danger'); rcard('Keuntungan bersih', $income - $expense, $income - $expense >= 0 ? 'text-success' : 'text-danger');
        rcard('Tagihan belum dibayar', $unpaid); rcard('Pembayaran terlambat', $late, 'text-danger'); ?>
</div>
<div class="card mb-3"><div class="card-header">Grafik pendapatan vs pengeluaran</div><div class="card-body"><canvas id="rc" height="90"></canvas></div></div>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Periode</th><th class="text-end">Pendapatan</th><th class="text-end">Pengeluaran</th><th class="text-end">Laba bersih</th></tr></thead><tbody>
  <?php foreach ($rowsT as $r): ?><tr><td><?= e($r[0]) ?></td><td class="text-end"><?= rupiah($r[1]) ?></td><td class="text-end"><?= rupiah($r[2]) ?></td><td class="text-end <?= $r[3] < 0 ? 'text-danger' : '' ?>"><?= rupiah($r[3]) ?></td></tr>
  <?php endforeach; if (!$rowsT): ?><tr><td colspan="4" class="text-center text-muted p-4">Tidak ada transaksi pada periode ini.</td></tr><?php endif; ?>
</tbody><tfoot><tr><th>Total</th><th class="text-end"><?= rupiah($income) ?></th><th class="text-end"><?= rupiah($expense) ?></th><th class="text-end"><?= rupiah($income - $expense) ?></th></tr></tfoot></table></div></div>
<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script><script>
const rp=v=>"Rp "+Number(v).toLocaleString("id-ID");
new Chart(document.getElementById("rc"),{type:"bar",data:{labels:' . json_encode(array_column($rowsT, 0)) . ',datasets:[{label:"Pendapatan",data:' . json_encode(array_column($rowsT, 1)) . ',backgroundColor:"#1E3A5F"},{label:"Pengeluaran",data:' . json_encode(array_column($rowsT, 2)) . ',backgroundColor:"#38BDF8"}]},options:{plugins:{tooltip:{callbacks:{label:c=>c.dataset.label+": "+rp(c.parsed.y)}}},scales:{y:{ticks:{callback:rp}}}}});</script>';
require __DIR__ . '/../../includes/footer.php'; ?>
