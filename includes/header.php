<?php
/** Layout atas: <head>, sidebar sesuai role, dan navbar (lonceng notifikasi). Variabel: $pageTitle, $active */
$user = current_user();
$isAdmin = $user['role'] === 'admin';
$pendingCount = 0;
if ($isAdmin) $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status='menunggu'")->fetchColumn();

$menu = $isAdmin ? [
    ['dashboard', 'Dashboard', 'bi-speedometer2', 'admin/dashboard.php'],
    ['rooms', 'Data Kamar', 'bi-door-open', 'admin/rooms/index.php'],
    ['tenants', 'Data Penghuni', 'bi-people', 'admin/tenants/index.php'],
    ['bills', 'Tagihan', 'bi-receipt', 'admin/bills/index.php'],
    ['payments', 'Pembayaran', 'bi-cash-coin', 'admin/payments/index.php'],
    ['history', 'Riwayat Transaksi', 'bi-clock-history', 'admin/payments/history.php'],
    ['expenses', 'Pengeluaran', 'bi-wallet2', 'admin/expenses/index.php'],
    ['reports', 'Laporan Keuangan', 'bi-graph-up-arrow', 'admin/reports/index.php'],
    ['settings', 'Pengaturan', 'bi-gear', 'admin/settings/index.php'],
] : [
    ['dashboard', 'Dashboard', 'bi-house', 'tenant/dashboard.php'],
    ['bills', 'Tagihan Saya', 'bi-receipt', 'tenant/bills.php'],
    ['pay', 'Pembayaran', 'bi-cash-coin', 'tenant/payments.php'],
    ['history', 'Riwayat Pembayaran', 'bi-clock-history', 'tenant/history.php'],
    ['profile', 'Profil', 'bi-person-circle', 'tenant/profile.php'],
];
$unread = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0'); $unread->execute([$user['id']]); $unread = (int)$unread->fetchColumn();
$latest = $pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 6'); $latest->execute([$user['id']]); $latest = $latest->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'KOSTIFY') ?> - KOSTIFY</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= url(home_for($user['role'])) ?>"><i class="bi bi-building"></i> KOSTIFY</a>
  <div class="role-tag"><?= $isAdmin ? 'Pemilik Kost' : 'Penghuni' ?></div>
  <nav class="nav flex-column">
    <?php foreach ($menu as [$key, $label, $icon, $path]): ?>
      <a class="nav-link <?= ($active ?? '') === $key ? 'active' : '' ?>" href="<?= url($path) ?>">
        <i class="bi <?= $icon ?>"></i><span><?= e($label) ?></span>
        <?php if ($key === 'payments' && $pendingCount): ?><span class="badge rounded-pill bg-warning text-dark ms-auto"><?= $pendingCount ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <a class="nav-link mt-3" href="<?= url('auth/logout.php') ?>"><i class="bi bi-box-arrow-left"></i><span>Logout</span></a>
  </nav>
</aside>
<div class="sidebar-backdrop" id="backdrop"></div>
<div class="main">
  <header class="topbar">
    <button class="btn btn-light d-lg-none" id="menuBtn" aria-label="Menu"><i class="bi bi-list fs-5"></i></button>
    <h1 class="page-title"><?= e($pageTitle ?? '') ?></h1>
    <div class="ms-auto d-flex align-items-center gap-3">
      <div class="dropdown">
        <button class="btn btn-light position-relative" data-bs-toggle="dropdown" aria-label="Notifikasi">
          <i class="bi bi-bell fs-5"></i>
          <?php if ($unread): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $unread ?></span><?php endif; ?>
        </button>
        <div class="dropdown-menu dropdown-menu-end notif-menu p-0">
          <div class="px-3 py-2 fw-semibold border-bottom">Notifikasi</div>
          <?php foreach ($latest as $n): ?>
            <a class="dropdown-item notif-item <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= url('notifications.php?go=' . $n['id']) ?>">
              <div class="fw-semibold small"><?= e($n['title']) ?></div>
              <div class="small text-muted text-wrap"><?= e($n['message']) ?></div>
            </a>
          <?php endforeach; if (!$latest): ?><div class="p-3 text-muted small">Belum ada notifikasi.</div><?php endif; ?>
          <a class="dropdown-item text-center small py-2 border-top" href="<?= url('notifications.php') ?>">Lihat semua</a>
        </div>
      </div>
      <div class="user-chip"><span class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><span class="d-none d-md-inline"><?= e($user['name']) ?></span></div>
    </div>
  </header>
  <main class="content">
<?php show_flash(); ?>
