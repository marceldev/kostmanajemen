<?php
require_once __DIR__ . '/../../includes/init.php';
$user = require_role('admin');

if (is_post()) {
    csrf_verify();
    $act = post('action'); $id = (int)post('id');
    try {
        if ($act === 'save') {
            $d = ['full_name' => post('full_name'), 'email' => strtolower(post('email')), 'phone' => post('phone'), 'address' => post('address'), 'id_number' => post('id_number'),
                  'room_id' => (int)post('room_id') ?: null, 'start_date' => post('start_date'), 'end_date' => post('end_date'), 'status' => post('status')];
            $pass = $_POST['password'] ?? '';
            if (strlen_u($d['full_name']) < 3) throw new RuntimeException('Nama lengkap minimal 3 karakter.');
            if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            if ($d['phone'] !== '' && !preg_match('/^[0-9+\- ]{8,20}$/', $d['phone'])) throw new RuntimeException('Nomor telepon tidak valid.');
            if ($d['id_number'] !== '' && !preg_match('/^[0-9A-Za-z]{6,30}$/', $d['id_number'])) throw new RuntimeException('Nomor identitas tidak valid.');
            if (!in_array($d['status'], ['aktif', 'nonaktif'], true)) throw new RuntimeException('Status tidak valid.');
            foreach (['start_date', 'end_date'] as $k) { if ($d[$k] !== '' && !valid_date($d[$k])) throw new RuntimeException('Format tanggal tidak valid.'); $d[$k] = $d[$k] ?: null; }
            if ($d['start_date'] && $d['end_date'] && $d['end_date'] < $d['start_date']) throw new RuntimeException('Tanggal berakhir tidak boleh sebelum tanggal mulai.');
            if (!$id && strlen($pass) < 6) throw new RuntimeException('Password awal minimal 6 karakter.');
            if ($id && $pass !== '' && strlen($pass) < 6) throw new RuntimeException('Password baru minimal 6 karakter.');
            if ($d['status'] === 'nonaktif') $d['room_id'] = null;
            if ($d['room_id']) { // kamar harus tersedia atau sudah milik penghuni ini
                $r = $pdo->prepare('SELECT status FROM rooms WHERE id=?'); $r->execute([$d['room_id']]); $rs = $r->fetchColumn();
                $cur = $id ? $pdo->query('SELECT room_id FROM tenants WHERE id=' . $id)->fetchColumn() : null;
                if (!$rs) throw new RuntimeException('Kamar tidak ditemukan.');
                if ((int)$cur !== $d['room_id'] && $rs !== 'tersedia') throw new RuntimeException('Kamar yang dipilih tidak tersedia.');
            }
            $pdo->beginTransaction();
            if ($id) {
                $uid = (int)$pdo->query('SELECT user_id FROM tenants WHERE id=' . $id)->fetchColumn();
                $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email=? AND id<>?'); $dup->execute([$d['email'], $uid]);
                if ($dup->fetchColumn()) throw new RuntimeException('Email sudah dipakai akun lain.');
                $pdo->prepare('UPDATE users SET name=?,email=?,phone=?,is_active=? WHERE id=?')->execute([$d['full_name'], $d['email'], $d['phone'] ?: null, $d['status'] === 'aktif' ? 1 : 0, $uid]);
                if ($pass !== '') $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
                assign_room($pdo, $id, $d['room_id'], $d['start_date']);
                $pdo->prepare('UPDATE tenants SET full_name=?,phone=?,address=?,id_number=?,start_date=?,end_date=?,status=? WHERE id=?')
                    ->execute([$d['full_name'], $d['phone'] ?: null, $d['address'] ?: null, $d['id_number'] ?: null, $d['start_date'], $d['end_date'], $d['status'], $id]);
                flash('success', 'Data penghuni diperbarui.');
            } else {
                $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email=?'); $dup->execute([$d['email']]);
                if ($dup->fetchColumn()) throw new RuntimeException('Email sudah terdaftar.');
                $pdo->prepare('INSERT INTO users (name,email,password,role,phone) VALUES (?,?,?,?,?)')->execute([$d['full_name'], $d['email'], password_hash($pass, PASSWORD_DEFAULT), 'tenant', $d['phone'] ?: null]);
                $uid = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO tenants (user_id,full_name,phone,address,id_number,start_date,end_date,status) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$uid, $d['full_name'], $d['phone'] ?: null, $d['address'] ?: null, $d['id_number'] ?: null, $d['start_date'] ?: date('Y-m-d'), $d['end_date'], $d['status']]);
                assign_room($pdo, (int)$pdo->lastInsertId(), $d['room_id'], $d['start_date']);
                flash('success', 'Penghuni ditambahkan. Berikan email dan password awal kepada penghuni.');
            }
            $pdo->commit();
        } elseif ($act === 'deactivate') {
            $pdo->beginTransaction();
            assign_room($pdo, $id, null, null);
            $pdo->prepare("UPDATE tenants SET status='nonaktif', end_date=COALESCE(end_date,CURDATE()) WHERE id=?")->execute([$id]);
            $pdo->prepare('UPDATE users SET is_active=0 WHERE id=(SELECT user_id FROM tenants WHERE id=?)')->execute([$id]);
            $pdo->commit();
            flash('success', 'Penghuni dinonaktifkan dan kamar dikosongkan.');
        } elseif ($act === 'delete') {
            $c = $pdo->prepare('SELECT COUNT(*) FROM bills WHERE tenant_id=?'); $c->execute([$id]);
            if ($c->fetchColumn()) throw new RuntimeException('Penghuni memiliki riwayat tagihan sehingga tidak dapat dihapus. Gunakan fitur Nonaktifkan.');
            $pdo->beginTransaction();
            assign_room($pdo, $id, null, null);
            $pdo->prepare('DELETE FROM users WHERE id=(SELECT user_id FROM tenants WHERE id=?)')->execute([$id]); // tenants ikut terhapus (CASCADE)
            $pdo->commit();
            flash('success', 'Penghuni dihapus.');
        }
    } catch (RuntimeException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('danger', $ex->getMessage()); }
    redirect('admin/tenants/index.php');
}

$q = get('q'); $st = get('status'); $rm = get('room');
$sql = 'SELECT t.*, u.email, r.room_number FROM tenants t JOIN users u ON u.id=t.user_id LEFT JOIN rooms r ON r.id=t.room_id WHERE 1=1'; $p = [];
if ($q !== '') { $sql .= ' AND (t.full_name LIKE ? OR u.email LIKE ? OR t.phone LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
if (in_array($st, ['aktif', 'nonaktif'], true)) { $sql .= ' AND t.status=?'; $p[] = $st; }
if ($rm === 'none') $sql .= " AND t.room_id IS NULL AND t.status='aktif'";
$stmt = $pdo->prepare($sql . ' ORDER BY t.status, t.full_name'); $stmt->execute($p); $rows = $stmt->fetchAll();
$freeRooms = $pdo->query("SELECT id, room_number, room_type, price FROM rooms WHERE status='tersedia' ORDER BY room_number")->fetchAll();
$allRooms = $pdo->query('SELECT id, room_number, room_type, status FROM rooms ORDER BY room_number')->fetchAll();
$pageTitle = 'Data Penghuni'; $active = 'tenants';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card"><div class="card-body d-flex flex-wrap gap-2 justify-content-between">
  <form class="d-flex flex-wrap gap-2" method="get">
    <input name="q" class="form-control" style="width:220px" placeholder="Cari nama / email / telepon" value="<?= e($q) ?>">
    <select name="status" class="form-select" style="width:150px"><option value="">Semua status</option><option value="aktif" <?= $st === 'aktif' ? 'selected' : '' ?>>Aktif</option><option value="nonaktif" <?= $st === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option></select>
    <select name="room" class="form-select" style="width:190px"><option value="">Semua penghuni</option><option value="none" <?= $rm === 'none' ? 'selected' : '' ?>>Belum punya kamar</option></select>
    <button class="btn btn-outline-primary"><i class="bi bi-search"></i> Cari</button>
  </form>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#tenantModal" data-reset data-title="Tambah penghuni"><i class="bi bi-person-plus"></i> Tambah penghuni</button>
</div>
<div class="table-responsive"><table class="table table-hover mb-0">
  <thead><tr><th>Nama</th><th>Kontak</th><th>Kamar</th><th>Mulai</th><th>Berakhir</th><th>Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
  <?php foreach ($rows as $t): ?><tr>
    <td><strong><?= e($t['full_name']) ?></strong></td>
    <td class="small"><?= e($t['email']) ?><div class="text-muted"><?= e($t['phone'] ?? '-') ?></div></td>
    <td><?= $t['room_number'] ? e($t['room_number']) : '<span class="badge text-bg-light border">Belum ada kamar</span>' ?></td>
    <td><?= e(tgl($t['start_date'])) ?></td><td><?= e(tgl($t['end_date'])) ?></td>
    <td><?= $t['status'] === 'aktif' ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' ?></td>
    <td class="text-end text-nowrap">
      <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin/tenants/detail.php?id=' . $t['id']) ?>" title="Detail"><i class="bi bi-eye"></i></a>
      <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#tenantModal" data-title="Edit penghuni" data-row='<?= e(json_encode($t + ['password' => ''])) ?>'><i class="bi bi-pencil"></i></button>
      <?php if ($t['status'] === 'aktif'): ?><form method="post" class="d-inline" data-confirm="Nonaktifkan <?= e($t['full_name']) ?>? Kamar akan dikosongkan."><?= csrf_field() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-outline-warning" title="Nonaktifkan"><i class="bi bi-person-dash"></i></button></form><?php endif; ?>
      <form method="post" class="d-inline" data-confirm="Hapus permanen <?= e($t['full_name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button></form>
    </td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted p-4">Belum ada data penghuni.</td></tr><?php endif; ?>
</tbody></table></div></div>

<div class="modal fade" id="tenantModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Tambah penghuni</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
    <div class="col-md-6"><label class="form-label">Nama lengkap</label><input name="full_name" class="form-control" required></div>
    <div class="col-md-6"><label class="form-label">Email (untuk login)</label><input type="email" name="email" class="form-control" required></div>
    <div class="col-md-6"><label class="form-label">Nomor telepon</label><input name="phone" class="form-control"></div>
    <div class="col-md-6"><label class="form-label">Nomor identitas (opsional)</label><input name="id_number" class="form-control" maxlength="30"></div>
    <div class="col-12"><label class="form-label">Alamat asal</label><textarea name="address" class="form-control" rows="2"></textarea></div>
    <div class="col-md-6"><label class="form-label">Kamar</label><select name="room_id" class="form-select" data-default=""><option value="">- Belum ditempatkan -</option>
      <?php $ids = array_column($freeRooms, 'id'); foreach ($allRooms as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['room_number'] . ' - ' . $r['room_type'] . ' (' . $r['status'] . ')') ?></option><?php endforeach; ?></select>
      <div class="form-text">Hanya kamar berstatus tersedia (atau kamar penghuni ini) yang dapat dipilih.</div></div>
    <div class="col-md-6"><label class="form-label">Status</label><select name="status" class="form-select" data-default="aktif"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></div>
    <div class="col-md-6"><label class="form-label">Tanggal mulai tinggal</label><input type="date" name="start_date" class="form-control"></div>
    <div class="col-md-6"><label class="form-label">Tanggal berakhir sewa</label><input type="date" name="end_date" class="form-control"></div>
    <div class="col-12"><label class="form-label">Password <small class="text-muted">(wajib untuk penghuni baru; kosongkan saat edit bila tidak diganti)</small></label><input type="password" name="password" class="form-control" autocomplete="new-password"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
