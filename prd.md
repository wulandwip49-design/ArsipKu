# Product Requirements Document (PRD): Sistem Arsip Kuliah (ArsipKuliahKu)

**Versi Dokumen:** 1.2  
**Status:** Selesai & Teruji (Completed & Tested)  
**Tech Stack Utama:** PHP (Native), MySQL (dikelola via phpMyAdmin), Bootstrap 5  

---

## 1. Ringkasan Proyek (Project Overview)

**ArsipKuliahKu** adalah aplikasi web yang dirancang khusus untuk membantu mahasiswa dalam menyimpan, mengelola, mengelompokkan, dan mencari dokumen perkuliahan (seperti modul materi, tugas, jurnal, dan lembar kerja) secara terpusat. Dengan menggunakan PHP, MySQL (phpMyAdmin), dan tampilan responsif dari Bootstrap 5, aplikasi ini mempermudah pengarsipan file dari Semester 1 hingga Semester 8.

---

## 2. Tujuan & Manfaat (Objectives)

1. **Sentralisasi Dokumen:** Menyimpan seluruh file perkuliahan dari berbagai semester di satu tempat yang rapi dan terstruktur.
2. **Kemudahan Akses & Pencarian:** Mempercepat pencarian file berdasarkan kata kunci judul, nama mata kuliah, semester, atau kategori.
3. **Antarmuka Modern & Responsif:** Menggunakan **Bootstrap 5** agar aplikasi memiliki tampilan bersih dan nyaman diakses lewat laptop maupun *smartphone*.
4. **Kemudahan Manajemen Database:** Menggunakan **MySQL** yang dikelola melalui **phpMyAdmin** sehingga mudah dipantau, di-*backup*, dan di-*import*.

---

## 3. Target Pengguna (Target Audience)

* **Pengguna Utama:** Mahasiswa (baik untuk penggunaan pribadi di *localhost* maupun penggunaan bersama di kelas).
* **Kebutuhan Pengguna:**
  * Mengunggah file tugas dan materi dosen dengan cepat.
  * Mengelompokkan file berdasarkan semester dan mata kuliah.
  * Mengunduh kembali file saat persiapan ujian (UTS/UAS).
  * Menghapus atau memperbarui file yang salah unggah.

---

## 4. Fitur Utama (Functional Requirements)

### 4.1. Manajemen Arsip (CRUD & Upload File)
* **Create (Tambah & Upload Arsip):**
  * Form input meliputi: *Judul Dokumen*, *Nama Mata Kuliah*, *Semester (1–8)*, *Kategori (`Materi`, `Tugas`, `Jurnal`, `Lainnya`)*, dan *File Dokumen*.
  * Validasi ekstensi file yang diizinkan: `pdf`, `doc`, `docx`, `ppt`, `pptx`, `xls`, `xlsx`, `zip`, `rar`, `jpg`, `png`.
  * Batas ukuran maksimal file: **10 MB**.
  * Sistem otomatis memberikan *prefix* waktu (*timestamp*) pada nama file saat disimpan ke folder `uploads/` agar tidak terjadi bentrok nama file yang sama.
* **Read (Daftar & Unduh Arsip):**
  * Menampilkan tabel arsip yang diurutkan dari waktu unggah terbaru.
  * Menampilkan *badge* warna-warni (komponen Bootstrap) untuk membedakan Semester dan Kategori.
  * Tombol **Unduh** untuk mengunduh file langsung ke perangkat.
* **Update (Edit Arsip):**
  * Mengubah data teks (Judul, Mata Kuliah, Semester, Kategori).
  * Opsi mengganti file dokumen (jika pengguna mengunggah file baru saat edit, maka file lama di folder `uploads/` otomatis dihapus).
* **Delete (Hapus Arsip):**
  * Tombol hapus dilengkapi konfirmasi (*pop-up confirm*) agar tidak terhapus secara tidak sengaja.
  * Menghapus baris data di tabel MySQL sekaligus menghapus file fisik di dalam folder `uploads/` menggunakan fungsi `unlink()`.

### 4.2. Pencarian & Filter Data
* **Pencarian Cepat (Search Bar):** Mencari arsip berdasarkan potongan kata pada *Judul Dokumen* atau *Nama Mata Kuliah*.
* **Filter Dropdown:** Menyaring daftar tabel berdasarkan *Semester* atau *Kategori* tertentu.
* **Pagination (5 Data per Halaman):** Membatasi tampilan daftar berkas maksimal 5 data per halaman dengan penomoran berlanjut (`LIMIT 5 OFFSET`), tombol navigasi halaman (Sebelumnya, Nomor Halaman, Selanjutnya), dan tetap mempertahankan parameter pencarian/filter aktif.

### 4.3. Autentikasi Pengguna & Manajemen Sesi (Fitur Baru v1.2)
* **Login Multi-Role (`login.php`):**
  * Akses pengguna terproteksi kata sandi terenkripsi (`password_hash` & `password_verify`).
  * Tersedia akun bawaan: `admin` (Administrator) dan `wulan` (Mahasiswa).
  * Fitur interaktif: *toggle show/hide password* dan tombol *quick autofill* akun demo.
* **Registrasi Mahasiswa Baru (`register.php`):**
  * Form pendaftaran akun mahasiswa baru dengan validasi panjang karakter, keunikan username, dan kecocokan konfirmasi sandi.
* **Logout Aman (`logout.php`):**
  * Membersihkan variabel sesi, menghapus *cookie session*, dan menghancurkan sesi (`session_destroy`).
* **Session Guard Middleware (`auth.php`):**
  * Membatasi akses seluruh halaman penting (`index.php`, `edit.php`, `hapus.php`, `unduh.php`) hanya untuk pengguna yang telah terautentikasi.

---

## 5. Kebutuhan Non-Fungsional (Non-Functional Requirements)

1. **Keamanan (Security):**
   * Mencegah *SQL Injection* dengan *Prepared Statements* (`mysqli_prepare` & `mysqli_stmt_bind_param`).
   * Mencegah *XSS (Cross-Site Scripting)* dengan helper fungsi `e()` (`htmlspecialchars`).
   * Proteksi kata sandi dengan algoritma hashing standar industri (`PASSWORD_DEFAULT` Bcrypt).
   * Pencegahan *Session Fixation* menggunakan `session_regenerate_id(true)`.
   * Proteksi unduhan dari serangan *Directory Traversal* menggunakan `basename()`.
   * Memblokir unggahan file berekstensi berbahaya seperti `.php`, `.exe`, atau `.sh`.
2. **Desain Antarmuka (UI/UX Bootstrap 5):**
   * **Navbar & User Profile:** Top bar modern dengan identitas pengguna aktif, lencana role, dan tombol logout.
   * **Grid System:** Layout responsif untuk form input, filter, dan tabel arsip.
   * **Feedback Alert:** Notifikasi dinamis untuk status login, tambah, edit, hapus, maupun validasi form.

---

## 6. Spesifikasi Teknis & Desain Database (phpMyAdmin)

### 6.1. Lingkungan Pengembangan (Tech Stack)
* **Aplikasi Server Lokal:** XAMPP (Apache + MySQL / MariaDB)
* **Bahasa Pemrograman:** PHP 8.x (Native)
* **Database:** MySQL / MariaDB (`db_arsip_kuliah`)
* **Tools Database:** phpMyAdmin (`http://localhost/phpmyadmin`)
* **Framework CSS:** Bootstrap 5.3 & Bootstrap Icons

### 6.2. Struktur Tabel Database

#### A. Tabel `arsip` (Dokumen Kuliah)
| Nama Kolom | Tipe Data | Panjang / Nilai | Atribut / Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `INT` | 11 | `PRIMARY KEY`, `AUTO_INCREMENT` |
| `judul` | `VARCHAR` | 255 | `NOT NULL` (Judul dokumen/materi) |
| `mata_kuliah` | `VARCHAR` | 100 | `NOT NULL` (Nama mata kuliah) |
| `semester` | `INT` | 2 | `NOT NULL` (Semester 1 s/d 8) |
| `kategori` | `ENUM` | `'Materi'`, `'Tugas'`, `'Jurnal'`, `'Lainnya'` | `NOT NULL` |
| `nama_file` | `VARCHAR` | 255 | `NOT NULL` (Nama file fisik di folder `uploads/`) |
| `tanggal_upload` | `TIMESTAMP` | - | `DEFAULT CURRENT_TIMESTAMP` |

#### B. Tabel `mata_kuliah` (Pengelompokan Mata Kuliah per Semester)
| Nama Kolom | Tipe Data | Panjang / Nilai | Atribut / Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `INT` | 11 | `PRIMARY KEY`, `AUTO_INCREMENT` |
| `nama` | `VARCHAR` | 100 | `NOT NULL` (Nama mata kuliah) |
| `semester` | `INT` | 2 | `NOT NULL` (Semester 1 s/d 8) |
| `created_at` | `TIMESTAMP` | - | `DEFAULT CURRENT_TIMESTAMP` |

#### C. Tabel `users` (Pengguna & Autentikasi)
| Nama Kolom | Tipe Data | Panjang / Nilai | Atribut / Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `INT` | 11 | `PRIMARY KEY`, `AUTO_INCREMENT` |
| `nama_lengkap` | `VARCHAR` | 100 | `NOT NULL` |
| `username` | `VARCHAR` | 50 | `NOT NULL`, `UNIQUE` |
| `password` | `VARCHAR` | 255 | `NOT NULL` (Terenkripsi Bcrypt) |
| `role` | `ENUM` | `'admin'`, `'mahasiswa'` | `DEFAULT 'mahasiswa'` |
| `created_at` | `TIMESTAMP` | - | `DEFAULT CURRENT_TIMESTAMP` |

### 6.3. Query SQL (Siap Import di phpMyAdmin)

```sql
CREATE DATABASE IF NOT EXISTS db_arsip_kuliah CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_arsip_kuliah;

-- Tabel Arsip
CREATE TABLE IF NOT EXISTS arsip (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    mata_kuliah VARCHAR(100) NOT NULL,
    semester INT(2) NOT NULL,
    kategori ENUM('Materi', 'Tugas', 'Jurnal', 'Lainnya') NOT NULL,
    nama_file VARCHAR(255) NOT NULL,
    tanggal_upload TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Mata Kuliah (Per Semester)
CREATE TABLE IF NOT EXISTS mata_kuliah (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    semester INT(2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_matkul_sem (nama, semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Users
CREATE TABLE IF NOT EXISTS users (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'mahasiswa') DEFAULT 'mahasiswa',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 7. Struktur Folder Proyek

```text
projek_Wulan/
├── uploads/              # Direktori penyimpanan berkas arsip fisik
├── auth.php              # Guard session & middleware autentikasi
├── koneksi.php           # Koneksi database & auto-migration/seeder
├── login.php             # Halaman formulir login & verifikasi pengguna
├── logout.php            # Handler keluar sesi & pembersihan cookie
├── register.php          # Formulir pendaftaran akun mahasiswa baru
├── index.php             # Halaman utama (Dashboard arsip, upload, pencarian)
├── edit.php              # Halaman ubah data arsip & ganti file
├── hapus.php             # Handler hapus data database & file fisik
├── unduh.php             # Handler unduhan file aman dengan proteksi
├── database.sql          # Skema database & seeder SQL
├── test_runner.php       # Script pengujian otomatis CRUD & autentikasi
└── prd.md                # Dokumen Product Requirements Document (PRD v1.2)
```

---

## 8. Alur Pengguna (User Flow)

1. **Alur Autentikasi:**
   Pengguna membuka aplikasi $\rightarrow$ Jika belum login, dialihkan ke `login.php` $\rightarrow$ Masukkan username & kata sandi (atau gunakan akun demo / buat akun baru di `register.php`) $\rightarrow$ Berhasil login $\rightarrow$ Dialihkan ke `index.php` dengan identitas pengguna aktif pada navbar.
2. **Alur Upload Arsip:**  
   Buka `index.php` $\rightarrow$ Isi form Judul, Mata Kuliah, Semester, & Kategori $\rightarrow$ Pilih file dokumen $\rightarrow$ Klik tombol **Simpan Arsip** $\rightarrow$ Sistem memvalidasi ekstensi & ukuran $\rightarrow$ File dipindah ke `uploads/` dan data disimpan ke MySQL $\rightarrow$ Tampil pesan *Alert Sukses*.
3. **Alur Pencarian & Unduh:**  
   Ketik kata kunci di kolom pencarian $\rightarrow$ Klik **Cari** $\rightarrow$ Tabel menampilkan data yang cocok $\rightarrow$ Klik tombol **Unduh** pada dokumen yang diinginkan.
4. **Alur Edit Arsip:**  
   Klik tombol **Edit** pada baris tabel $\rightarrow$ Diarahkan ke `edit.php` $\rightarrow$ Ubah data atau unggah file pengganti $\rightarrow$ Klik **Update** $\rightarrow$ Kembali ke `index.php`.
5. **Alur Hapus Arsip:**  
   Klik tombol **Hapus** $\rightarrow$ Muncul konfirmasi browser $\rightarrow$ Klik **OK** $\rightarrow$ Sistem menjalankan `hapus.php` untuk menghapus file di folder `uploads/` dan data di MySQL $\rightarrow$ Kembali ke `index.php`.
6. **Alur Keluar (Logout):**  
   Klik tombol **Keluar** pada baris navigasi atas $\rightarrow$ Konfirmasi $\rightarrow$ Sistem menghancurkan sesi di `logout.php` $\rightarrow$ Dialihkan kembali ke `login.php`.

---

## 9. Tahapan Pengerjaan (Development Milestones)

* **Tahap 1 (Database):** Membuat database `db_arsip_kuliah`, tabel `arsip`, dan script `koneksi.php`.
* **Tahap 2 (Create & Read):** Membuat halaman `index.php` dengan Bootstrap 5, folder `uploads/`, dan menguji fitur upload.
* **Tahap 3 (Update & Delete):** Membuat halaman `edit.php` dan `hapus.php` dengan penghapusan berkas fisik.
* **Tahap 4 (Search & Finalisasi):** Fitur pencarian kata kunci, filter semester & kategori, dan unduhan aman `unduh.php`.
* **Tahap 5 (Autentikasi & Keamanan Sesi):** Menambahkan tabel `users`, halaman `login.php`, `register.php`, `logout.php`, guard `auth.php`, dan pengujian otomatis `test_runner.php`.
* **Tahap 6 (Tabel Profesional & Pagination 5 Data):** Perapian visual tabel dokumen (avatar ekstensi file 44x44px, badge semester anti-line break, tombol aksi pastel) dan sistem pagination dinamis per 5 data.
* **Tahap 7 (Header Minimalis Shadcn Floating Pill):** Rekonstruksi header dengan logo tebal berakhiran titik hitam (`ArsipKuliahKu.`), kapsul navigasi melayang (*floating pill capsule* dengan link aktif putih berbayang lembut), serta tombol aksi CTA kapsul hitam kontras tinggi berikon panah sirkular (`↗`) terpadu pada `index.php` dan `edit.php`.