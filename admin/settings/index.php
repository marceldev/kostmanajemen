<?php
require_once __DIR__ . '/../../includes/init.php';
$user = require_role('admin');
if (is_post()) {
    csrf_verify();
    try {
        if (post('action') === 'settings') {
            foreach (['kost_name', 'kost_address', 'kost_phone', 'bank_name', 'bank_account', 'bank_holder', 'ewallet_info'] as $k) set_setting($k, post($k));
            $day = (int)post('due_day'); $late = (float)post('late_fee_amount'); $rem = (int)post('reminder_days');
            if ($day < 1 || $day > 28) throw new RuntimeException('Tanggal jatuh tempo harus antara 1 dan 28.');
            if ($late < 0 || $rem < 0 || $rem > 30) throw new RuntimeException('Nilai denda/pengingat tidak valid.');
            set_setting('due_day', (string)$day); set_setting('late_fee_amount', (string)$late); set_setting('reminder_days', (string)$rem);
            set_setting('auto_generate', isset($_POST['auto_generate']) ? '1' : '0'); set_setting('late_fee_enabled', isset($_POST['late_fee_enabled']) ? '1' : '0');
            flash('success', 'Pengaturan disimpan.');
        } elseif (post('action') === 'password') {
            $u = $pdo->prepare('SELECT password FROM users WHERE id=?'); $u->execute([$user['id']]);
            if (!password_verify($_POST['old'] ?? '', (string)$u->fetchColumn())) throw new RuntimeException('Password lama salah.');
            if (strlen($_POST['new'] ?? '') < 6 || $_POST['new'] !== ($_POST['new2'] ?? '')) throw new RuntimeException('Password baru minimal 6 karakter dan harus sama dengan konfirmasi.');
            $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($_POST['new'], PASSWORD_DEFAULT), $user['id']]);
            flash('success', 'Password diubah.');
        }
    } catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
    redirect('admin/settings/index.php');
}
$pageTitle = 'Pengaturan'; $active = 'settings';
require __DIR__ . '/../../includes/header.php';
$f = fn($k, $l, $t = 'text') => '<div class="col-md-6"><label class="form-label">' . $l . '</label><input type="' . $t . '" name="' . $k . '" class="form-control" value="' . e(setting($k)) . '"></div>';
?>
<div class="row g-3">
<div class="col-lg-8"><form method="post" class="card"><div class="card-header">Pengaturan kost &amp; tagihan</div><div class="card-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
  <?= $f('kost_name', 'Nama kost') ?><?= $f('kost_phone', 'Telepon') ?><div class="col-12"><label class="form-label">Alamat</label><input name="kost_address" class="form-control" value="<?= e(setting('kost_address')) ?>"></div>
  <?= $f('bank_name', 'Nama bank') ?><?= $f('bank_account', 'Nomor rekening') ?><?= $f('bank_holder', 'Atas nama') ?><?= $f('ewallet_info', 'Info e-wallet') ?>
  <div class="col-md-4"><label class="form-label">Tanggal jatuh tempo (1-28)</label><input type="number" name="due_day" min="1" max="28" class="form-control" value="<?= e(setting('due_day', 10)) ?>"></div>
  <div class="col-md-4"><label class="form-label">Pengingat (hari sebelum jatuh tempo)</label><input type="number" name="reminder_days" min="0" max="30" class="form-control" value="<?= e(setting('reminder_days', 3)) ?>"></div>
  <div class="col-md-4"><label class="form-label">Denda keterlambatan (Rp, sekali)</label><input type="number" name="late_fee_amount" min="0" class="form-control" value="<?= e(setting('late_fee_amount', 0)) ?>"></div>
  <div class="col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="auto_generate" id="ag" <?= setting('auto_generate') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="ag">Buat tagihan bulanan otomatis</label></div></div>
  <div class="col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="late_fee_enabled" id="lf" <?= setting('late_fee_enabled') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="lf">Aktifkan denda keterlambatan</label></div></div>
  <div class="col-12"><button class="btn btn-primary">Simpan pengaturan</button></div></div></form></div>
<div class="col-lg-4"><form method="post" class="card"><div class="card-header">Ganti password admin</div><div class="card-body"><?= csrf_field() ?><input type="hidden" name="action" value="password">
  <div class="mb-3"><label class="form-label">Password lama</label><input type="password" name="old" class="form-control" required></div>
  <div class="mb-3"><label class="form-label">Password baru</label><input type="password" name="new" class="form-control" required></div>
  <div class="mb-3"><label class="form-label">Ulangi password baru</label><input type="password" name="new2" class="form-control" required></div>
  <button class="btn btn-primary">Ubah password</button></div></form></div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
