<?php
require_once __DIR__ . '/../../includes/init.php';
$user = require_role('admin');
const CATS = ['Listrik', 'Air', 'Internet/Wi-Fi', 'Kebersihan', 'Perbaikan Fasilitas', 'Lainnya'];

if (is_post()) {
    csrf_verify();
    $act = post('action'); $id = (int)post('id');
    try {
        if ($act === 'save') {
            $d = ['expense_date' => post('expense_date'), 'category' => post('category'), 'description' => post('description'), 'amount' => (float)post('amount')];
            if (!valid_date($d['expense_date'])) throw new RuntimeException('Tanggal tidak valid.');
            if (!in_array($d['category'], CATS, true)) throw new RuntimeException('Kategori tidak valid.');
            if ($d['description'] === '') throw new RuntimeException('Keterangan wajib diisi.');
            if ($d['amount'] <= 0) throw new RuntimeException('Nominal harus lebih dari 0.');
            $proof = upload_file('proof', 'expenses', PROOF_TYPES, 3);
            if ($id) {
                $old = $pdo->prepare('SELECT proof FROM expenses WHERE id=?'); $old->execute([$id]); $old = $old->fetchColumn();
                $pdo->prepare('UPDATE expenses SET expense_date=?,category=?,description=?,amount=?' . ($proof ? ',proof=?' : '') . ' WHERE id=?')->execute(array_merge(array_values($d), $proof ? [$proof] : [], [$id]));
                if ($proof) delete_upload($old, 'expenses');
                flash('success', 'Pengeluaran diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO expenses (expense_date,category,description,amount,proof,created_by) VALUES (?,?,?,?,?,?)')->execute(array_merge(array_values($d), [$proof, $user['id']]));
                flash('success', 'Pengeluaran dicatat.');
            }
        } elseif ($act === 'delete') {
            $old = $pdo->prepare('SELECT proof FROM expenses WHERE id=?'); $old->execute([$id]); delete_upload($old->fetchColumn(), 'expenses');
            $pdo->prepare('DELETE FROM expenses WHERE id=?')->execute([$id]);
            flash('success', 'Pengeluaran dihapus.');
        }
    } catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
    redirect('admin/expenses/index.php');
}
$month = get('month', date('Y-m')); $cat = get('category');
$sql = 'SELECT * FROM expenses WHERE 1=1'; $p = [];
if (preg_match('/^\d{4}-\d{2}$/', $month)) { $sql .= ' AND expense_date BETWEEN ? AND LAST_DAY(?)'; array_push($p, $month . '-01', $month . '-01'); }
if (in_array($cat, CATS, true)) { $sql .= ' AND category=?'; $p[] = $cat; }
$stmt = $pdo->prepare($sql . ' ORDER BY expense_date DESC, id DESC'); $stmt->execute($p); $rows = $stmt->fetchAll();
$total = array_sum(array_column($rows, 'amount'));
$pageTitle = 'Pengeluaran'; $active = 'expenses';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card"><div class="card-body d-flex flex-wrap gap-2 justify-content-between">
  <form class="d-flex flex-wrap gap-2" method="get"><input type="month" name="month" class="form-control" style="width:170px" value="<?= e($month) ?>">
    <select name="category" class="form-select" style="width:200px"><option value="">Semua kategori</option><?php foreach (CATS as $c): ?><option <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
    <button class="btn btn-outline-primary"><i class="bi bi-funnel"></i> Filter</button></form>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#expModal" data-reset data-title="Catat pengeluaran"><i class="bi bi-plus-lg"></i> Catat pengeluaran</button></div>
<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th>Nominal</th><th>Bukti</th><th class="text-end">Aksi</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e(tgl($r['expense_date'])) ?></td><td><?= e($r['category']) ?></td><td><?= e($r['description']) ?></td><td><?= rupiah($r['amount']) ?></td>
  <td><?= $r['proof'] ? '<a target="_blank" href="' . url('file.php?type=expense&id=' . $r['id']) . '">Lihat</a>' : '-' ?></td>
  <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#expModal" data-title="Edit pengeluaran" data-row='<?= e(json_encode($r)) ?>'><i class="bi bi-pencil"></i></button>
  <form method="post" class="d-inline" data-confirm="Hapus pengeluaran ini?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-center text-muted p-4">Belum ada pengeluaran pada filter ini.</td></tr><?php endif; ?>
</tbody><tfoot><tr><th colspan="3" class="text-end">Total</th><th colspan="3"><?= rupiah($total) ?></th></tr></tfoot></table></div></div>
<div class="modal fade" id="expModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Catat pengeluaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
    <div class="col-md-6"><label class="form-label">Tanggal</label><input type="date" name="expense_date" class="form-control" required data-default="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></div>
    <div class="col-md-6"><label class="form-label">Kategori</label><select name="category" class="form-select"><?php foreach (CATS as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label">Keterangan</label><input name="description" class="form-control" required maxlength="255"></div>
    <div class="col-md-6"><label class="form-label">Nominal (Rp)</label><input type="number" name="amount" class="form-control" min="1" required></div>
    <div class="col-md-6"><label class="form-label">Bukti (opsional, JPG/PNG/PDF)</label><input type="file" name="proof" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
