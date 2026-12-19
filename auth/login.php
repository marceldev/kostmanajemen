<?php
require_once __DIR__ . '/../includes/init.php';
if (current_user()) redirect(home_for(current_user()['role']));
$role = get('role', $_POST['role'] ?? 'tenant') === 'admin' ? 'admin' : 'tenant';
$error = '';
if (is_post()) {
    csrf_verify();
    $email = strtolower(post('email')); $pass = $_POST['password'] ?? '';
    if (($_SESSION['fail_until'] ?? 0) > time()) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam beberapa menit.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $pass === '') {
        $error = 'Masukkan email yang valid dan password.';
    } else {
        $st = $pdo->prepare('SELECT * FROM users WHERE email = ?'); $st->execute([$email]); $u = $st->fetch();
        if ($u && $u['is_active'] && $u['role'] === $role && password_verify($pass, $u['password'])) {
            unset($_SESSION['fails'], $_SESSION['fail_until']);
            login_user($u);
            redirect(home_for($u['role']));
        }
        $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
        if ($_SESSION['fails'] >= 5) { $_SESSION['fail_until'] = time() + 300; $_SESSION['fails'] = 0; }
        $error = 'Email atau password salah, atau akun tidak sesuai dengan jenis login.';
    }
}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - KOSTIFY</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= url('assets/css/style.css') ?>" rel="stylesheet"></head>
<body><div class="auth-wrap">
  <section class="auth-hero">
    <div class="fs-4 fw-bold mb-4"><i class="bi bi-building text-info"></i> KOSTIFY</div>
    <h1>Kelola kost tanpa buku catatan.</h1>
    <ul class="list-unstyled mt-3">
      <li><i class="bi bi-check2-circle text-info"></i> Tagihan bulanan terbit otomatis</li>
      <li><i class="bi bi-check2-circle text-info"></i> Bukti transfer diverifikasi dalam satu layar</li>
      <li><i class="bi bi-check2-circle text-info"></i> Laporan pemasukan dan pengeluaran siap cetak</li>
    </ul>
  </section>
  <section class="auth-form"><div class="box">
    <h2 class="h4 fw-bold mb-1">Masuk</h2>
    <p class="text-muted">Pilih jenis akun Anda.</p>
    <ul class="nav nav-pills mb-3">
      <li class="nav-item"><a class="nav-link <?= $role === 'tenant' ? 'active' : '' ?>" href="?role=tenant">Penghuni</a></li>
      <li class="nav-item"><a class="nav-link <?= $role === 'admin' ? 'active' : '' ?>" href="?role=admin">Pemilik Kost</a></li>
    </ul>
    <?php show_flash(); if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="role" value="<?= $role ?>">
      <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
      <button class="btn btn-primary w-100">Masuk</button>
    </form>
    <?php if ($role === 'tenant'): ?><p class="text-center mt-3 mb-0">Belum punya akun? <a href="<?= url('auth/register.php') ?>">Daftar sebagai penghuni</a></p><?php endif; ?>
  </div></section>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
