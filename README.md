# KOSTIFY - Boarding House Management System

Aplikasi manajemen kost berbasis web: PHP Native + PDO, MySQL, Bootstrap 5, Chart.js. Dua peran: **Pemilik Kost (admin)** dan **Penghuni**.

## Instalasi (XAMPP)
1. Install XAMPP, jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Salin folder `kostify` ke `C:\xampp\htdocs\kostify` (macOS/Linux: `htdocs` XAMPP).
3. Buka `http://localhost/phpmyadmin` -> tab **Import** -> pilih `database/kostify_db.sql` -> **Go**. Database `kostify_db` dibuat otomatis beserta data awal.
4. Jika MySQL Anda memakai password, ubah `DB_USER` / `DB_PASS` di `config/database.php`.
5. Buka `http://localhost/kostify/`. Ekstensi PHP `pdo_mysql` dan `fileinfo` harus aktif (default XAMPP sudah aktif).
6. Folder `assets/uploads/` harus dapat ditulis oleh Apache (Windows: default sudah bisa; Linux: `chmod -R 775 assets/uploads`).

## Akun demo
| Peran | Email | Password |
|---|---|---|
| Admin | admin@kostify.test | admin123 |
| Penghuni (kamar A101) | tenant@kostify.test | tenant123 |

**Ganti password admin** di menu Pengaturan sebelum dipakai sungguhan.

## Panduan singkat
**Admin**: Data Kamar -> Data Penghuni (tempatkan ke kamar) -> Tagihan ("Buat otomatis" / manual) -> Pembayaran (Terima/Tolak bukti, atau catat tunai) -> Riwayat Transaksi -> Pengeluaran -> Laporan Keuangan -> Pengaturan (rekening, jatuh tempo, denda, tagihan otomatis).
Penghuni yang mendaftar sendiri muncul di Data Penghuni (filter "Belum punya kamar"); edit lalu pilih kamar untuk menghubungkannya.

**Penghuni**: Dashboard -> Pembayaran (pilih tagihan, isi nominal, unggah bukti) -> pantau status di Riwayat Pembayaran -> cetak bukti setelah diterima.

## Cara kerja inti
- **Tagihan otomatis**: saat ada pengguna membuka halaman (maks. tiap 2 menit per sesi) sistem membuat tagihan bulan berjalan bila "Tagihan otomatis" aktif. Tidak ada cron job; tombol manual tersedia. Tagihan tidak pernah ganda (UNIQUE key).
- **Status tagihan** dihitung ulang dari transaksi *diterima* dan *menunggu*; denda flat satu kali bila aktif dan lewat jatuh tempo.
- **Cicilan** diperbolehkan; nominal dibatasi sisa tagihan dikurangi transaksi yang masih menunggu.
- **Notifikasi** (ikon lonceng): bukti diunggah, pembayaran diverifikasi/ditolak, tagihan baru, pengingat H-n, tagihan terlambat.

## Keamanan
`password_hash/verify`, PDO prepared statements, escape output (`e()`), token CSRF di semua form POST, `session_regenerate_id` saat login, pembatasan login (5 gagal = jeda 5 menit), validasi MIME file (finfo) + batas ukuran + nama acak, bukti pembayaran disajikan lewat `file.php` dengan cek kepemilikan (folder `proofs/` ditutup `.htaccess`), validasi kepemilikan tagihan/transaksi, kontrol akses per peran.

## Keterbatasan (transparan)
- **Tidak ada payment gateway**. Pembayaran online hanya transfer manual + bukti; tidak ada simulasi "pembayaran berhasil".
- **Ekspor PDF** memakai dialog cetak browser ("Simpan sebagai PDF") agar tanpa library tambahan. **Ekspor Excel** berupa file `.xls` (HTML table) yang terbuka di Excel/LibreOffice.
- Notifikasi hanya di dalam aplikasi (tanpa email/WhatsApp).
- Bootstrap, ikon, font, dan Chart.js dimuat dari CDN: perlu internet saat dipakai. Untuk offline, unduh file tersebut ke `assets/` dan ubah tautannya di `includes/header.php`.
- Bukan multi-kost: satu instalasi = satu usaha kost.

## Struktur
```
config/ includes/ (init, functions, auth, header, footer) auth/ admin/{rooms,tenants,bills,payments,expenses,reports,settings}
tenant/ assets/{css,js,uploads} database/kostify_db.sql docs/ANALISIS.md  + file.php, receipt.php, notifications.php
```
Analisis sistem, use case, alur, dan ERD ada di `docs/ANALISIS.md`.

## Pengujian yang sudah dijalankan
Diuji di PHP 8.3 + MariaDB 10.11: login admin/penghuni, pembatasan peran, seluruh halaman tanpa error, generate tagihan (tanpa duplikat), unggah bukti (file PHP ditolak), validasi nominal berlebih, pembayaran parsial, verifikasi ganda ditolak, pembayaran tunai, tolak pembayaran, akses bukti oleh penghuni lain (404), CSRF tanpa token (419), registrasi, penempatan kamar, CRUD kamar/pengeluaran, ekspor Excel, dan laporan.
