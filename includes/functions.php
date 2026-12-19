<?php
/* ===== Helper umum KOSTIFY ===== */

const BULAN = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const BILL_STATUS = [
    'belum_dibayar' => ['Belum dibayar', 'secondary'],
    'menunggu_konfirmasi' => ['Menunggu konfirmasi', 'info'],
    'dibayar_sebagian' => ['Dibayar sebagian', 'warning'],
    'lunas' => ['Lunas', 'success'],
    'terlambat' => ['Terlambat', 'danger'],
];
const PAY_STATUS = ['menunggu' => ['Menunggu verifikasi', 'warning'], 'diterima' => ['Diterima', 'success'], 'ditolak' => ['Ditolak', 'danger']];
const METHODS = ['transfer' => 'Transfer Bank', 'ewallet' => 'E-Wallet', 'tunai' => 'Tunai'];

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function rupiah($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function tgl($d): string {
    if (!$d) return '-';
    $t = strtotime($d);
    return date('d', $t) . ' ' . substr(BULAN[(int)date('n', $t)], 0, 3) . ' ' . date('Y', $t);
}
function periode($d): string { $t = strtotime($d); return BULAN[(int)date('n', $t)] . ' ' . date('Y', $t); }
function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . url($path)); exit; }
function post(string $k, string $d = ''): string { return trim((string)($_POST[$k] ?? $d)); }
function get(string $k, string $d = ''): string { return trim((string)($_GET[$k] ?? $d)); }
function valid_date(string $d): bool { $x = DateTime::createFromFormat('Y-m-d', $d); return $x && $x->format('Y-m-d') === $d; }

function badge(array $map, string $key): string {
    [$label, $color] = $map[$key] ?? [$key, 'secondary'];
    return '<span class="badge text-bg-' . $color . '">' . e($label) . '</span>';
}
function badge_bill(string $s): string { return badge(BILL_STATUS, $s); }
function badge_pay(string $s): string { return badge(PAY_STATUS, $s); }

/* ---- Flash message ---- */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function show_flash(): void {
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        echo '<div class="alert alert-' . e($t) . ' alert-dismissible fade show" role="alert">' . e($m) .
             '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
}

/* ---- CSRF ---- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_verify(): void {
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$ok) { http_response_code(419); exit('Sesi formulir tidak valid. Silakan kembali dan muat ulang halaman.'); }
}
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }

/* ---- Pengaturan aplikasi ---- */
function setting(string $key, $default = '') {
    global $pdo; static $cache = null;
    if ($cache === null) $cache = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $cache[$key] ?? $default;
}
function set_setting(string $key, string $value): void {
    global $pdo;
    $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')->execute([$key, $value]);
}

/* ---- Upload file aman ---- */
// Mengembalikan nama file baru, null jika tidak ada file, atau melempar RuntimeException jika tidak valid.
function upload_file(string $field, string $subdir, array $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], int $maxMb = 2): ?string {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload file gagal (kode ' . $f['error'] . ').');
    if ($f['size'] > $maxMb * 1024 * 1024) throw new RuntimeException("Ukuran file maksimal {$maxMb} MB.");
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) throw new RuntimeException('Tipe file tidak diizinkan. Gunakan: ' . implode(', ', array_unique($allowed)) . '.');
    $dir = APP_ROOT . '/assets/uploads/' . $subdir;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('File tidak dapat disimpan.');
    return $name;
}
function delete_upload(?string $name, string $subdir): void {
    if ($name && preg_match('/^[a-f0-9]+\.[a-z]+$/', $name)) @unlink(APP_ROOT . '/assets/uploads/' . $subdir . '/' . $name);
}
const PROOF_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

/* ---- Notifikasi ---- */
function notify(int $userId, string $title, string $msg, string $link = '', ?string $ukey = null): void {
    global $pdo;
    $pdo->prepare('INSERT IGNORE INTO notifications (user_id,title,message,link,ukey) VALUES (?,?,?,?,?)')->execute([$userId, $title, $msg, $link, $ukey]);
}
function notify_admins(string $title, string $msg, string $link = '', ?string $ukey = null): void {
    global $pdo;
    foreach ($pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN) as $id) notify((int)$id, $title, $msg, $link, $ukey);
}

/* ---- Tagihan ---- */
function bill_due_date(string $period): string {
    $day = max(1, min(28, (int)setting('due_day', 10)));
    return date('Y-m-', strtotime($period)) . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
}

/** Membuat satu tagihan. Return ID, atau 0 bila tagihan periode tsb sudah ada (anti-duplikat via UNIQUE key). */
function create_bill(PDO $pdo, int $tenantId, string $period, array $o = []): int {
    $t = $pdo->prepare('SELECT t.*, r.price FROM tenants t JOIN rooms r ON r.id = t.room_id WHERE t.id = ? AND t.status = "aktif"');
    $t->execute([$tenantId]);
    $tn = $t->fetch();
    if (!$tn) return 0;
    $period = date('Y-m-01', strtotime($period));
    $rent = $o['rent'] ?? $tn['price'];
    $extra = (float)($o['extra'] ?? 0);
    $due = $o['due'] ?? bill_due_date($period);
    $st = $pdo->prepare('INSERT IGNORE INTO bills (bill_no,tenant_id,room_id,period,issue_date,due_date,rent_amount,extra_fee,extra_note,total) VALUES (?,?,?,?,CURDATE(),?,?,?,?,?)');
    $st->execute(['TMP' . bin2hex(random_bytes(6)), $tenantId, $tn['room_id'], $period, $due, $rent, $extra, $o['note'] ?? null, $rent + $extra]);
    if ($st->rowCount() === 0) return 0;
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE bills SET bill_no = ? WHERE id = ?')->execute(['INV-' . date('Ym', strtotime($period)) . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $id]);
    $bn = $pdo->query("SELECT bill_no FROM bills WHERE id=$id")->fetchColumn();
    notify((int)$tn['user_id'], 'Tagihan baru diterbitkan', "Tagihan $bn periode " . periode($period) . ' sebesar ' . rupiah($rent + $extra) . ', jatuh tempo ' . tgl($due) . '.', 'tenant/bills.php');
    return $id;
}

/** Membuat tagihan untuk semua penghuni aktif yang punya kamar pada periode tertentu. */
function generate_monthly(PDO $pdo, string $period): int {
    $period = date('Y-m-01', strtotime($period));
    $end = date('Y-m-t', strtotime($period));
    $st = $pdo->prepare('SELECT id FROM tenants WHERE status="aktif" AND room_id IS NOT NULL AND (start_date IS NULL OR start_date <= ?) AND (end_date IS NULL OR end_date >= ?)');
    $st->execute([$end, $period]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) if (create_bill($pdo, (int)$tid, $period)) $n++;
    return $n;
}

/** Hitung ulang paid_amount, denda, total, dan status tagihan dari data pembayaran yang valid. */
function refresh_bill(PDO $pdo, int $billId): void {
    $b = $pdo->prepare('SELECT * FROM bills WHERE id = ?'); $b->execute([$billId]); $b = $b->fetch();
    if (!$b) return;
    $s = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='diterima' THEN amount END),0) paid, SUM(status='menunggu') pending FROM payments WHERE bill_id = ?");
    $s->execute([$billId]); $s = $s->fetch();
    $paid = (float)$s['paid']; $pending = (int)$s['pending'];
    $overdue = date('Y-m-d') > $b['due_date'];
    $late = (float)$b['late_fee'];
    // Denda flat dikenakan satu kali ketika lewat jatuh tempo dan sewa belum lunas.
    if ($late == 0 && $overdue && setting('late_fee_enabled', '0') === '1' && $paid < $b['rent_amount'] + $b['extra_fee']) {
        $late = (float)setting('late_fee_amount', 0);
    }
    $total = $b['rent_amount'] + $b['extra_fee'] + $late;
    if ($paid >= $total) $status = 'lunas';
    elseif ($pending > 0) $status = 'menunggu_konfirmasi';
    elseif ($paid > 0) $status = 'dibayar_sebagian';
    elseif ($overdue) $status = 'terlambat';
    else $status = 'belum_dibayar';
    if ($status === 'dibayar_sebagian' && $overdue) $status = 'terlambat';
    $pdo->prepare('UPDATE bills SET late_fee=?, total=?, paid_amount=?, status=? WHERE id=?')->execute([$late, $total, $paid, $status, $billId]);
}

/** Sisa yang masih boleh dibayar (total - sudah diterima - sedang menunggu verifikasi). */
function bill_payable(PDO $pdo, int $billId): float {
    $st = $pdo->prepare("SELECT b.total - COALESCE(SUM(CASE WHEN p.status IN ('diterima','menunggu') THEN p.amount END),0) FROM bills b LEFT JOIN payments p ON p.bill_id=b.id WHERE b.id=? GROUP BY b.id");
    $st->execute([$billId]);
    return max(0, (float)$st->fetchColumn());
}

/** Tugas berkala: tagihan otomatis, update status/denda, pengingat. Dibatasi tiap 2 menit per sesi. */
function maintenance(PDO $pdo): void {
    if (($_SESSION['maint_at'] ?? 0) > time() - 120) return;
    $_SESSION['maint_at'] = time();
    if (setting('auto_generate', '1') === '1') generate_monthly($pdo, date('Y-m-01'));
    foreach ($pdo->query("SELECT id FROM bills WHERE status <> 'lunas'")->fetchAll(PDO::FETCH_COLUMN) as $id) refresh_bill($pdo, (int)$id);

    $days = (int)setting('reminder_days', 3);
    $rows = $pdo->query("SELECT b.id, b.bill_no, b.due_date, b.status, b.total - b.paid_amount sisa, t.user_id, t.full_name, r.room_number
                         FROM bills b JOIN tenants t ON t.id=b.tenant_id JOIN rooms r ON r.id=b.room_id WHERE b.status <> 'lunas'")->fetchAll();
    $today = date('Y-m-d'); $limit = date('Y-m-d', strtotime("+$days days"));
    foreach ($rows as $r) {
        if ($r['due_date'] >= $today && $r['due_date'] <= $limit) {
            notify((int)$r['user_id'], 'Pengingat pembayaran', "Tagihan {$r['bill_no']} jatuh tempo " . tgl($r['due_date']) . ', sisa ' . rupiah($r['sisa']) . '.', 'tenant/payments.php?bill=' . $r['id'], "remind-{$r['id']}-$today");
            notify_admins('Tagihan mendekati jatuh tempo', "{$r['full_name']} (kamar {$r['room_number']}) - {$r['bill_no']} jatuh tempo " . tgl($r['due_date']) . '.', 'admin/bills/index.php', "due-{$r['id']}");
        } elseif ($r['status'] === 'terlambat' || ($r['due_date'] < $today && $r['status'] !== 'menunggu_konfirmasi')) {
            notify((int)$r['user_id'], 'Tagihan terlambat', "Tagihan {$r['bill_no']} sudah melewati jatuh tempo. Segera lakukan pembayaran.", 'tenant/payments.php?bill=' . $r['id'], "late-t-{$r['id']}-$today");
            notify_admins('Tagihan terlambat', "{$r['full_name']} (kamar {$r['room_number']}) terlambat membayar {$r['bill_no']}.", 'admin/bills/index.php?status=terlambat', "late-{$r['id']}");
        }
    }
}

/* ---- Penempatan kamar ---- */
function assign_room(PDO $pdo, int $tenantId, ?int $newRoom, ?string $start): void {
    $t = $pdo->prepare('SELECT room_id FROM tenants WHERE id=?'); $t->execute([$tenantId]); $old = $t->fetchColumn();
    $old = $old ? (int)$old : null;
    if ($old === $newRoom) return;
    if ($old) {
        $pdo->prepare('UPDATE room_assignments SET end_date=CURDATE() WHERE tenant_id=? AND end_date IS NULL')->execute([$tenantId]);
        $pdo->prepare("UPDATE rooms SET status='tersedia' WHERE id=? AND status='terisi'")->execute([$old]);
    }
    if ($newRoom) {
        $r = $pdo->prepare('SELECT price FROM rooms WHERE id=?'); $r->execute([$newRoom]);
        $pdo->prepare('INSERT INTO room_assignments (tenant_id,room_id,start_date,rent_price) VALUES (?,?,?,?)')->execute([$tenantId, $newRoom, $start ?: date('Y-m-d'), $r->fetchColumn()]);
        $pdo->prepare("UPDATE rooms SET status='terisi' WHERE id=?")->execute([$newRoom]);
    }
    $pdo->prepare('UPDATE tenants SET room_id=? WHERE id=?')->execute([$newRoom, $tenantId]);
}

function export_xls(string $filename, string $title, array $head, array $rows): never {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    echo "\xEF\xBB\xBF<html><head><meta charset='utf-8'></head><body><h3>" . e($title) . "</h3><table border='1'><tr>";
    foreach ($head as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr>';
    foreach ($rows as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>' . e($c) . '</td>'; echo '</tr>'; }
    echo '</table></body></html>';
    exit;
}

/** Panjang string; memakai mbstring bila tersedia. */
function strlen_u(string $s): int { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); }
