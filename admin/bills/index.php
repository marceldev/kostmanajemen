<?php
require_once __DIR__ . '/../../includes/init.php';
$user = require_role('admin');

if (is_post()) {
    csrf_verify();
    $act = post('action'); $id = (int)post('id');
    try {
        if ($act === 'generate') {
            $m = post('period') . '-01';
            if (!valid_date($m)) throw new RuntimeException('Periode tidak valid.');
            $n = generate_monthly($pdo, $m);
            flash($n ? 'success' : 'info', $n ? "$n tagihan baru dibuat untuk " . periode($m) . '.' : 'Tidak ada tagihan baru. Semua penghuni aktif sudah memiliki tagihan periode ini.');
        } elseif ($act === 'manual') {
            $m = post('period') . '-01'; $tid = (int)post('tenant_id');
            $extra = (float)post('extra_fee'); $rent = (float)post('rent_amount'); $due = post('due_date');
            if (!valid_date($m)) throw new RuntimeException('Periode tidak valid.');
            if ($rent <= 0 || $extra < 0) throw new RuntimeException('Nominal sewa harus lebih dari 0 dan biaya tambahan tidak boleh negatif.');
            if (!valid_date($due)) throw new RuntimeException('Tanggal jatuh tempo tidak valid.');
            if (!create_bill($pdo, $tid, $m, ['rent' => $rent, 'extra' => $extra, 'note' => post('extra_note'), 'due' => $due]))
                throw new RuntimeException('Tagihan gagal dibuat: penghuni tidak aktif/tanpa kamar, atau tagihan periode tersebut sudah ada.');
            flash('success', 'Tagihan manual dibuat.');
        } elseif ($act === 'update') {
            $b = $pdo->prepare('SELECT * FROM bills WHERE id=?'); $b->execute([$id]); $b = $b->fetch();
            if (!$b) throw new RuntimeException('Tagihan tidak ditemukan.');
            if ($b['status'] === 'lunas') throw new RuntimeException('Tagihan lunas tidak dapat diubah.');
            $extra = (float)post('extra_fee'); $due = post('due_date');
            if ($extra < 0 || !valid_date($due)) throw new RuntimeException('Data tidak valid.');
            if ($b['rent_amount'] + $extra + $b['late_fee'] < $b['paid_amount']) throw new RuntimeException('Total tidak boleh lebih kecil dari jumlah yang sudah dibayar.');
            $pdo->prepare('UPDATE bills SET extra_fee=?, extra_note=?, due_date=? WHERE id=?')->execute([$extra, post('extra_note') ?: null, $due, $id]);
            $pdo->prepare('UPDATE bills SET total=rent_amount+extra_fee+late_fee WHERE id=?')->execute([$id]);
            refresh_bill($pdo, $id);
            flash('success', 'Tagihan diperbarui.');
        } elseif ($act === 'delete') {
            $c = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE bill_id=?'); $c->execute([$id]);
            if ($c->fetchColumn()) throw new RuntimeException('Tagihan yang sudah memiliki transaksi pembayaran tidak dapat dihapus.');
            $pdo->prepare('DELETE FROM bills WHERE id=?')->execute([$id]);
            flash('success', 'Tagihan dihapus.');
        }
    } catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
    redirect('admin/bills/index.php');
}

$q = get('q'); $st = get('status'); $per = get('period');
$sql = 'SELECT b.*, t.full_name, r.room_number FROM bills b JOIN tenants t ON t.id=b.tenant_id JOIN rooms r ON r.id=b.room_id WHERE 1=1'; $p = [];
if ($q !== '') { $sql .= ' AND (t.full_name LIKE ? OR b.bill_no LIKE ? OR r.room_number LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
if (isset(BILL_STATUS[$st])) { $sql .= ' AND b.status=?'; $p[] = $st; }
if (preg_match('/^\d{4}-\d{2}$/', $per)) { $sql .= ' AND b.period=?'; $p[] = $per . '-01'; }
$stmt = $pdo->prepare($sql . ' ORDER BY b.period DESC, r.room_number LIMIT 300'); $stmt->execute($p); $rows = $stmt->fetchAll();
$tenants = $pdo->query("SELECT t.id, t.full_name, r.room_number, r.price FROM tenants t JOIN rooms r ON r.id=t.room_id WHERE t.status='aktif' ORDER BY t.full_name")->fetchAll();
$pageTitle = 'Tagihan'; $active = 'bills';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-2 justify-content-between">
  <form class="d-flex flex-wrap gap-2" method="get">
    <input name="q" class="form-control" style="width:200px" placeholder="Cari penghuni / no. tagihan" value="<?= e($q) ?>">
    <input type="month" name="period" class="form-control" style="width:170px" value="<?= e($per) ?>">
    <select name="status" class="form-select" style="width:190px"><option value="">Semua status</option>
      <?php foreach (BILL_STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <button class="btn btn-outline-primary"><i class="bi bi-funnel"></i> Filter</button>
  </form>
  <div class="d-flex gap-2">
    <form method="post" class="d-flex gap-2" data-confirm="Buat tagihan untuk semua penghuni aktif pada periode ini? Tagihan yang sudah ada tidak akan digandakan.">
      <?= csrf_field() ?><input type="hidden" name="action" value="generate"><input type="month" name="period" class="form-control" value="<?= date('Y-m') ?>" required>
      <button class="btn btn-accent text-nowrap"><i class="bi bi-magic"></i> Buat otomatis</button></form>
    <button class="btn btn-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#manualModal"><i class="bi bi-plus-lg"></i> Tagihan manual</button>
  </div>
</div></div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
  <thead><tr><th>No. tagihan</th><th>Penghuni</th><th>Kamar</th><th>Periode</th><th>Jatuh tempo</th><th>Sewa</th><th>Tambahan</th><th>Denda</th><th>Total</th><th>Dibayar</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $b): ?><tr>
    <td><?= e($b['bill_no']) ?><div class="small text-muted">Terbit <?= e(tgl($b['issue_date'])) ?></div></td><td><?= e($b['full_name']) ?></td><td><?= e($b['room_number']) ?></td>
    <td><?= e(periode($b['period'])) ?></td><td><?= e(tgl($b['due_date'])) ?></td><td><?= rupiah($b['rent_amount']) ?></td>
    <td><?= rupiah($b['extra_fee']) ?><?= $b['extra_note'] ? '<div class="small text-muted">' . e($b['extra_note']) . '</div>' : '' ?></td><td><?= rupiah($b['late_fee']) ?></td>
    <td><strong><?= rupiah($b['total']) ?></strong></td><td><?= rupiah($b['paid_amount']) ?></td><td><?= badge_bill($b['status']) ?></td>
    <td class="text-end text-nowrap"><?php if ($b['status'] !== 'lunas'): ?>
      <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal" data-row='<?= e(json_encode(['id' => $b['id'], 'extra_fee' => $b['extra_fee'], 'extra_note' => $b['extra_note'], 'due_date' => $b['due_date']])) ?>'><i class="bi bi-pencil"></i></button><?php endif; ?>
      <form method="post" class="d-inline" data-confirm="Hapus tagihan <?= e($b['bill_no']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="12" class="text-center text-muted p-4">Belum ada tagihan. Klik "Buat otomatis" untuk menerbitkan tagihan bulan ini.</td></tr><?php endif; ?>
</tbody></table></div></div>

<div class="modal fade" id="manualModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Tagihan manual</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="manual">
    <div class="col-12"><label class="form-label">Penghuni</label><select name="tenant_id" id="mTenant" class="form-select" required><option value="">- Pilih -</option>
      <?php foreach ($tenants as $t): ?><option value="<?= $t['id'] ?>" data-price="<?= (int)$t['price'] ?>"><?= e($t['full_name'] . ' - ' . $t['room_number']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Periode</label><input type="month" name="period" id="mPeriod" class="form-control" value="<?= date('Y-m') ?>" required></div>
    <div class="col-md-6"><label class="form-label">Jatuh tempo</label><input type="date" name="due_date" id="mDue" class="form-control" value="<?= bill_due_date(date('Y-m-01')) ?>" required></div>
    <div class="col-md-6"><label class="form-label">Nominal sewa (Rp)</label><input type="number" name="rent_amount" id="mRent" class="form-control" min="1" required></div>
    <div class="col-md-6"><label class="form-label">Biaya tambahan (Rp)</label><input type="number" name="extra_fee" class="form-control" min="0" value="0"></div>
    <div class="col-12"><label class="form-label">Keterangan biaya tambahan</label><input name="extra_note" class="form-control" maxlength="150" placeholder="mis. listrik kamar"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Buat tagihan</button></div>
</form></div></div>

<div class="modal fade" id="editModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Ubah tagihan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id">
    <div class="col-md-6"><label class="form-label">Biaya tambahan (Rp)</label><input type="number" name="extra_fee" class="form-control" min="0" required></div>
    <div class="col-md-6"><label class="form-label">Jatuh tempo</label><input type="date" name="due_date" class="form-control" required></div>
    <div class="col-12"><label class="form-label">Keterangan</label><input name="extra_note" class="form-control" maxlength="150"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<?php
$extraScripts = '<script>
const sel=document.getElementById("mTenant");
sel.addEventListener("change",()=>{document.getElementById("mRent").value=sel.selectedOptions[0].dataset.price||""});
document.getElementById("mPeriod").addEventListener("change",e=>{const d=' . (int)setting('due_day', 10) . ';if(e.target.value)document.getElementById("mDue").value=e.target.value+"-"+String(d).padStart(2,"0")});
</script>';
require __DIR__ . '/../../includes/footer.php'; ?>
