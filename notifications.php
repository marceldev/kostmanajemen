<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();
if (isset($_GET['go'])) { // tandai dibaca lalu buka tautan notifikasi
    $st = $pdo->prepare('SELECT link FROM notifications WHERE id=? AND user_id=?'); $st->execute([(int)$_GET['go'], $user['id']]); $link = $st->fetchColumn();
    $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?')->execute([(int)$_GET['go'], $user['id']]);
    redirect($link && !preg_match('#^https?:|//#', $link) ? $link : 'notifications.php');
}
if (is_post()) { csrf_verify(); $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$user['id']]); redirect('notifications.php'); }
$pageTitle = 'Notifikasi'; $active = '';
$st = $pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100'); $st->execute([$user['id']]); $rows = $st->fetchAll();
require __DIR__ . '/includes/header.php';
?>
<div class="card"><div class="card-header d-flex justify-content-between align-items-center">Semua notifikasi
  <form method="post"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Tandai semua dibaca</button></form></div>
  <div class="list-group list-group-flush">
  <?php foreach ($rows as $n): ?>
    <a class="list-group-item list-group-item-action <?= $n['is_read'] ? '' : 'bg-info-subtle' ?>" href="<?= url('notifications.php?go=' . $n['id']) ?>">
      <div class="d-flex justify-content-between"><strong><?= e($n['title']) ?></strong><small class="text-muted"><?= e(date('d M Y H:i', strtotime($n['created_at']))) ?></small></div>
      <div class="text-muted"><?= e($n['message']) ?></div></a>
  <?php endforeach; if (!$rows): ?><div class="p-4 text-center text-muted">Belum ada notifikasi.</div><?php endif; ?>
  </div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
