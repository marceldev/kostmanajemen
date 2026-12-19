<?php
/* ===== Autentikasi & hak akses ===== */

function current_user(): ?array { return $_SESSION['user'] ?? null; }
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }

function home_for(string $role): string { return $role === 'admin' ? 'admin/dashboard.php' : 'tenant/dashboard.php'; }

function require_login(): array {
    global $pdo;
    $u = current_user();
    if (!$u) redirect('auth/login.php');
    // Pastikan akun masih aktif di database
    $st = $pdo->prepare('SELECT id, name, email, role, is_active FROM users WHERE id=?');
    $st->execute([$u['id']]);
    $fresh = $st->fetch();
    if (!$fresh || !$fresh['is_active']) { session_destroy(); session_start(); flash('danger', 'Akun tidak aktif.'); redirect('auth/login.php'); }
    $_SESSION['user'] = $fresh;
    return $fresh;
}

function require_role(string $role): array {
    global $pdo;
    $u = require_login();
    if ($u['role'] !== $role) { flash('danger', 'Anda tidak memiliki akses ke halaman tersebut.'); redirect(home_for($u['role'])); }
    maintenance($pdo);
    return $u;
}

/** Data penghuni milik user login (null untuk admin). */
function my_tenant(PDO $pdo): ?array {
    $st = $pdo->prepare('SELECT t.*, r.room_number, r.room_type, r.price, r.facilities FROM tenants t LEFT JOIN rooms r ON r.id=t.room_id WHERE t.user_id=?');
    $st->execute([current_user()['id']]);
    return $st->fetch() ?: null;
}

function login_user(array $u): void {
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
    $_SESSION['maint_at'] = 0;
}
