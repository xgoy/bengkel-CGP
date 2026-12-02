# Sistem Informasi Operasional Bengkel Otomotif PT Cahaya Gratia Pratama (`BengkelCGP`)

Dokumentasi Implementasi Aplikasi Web CRUD (Tugas Proyek Fase 4)

## 1. Identitas Proyek & Kelompok 9

| Atribut | Keterangan |
| :--- | :--- |
| **Mata Kuliah** | Basis Data (`KOM2206`, Paralel 3) |
| **Program Studi** | Ilmu Komputer, Sekolah Sains Data, Matematika, dan Informatika, IPB University (2026) |
| **Objek Perusahaan** | PT Cahaya Gratia Pratama - Dealer & Bengkel Resmi Honda (`Jl. Laode Hadi By Pass No. 8, Kendari, Sulawesi Tenggara 93116`, NPWP `66.122.236.4-811.000`) |
| **Basis Data** | `BengkelCGP` (21 relasi 3NF, trigger, serta constraint `PK`, `FK`, `UNIQUE`, dan `CHECK`) |
| **Teknologi** | PHP 8 Native, MySQLi (Prepared Statements & Transaksi), MySQL / MariaDB, HTML5, CSS3, JavaScript (Soft Navigation & WebGL `@ybouane/liquidglass`) |

**Anggota Kelompok 9:**
1. Terabitha Alilatul Bariza (`M0403251050`)
2. Naufal Fadhli Raihan (`M0403251098`)
3. Muhammad Dzakiy Nurrus Akbar (`M0403251158`)

---

## 2. Proses Bisnis Utama & Kesesuaian Data

Proses bisnis utama yang diimplementasikan adalah **Transaksi Service Order** yang terintegrasi penuh dengan manajemen **Pelanggan & Member Card**, **Kendaraan**, **Katalog & Stok Suku Cadang**, serta **Invoice & Pembayaran Bertahap**.

Data cabang (`Kendari`, `Kolaka`, `Bau Bau`), identitas perusahaan, nama pimpinan, Service Advisor, kepala regu, model kendaraan Honda, serta alur servis (Tunai, Member Card, Asuransi split payment, dan Service History) merujuk pada dokumen *Business Blueprint* PT Cahaya Gratia Pratama. Data pelanggan, nomor polisi, harga katalog, dan transaksi contoh menggunakan data simulasi demi menjaga privasi data pelanggan asli.

Alur operasional di aplikasi:
1. **Pendaftaran Master Data:** Mencatat `PELANGGAN` (beserta opsi penerbitan `MEMBER_CARD` dalam satu transaksi atomik) dan `KENDARAAN` Honda dengan `no_rangka` sebagai Primary Key.
2. **Penerimaan & Pengerjaan Service Order:** Membuat `SERVICE_ORDER` baru dengan status awal `Diterima` dan log otomatis di `LOG_STATUS_SO`. Form mendukung **Rekomendasi Servis Otomatis** (berdasarkan odometer, cabang, dan beban kerja aktif), filter & validasi Service Advisor serta Mekanik pada cabang yang sama, kewajiban minimal 1 paket servis (`PK01`–`PK05`) atau item tambahan, pengurangan stok `SUKU_CADANG` otomatis (`FOR UPDATE`), penugasan mekanik (`PENUGASAN_MEKANIK`), dan perpindahan status berurutan (`Diterima` -> `Dikerjakan` -> `Selesai` -> `Diambil`).
3. **Monitoring Katalog & Restock:** Memantau layanan jasa, suku cadang, jumlah pemakaian, peringatan stok menipis (`<= 30`), dan penambahan stok (`Restock`).
4. **Penagihan, Pembayaran Member Card, & Cetak Faktur:** Menerbitkan `INVOICE` untuk SO berstatus `Selesai` (default jatuh tempo 30 hari), mencatat `PEMBAYARAN` bertahap/terpisah (`Tunai`, `Transfer`, `QRIS`, `Member Card` yang otomatis memotong `MEMBER_CARD.sisa_limit`, maupun `Klaim Asuransi`), serta mencetak faktur resmi A4 / PDF (`/invoice/print.php`).

---

## 3. Daftar Fitur CRUD & Aturan Bisnis yang Ditegakkan

| Modul & Lokasi | Fitur CRUD yang Diimplementasikan | Aturan Bisnis & Constraint Database |
| :--- | :--- | :--- |
| **Dashboard Operasional** (`/index.php`) | **Read:** Pemilih **Cabang Aktif** global di sidebar (`Semua Cabang` / `Kendari` / `Kolaka` / `Bau Bau`), 4 metrik ringkas (Service Order Aktif, Pelanggan & Kendaraan pada 3 cabang, Suku Cadang stok <= 30, Tagihan Belum Lunas), panel perhatian (Stok & Tagihan), tabel Antrean Service Order Berjalan + pencarian live, dan tabel Beban Kerja Mekanik (`COUNT(id_so)`). | Query agregasi `ONLY_FULL_GROUP_BY` aman dan seluruh query memakai `mysqli` prepared statements dengan filter cabang opsional berbasis sesi (`config/set_cabang.php`). |
| **Pelanggan** (`/pelanggan/`) | **Create** (`create.php`, ID otomatis + opsi `MEMBER_CARD`), **Read** (`index.php` + jumlah kendaraan, saldo limit kartu, pencarian), **Update** (`edit.php`, termasuk tambah, isi ulang saldo / top-up, dan hapus `MEMBER_CARD`), **Delete** (`delete.php` + modal konfirmasi `<dialog>`). | Transaksi atomik `PELANGGAN` + `MEMBER_CARD` (`ck_kartu_limit`, `ck_kartu_sisa` pada pembuatan maupun isi saldo `FOR UPDATE`); tangkap Error `1451` (`ON DELETE RESTRICT`) bila pelanggan masih punya kendaraan/member card atau bila kartu dipakai pada `SERVICE_ORDER`. |
| **Kendaraan** (`/kendaraan/`) | **Create** (`create.php`, normalisasi kapital `no_rangka` & `no_polisi`), **Read** (`index.php` JOIN `MODEL_KENDARAAN` Honda & `PELANGGAN`, jumlah riwayat servis mengikuti Cabang Aktif, pencarian), **Update** (`edit.php`, PK `no_rangka` readonly), **Delete** (`delete.php` + modal konfirmasi `<dialog>`). | Deteksi Duplicate Entry Error `1062` pada `no_rangka` (PK) dan `no_polisi` (`uq_kendaraan_polisi`); tangkap Error `1451` (`ON DELETE RESTRICT`) bila kendaraan sudah memiliki riwayat `SERVICE_ORDER`. |
| **Service Order** (`/service_order/`) | **Create** (`create.php`: ID monotonik, otomatis terkunci pada Cabang Aktif saat memilih 1 cabang, rekomendasi otomatis dari odometer/cabang/beban kerja, filter SA & mekanik per cabang, preview harga `PK01`–`PK05`, item dinamis), **Read** (`index.php` + filter Cabang/Status/pencarian; `detail.php` dengan durasi `TIMESTAMPDIFF`, subtotal, timeline log, info invoice), **Update** (`edit.php`: status berurutan, kunci odometer saat `Selesai`/`Diambil`, penugasan/selesai mekanik satu cabang, item susulan), **Delete** (`delete.php` + modal konfirmasi `<dialog>`). | (1) Pemilik `MEMBER_CARD` wajib sama dengan pemilik `KENDARAAN`; (2) Service Advisor & Mekanik wajib berasal dari cabang yang sama dengan SO, dan seluruh akses GET/POST SO (`create`, `detail`, `edit`, `delete`) terkunci ke Cabang Aktif bila admin memfokuskan 1 cabang; (3) Wajib memilih minimal 1 Paket Servis atau Item Tambahan; (4) Cek & kurangi stok `SUKU_CADANG` `FOR UPDATE` (rollback jika stok kurang); (5) Status `Dikerjakan` mewajibkan minimal 1 mekanik, status `Selesai` mengisi `tgl_selesai` (`ck_so_tgl`), mengunci odometer historis, & menutup tugas mekanik aktif (`ck_penugasan_jam`), status `Diambil` mewajibkan `INVOICE` terbit; (6) `ON DELETE CASCADE` untuk anak SO dan Error `1451` (`ON DELETE RESTRICT`) jika sudah ber-invoice; (7) Nomor ID yang dihapus tidak dipakai ulang (counter monotonik lokal). |
| **Katalog & Stok** (`/katalog/index.php`) | **Read:** Gabungan `ITEM_KATALOG`, `LAYANAN` (`durasi_menit`), `SUKU_CADANG` (`stok` gudang pusat sesuai skema 21 tabel Fase 3), dan total pemakaian di `ITEM_SERVIS` yang mengikuti **Cabang Aktif** (`Semua Cabang` atau cabang terpilih), filter kategori & pencarian. **Update:** Form inline Restock Suku Cadang. | Validasi `qty_masuk > 0` dan penambahan stok `stok = stok + qty_masuk` dalam transaksi `FOR UPDATE`, tanpa menambah tabel baru agar tetap konsisten dengan 21 relasi Fase 1–3. |
| **Invoice & Pembayaran** (`/invoice/`) | **Read:** Daftar `INVOICE` tersaring sesuai Cabang Aktif dengan kalkulasi `terbayar`, `sisa_tagihan`, status `LUNAS`/`BELUM LUNAS`, rincian cicilan `PEMBAYARAN`, serta halaman **Cetak Invoice** (`/invoice/print.php`) ber-kop resmi PT Cahaya Gratia Pratama siap cetak A4 / Simpan PDF. **Create:** Terbitkan Invoice (default jatuh tempo 30 hari) dan Catat Pembayaran bertahap. | Invoice hanya dapat diterbitkan untuk SO milik Cabang Aktif berstatus `Selesai` yang memiliki minimal 1 item servis dan belum ber-invoice (`uq_invoice_so`), total otomatis dari `SUM(ITEM_SERVIS.qty * harga_satuan)`, serta `tgl_jatuh_tempo >= tgl_terbit` (`ck_invoice_tempo`). Pembayaran memvalidasi akses cabang, `jumlah > 0` (`ck_pembayaran_jumlah`), `<= sisa_tagihan`, dan metode **`Member Card`** otomatis memvalidasi serta mengurangi `MEMBER_CARD.sisa_limit` (mendukung pembayaran terpisah jika saldo kartu kurang dari total tagihan). |

---

## 4. Struktur Folder Aplikasi

```text
/bengkelCGP
├── .gitignore                 # Mengabaikan file counter runtime & file sementara OS/editor
├── Database_BengkelCGP.sql    # Skrip DDL, trigger, data 3 cabang resmi, dan query Fase 3
├── README.md                  # Dokumentasi proyek Fase 4
├── index.php                  # Dashboard operasional
├── config/
│   ├── db.php                 # Koneksi MySQLi strict, prepared helpers, counter ID, flash, CSRF
│   └── set_cabang.php         # Handler pemilih cabang aktif global (Semua Cabang / per cabang)
├── layout/
│   ├── header.php             # Shell navigasi, topbar, cache-busting CSS, dan flash message
│   └── footer.php             # Penutup layout, modal konfirmasi hapus (<dialog>), dan script JS
├── assets/
│   ├── css/style.css          # Stylesheet responsif Full iOS Liquid Glass (biru & putih)
│   ├── js/app.js              # Soft navigation, transisi tab, filter cabang, rekomendasi SO, modal, form
│   └── js/liquid-glass.js     # Integrasi WebGL shader @ybouane/liquidglass & wallpaper refraksi
├── pelanggan/                 # CRUD Pelanggan + transaksi Member Card
│   ├── index.php | create.php | edit.php | delete.php
├── kendaraan/                 # CRUD Kendaraan Honda + deteksi duplikat & RESTRICT
│   ├── index.php | create.php | edit.php | delete.php
├── service_order/             # Proses bisnis utama Service Order
│   ├── index.php | create.php | detail.php | edit.php | delete.php
├── katalog/
│   └── index.php              # Monitoring katalog layanan/suku cadang & Restock
└── invoice/
    ├── index.php              # Penerbitan Invoice & pencatatan Pembayaran (termasuk Member Card)
    └── print.php              # Halaman Cetak Invoice resmi PT Cahaya Gratia Pratama (A4 / PDF)
```

---

## 5. Panduan Instalasi & Menjalankan Secara Lokal

1. **Siapkan XAMPP (Apache & MySQL):**
   - Buka **XAMPP Control Panel**, lalu klik **Start** pada layanan **Apache** dan **MySQL**.
   - Letakkan folder proyek di dalam direktori `htdocs` (misalnya `C:\xampp\htdocs\bengkelCGP`).

2. **Impor Database `BengkelCGP`:**
   - Buka phpMyAdmin (`http://localhost/phpmyadmin`) atau jalankan via terminal MySQL:
     ```bash
     mysql -u root < Database_BengkelCGP.sql
     ```
   - Pastikan database bernama `BengkelCGP` terbentuk dengan 21 tabel, trigger `trg_karyawan_bi` / `trg_karyawan_bu`, 3 cabang resmi (`Kendari`, `Kolaka`, `Bau Bau`), dan data awal.

3. **Periksa Konfigurasi Koneksi (`/config/db.php`):**
   - Koneksi bawaan sudah dikonfigurasi untuk XAMPP standar (`host: localhost`, `user: root`, `password: ""`, `database: BengkelCGP`, `charset: utf8mb4`).
   - Jika MySQL lokal memakai kata sandi atau port berbeda, sesuaikan konstanta `DB_HOST`, `DB_USER`, `DB_PASS`, dan `DB_NAME` pada file `config/db.php`.

4. **Akses Aplikasi di Browser:**
   - Dashboard Utama: `http://localhost/bengkelCGP/`
   - Service Order: `http://localhost/bengkelCGP/service_order/index.php`
   - Pelanggan: `http://localhost/bengkelCGP/pelanggan/index.php`
   - Kendaraan: `http://localhost/bengkelCGP/kendaraan/index.php`
   - Katalog & Stok: `http://localhost/bengkelCGP/katalog/index.php`
   - Invoice & Pembayaran: `http://localhost/bengkelCGP/invoice/index.php`

---

## 6. Skenario Demo Cepat (Evaluasi & Presentasi)

1. **Multi-Cabang:** Ganti pemilih **Cabang Aktif** di sidebar dari `Semua Cabang (Pusat)` ke `Kendari (C01)` untuk melihat metrik, antrean SO, riwayat servis kendaraan, pemakaian item katalog, dan tagihan invoice otomatis menyesuaikan cabang aktif.
2. **Transaksi Service Order (Create + Rekomendasi + Validasi):** Buka **Buat Service Order**, masukkan odometer (misal `20000` km) lalu klik **Terapkan Rekomendasi** untuk memilih paket `PK03`, Service Advisor, dan Mekanik secara otomatis, lalu simpan dan amati pengurangan stok suku cadang otomatis serta log awal `Diterima`.
3. **Alur Status & Penugasan (Update):** Buka halaman **Edit / Proses SO**, ubah status berurutan `Diterima -> Dikerjakan -> Selesai` (sistem memvalidasi penugasan mekanik dan otomatis menutup jam kerja mekanik saat selesai).
4. **Penagihan, Member Card, & Cetak Faktur:** Di **Invoice & Pembayaran**, terbitkan invoice untuk SO berstatus `Selesai`, catat pembayaran dengan metode **Member Card** (saldo `MEMBER_CARD.sisa_limit` otomatis terpotong) atau cicilan terpisah, lalu klik **Cetak** untuk pratinjau faktur A4 resmi.
5. **Pengujian Constraint Database (`RESTRICT`):** Coba hapus pelanggan atau kendaraan yang sudah memiliki riwayat transaksi untuk melihat penolakan aman dari `ON DELETE RESTRICT` (MySQL Error `1451`) melalui modal konfirmasi.
