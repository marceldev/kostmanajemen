<?php
// Penyaji file privat (bukti pembayaran & pengeluaran) dengan pemeriksaan hak akses.
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$type = get('type'); $id = (int)get('id');
$file = null; $dir = '';
if ($type === 'proof') {
    $st = $pdo->prepare('SELECT p.proof, t.user_id FROM payments p JOIN tenants t ON t.id=p.tenant_id WHERE p.id=?'); $st->execute([$id]); $r = $st->fetch();
    if ($r && ($user['role'] === 'admin' || (int)$r['user_id'] === (int)$user['id'])) { $file = $r['proof']; $dir = 'proofs'; }
} elseif ($type === 'expense' && $user['role'] === 'admin') {
    $st = $pdo->prepare('SELECT proof FROM expenses WHERE id=?'); $st->execute([$id]); $file = $st->fetchColumn(); $dir = 'expenses';
}
$path = $file ? APP_ROOT . '/assets/uploads/' . $dir . '/' . basename($file) : '';
if (!$file || !is_file($path)) { http_response_code(404); exit('File tidak ditemukan atau Anda tidak berhak mengaksesnya.'); }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($path));
readfile($path);
