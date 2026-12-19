<?php
require_once __DIR__ . '/../../includes/init.php';
$user = require_role('admin');
$STATUS = ['tersedia' => ['Tersedia', 'success'], 'terisi' => ['Terisi', 'primary'], 'perbaikan' => ['Perbaikan', 'warning']];

if (is_post()) {
    csrf_verify();
    $act = post('action'); $id = (int)post('id');
    try {
        if ($act === 'save') {
            $d = ['room_number' => post('room_number'), 'room_type' => post('room_type'), 'price' => (float)post('price'), 'facilities' => post('facilities'), 'description' => post('description'), 'status' => post('status')];
            if ($d['room_number'] === '' || $d['room_type'] === '') throw new RuntimeException('Nomor dan tipe kamar wajib diisi.');
            if ($d['price'] <= 0) throw new RuntimeException('Harga sewa harus lebih dari 0.');
            if (!isset($STATUS[$d['status']])) throw new RuntimeException('Status tidak valid.');
            $dup = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_number=? AND id<>?'); $dup->execute([$d['room_number'], $id]);
            if ($dup->fetchColumn()) throw new RuntimeException('Nomor kamar sudah digunakan.');
            $occupied = false;
            if ($id) { $o = $pdo->prepare("SELECT COUNT(*) FROM tenants WHERE room_id=? AND status='aktif'"); $o->execute([$id]); $occupied = (bool)$o->fetchColumn(); }
            // Status "terisi" dikelola otomatis oleh penempatan penghuni.
            if ($occupied) $d['status'] = 'terisi'; elseif ($d['status'] === 'terisi') $d['status'] = 'tersedia';
            $photo = upload_file('photo', 'rooms');
            if ($id) {
                $old = $pdo->prepare('SELECT photo FROM rooms WHERE id=?'); $old->execute([$id]); $old = $old->fetchColumn();
                $pdo->prepare('UPDATE rooms SET room_number=?,room_type=?,price=?,facilities=?,description=?,status=?' . ($photo ? ',photo=?' : '') . ' WHERE id=?')
                    ->execute(array_merge(array_values($d), $photo ? [$photo] : [], [$id]));
                if ($photo) delete_upload($old, 'rooms');
                flash('success', 'Data kamar diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO rooms (room_number,room_type,price,facilities,description,status,photo) VALUES (?,?,?,?,?,?,?)')->execute(array_merge(array_values($d), [$photo]));
                flash('success', 'Kamar baru ditambahkan.');
            }
        } elseif ($act === 'delete') {
            $c = $pdo->prepare('SELECT (SELECT COUNT(*) FROM tenants WHERE room_id=:i) + (SELECT COUNT(*) FROM bills WHERE room_id=:i) + (SELECT COUNT(*) FROM room_assignments WHERE room_id=:i)');
            $c->execute(['i' => $id]);
            if ($c->fetchColumn()) throw new RuntimeException('Kamar tidak dapat dihapus karena memiliki riwayat penghuni/tagihan. Ubah statusnya menjadi "Perbaikan" bila tidak digunakan.');
            $old = $pdo->prepare('SELECT photo FROM rooms WHERE id=?'); $old->execute([$id]); delete_upload($old->fetchColumn(), 'rooms');
            $pdo->prepare('DELETE FROM rooms WHERE id=?')->execute([$id]);
            flash('success', 'Kamar dihapus.');
        }
    } catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
    redirect('admin/rooms/index.php');
}

$q = get('q'); $st = get('status');
$sql = 'SELECT r.*, (SELECT full_name FROM tenants t WHERE t.room_id=r.id AND t.status="aktif" LIMIT 1) tenant FROM rooms r WHERE 1=1'; $p = [];
if ($q !== '') { $sql .= ' AND (room_number LIKE ? OR room_type LIKE ? OR facilities LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
if (isset($STATUS[$st])) { $sql .= ' AND status=?'; $p[] = $st; }
$stmt = $pdo->prepare($sql . ' ORDER BY room_number'); $stmt->execute($p); $rows = $stmt->fetchAll();
$pageTitle = 'Data Kamar'; $active = 'rooms';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card"><div class="card-body d-flex flex-wrap gap-2 justify-content-between">
  <form class="d-flex flex-wrap gap-2" method="get">
    <input name="q" class="form-control" style="width:220px" placeholder="Cari kamar / fasilitas" value="<?= e($q) ?>">
    <select name="status" class="form-select" style="width:160px"><option value="">Semua status</option>
      <?php foreach ($STATUS as $k => [$l]): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <button class="btn btn-outline-primary"><i class="bi bi-search"></i> Cari</button>
  </form>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#roomModal" data-reset data-title="Tambah kamar"><i class="bi bi-plus-lg"></i> Tambah kamar</button>
</div>
<div class="table-responsive"><table class="table table-hover mb-0">
  <thead><tr><th>Foto</th><th>No.</th><th>Tipe</th><th>Harga/bulan</th><th>Fasilitas</th><th>Status</th><th>Penghuni</th><th class="text-end">Aksi</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><?= $r['photo'] ? '<img class="thumb" src="' . url('assets/uploads/rooms/' . e($r['photo'])) . '" alt="">' : '<div class="thumb d-grid place-items-center text-muted text-center"><i class="bi bi-image"></i></div>' ?></td>
    <td><strong><?= e($r['room_number']) ?></strong></td><td><?= e($r['room_type']) ?></td><td><?= rupiah($r['price']) ?></td>
    <td class="small"><?= e($r['facilities']) ?></td><td><?= badge($STATUS, $r['status']) ?></td><td><?= e($r['tenant'] ?? '-') ?></td>
    <td class="text-end text-nowrap">
      <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#roomModal" data-title="Edit kamar" data-row='<?= e(json_encode($r)) ?>'><i class="bi bi-pencil"></i></button>
      <form method="post" class="d-inline" data-confirm="Hapus kamar <?= e($r['room_number']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
    </td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="text-center text-muted p-4">Belum ada kamar yang sesuai.</td></tr><?php endif; ?>
</tbody></table></div></div>

<div class="modal fade" id="roomModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Tambah kamar</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
    <div class="col-md-4"><label class="form-label">Nomor kamar</label><input name="room_number" class="form-control" required maxlength="20"></div>
    <div class="col-md-4"><label class="form-label">Nama / tipe</label><input name="room_type" class="form-control" required maxlength="80"></div>
    <div class="col-md-4"><label class="form-label">Harga sewa / bulan (Rp)</label><input type="number" name="price" class="form-control" min="1" step="1000" required></div>
    <div class="col-12"><label class="form-label">Fasilitas</label><input name="facilities" class="form-control" placeholder="Kasur, Lemari, AC, ..." maxlength="255"></div>
    <div class="col-12"><label class="form-label">Deskripsi</label><textarea name="description" class="form-control" rows="2"></textarea></div>
    <div class="col-md-6"><label class="form-label">Status</label><select name="status" class="form-select" data-default="tersedia"><option value="tersedia">Tersedia</option><option value="perbaikan">Perbaikan</option><option value="terisi">Terisi (otomatis saat ada penghuni)</option></select></div>
    <div class="col-md-6"><label class="form-label">Foto (JPG/PNG/WebP, maks 2 MB)</label><input type="file" name="photo" class="form-control" accept="image/*"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
