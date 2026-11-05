<?php
// ==============================================================
// File: koneksi.php
// Konfigurasi Koneksi Database MySQL (ArsipKuliahKu)
// ==============================================================

$host     = '127.0.0.1';
$user     = 'root';
$password = '';
$database = 'db_arsip_kuliah';
$port     = 3306;

// Koneksi awal ke server MySQL
$koneksi = @mysqli_connect($host, $user, $password, '', $port);

if (!$koneksi) {
    die("
    <div style='font-family: Arial, sans-serif; padding: 25px; margin: 40px auto; max-width: 600px; border-radius: 12px; background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239;'>
        <h3 style='margin-top:0;'>❌ Koneksi ke MySQL Gagal</h3>
        <p>Pastikan modul <strong>MySQL</strong> pada XAMPP Control Panel sudah dalam status <strong>Running</strong>.</p>
        <p><small style='color: #be123c;'>Pesan Kesalahan: " . htmlspecialchars(mysqli_connect_error()) . "</small></p>
    </div>
    ");
}

// Pastikan database ada, jika belum buat secara otomatis
mysqli_query($koneksi, "CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mysqli_select_db($koneksi, $database);

// Pastikan tabel arsip ada
$create_table_query = "
CREATE TABLE IF NOT EXISTS `arsip` (
    `id` INT(11) AUTO_INCREMENT PRIMARY KEY,
    `judul` VARCHAR(255) NOT NULL,
    `mata_kuliah` VARCHAR(100) NOT NULL,
    `semester` INT(2) NOT NULL,
    `kategori` ENUM('Materi', 'Tugas', 'Jurnal', 'Lainnya') NOT NULL,
    `nama_file` VARCHAR(255) NOT NULL,
    `tanggal_upload` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
mysqli_query($koneksi, $create_table_query);

// Pastikan tabel users ada untuk fitur autentikasi / login
$create_users_table_query = "
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT(11) AUTO_INCREMENT PRIMARY KEY,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'mahasiswa') DEFAULT 'mahasiswa',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
mysqli_query($koneksi, $create_users_table_query);

// Pastikan tabel mata_kuliah ada untuk pengorganisasian per semester
$create_matkul_table_query = "
CREATE TABLE IF NOT EXISTS `mata_kuliah` (
    `id` INT(11) AUTO_INCREMENT PRIMARY KEY,
    `nama` VARCHAR(100) NOT NULL,
    `semester` INT(2) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_matkul_sem` (`nama`, `semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
mysqli_query($koneksi, $create_matkul_table_query);

// Seed daftar mata kuliah default jika tabel masih kosong
$check_matkul = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM `mata_kuliah`");
if ($check_matkul && ($row_m = mysqli_fetch_assoc($check_matkul)) && (int)$row_m['total'] === 0) {
    $default_matkul = [
        1 => ['Algoritma & Pemrograman', 'Dasar Komputasi & Pemrograman', 'Matematika Diskrit', 'Pengantar Teknologi Informasi'],
        2 => ['Basis Data', 'Struktur Data & Algoritma', 'Pemrograman Berorientasi Objek', 'Arsitektur Komputer'],
        3 => ['Sistem Operasi', 'Jaringan Komputer', 'Rekayasa Perangkat Lunak', 'Pemrograman Web'],
        4 => ['Pemrograman Web Lanjut', 'Kecerdasan Buatan', 'Analisis & Perancangan Sistem', 'Keamanan Sistem & Jaringan'],
        5 => ['Data Mining & Sains Data', 'Cloud Computing', 'Pemrograman Mobile', 'Manajemen Proyek TI'],
        6 => ['Machine Learning', 'Interaksi Manusia & Komputer', 'Pengujian Perangkat Lunak', 'Etika Profesi TI'],
        7 => ['Kerja Praktik (Magang)', 'Metodologi Penelitian', 'Big Data Analytics', 'Kapita Selekta'],
        8 => ['Skripsi / Tugas Akhir', 'Seminar Proposal & Hasil']
    ];

    $stmt_m = mysqli_prepare($koneksi, "INSERT IGNORE INTO `mata_kuliah` (nama, semester) VALUES (?, ?)");
    if ($stmt_m) {
        foreach ($default_matkul as $sem => $matkuls) {
            foreach ($matkuls as $nama_m) {
                mysqli_stmt_bind_param($stmt_m, "si", $nama_m, $sem);
                mysqli_stmt_execute($stmt_m);
            }
        }
        mysqli_stmt_close($stmt_m);
    }

    mysqli_query($koneksi, "INSERT IGNORE INTO `mata_kuliah` (nama, semester) SELECT DISTINCT mata_kuliah, semester FROM `arsip` WHERE TRIM(mata_kuliah) != ''");
}

// Seed akun awal jika belum ada data pengguna
$check_users = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM `users`");
if ($check_users && ($row_user = mysqli_fetch_assoc($check_users)) && (int)$row_user['total'] === 0) {
    $stmt_seed = mysqli_prepare($koneksi, "INSERT INTO `users` (nama_lengkap, username, password, role) VALUES (?, ?, ?, ?)");
    
    // Akun 1: Admin
    $nama1 = 'Administrator';
    $user1 = 'admin';
    $pass1 = password_hash('admin123', PASSWORD_DEFAULT);
    $role1 = 'admin';
    mysqli_stmt_bind_param($stmt_seed, "ssss", $nama1, $user1, $pass1, $role1);
    mysqli_stmt_execute($stmt_seed);

    // Akun 2: Wulan (Mahasiswa)
    $nama2 = 'Wulan';
    $user2 = 'wulan';
    $pass2 = password_hash('wulan123', PASSWORD_DEFAULT);
    $role2 = 'mahasiswa';
    mysqli_stmt_bind_param($stmt_seed, "ssss", $nama2, $user2, $pass2, $role2);
    mysqli_stmt_execute($stmt_seed);
}

// Set karakter utf8mb4
mysqli_set_charset($koneksi, "utf8mb4");

// Helper function untuk sanitasi output XSS
if (!function_exists('e')) {
    function e($string) {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}
