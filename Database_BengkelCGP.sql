-- 1. Membuat database

DROP DATABASE IF EXISTS BengkelCGP;
CREATE DATABASE BengkelCGP CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE BengkelCGP;

-- 2. Membuat tabel (urut dari tabel induk ke tabel anak)

CREATE TABLE CABANG (
  id_cabang   CHAR(3)     NOT NULL,
  nama_cabang VARCHAR(50) NOT NULL,
  CONSTRAINT pk_cabang PRIMARY KEY (id_cabang),
  CONSTRAINT uq_cabang_nama UNIQUE (nama_cabang)
);

CREATE TABLE PELANGGAN (
  id_pelanggan CHAR(4)     NOT NULL,
  nama         VARCHAR(50) NOT NULL,
  telepon      VARCHAR(15) NULL,
  CONSTRAINT pk_pelanggan PRIMARY KEY (id_pelanggan)
);

CREATE TABLE ASURANSI (
  id_asuransi   CHAR(3)     NOT NULL,
  nama_asuransi VARCHAR(50) NOT NULL,
  CONSTRAINT pk_asuransi PRIMARY KEY (id_asuransi),
  CONSTRAINT uq_asuransi_nama UNIQUE (nama_asuransi)
);

CREATE TABLE MODEL_KENDARAAN (
  id_model   CHAR(4)     NOT NULL,
  nama_model VARCHAR(50) NOT NULL,
  CONSTRAINT pk_model PRIMARY KEY (id_model)
);

CREATE TABLE PAKET_SERVIS (
  id_paket    CHAR(4)     NOT NULL,
  nama_paket  VARCHAR(50) NOT NULL,
  interval_km INT         NOT NULL,
  CONSTRAINT pk_paket PRIMARY KEY (id_paket),
  CONSTRAINT ck_paket_interval CHECK (interval_km > 0)
);

CREATE TABLE ITEM_KATALOG (
  kode_item     CHAR(4)       NOT NULL,
  nama_item     VARCHAR(60)   NOT NULL,
  harga_standar DECIMAL(12,2) NOT NULL,
  CONSTRAINT pk_item_katalog PRIMARY KEY (kode_item),
  CONSTRAINT ck_item_harga CHECK (harga_standar >= 0)
);

CREATE TABLE KARYAWAN (
  id_karyawan CHAR(4)     NOT NULL,
  nama        VARCHAR(50) NOT NULL,
  id_atasan   CHAR(4)     NULL,
  id_cabang   CHAR(3)     NOT NULL,
  CONSTRAINT pk_karyawan PRIMARY KEY (id_karyawan),
  CONSTRAINT fk_karyawan_atasan FOREIGN KEY (id_atasan)
    REFERENCES KARYAWAN (id_karyawan) ON DELETE SET NULL,
  CONSTRAINT fk_karyawan_cabang FOREIGN KEY (id_cabang)
    REFERENCES CABANG (id_cabang) ON DELETE RESTRICT
);

CREATE TABLE SERVICE_ADVISOR (
  id_karyawan CHAR(4)     NOT NULL,
  sertifikasi VARCHAR(50) NULL,
  CONSTRAINT pk_service_advisor PRIMARY KEY (id_karyawan),
  CONSTRAINT fk_sa_karyawan FOREIGN KEY (id_karyawan)
    REFERENCES KARYAWAN (id_karyawan) ON DELETE CASCADE
);

CREATE TABLE MEKANIK (
  id_karyawan  CHAR(4)     NOT NULL,
  spesialisasi VARCHAR(50) NULL,
  CONSTRAINT pk_mekanik PRIMARY KEY (id_karyawan),
  CONSTRAINT fk_mekanik_karyawan FOREIGN KEY (id_karyawan)
    REFERENCES KARYAWAN (id_karyawan) ON DELETE CASCADE
);

CREATE TABLE KEPALA_BENGKEL (
  id_karyawan         CHAR(4)     NOT NULL,
  area_tanggung_jawab VARCHAR(50) NULL,
  CONSTRAINT pk_kepala_bengkel PRIMARY KEY (id_karyawan),
  CONSTRAINT fk_kepala_karyawan FOREIGN KEY (id_karyawan)
    REFERENCES KARYAWAN (id_karyawan) ON DELETE CASCADE
);

CREATE TABLE KENDARAAN (
  no_rangka    VARCHAR(17) NOT NULL,
  no_polisi    VARCHAR(12) NOT NULL,
  id_model     CHAR(4)     NOT NULL,
  id_pelanggan CHAR(4)     NOT NULL,
  CONSTRAINT pk_kendaraan PRIMARY KEY (no_rangka),
  CONSTRAINT uq_kendaraan_polisi UNIQUE (no_polisi),
  CONSTRAINT fk_kendaraan_model FOREIGN KEY (id_model)
    REFERENCES MODEL_KENDARAAN (id_model) ON DELETE RESTRICT,
  CONSTRAINT fk_kendaraan_pelanggan FOREIGN KEY (id_pelanggan)
    REFERENCES PELANGGAN (id_pelanggan) ON DELETE RESTRICT
);

CREATE TABLE MEMBER_CARD (
  id_kartu     CHAR(4)       NOT NULL,
  id_pelanggan CHAR(4)       NOT NULL,
  limit_kartu  DECIMAL(12,2) NOT NULL,
  sisa_limit   DECIMAL(12,2) NOT NULL,
  CONSTRAINT pk_member_card PRIMARY KEY (id_kartu),
  CONSTRAINT fk_kartu_pelanggan FOREIGN KEY (id_pelanggan)
    REFERENCES PELANGGAN (id_pelanggan) ON DELETE RESTRICT,
  CONSTRAINT ck_kartu_limit CHECK (limit_kartu >= 0),
  CONSTRAINT ck_kartu_sisa CHECK (sisa_limit BETWEEN 0 AND limit_kartu)
);

CREATE TABLE LAYANAN (
  kode_item    CHAR(4)  NOT NULL,
  durasi_menit SMALLINT NOT NULL,
  CONSTRAINT pk_layanan PRIMARY KEY (kode_item),
  CONSTRAINT fk_layanan_item FOREIGN KEY (kode_item)
    REFERENCES ITEM_KATALOG (kode_item) ON DELETE CASCADE,
  CONSTRAINT ck_layanan_durasi CHECK (durasi_menit > 0)
);

CREATE TABLE SUKU_CADANG (
  kode_item CHAR(4) NOT NULL,
  stok      INT     NOT NULL DEFAULT 0,
  CONSTRAINT pk_suku_cadang PRIMARY KEY (kode_item),
  CONSTRAINT fk_suku_item FOREIGN KEY (kode_item)
    REFERENCES ITEM_KATALOG (kode_item) ON DELETE CASCADE,
  CONSTRAINT ck_suku_stok CHECK (stok >= 0)
);

CREATE TABLE DETAIL_PAKET (
  id_paket  CHAR(4)  NOT NULL,
  kode_item CHAR(4)  NOT NULL,
  qty       SMALLINT NOT NULL,
  CONSTRAINT pk_detail_paket PRIMARY KEY (id_paket, kode_item),
  CONSTRAINT fk_detail_paket FOREIGN KEY (id_paket)
    REFERENCES PAKET_SERVIS (id_paket) ON DELETE CASCADE,
  CONSTRAINT fk_detail_item FOREIGN KEY (kode_item)
    REFERENCES ITEM_KATALOG (kode_item) ON DELETE RESTRICT,
  CONSTRAINT ck_detail_qty CHECK (qty > 0)
);

CREATE TABLE SERVICE_ORDER (
  id_so       VARCHAR(10) NOT NULL,
  tgl_masuk   DATETIME    NOT NULL,
  tgl_selesai DATETIME    NULL,
  odometer    INT         NULL,
  status      VARCHAR(10) NOT NULL DEFAULT 'Diterima',
  no_rangka   VARCHAR(17) NOT NULL,
  id_cabang   CHAR(3)     NOT NULL,
  id_sa       CHAR(4)     NOT NULL,
  id_asuransi CHAR(3)     NULL,
  id_paket    CHAR(4)     NULL,
  id_kartu    CHAR(4)     NULL,
  CONSTRAINT pk_service_order PRIMARY KEY (id_so),
  CONSTRAINT fk_so_kendaraan FOREIGN KEY (no_rangka)
    REFERENCES KENDARAAN (no_rangka) ON DELETE RESTRICT,
  CONSTRAINT fk_so_cabang FOREIGN KEY (id_cabang)
    REFERENCES CABANG (id_cabang) ON DELETE RESTRICT,
  CONSTRAINT fk_so_sa FOREIGN KEY (id_sa)
    REFERENCES SERVICE_ADVISOR (id_karyawan) ON DELETE RESTRICT,
  CONSTRAINT fk_so_asuransi FOREIGN KEY (id_asuransi)
    REFERENCES ASURANSI (id_asuransi) ON DELETE RESTRICT,
  CONSTRAINT fk_so_paket FOREIGN KEY (id_paket)
    REFERENCES PAKET_SERVIS (id_paket) ON DELETE RESTRICT,
  CONSTRAINT fk_so_kartu FOREIGN KEY (id_kartu)
    REFERENCES MEMBER_CARD (id_kartu) ON DELETE RESTRICT,
  CONSTRAINT ck_so_status CHECK (status IN ('Diterima', 'Dikerjakan', 'Selesai', 'Diambil')),
  CONSTRAINT ck_so_tgl CHECK (tgl_selesai >= tgl_masuk),
  CONSTRAINT ck_so_odometer CHECK (odometer >= 0)
);

CREATE TABLE PENUGASAN_MEKANIK (
  id_so       VARCHAR(10) NOT NULL,
  id_mekanik  CHAR(4)     NOT NULL,
  jam_mulai   DATETIME    NOT NULL,
  jam_selesai DATETIME    NULL,
  CONSTRAINT pk_penugasan PRIMARY KEY (id_so, id_mekanik),
  CONSTRAINT fk_penugasan_so FOREIGN KEY (id_so)
    REFERENCES SERVICE_ORDER (id_so) ON DELETE CASCADE,
  CONSTRAINT fk_penugasan_mekanik FOREIGN KEY (id_mekanik)
    REFERENCES MEKANIK (id_karyawan) ON DELETE RESTRICT,
  CONSTRAINT ck_penugasan_jam CHECK (jam_selesai IS NULL OR jam_mulai < jam_selesai)
);

CREATE TABLE ITEM_SERVIS (
  id_so        VARCHAR(10)       NOT NULL,
  no_item      SMALLINT UNSIGNED NOT NULL,
  kode_item    CHAR(4)           NOT NULL,
  qty          SMALLINT          NOT NULL,
  harga_satuan DECIMAL(12,2)     NOT NULL,
  CONSTRAINT pk_item_servis PRIMARY KEY (id_so, no_item),
  CONSTRAINT fk_itemservis_so FOREIGN KEY (id_so)
    REFERENCES SERVICE_ORDER (id_so) ON DELETE CASCADE,
  CONSTRAINT fk_itemservis_item FOREIGN KEY (kode_item)
    REFERENCES ITEM_KATALOG (kode_item) ON DELETE RESTRICT,
  CONSTRAINT ck_itemservis_qty CHECK (qty > 0),
  CONSTRAINT ck_itemservis_harga CHECK (harga_satuan >= 0)
);

CREATE TABLE LOG_STATUS_SO (
  id_so       VARCHAR(10) NOT NULL,
  waktu       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status_baru VARCHAR(10) NOT NULL,
  CONSTRAINT pk_log_status PRIMARY KEY (id_so, waktu),
  CONSTRAINT fk_log_so FOREIGN KEY (id_so)
    REFERENCES SERVICE_ORDER (id_so) ON DELETE CASCADE,
  CONSTRAINT ck_log_status CHECK (status_baru IN ('Diterima', 'Dikerjakan', 'Selesai', 'Diambil'))
);

CREATE TABLE INVOICE (
  id_invoice      VARCHAR(10)   NOT NULL,
  id_so           VARCHAR(10)   NOT NULL,
  tgl_terbit      DATE          NOT NULL,
  tgl_jatuh_tempo DATE          NULL,
  total           DECIMAL(14,2) NOT NULL,
  CONSTRAINT pk_invoice PRIMARY KEY (id_invoice),
  CONSTRAINT uq_invoice_so UNIQUE (id_so),
  CONSTRAINT fk_invoice_so FOREIGN KEY (id_so)
    REFERENCES SERVICE_ORDER (id_so) ON DELETE RESTRICT,
  CONSTRAINT ck_invoice_total CHECK (total >= 0),
  CONSTRAINT ck_invoice_tempo CHECK (tgl_jatuh_tempo >= tgl_terbit)
);

CREATE TABLE PEMBAYARAN (
  id_invoice VARCHAR(10)      NOT NULL,
  no_bayar   TINYINT UNSIGNED NOT NULL,
  tgl_bayar  DATE             NOT NULL,
  jumlah     DECIMAL(14,2)    NOT NULL,
  metode     VARCHAR(20)      NULL,
  CONSTRAINT pk_pembayaran PRIMARY KEY (id_invoice, no_bayar),
  CONSTRAINT fk_pembayaran_invoice FOREIGN KEY (id_invoice)
    REFERENCES INVOICE (id_invoice) ON DELETE CASCADE,
  CONSTRAINT ck_pembayaran_jumlah CHECK (jumlah > 0)
);

-- 3. Membuat index dan trigger

CREATE INDEX idx_pelanggan_nama ON PELANGGAN(nama);
CREATE INDEX idx_so_cabang_status ON SERVICE_ORDER(id_cabang, status);
CREATE INDEX idx_so_tgl_masuk ON SERVICE_ORDER(tgl_masuk);
CREATE INDEX idx_invoice_tgl_terbit ON INVOICE(tgl_terbit);

DELIMITER //
CREATE TRIGGER trg_karyawan_bi BEFORE INSERT ON KARYAWAN FOR EACH ROW
BEGIN
  IF NEW.id_atasan = NEW.id_karyawan THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'id_atasan tidak boleh sama dengan id_karyawan';
  END IF;
END//
CREATE TRIGGER trg_karyawan_bu BEFORE UPDATE ON KARYAWAN FOR EACH ROW
BEGIN
  IF NEW.id_atasan = NEW.id_karyawan THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'id_atasan tidak boleh sama dengan id_karyawan';
  END IF;
END//
DELIMITER ;

-- 4. Memasukkan data contoh (dummy), urut sesuai keterkaitan antartabel

INSERT INTO CABANG (id_cabang, nama_cabang) VALUES
('C01','Kendari'),
('C02','Kolaka'),
('C03','Bau Bau');

INSERT INTO KARYAWAN (id_karyawan, nama, id_atasan, id_cabang) VALUES
('K001','Hans Halim',NULL,'C01'),
('K002','Ageng Tri Wahyono',NULL,'C02'),
('K003','Jemmy Imanuel M',NULL,'C03'),
('K006','Niluh Sukmawati','K001','C01'),
('K007','Alfrina','K002','C02'),
('K008','Rahmi','K003','C03'),
('K009','Agus Maslan','K001','C01'),
('K011','Marno','K001','C01'),
('K012','Bimantara','K002','C02'),
('K013','Abdul Rahman','K003','C03'),
('K014','Budi Hartono','K001','C01'),
('K016','Mardia','K001','C01'),
('K017','Fajarul Kadir','K001','C01'),
('K018','Treysia','K001','C01'),
('K019','Helen Refina Baweleng','K002','C02'),
('K020','Wa Ode Arnisa','K003','C03'),
('K021','Arif Rahman','K001','C01'),
('K023','Eko Prasetyo','K002','C02'),
('K024','Syahrul Anwar','K002','C02'),
('K025','La Ode Arman','K003','C03'),
('K026','Fikri Hidayat','K003','C03');

INSERT INTO KEPALA_BENGKEL (id_karyawan, area_tanggung_jawab) VALUES
('K001','Kepala Bengkel Kendari'),
('K002','Pimpinan Cabang Kolaka'),
('K003','Pimpinan Cabang Bau Bau');

INSERT INTO SERVICE_ADVISOR (id_karyawan, sertifikasi) VALUES
('K006','Servis Umum'),
('K007','Admin dan Penerima Servis'),
('K008','Admin dan Penerima Servis'),
('K009','Servis Umum'),
('K016','Servis Umum'),
('K017','Servis Umum'),
('K018','Bodi dan Cat'),
('K019','Admin dan Penerima Servis'),
('K020','Admin dan Penerima Servis');

INSERT INTO MEKANIK (id_karyawan, spesialisasi) VALUES
('K011','Kepala Regu Bodi dan Cat'),
('K012','Kepala Regu Kelistrikan'),
('K013','Kepala Regu Transmisi'),
('K014','Mekanik Mesin'),
('K021','Mekanik Kelistrikan dan AC'),
('K023','Mekanik Mesin'),
('K024','Mekanik Rem dan Suspensi'),
('K025','Mekanik Mesin'),
('K026','Mekanik AC dan Kelistrikan');

INSERT INTO PELANGGAN (id_pelanggan, nama, telepon) VALUES
('P001','Budi Santoso','081200000001'),
('P002','Siti Aminah','081200000002'),
('P003','Hendra Wijaya','081200000003'),
('P004','Lestari Putri','081200000004'),
('P005','Rudi Hermawan','081200000005');

INSERT INTO ASURANSI (id_asuransi, nama_asuransi) VALUES
('A01','Asuransi Mitra Sentosa'),
('A02','Asuransi Bumi Lestari'),
('A03','Asuransi Garda Utama'),
('A04','Asuransi Samudra Jaya'),
('A05','Asuransi Cakra Prima');

INSERT INTO MODEL_KENDARAAN (id_model, nama_model) VALUES
('M001','Honda Brio RS 1.2'),
('M002','Honda HR-V 1.5 SE'),
('M003','Honda BR-V 1.5 Prestige'),
('M004','Honda City Sedan 1.5'),
('M005','Honda CR-V 1.5 Turbo');

INSERT INTO KENDARAAN (no_rangka, no_polisi, id_model, id_pelanggan) VALUES
('MH-001','DT 1234 AB','M001','P001'),
('MH-002','DT 2345 CD','M002','P002'),
('MH-003','DT 3456 EF','M003','P003'),
('MH-004','DT 4567 GH','M004','P004'),
('MH-005','DT 5678 IJ','M005','P005'),
('MH-006','DT 6789 KL','M002','P001');

INSERT INTO MEMBER_CARD (id_kartu, id_pelanggan, limit_kartu, sisa_limit) VALUES
('MC01','P001',5000000,3500000),
('MC02','P002',3000000,3000000),
('MC03','P003',5000000,1200000),
('MC04','P004',2000000,2000000),
('MC05','P005',10000000,7750000);

INSERT INTO PAKET_SERVIS (id_paket, nama_paket, interval_km) VALUES
('PK01','Servis Berkala 1.000 km',1000),
('PK02','Servis Berkala 10.000 km',10000),
('PK03','Servis Berkala 20.000 km',20000),
('PK04','Servis Berkala 40.000 km',40000),
('PK05','Servis Berkala 50.000 km',50000);

INSERT INTO ITEM_KATALOG (kode_item, nama_item, harga_standar) VALUES
('J01','Ganti oli',50000),
('J02','Servis rem depan',150000),
('J03','Spooring',175000),
('J04','Servis AC',250000),
('J05','Tune up mesin',300000),
('S01','Oli mesin 4 L',350000),
('S02','Filter oli',45000),
('S03','Kampas rem depan',275000),
('S04','Busi',40000),
('S05','Filter udara',85000);

INSERT INTO LAYANAN (kode_item, durasi_menit) VALUES
('J01',30),
('J02',60),
('J03',45),
('J04',90),
('J05',120);

INSERT INTO SUKU_CADANG (kode_item, stok) VALUES
('S01',40),
('S02',60),
('S03',25),
('S04',100),
('S05',30);

INSERT INTO DETAIL_PAKET (id_paket, kode_item, qty) VALUES
('PK01','J01',1),
('PK01','S01',1),
('PK01','S02',1),
('PK02','J01',1),
('PK02','S01',1),
('PK02','S02',1),
('PK02','S05',1),
('PK03','J01',1),
('PK03','J02',1),
('PK03','S01',1),
('PK03','S02',1),
('PK03','S04',4),
('PK03','S05',1),
('PK04','J01',1),
('PK04','J02',1),
('PK04','J03',1),
('PK04','J04',1),
('PK04','S01',1),
('PK04','S02',1),
('PK04','S04',4),
('PK04','S05',1),
('PK05','J01',1),
('PK05','J02',1),
('PK05','J03',1),
('PK05','J04',1),
('PK05','J05',1),
('PK05','S01',1),
('PK05','S02',1),
('PK05','S03',1),
('PK05','S04',4),
('PK05','S05',1);

INSERT INTO SERVICE_ORDER (id_so, tgl_masuk, tgl_selesai, odometer, status, no_rangka, id_cabang, id_sa, id_asuransi, id_paket, id_kartu) VALUES
('SO-001','2026-10-05 08:15:00','2026-10-05 11:30:00',10150,'Diambil','MH-001','C01','K006',NULL,'PK02','MC01'),
('SO-002','2026-10-12 09:00:00','2026-10-12 12:00:00',10320,'Diambil','MH-001','C01','K006',NULL,NULL,NULL),
('SO-003','2026-10-13 08:30:00','2026-10-13 15:45:00',25400,'Selesai','MH-002','C02','K007','A01',NULL,NULL),
('SO-004','2026-10-20 10:00:00','2026-10-20 13:00:00',1050,'Diambil','MH-003','C03','K008',NULL,'PK01','MC03'),
('SO-005','2026-11-05 08:00:00','2026-11-05 10:30:00',18700,'Diambil','MH-004','C01','K009',NULL,NULL,NULL),
('SO-006','2026-11-12 09:30:00',NULL,12300,'Dikerjakan','MH-005','C03','K008',NULL,NULL,NULL);

INSERT INTO PENUGASAN_MEKANIK (id_so, id_mekanik, jam_mulai, jam_selesai) VALUES
('SO-001','K011','2026-10-05 08:30:00','2026-10-05 10:45:00'),
('SO-002','K011','2026-10-12 09:15:00','2026-10-12 11:30:00'),
('SO-003','K012','2026-10-13 09:00:00','2026-10-13 15:00:00'),
('SO-004','K013','2026-10-20 10:15:00','2026-10-20 12:30:00'),
('SO-005','K014','2026-11-05 08:15:00','2026-11-05 10:15:00'),
('SO-006','K013','2026-11-12 09:45:00',NULL);

INSERT INTO ITEM_SERVIS (id_so, no_item, kode_item, qty, harga_satuan) VALUES
('SO-001',1,'J01',1,50000),
('SO-001',2,'S01',1,350000),
('SO-001',3,'S02',1,45000),
('SO-001',4,'S05',1,85000),
('SO-002',1,'J02',1,150000),
('SO-002',2,'S03',1,275000),
('SO-003',1,'J02',1,150000),
('SO-003',2,'S03',1,275000),
('SO-003',3,'J03',1,175000),
('SO-004',1,'J01',1,50000),
('SO-004',2,'S01',1,350000),
('SO-004',3,'S02',1,45000),
('SO-005',1,'J04',1,250000),
('SO-005',2,'S05',1,85000),
('SO-006',1,'J05',1,300000),
('SO-006',2,'S04',4,40000);

INSERT INTO LOG_STATUS_SO (id_so, waktu, status_baru) VALUES
('SO-001','2026-10-05 08:15:00','Diterima'),
('SO-001','2026-10-05 08:30:00','Dikerjakan'),
('SO-001','2026-10-05 11:30:00','Selesai'),
('SO-001','2026-10-05 12:00:00','Diambil'),
('SO-002','2026-10-12 09:00:00','Diterima'),
('SO-002','2026-10-12 09:15:00','Dikerjakan'),
('SO-002','2026-10-12 12:00:00','Selesai'),
('SO-002','2026-10-12 12:30:00','Diambil'),
('SO-003','2026-10-13 08:30:00','Diterima'),
('SO-003','2026-10-13 09:00:00','Dikerjakan'),
('SO-003','2026-10-13 15:45:00','Selesai'),
('SO-004','2026-10-20 10:00:00','Diterima'),
('SO-004','2026-10-20 10:15:00','Dikerjakan'),
('SO-004','2026-10-20 13:00:00','Selesai'),
('SO-004','2026-10-20 13:30:00','Diambil'),
('SO-005','2026-11-05 08:00:00','Diterima'),
('SO-005','2026-11-05 08:15:00','Dikerjakan'),
('SO-005','2026-11-05 10:30:00','Selesai'),
('SO-005','2026-11-05 11:00:00','Diambil'),
('SO-006','2026-11-12 09:30:00','Diterima'),
('SO-006','2026-11-12 09:45:00','Dikerjakan');

INSERT INTO INVOICE (id_invoice, id_so, tgl_terbit, tgl_jatuh_tempo, total) VALUES
('INV-001','SO-001','2026-10-05','2026-10-12',530000),
('INV-002','SO-002','2026-10-12','2026-10-19',425000),
('INV-003','SO-003','2026-10-13','2026-10-27',600000),
('INV-004','SO-004','2026-10-20','2026-10-27',445000),
('INV-005','SO-005','2026-11-05','2026-11-12',335000);

INSERT INTO PEMBAYARAN (id_invoice, no_bayar, tgl_bayar, jumlah, metode) VALUES
('INV-001',1,'2026-10-05',530000,'Tunai'),
('INV-002',1,'2026-10-12',200000,'Transfer'),
('INV-002',2,'2026-10-19',100000,'Transfer'),
('INV-003',1,'2026-10-14',150000,'Tunai'),
('INV-003',2,'2026-10-20',300000,'Klaim Asuransi'),
('INV-004',1,'2026-10-20',445000,'QRIS'),
('INV-005',1,'2026-11-05',335000,'Transfer');

-- 5. SQL Mission Objectives (query pencarian, pemantauan, dan pelaporan)

-- Query 1. Menampilkan seluruh karyawan beserta atasan dan cabangnya (mengelola data karyawan, hierarki pengawasan)
SELECT k.id_karyawan, k.nama, a.nama AS atasan, c.nama_cabang
FROM KARYAWAN k
LEFT JOIN KARYAWAN a ON k.id_atasan = a.id_karyawan
JOIN CABANG c ON k.id_cabang = c.id_cabang
ORDER BY k.id_karyawan;

-- Query 2. Mencari riwayat servis suatu kendaraan (MH-001) beserta mekanik dan item yang dipakai
SELECT so.id_so, so.tgl_masuk, kr.nama AS mekanik, ik.nama_item, i.qty
FROM SERVICE_ORDER so
JOIN PENUGASAN_MEKANIK pm ON pm.id_so = so.id_so
JOIN KARYAWAN kr ON kr.id_karyawan = pm.id_mekanik
JOIN ITEM_SERVIS i ON i.id_so = so.id_so
JOIN ITEM_KATALOG ik ON ik.kode_item = i.kode_item
WHERE so.no_rangka = 'MH-001'
ORDER BY so.tgl_masuk, i.no_item;

-- Query 3. Mencari item katalog berdasarkan jenis (Layanan atau Suku Cadang)
SELECT 'Layanan' AS jenis, ik.kode_item, ik.nama_item, ik.harga_standar
FROM ITEM_KATALOG ik JOIN LAYANAN l ON l.kode_item = ik.kode_item
UNION ALL
SELECT 'Suku Cadang', ik.kode_item, ik.nama_item, ik.harga_standar
FROM ITEM_KATALOG ik JOIN SUKU_CADANG s ON s.kode_item = ik.kode_item
ORDER BY jenis, kode_item;

-- Query 4. Mencari invoice yang belum lunas beserta sisa tagihannya
SELECT iv.id_invoice, iv.id_so, iv.total,
       COALESCE(SUM(p.jumlah), 0) AS terbayar,
       iv.total - COALESCE(SUM(p.jumlah), 0) AS sisa_tagihan
FROM INVOICE iv
LEFT JOIN PEMBAYARAN p ON p.id_invoice = iv.id_invoice
GROUP BY iv.id_invoice, iv.id_so, iv.total
HAVING sisa_tagihan > 0;

-- Query 5. Mencari service order berdasarkan status dan cabang (status Dikerjakan di cabang Bau Bau)
SELECT so.id_so, c.nama_cabang, kd.no_polisi, p.nama AS pelanggan, so.status
FROM SERVICE_ORDER so
JOIN CABANG c ON c.id_cabang = so.id_cabang
JOIN KENDARAAN kd ON kd.no_rangka = so.no_rangka
JOIN PELANGGAN p ON p.id_pelanggan = kd.id_pelanggan
WHERE so.status = 'Dikerjakan' AND c.nama_cabang = 'Bau Bau';

-- Query 6. Memantau status service order beserta waktunya (SO-001)
SELECT id_so, waktu, status_baru
FROM LOG_STATUS_SO
WHERE id_so = 'SO-001'
ORDER BY waktu;

-- Query 7. Memantau penugasan dan waktu kerja tiap mekanik
SELECT k.nama AS mekanik, pm.id_so, pm.jam_mulai, pm.jam_selesai,
       TIMESTAMPDIFF(MINUTE, pm.jam_mulai, pm.jam_selesai) AS menit_kerja
FROM PENUGASAN_MEKANIK pm
JOIN KARYAWAN k ON k.id_karyawan = pm.id_mekanik
ORDER BY k.nama, pm.jam_mulai;

-- Query 8. Memantau stok dan penggunaan suku cadang
SELECT ik.kode_item, ik.nama_item, sc.stok, COALESCE(SUM(i.qty), 0) AS total_dipakai
FROM SUKU_CADANG sc
JOIN ITEM_KATALOG ik ON ik.kode_item = sc.kode_item
LEFT JOIN ITEM_SERVIS i ON i.kode_item = sc.kode_item
GROUP BY ik.kode_item, ik.nama_item, sc.stok
ORDER BY total_dipakai DESC, ik.kode_item;

-- Query 9. Memantau sisa limit member card
SELECT mc.id_kartu, p.nama AS pemilik, mc.limit_kartu, mc.sisa_limit
FROM MEMBER_CARD mc
JOIN PELANGGAN p ON p.id_pelanggan = mc.id_pelanggan
ORDER BY mc.sisa_limit;

-- Query 10. Laporan jumlah service order dan pendapatan (total invoice) per cabang dan periode
SELECT c.nama_cabang, DATE_FORMAT(so.tgl_masuk, '%Y-%m') AS periode,
       COUNT(so.id_so) AS jumlah_so, COALESCE(SUM(iv.total), 0) AS pendapatan
FROM SERVICE_ORDER so
JOIN CABANG c ON c.id_cabang = so.id_cabang
LEFT JOIN INVOICE iv ON iv.id_so = so.id_so
GROUP BY c.nama_cabang, periode
ORDER BY periode, c.nama_cabang;

-- Query 11. Laporan beban kerja (jumlah service order) tiap mekanik
SELECT k.nama AS mekanik, COUNT(pm.id_so) AS jumlah_so
FROM MEKANIK m
JOIN KARYAWAN k ON k.id_karyawan = m.id_karyawan
LEFT JOIN PENUGASAN_MEKANIK pm ON pm.id_mekanik = m.id_karyawan
GROUP BY k.id_karyawan, k.nama
ORDER BY jumlah_so DESC, k.nama;

-- 6. Pengujian CRUD dan constraint

-- CRUD (C2 dibatalkan dengan ROLLBACK)

-- C1: CREATE: menambah pelanggan baru
INSERT INTO PELANGGAN VALUES ('P006','Andi Saputra','081200000006');
SELECT * FROM PELANGGAN WHERE id_pelanggan = 'P006';

-- C2: UPDATE: mengubah status SO-006 menjadi Selesai dan mencatatnya pada log (dibatalkan dengan ROLLBACK)
START TRANSACTION;
UPDATE SERVICE_ORDER SET status = 'Selesai', tgl_selesai = '2026-11-12 14:00:00' WHERE id_so = 'SO-006';
INSERT INTO LOG_STATUS_SO VALUES ('SO-006', '2026-11-12 14:00:00', 'Selesai');
SELECT so.id_so, so.status, so.tgl_selesai, l.waktu, l.status_baru
FROM SERVICE_ORDER so JOIN LOG_STATUS_SO l ON l.id_so = so.id_so
WHERE so.id_so = 'SO-006' ORDER BY l.waktu;
ROLLBACK;

-- C3: DELETE: menghapus pelanggan yang baru ditambahkan
DELETE FROM PELANGGAN WHERE id_pelanggan = 'P006';
SELECT COUNT(*) AS sisa_p006 FROM PELANGGAN WHERE id_pelanggan = 'P006';

-- Pengujian constraint: perintah berikut SENGAJA gagal. Jalankan satu per satu (hapus tanda -- di awal).

-- E1: CHECK: status service order di luar daftar yang diizinkan
-- INSERT INTO SERVICE_ORDER (id_so, tgl_masuk, status, no_rangka, id_cabang, id_sa)
-- VALUES ('SO-099', NOW(), 'Batal', 'MH-006', 'C01', 'K006');
-- Hasil yang diharapkan: ERROR 3819 (HY000): Check constraint 'ck_so_status' is violated.

-- E2: FOREIGN KEY RESTRICT: menghapus cabang yang masih dipakai karyawan
-- DELETE FROM CABANG WHERE id_cabang = 'C01';
-- Hasil yang diharapkan: ERROR 1451 (23000): Cannot delete or update a parent row: a foreign key constraint fails

-- E3: Trigger: karyawan menjadi atasan dirinya sendiri
-- UPDATE KARYAWAN SET id_atasan = 'K011' WHERE id_karyawan = 'K011';
-- Hasil yang diharapkan: ERROR 1644 (45000): id_atasan tidak boleh sama dengan id_karyawan

-- E4: CHECK: sisa limit member card melebihi limit kartu
-- UPDATE MEMBER_CARD SET sisa_limit = 6000000 WHERE id_kartu = 'MC01';
-- Hasil yang diharapkan: ERROR 3819 (HY000): Check constraint 'ck_kartu_sisa' is violated.

-- E5: CHECK: jam selesai penugasan lebih awal daripada jam mulai
-- UPDATE PENUGASAN_MEKANIK SET jam_selesai = '2026-10-05 08:00:00' WHERE id_so = 'SO-001';
-- Hasil yang diharapkan: ERROR 3819 (HY000): Check constraint 'ck_penugasan_jam' is violated.