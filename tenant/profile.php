<?php
require_once __DIR__ . '/../includes/init.php';
$user = require_role('tenant');
$t = my_tenant($pdo);
if (is_post()) {
    csrf_verify();
    try {
        if (post('action') === 'profile') {
            $name = post('full_name'); $email = strtolower(post('email')); $phone = post('phone');
            if (strlen_u($name) < 3) throw new RuntimeException('Nama minimal 3 karakter.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email tidak valid.');
            if ($phone !== '' && !preg_match('/^[0-9+\- ]{8,20}$/', $phone)) throw new RuntimeException('Nomor telepon tidak valid.');
            $d = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email=? AND id<>?'); $d->execute([$email, $user['id']]);
            if ($d->fetchColumn()) throw new RuntimeException('Email sudah dipakai akun lain.');
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET name=?, email=?, phone=? WHERE id=?')->execute([$name, $email, $phone ?: null, $user['id']]);
            $pdo->prepare('UPDATE tenants SET full_name=?, phone=?, address=? WHERE user_id=?')->execute([$name, $phone ?: null, post('address') ?: null, $user['id']]);
            $pdo->commit();
            flash('success', 'Profil diperbarui.');
        } else {
            $u = $pdo->prepare('SELECT password FROM users WHERE id=?'); $u->execute([$user['id']]);
            if (!password_verify($_POST['old'] ?? '', (string)$u->fetchColumn())) throw new RuntimeException('Password lama salah.');
            if (strlen($_POST['new'] ?? '') < 6 || $_POST['new'] !== ($_POST['new2'] ?? '')) throw new RuntimeException('Password baru minimal 6 karakter dan harus sama dengan konfirmasi.');
            $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($_POST['new'], PASSWORD_DEFAULT), $user['id']]);
            flash('success', 'Password diubah.');
        }
    } catch (RuntimeException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('danger', $ex->getMessage()); }
    redirect('tenant/profile.php');
}
$phone = $pdo->prepare('SELECT phone FROM users WHERE id=?'); $phone->execute([$user['id']]); $phone = $phone->fetchColumn();
$pageTitle = 'Profil'; $active = 'profile';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-3">
<div class="col-lg-7"><form method="post" class="card"><div class="card-header">Informasi profil</div><div class="card-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
  <div class="col-md-6"><label class="form-label">Nama lengkap</label><input name="full_name" class="form-control" required value="<?= e($t['full_name'] ?? $user['name']) ?>"></div>
  <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required value="<?= e($user['email']) ?>"></div>
  <div class="col-md-6"><label class="form-label">Telepon</label><input name="phone" class="form-control" value="<?= e($phone) ?>"></div>
  <div class="col-md-6"><label class="form-label">Kamar</label><input class="form-control" disabled value="<?= e($t['room_number'] ?? 'Belum ditempatkan') ?>"></div>
  <div class="col-12"><label class="form-label">Alamat</label><textarea name="address" class="form-control" rows="2"><?= e($t['address'] ?? '') ?></textarea></div>
  <div class="col-12"><button class="btn btn-primary">Simpan profil</button></div></div></form></div>
<div class="col-lg-5"><form method="post" class="card"><div class="card-header">Ganti password</div><div class="card-body"><?= csrf_field() ?><input type="hidden" name="action" value="password">
  <div class="mb-3"><label class="form-label">Password lama</label><input type="password" name="old" class="form-control" required></div>
  <div class="mb-3"><label class="form-label">Password baru</label><input type="password" name="new" class="form-control" required></div>
  <div class="mb-3"><label class="form-label">Ulangi password baru</label><input type="password" name="new2" class="form-control" required></div>
  <button class="btn btn-primary">Ubah password</button></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
