<?php
require_once __DIR__ . '/../includes/init.php';
if (current_user()) redirect(home_for(current_user()['role']));
$errors = []; $in = ['name' => '', 'email' => '', 'phone' => ''];
if (is_post()) {
    csrf_verify();
    $in = ['name' => post('name'), 'email' => strtolower(post('email')), 'phone' => post('phone')];
    $pass = $_POST['password'] ?? ''; $conf = $_POST['password2'] ?? '';
    if (strlen_u($in['name']) < 3) $errors[] = 'Nama minimal 3 karakter.';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
    if ($in['phone'] !== '' && !preg_match('/^[0-9+\- ]{8,20}$/', $in['phone'])) $errors[] = 'Nomor telepon tidak valid.';
    if (strlen($pass) < 6) $errors[] = 'Password minimal 6 karakter.';
    if ($pass !== $conf) $errors[] = 'Konfirmasi password tidak cocok.';
    if (!$errors) {
        $c = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email=?'); $c->execute([$in['email']]);
        if ($c->fetchColumn()) $errors[] = 'Email sudah terdaftar.';
    }
    if (!$errors) {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO users (name,email,password,role,phone) VALUES (?,?,?,?,?)')->execute([$in['name'], $in['email'], password_hash($pass, PASSWORD_DEFAULT), 'tenant', $in['phone'] ?: null]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO tenants (user_id,full_name,phone,status) VALUES (?,?,?,"aktif")')->execute([$uid, $in['name'], $in['phone'] ?: null]);
        $pdo->commit();
        notify_admins('Penghuni baru mendaftar', $in['name'] . ' mendaftar dan menunggu penempatan kamar.', 'admin/tenants/index.php?room=none');
        flash('success', 'Pendaftaran berhasil. Silakan login. Pemilik kost akan menghubungkan akun Anda dengan kamar.');
        redirect('auth/login.php');
    }
}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Daftar - KOSTIFY</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= url('assets/css/style.css') ?>" rel="stylesheet"></head>
<body><div class="auth-form" style="min-height:100vh"><div class="box">
  <h2 class="h4 fw-bold mb-1">Daftar penghuni</h2><p class="text-muted">Buat akun untuk melihat dan membayar tagihan kost.</p>
  <?php if ($errors): ?><div class="alert alert-danger mb-3"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" novalidate><?= csrf_field() ?>
    <div class="mb-3"><label class="form-label">Nama lengkap</label><input name="name" class="form-control" required value="<?= e($in['name']) ?>"></div>
    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required value="<?= e($in['email']) ?>"></div>
    <div class="mb-3"><label class="form-label">Nomor telepon</label><input name="phone" class="form-control" value="<?= e($in['phone']) ?>"></div>
    <div class="row"><div class="col mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
    <div class="col mb-3"><label class="form-label">Ulangi password</label><input type="password" name="password2" class="form-control" required></div></div>
    <button class="btn btn-primary w-100">Buat akun</button>
  </form>
  <p class="text-center mt-3 mb-0">Sudah punya akun? <a href="<?= url('auth/login.php') ?>">Masuk</a></p>
</div></div></body></html>
