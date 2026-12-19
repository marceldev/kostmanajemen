-- KOSTIFY - Boarding House Management System
-- Import melalui phpMyAdmin (tab Import). Database dibuat otomatis.
CREATE DATABASE IF NOT EXISTS kostify_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kostify_db;
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS notifications, expenses, payments, bills, room_assignments, tenants, rooms, users, settings;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','tenant') NOT NULL DEFAULT 'tenant',
  phone VARCHAR(20) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_users_role (role)
) ENGINE=InnoDB;

CREATE TABLE rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_number VARCHAR(20) NOT NULL UNIQUE,
  room_type VARCHAR(80) NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  facilities VARCHAR(255) NULL,
  description TEXT NULL,
  photo VARCHAR(255) NULL,
  status ENUM('tersedia','terisi','perbaikan') NOT NULL DEFAULT 'tersedia',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rooms_status (status)
) ENGINE=InnoDB;

CREATE TABLE tenants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NULL,
  address TEXT NULL,
  id_number VARCHAR(30) NULL,
  room_id INT UNSIGNED NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tenants_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_tenants_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL,
  INDEX idx_tenants_name (full_name),
  INDEX idx_tenants_status (status)
) ENGINE=InnoDB;

CREATE TABLE room_assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL,
  room_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  rent_price DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ra_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_ra_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE RESTRICT,
  INDEX idx_ra_tenant (tenant_id), INDEX idx_ra_room (room_id)
) ENGINE=InnoDB;

CREATE TABLE bills (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bill_no VARCHAR(30) NOT NULL UNIQUE,
  tenant_id INT UNSIGNED NOT NULL,
  room_id INT UNSIGNED NOT NULL,
  period DATE NOT NULL COMMENT 'selalu tanggal 1 pada bulan tagihan',
  issue_date DATE NOT NULL,
  due_date DATE NOT NULL,
  rent_amount DECIMAL(12,2) NOT NULL,
  extra_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  extra_note VARCHAR(150) NULL,
  late_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('belum_dibayar','menunggu_konfirmasi','dibayar_sebagian','lunas','terlambat') NOT NULL DEFAULT 'belum_dibayar',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bills_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT,
  CONSTRAINT fk_bills_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_bill_period (tenant_id, period),
  INDEX idx_bills_status (status), INDEX idx_bills_due (due_date)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_no VARCHAR(30) NOT NULL UNIQUE,
  bill_id INT UNSIGNED NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method ENUM('transfer','ewallet','tunai') NOT NULL,
  proof VARCHAR(255) NULL,
  paid_at DATE NOT NULL,
  status ENUM('menunggu','diterima','ditolak') NOT NULL DEFAULT 'menunggu',
  note VARCHAR(255) NULL,
  verified_by INT UNSIGNED NULL,
  verified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pay_bill FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pay_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pay_admin FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_pay_status (status), INDEX idx_pay_date (paid_at), INDEX idx_pay_bill (bill_id)
) ENGINE=InnoDB;

CREATE TABLE expenses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expense_date DATE NOT NULL,
  category ENUM('Listrik','Air','Internet/Wi-Fi','Kebersihan','Perbaikan Fasilitas','Lainnya') NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  proof VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_exp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_exp_date (expense_date), INDEX idx_exp_cat (category)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  message VARCHAR(255) NOT NULL,
  link VARCHAR(200) NULL,
  ukey VARCHAR(80) NULL COMMENT 'kunci anti-duplikat notifikasi otomatis',
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_notif_key (user_id, ukey),
  INDEX idx_notif_read (user_id, is_read)
) ENGINE=InnoDB;

CREATE TABLE settings (
  setting_key VARCHAR(50) PRIMARY KEY,
  setting_value TEXT NULL
) ENGINE=InnoDB;

-- ===== DATA AWAL =====
-- Admin: admin@kostify.test / admin123   |  Penghuni demo: tenant@kostify.test / tenant123
INSERT INTO users (id,name,email,password,role,phone) VALUES
(1,'Pemilik Kost','admin@kostify.test','$2y$10$1RcRMKwbAVuR10lxG4.liug9qCGLUFc461zlwz8wCH53AE74ocnEi','admin','081234567890'),
(2,'Budi Santoso','tenant@kostify.test','$2y$10$xiwbn3hqSLseLqTTev8RaeaMvmMCb2GeVL8Q.Ng9cv442IbHm7dMS','tenant','081298765432');

INSERT INTO rooms (id,room_number,room_type,price,facilities,description,status) VALUES
(1,'A101','Standard',850000,'Kasur, Lemari, Kipas Angin, Kamar Mandi Luar','Kamar standard lantai 1, sirkulasi udara baik.','terisi'),
(2,'A102','Standard',850000,'Kasur, Lemari, Kipas Angin, Kamar Mandi Luar','Kamar standard lantai 1.','tersedia'),
(3,'A103','Standard',850000,'Kasur, Lemari, Kipas Angin, Kamar Mandi Luar','Kamar standard lantai 1.','tersedia'),
(4,'B201','Deluxe',1250000,'Kasur, Lemari, AC, Kamar Mandi Dalam, Wi-Fi','Kamar deluxe lantai 2 dengan AC dan kamar mandi dalam.','tersedia'),
(5,'B202','Deluxe',1250000,'Kasur, Lemari, AC, Kamar Mandi Dalam, Wi-Fi','Kamar deluxe lantai 2.','tersedia'),
(6,'B203','Deluxe',1250000,'Kasur, Lemari, AC, Kamar Mandi Dalam, Wi-Fi','Sedang dalam perbaikan plafon.','perbaikan');

INSERT INTO tenants (id,user_id,full_name,phone,address,room_id,start_date,status) VALUES
(1,2,'Budi Santoso','081298765432','Jl. Slamet Riyadi No. 10, Surakarta',1,DATE_FORMAT(CURDATE(),'%Y-%m-01'),'aktif');
INSERT INTO room_assignments (tenant_id,room_id,start_date,rent_price) VALUES (1,1,DATE_FORMAT(CURDATE(),'%Y-%m-01'),850000);

INSERT INTO settings (setting_key,setting_value) VALUES
('kost_name','Kost Kostify'),
('kost_address','Jl. Contoh No. 1, Surakarta'),
('kost_phone','081234567890'),
('bank_name','BCA'),
('bank_account','1234567890'),
('bank_holder','Pemilik Kost'),
('ewallet_info','DANA / OVO / GoPay: 081234567890 a.n. Pemilik Kost'),
('due_day','10'),
('auto_generate','1'),
('late_fee_enabled','0'),
('late_fee_amount','50000'),
('reminder_days','3');
