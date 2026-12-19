<?php
require_once __DIR__ . '/../../includes/init.php';
$user = require_role('admin');

if (is_post()) {
    csrf_verify();
    $act = post('action'); $id = (int)post('id');
    try {
        if ($act === 'approve' || $act === 'reject') {
            $pdo->beginTransaction();
            $p = $pdo->prepare('SELECT p.*, t.user_id, b.bill_no FROM payments p JOIN tenants t ON t.id=p.tenant_id JOIN bills b ON b.id=p.bill_id WHERE p.id=? FOR UPDATE'); $p->execute([$id]); $p = $p->fetch();
            if (!$p) throw new RuntimeException('Transaksi tidak ditemukan.');
            $new = $act === 'approve' ? 'diterima' : 'ditolak';
            // Hanya transaksi berstatus "menunggu" yang bisa diproses -> mencegah verifikasi ganda.
            $u = $pdo->prepare("UPDATE payments SET status=?, verified_by=?, verified_at=NOW(), note=? WHERE id=? AND status='menunggu'");
            $u->execute([$new, $user['id'], post('note') ?: null, $id]);
            if ($u->rowCount() !== 1) throw new RuntimeException('Transaksi ini sudah diverifikasi sebelumnya.');
            refresh_bill($pdo, (int)$p['bill_id']);
            $pdo->commit();
            if ($act === 'approve') {
                notify((int)$p['user_id'], 'Pembayaran berhasil diverifikasi', "Pembayaran {$p['payment_no']} sebesar " . rupiah($p['amount']) . ' untuk tagihan ' . $p['bill_no'] . ' diterima.', 'tenant/history.php');
                notify((int)$p['user_id'], 'Bukti pembayaran tersedia', "Bukti pembayaran {$p['payment_no']} dapat dicetak di Riwayat Pembayaran.", 'receipt.php?id=' . $id);
                flash('success', 'Pembayaran diterima dan tagihan diperbarui.');
            } else {
                notify((int)$p['user_id'], 'Pembayaran ditolak', "Pembayaran {$p['payment_no']} ditolak" . (post('note') ? ': ' . post('note') : '.') . ' Silakan kirim ulang bukti yang benar.', 'tenant/payments.php?bill=' . $p['bill_id']);
                flash('warning', 'Pembayaran ditolak dan penghuni diberi tahu.');
            }
        } elseif ($act === 'cash') {
            $bid = (int)post('bill_id'); $amt = (float)post('amount'); $date = post('paid_at');
            if (!valid_date($date) || $date > date('Y-m-d')) throw new RuntimeException('Tanggal pembayaran tidak valid.');
            $pdo->beginTransaction();
            $b = $pdo->prepare('SELECT b.*, t.user_id FROM bills b JOIN tenants t ON t.id=b.tenant_id WHERE b.id=? FOR UPDATE'); $b->execute([$bid]); $b = $b->fetch();
            if (!$b) throw new RuntimeException('Tagihan tidak ditemukan.');
            $max = bill_payable($pdo, $bid);
            if ($amt <= 0 || $amt > $max) throw new RuntimeException('Jumlah harus lebih dari 0 dan tidak melebihi sisa tagihan (' . rupiah($max) . ').');
            $pdo->prepare("INSERT INTO payments (payment_no,bill_id,tenant_id,amount,method,paid_at,status,note,verified_by,verified_at) VALUES (?,?,?,?, 'tunai',?, 'diterima',?,?,NOW())")
                ->execute(['TMP' . bin2hex(random_bytes(6)), $bid, $b['tenant_id'], $amt, $date, post('note') ?: 'Pembayaran tunai', $user['id']]);
            $pid = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE payments SET payment_no=? WHERE id=?')->execute(['PAY-' . date('Ymd') . '-' . str_pad((string)$pid, 4, '0', STR_PAD_LEFT), $pid]);
            refresh_bill($pdo, $bid);
            $pdo->commit();
            notify((int)$b['user_id'], 'Pembayaran tunai dicatat', 'Pembayaran tunai ' . rupiah($amt) . ' untuk tagihan ' . $b['bill_no'] . ' telah dicatat. Bukti tersedia.', 'receipt.php?id=' . $pid);
            flash('success', 'Pembayaran tunai dicatat.');
        }
    } catch (RuntimeException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('danger', $ex->getMessage()); }
    redirect('admin/payments/index.php');
}

$pending = $pdo->query("SELECT p.*, t.full_name, b.bill_no, b.total, b.paid_amount, r.room_number FROM payments p JOIN tenants t ON t.id=p.tenant_id JOIN bills b ON b.id=p.bill_id JOIN rooms r ON r.id=b.room_id WHERE p.status='menunggu' ORDER BY p.id")->fetchAll();
$open = $pdo->query("SELECT b.id, b.bill_no, b.period, t.full_name, r.room_number FROM bills b JOIN tenants t ON t.id=b.tenant_id JOIN rooms r ON r.id=b.room_id WHERE b.status<>'lunas' ORDER BY t.full_name, b.period")->fetchAll();
foreach ($open as &$o) $o['payable'] = bill_payable($pdo, (int)$o['id']); unset($o);
$open = array_filter($open, fn($o) => $o['payable'] > 0);
$pageTitle = 'Pembayaran'; $active = 'payments';
require __DIR__ . '/../../includes/header.php';
?>
<div class="row g-3">
<div class="col-12"><div class="card"><div class="card-header d-flex justify-content-between align-items-center">Menunggu verifikasi (<?= count($pending) ?>)
  <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#cashModal"><i class="bi bi-cash"></i> Catat pembayaran tunai</button></div>
<div class="table-responsive"><table class="table mb-0"><thead><tr><th>ID</th><th>Penghuni</th><th>Tagihan</th><th>Tgl bayar</th><th>Jumlah</th><th>Metode</th><th>Bukti</th><th class="text-end">Keputusan</th></tr></thead><tbody>
<?php foreach ($pending as $p): ?><tr>
  <td><?= e($p['payment_no']) ?></td><td><strong><?= e($p['full_name']) ?></strong><div class="small text-muted">Kamar <?= e($p['room_number']) ?></div></td>
  <td><?= e($p['bill_no']) ?><div class="small text-muted">Sisa <?= rupiah($p['total'] - $p['paid_amount']) ?></div></td><td><?= e(tgl($p['paid_at'])) ?></td><td><strong><?= rupiah($p['amount']) ?></strong></td><td><?= e(METHODS[$p['method']]) ?></td>
  <td><?= $p['proof'] ? '<a target="_blank" class="btn btn-sm btn-outline-secondary" href="' . url('file.php?type=proof&id=' . $p['id']) . '"><i class="bi bi-image"></i> Lihat</a>' : '-' ?></td>
  <td class="text-end text-nowrap">
    <form method="post" class="d-inline" data-confirm="Terima pembayaran <?= e(rupiah($p['amount'])) ?> dari <?= e($p['full_name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-sm btn-success"><i class="bi bi-check-lg"></i> Terima</button></form>
    <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal" data-row='<?= e(json_encode(['id' => $p['id'], 'note' => ''])) ?>'><i class="bi bi-x-lg"></i> Tolak</button></td></tr>
<?php endforeach; if (!$pending): ?><tr><td colspan="8" class="text-center text-muted p-4">Tidak ada pembayaran yang menunggu verifikasi.</td></tr><?php endif; ?>
</tbody></table></div></div></div></div>

<div class="modal fade" id="rejectModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Tolak pembayaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id">
    <label class="form-label">Alasan penolakan</label><input name="note" class="form-control" maxlength="200" required placeholder="mis. nominal tidak sesuai / bukti tidak terbaca"></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger">Tolak pembayaran</button></div>
</form></div></div>

<div class="modal fade" id="cashModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Catat pembayaran tunai</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="cash">
    <div class="col-12"><label class="form-label">Tagihan</label><select name="bill_id" id="cBill" class="form-select" required><option value="">- Pilih tagihan -</option>
      <?php foreach ($open as $o): ?><option value="<?= $o['id'] ?>" data-max="<?= (int)$o['payable'] ?>"><?= e($o['full_name'] . ' - ' . $o['room_number'] . ' - ' . periode($o['period']) . ' (sisa ' . rupiah($o['payable']) . ')') ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Jumlah diterima (Rp)</label><input type="number" name="amount" id="cAmt" class="form-control" min="1" required></div>
    <div class="col-md-6"><label class="form-label">Tanggal</label><input type="date" name="paid_at" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
    <div class="col-12"><label class="form-label">Catatan</label><input name="note" class="form-control" maxlength="200" placeholder="opsional"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan pembayaran</button></div>
</form></div></div>
<?php $extraScripts = '<script>const cb=document.getElementById("cBill");cb.addEventListener("change",()=>{const m=cb.selectedOptions[0].dataset.max||"";document.getElementById("cAmt").value=m;document.getElementById("cAmt").max=m});</script>';
require __DIR__ . '/../../includes/footer.php'; ?>
