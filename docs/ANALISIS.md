# KOSTIFY - Analisis Sistem (Tahap 1)

Diagram ditulis dengan Mermaid (tampil otomatis di GitHub, VS Code + ekstensi Mermaid, atau https://mermaid.live).

## 1. Alur kerja aplikasi
1. Admin menyiapkan kamar, lalu menambah penghuni (atau penghuni mendaftar sendiri dan admin menghubungkannya ke kamar).
2. Tagihan bulanan terbit otomatis (atau manual) dengan nomor `INV-YYYYMM-xxxx`. Unique key `(tenant_id, period)` mencegah tagihan ganda.
3. Penghuni membayar via transfer/e-wallet + unggah bukti -> transaksi berstatus **menunggu**.
4. Admin memeriksa bukti -> **diterima** / **ditolak**. Hanya transaksi berstatus *menunggu* yang dapat diproses (anti verifikasi ganda).
5. Setiap perubahan transaksi memanggil `refresh_bill()` yang menghitung ulang `paid_amount`, denda, total, dan status tagihan.
6. Pembayaran tunai dicatat langsung oleh admin (langsung **diterima**).
7. Laporan menghitung pendapatan hanya dari pembayaran **diterima** dan pengeluaran yang tercatat.

```mermaid
flowchart TD
  A[Penghuni buka Tagihan] --> B[Pilih tagihan & nominal]
  B --> C{Metode}
  C -->|Transfer / E-wallet| D[Unggah bukti]
  C -->|Tunai| H[Bayar ke pemilik]
  D --> E[Payment: menunggu + notifikasi admin]
  E --> F{Admin verifikasi}
  F -->|Terima| G[Payment diterima -> refresh_bill -> Lunas/Sebagian]
  F -->|Tolak| R[Payment ditolak + notifikasi penghuni]
  H --> I[Admin catat tunai -> diterima] --> G
  R --> B
```

## 2. Use Case Diagram
```mermaid
flowchart LR
  Admin((Pemilik Kost)); Tenant((Penghuni))
  subgraph KOSTIFY
    UC1[Kelola kamar]; UC2[Kelola penghuni]; UC3[Buat & kelola tagihan]; UC4[Verifikasi pembayaran]
    UC5[Catat pembayaran tunai]; UC6[Kelola pengeluaran]; UC7[Lihat laporan keuangan]; UC8[Pengaturan]
    UC9[Login / Registrasi]; UC10[Lihat tagihan & jatuh tempo]; UC11[Bayar & unggah bukti]
    UC12[Riwayat & cetak bukti]; UC13[Ubah profil / password]; UC14[Notifikasi]
  end
  Admin --> UC1 & UC2 & UC3 & UC4 & UC5 & UC6 & UC7 & UC8 & UC9 & UC14
  Tenant --> UC9 & UC10 & UC11 & UC12 & UC13 & UC14
```

## 3. ERD
```mermaid
erDiagram
  users ||--o| tenants : "akun penghuni"
  users ||--o{ notifications : menerima
  users ||--o{ payments : "verified_by"
  users ||--o{ expenses : "created_by"
  rooms ||--o{ tenants : "ditempati"
  rooms ||--o{ room_assignments : ""
  tenants ||--o{ room_assignments : "riwayat kamar"
  tenants ||--o{ bills : ""
  rooms ||--o{ bills : ""
  bills ||--o{ payments : ""
  tenants ||--o{ payments : ""
  users { int id PK
    string email UK
    string password
    enum role }
  rooms { int id PK
    string room_number UK
    decimal price
    enum status }
  tenants { int id PK
    int user_id FK_UK
    int room_id FK
    enum status }
  room_assignments { int id PK
    int tenant_id FK
    int room_id FK
    date start_date
    date end_date }
  bills { int id PK
    string bill_no UK
    int tenant_id FK
    date period
    decimal total
    enum status }
  payments { int id PK
    string payment_no UK
    int bill_id FK
    decimal amount
    enum method
    enum status }
  expenses { int id PK
    date expense_date
    enum category
    decimal amount }
  notifications { int id PK
    int user_id FK
    string ukey
    bool is_read }
  settings { string setting_key PK
    text setting_value }
```
Aturan integritas: `UNIQUE(bills.tenant_id, bills.period)`; `ON DELETE RESTRICT` untuk tagihan/pembayaran/penempatan (riwayat keuangan tidak boleh hilang); `UNIQUE(notifications.user_id, ukey)` mencegah notifikasi otomatis ganda.
