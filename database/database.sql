-- Struktur + data awal + akun uji tiap role
CREATE DATABASE IF NOT EXISTS db_hotel CHARACTER SET utf8mb4;
USE db_hotel;
DROP TABLE IF EXISTS reservasi; DROP TABLE IF EXISTS log_api; DROP TABLE IF EXISTS cache_api;
DROP TABLE IF EXISTS kamar; DROP TABLE IF EXISTS users;

CREATE TABLE users(
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  username VARCHAR(30) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,          -- hash bcrypt, bukan teks asli
  role ENUM('admin','resepsionis','tamu') NOT NULL DEFAULT 'tamu',
  dibuat TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE kamar(
  id INT AUTO_INCREMENT PRIMARY KEY,
  no_kamar VARCHAR(10) NOT NULL UNIQUE,    -- UNIQUE -> pemicu 409
  tipe ENUM('Standard','Deluxe','Suite','Family') NOT NULL,
  harga_per_malam INT UNSIGNED NOT NULL,
  kapasitas TINYINT UNSIGNED NOT NULL,
  status ENUM('tersedia','terisi','perawatan') NOT NULL DEFAULT 'tersedia'
) ENGINE=InnoDB;

CREATE TABLE reservasi(
  id INT AUTO_INCREMENT PRIMARY KEY,
  kamar_id INT NOT NULL,
  user_id INT NOT NULL,
  check_in DATE NOT NULL,
  check_out DATE NOT NULL,
  jumlah_tamu TINYINT UNSIGNED NOT NULL,
  total_harga BIGINT UNSIGNED NOT NULL,
  status ENUM('menunggu','dikonfirmasi','checkin','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
  catatan VARCHAR(200) NOT NULL DEFAULT '',
  dibuat TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (kamar_id) REFERENCES kamar(id),
  FOREIGN KEY (user_id)  REFERENCES users(id),
  INDEX idx_jadwal(kamar_id, check_in, check_out)
) ENGINE=InnoDB;

CREATE TABLE log_api(
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  jenis ENUM('masuk','keluar') NOT NULL DEFAULT 'masuk',   -- keluar = panggilan ke API pihak ketiga
  method VARCHAR(10), path VARCHAR(150), status SMALLINT,
  ip VARCHAR(45), username VARCHAR(30), durasi_ms INT UNSIGNED, pesan VARCHAR(200),
  INDEX idx_rate(path, ip, waktu)          -- mempercepat hitung login gagal
) ENGINE=InnoDB;

CREATE TABLE cache_api(
  kunci VARCHAR(50) PRIMARY KEY,
  isi MEDIUMTEXT NOT NULL,
  diambil TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Akun uji: admin/admin12345, resepsionis/resepsionis123, tamu/tamu12345, tamu2/tamu12345
INSERT INTO users(nama,username,email,password,role) VALUES
('Administrator','admin','admin@goldencandra.test','$2y$10$niKwCrX7f5BTFyKCsy/2W.5jeDswvVkRHVV6ycttc/20LbHZnpVka','admin'),
('Sari Resepsionis','resepsionis','resepsionis@goldencandra.test','$2y$10$tAyIZtiDHkAqW6kfACJeIe3Aaj1FK7vIH0I0XSYMXzsHZIpUnWWka','resepsionis'),
('Budi Tamu','tamu','tamu@goldencandra.test','$2y$10$W2w/t5sLegUwXBWGydj9eezq08nXlFZxXeCCGCYRP/vp4I3MfK1e.','tamu'),
('Dewi Tamu','tamu2','tamu2@goldencandra.test','$2y$10$80weQJypQl/7JNRCDTHCc.EoJnuV8tKeEBFQ/8wyhHeghWiAuvFfW','tamu');

INSERT INTO kamar(no_kamar,tipe,harga_per_malam,kapasitas,status) VALUES
('101','Standard',350000,2,'tersedia'),('102','Standard',350000,2,'terisi'),
('201','Deluxe',550000,3,'tersedia'),('202','Deluxe',575000,3,'perawatan'),
('301','Suite',1200000,4,'tersedia'),('302','Suite',1350000,4,'terisi'),
('401','Family',900000,6,'tersedia'),('402','Family',950000,6,'tersedia');

INSERT INTO reservasi(kamar_id,user_id,check_in,check_out,jumlah_tamu,total_harga,status,catatan) VALUES
(1,3,'2027-03-10','2027-03-12',2,700000,'menunggu','Lantai bawah'),
(5,4,'2027-05-01','2027-05-03',3,2400000,'dikonfirmasi','');
