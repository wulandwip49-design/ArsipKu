# ArsipKuliahKu 📚🎓

Sistem Manajemen & Pengarsipan Dokumen Perkuliahan Modern (Semester 1 s/d 8) berbasis PHP Native, MySQL, Bootstrap 5.3, dan Shadcn-style Zinc Theme.

---

## ✨ Fitur Utama

- **Tampilan Grid Semester 1 - 8 & Model Tabel**: Mengorganisir berkas kuliah berdasarkan semester dan mata kuliah secara terstruktur.
- **Pengelompokan Mata Kuliah**: Menampilkan mata kuliah per semester dengan tombol upload cepat langsung ke mata kuliah yang sesuai.
- **Multi-line Title Clamping**: Judul dokumen panjang terpotong rapi dengan 2 baris tanpa merusak batasan grid.
- **Mode Terang & Gelap (Light / Dark Mode)**: Dilengkapi toggle tema dengan persistensi `localStorage`.
- **Manajemen Berkas Lengkap (CRUD)**:
  - Unggah berkas dokumen (PDF, Word, Excel, PowerPoint, ZIP, Gambar) maks 10 MB.
  - Unduh berkas dengan aman.
  - Ubah informasi atau ganti berkas fisik lama secara otomatis.
  - Hapus dokumen beserta berkas fisik (`unlink`).
- **Pencarian Cepat & Filter Dinamis**: Pencarian berdasarkan judul/mata kuliah dengan penandaan kata kunci (*keyword highlighting*) dan filter kategori/semester.
- **Autentikasi Multi-User**:
  - Akun Administrator (`admin` / `admin123`)
  - Akun Mahasiswa (`wulan` / `wulan123`)
  - Registrasi mahasiswa baru dengan enkripsi `password_hash` (Bcrypt).
  - Proteksi middleware sesi pengguna (`auth.php`).

---

## 🛠️ Tech Stack

- **Backend**: PHP 8.x (Native)
- **Database**: MySQL / MariaDB (dikelola via phpMyAdmin / XAMPP)
- **Frontend**: Bootstrap 5.3, Bootstrap Icons, Custom Modern CSS & JS
- **Arsitektur**: Procedural dengan Prepared Statements (`mysqli_prepare`) & Sanitasi XSS

---

## 🚀 Panduan Instalasi Lokal (XAMPP)

1. **Clone Repositori**:
   ```bash
   git clone https://github.com/wulandwip49-design/ArsipKu.git
   ```
2. **Pindahkan Folder**:
   Pindahkan folder proyek ke direktori `htdocs` XAMPP Anda (misal `C:\xampp\htdocs\projek_Wulan` atau `C:\xampp\htdocs\ArsipKu`).
3. **Nyalakan Apache & MySQL**:
   Buka **XAMPP Control Panel**, lalu klik **Start** pada modul **Apache** dan **MySQL**.
4. **Database Otomatis**:
   Database `db_arsip_kuliah` serta tabel `arsip`, `mata_kuliah`, dan `users` akan dibuat dan di-seed secara otomatis saat Anda pertama kali membuka aplikasi via browser!
   *(Atau Anda dapat mengimpor file `database.sql` secara manual melalui phpMyAdmin).*
5. **Buka Aplikasi**:
   Akses di browser Anda: `http://localhost/projek_Wulan` atau `http://localhost/ArsipKu`
6. **Login Akun Bawaan**:
   - **Admin**: Username `admin`, Password `admin123`
   - **Mahasiswa**: Username `wulan`, Password `wulan123`
