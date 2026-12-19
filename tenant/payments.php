<?php
require_once __DIR__ . '/../includes/init.php';
$user = require_role('tenant');
$t = my_tenant($pdo);
if (!$t) redirect('tenant/dashboard.php');

if (is_post()) {
    csrf_verify();
    $bid = (int)post('bill_id'); $amt = (float)post('amount'); $method = post('method'); $date = post('paid_at');
    $uploaded = null;
    try {
        if (!in_array($method, ['transfer', 'ewallet'], true)) throw new RuntimeException('Pilih metode pembayaran. Pembayaran tunai dicatat langsung oleh pemilik kost.');
        if (!valid_date($date) || $date > date('Y-m-d')) throw new RuntimeException('Tanggal pembayaran tidak valid.');
        $pdo->beginTransaction();
        // Validasi kepemilikan: tagihan harus milik penghuni yang login
        $b = $pdo->prepare('SELECT * FROM bills WHERE id=? AND tenant_id=? FOR UPDATE'); $b->execute([$bid, $t['id']]); $b = $b->fetch();
        if (!$b) throw new RuntimeException('Tagihan tidak ditemukan.');
        if ($b['status'] === 'lunas') throw new RuntimeException('Tagihan ini sudah lunas.');
        $max = bill_payable($pdo, $bid);
        if ($max <= 0) throw new RuntimeException('Seluruh sisa tagihan sudah memiliki pembayaran yang menunggu verifikasi.');
        if ($amt <= 0 || $amt > $max) throw new RuntimeException('Jumlah harus lebih dari 0 dan tidak melebihi ' . rupiah($max) . '.');
        $uploaded = upload_file('proof', 'proofs', PROOF_TYPES, 3);
        if (!$uploaded) throw new RuntimeException('Bukti transfer wajib diunggah (JPG, PNG, atau PDF, maks 3 MB).');
        $pdo->prepare("INSERT INTO payments (payment_no,bill_id,tenant_id,amount,method,proof,paid_at,status) VALUES (?,?,?,?,?,?,?,'menunggu')")
            ->execute(['TMP' . bin2hex(random_bytes(6)), $bid, $t['id'], $amt, $method, $uploaded, $date]);
        $pid = (int)$pdo->lastInsertId();
        $no = 'PAY-' . date('Ymd') . '-' . str_pad((string)$pid, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE payments SET payment_no=? WHERE id=?')->execute([$no, $pid]);
        refresh_bill($pdo, $bid);
        $pdo->commit();
        notify_admins('Bukti pembayaran diunggah', $t['full_name'] . ' (kamar ' . $t['room_number'] . ') mengunggah bukti ' . rupiah($amt) . ' untuk ' . $b['bill_no'] . '.', 'admin/payments/index.php');
        flash('success', "Bukti pembayaran terkirim ($no). Status: menunggu verifikasi pemilik kost.");
        redirect('tenant/history.php');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        delete_upload($uploaded, 'proofs');
        flash('danger', $ex->getMessage());
        redirect('tenant/payments.php?bill=' . $bid);
    }
}
$s = $pdo->prepare("SELECT * FROM bills WHERE tenant_id=? AND status<>'lunas' ORDER BY period"); $s->execute([$t['id']]); $bills = $s->fetchAll();
foreach ($bills as &$b) $b['payable'] = bill_payable($pdo, (int)$b['id']); unset($b);
$sel = (int)get('bill', $bills[0]['id'] ?? 0);
$pageTitle = 'Pembayaran'; $active = 'pay';
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$bills): ?><div class="alert alert-success">Tidak ada tagihan yang harus dibayar. Terima kasih!</div><?php else: ?>
<div class="row g-3">
  <div class="col-lg-7"><form method="post" enctype="multipart/form-data" class="card"><div class="card-header">Kirim pembayaran</div><div class="card-body row g-3">
    <?= csrf_field() ?>
    <div class="col-12"><label class="form-label">Tagihan yang dibayar</label><select name="bill_id" id="bill" class="form-select" required>
      <?php foreach ($bills as $b): ?><option value="<?= $b['id'] ?>" data-payable="<?= (int)$b['payable'] ?>" <?= $sel === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['bill_no'] . ' - ' . periode($b['period']) . ' - sisa ' . rupiah($b['total'] - $b['paid_amount'])) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Nominal pembayaran (Rp)</label><input type="number" name="amount" id="amt" class="form-control" min="1" required><div class="form-text" id="hint"></div></div>
    <div class="col-md-6"><label class="form-label">Tanggal transfer</label><input type="date" name="paid_at" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
    <div class="col-12"><label class="form-label">Metode pembayaran</label>
      <div class="d-flex gap-3"><div class="form-check"><input class="form-check-input" type="radio" name="method" value="transfer" id="m1" checked><label class="form-check-label" for="m1">Transfer bank</label></div>
      <div class="form-check"><input class="form-check-input" type="radio" name="method" value="ewallet" id="m2"><label class="form-check-label" for="m2">E-wallet</label></div></div></div>
    <div class="col-12"><label class="form-label">Unggah bukti transfer (JPG/PNG/PDF, maks 3 MB)</label><input type="file" name="proof" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required></div>
    <div class="col-12"><button class="btn btn-primary"><i class="bi bi-send"></i> Kirim bukti pembayaran</button></div>
  </div></form></div>
  <div class="col-lg-5"><div class="card"><div class="card-header">Tujuan pembayaran</div><div class="card-body">
    <p class="mb-1 text-muted small">Transfer bank</p><div class="fw-bold fs-5"><?= e(setting('bank_name')) ?> <?= e(setting('bank_account')) ?></div><div>a.n. <?= e(setting('bank_holder')) ?></div>
    <hr><p class="mb-1 text-muted small">E-wallet</p><div><?= e(setting('ewallet_info')) ?></div>
    <hr><p class="mb-0 small text-muted"><i class="bi bi-info-circle"></i> Pembayaran tunai: serahkan langsung kepada pemilik kost, lalu pemilik akan mencatatnya di sistem. Transfer baru dianggap sah setelah diverifikasi pemilik kost.</p></div></div></div>
</div>
<?php endif;
$extraScripts = '<script>const bs=document.getElementById("bill"),am=document.getElementById("amt"),h=document.getElementById("hint");
function sync(){if(!bs)return;const m=bs.selectedOptions[0].dataset.payable;am.value=m;am.max=m;h.textContent="Maksimal Rp "+Number(m).toLocaleString("id-ID")+" (boleh dicicil)"}
bs?.addEventListener("change",sync);sync();</script>';
require __DIR__ . '/../includes/footer.php'; ?>
