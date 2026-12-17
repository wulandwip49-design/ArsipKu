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
    `foto_profil` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
mysqli_query($koneksi, $create_users_table_query);

// Migrasi otomatis kolom foto_profil pada tabel users yang sudah ada
$check_foto_col = mysqli_query($koneksi, "SHOW COLUMNS FROM `users` LIKE 'foto_profil'");
if ($check_foto_col && mysqli_num_rows($check_foto_col) === 0) {
    mysqli_query($koneksi, "ALTER TABLE `users` ADD COLUMN `foto_profil` VARCHAR(255) NULL DEFAULT NULL AFTER `role`");
}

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

// Pastikan tabel sertifikat ada untuk menyimpan sertifikat pengguna
$create_sertifikat_table_query = "
CREATE TABLE IF NOT EXISTS `sertifikat` (
    `id` INT(11) AUTO_INCREMENT PRIMARY KEY,
    `judul` VARCHAR(255) NOT NULL,
    `penyelenggara` VARCHAR(150) NOT NULL,
    `kategori` ENUM('Seminar', 'Pelatihan', 'Lomba', 'Magang', 'Organisasi', 'Lainnya') NOT NULL DEFAULT 'Seminar',
    `semester` INT(2) NOT NULL DEFAULT 1,
    `tanggal_terbit` DATE NULL DEFAULT NULL,
    `nomor_sertifikat` VARCHAR(100) NULL DEFAULT NULL,
    `nama_file` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
mysqli_query($koneksi, $create_sertifikat_table_query);

// Migrasi otomatis kolom semester pada tabel sertifikat yang sudah ada
$check_sertif_sem = mysqli_query($koneksi, "SHOW COLUMNS FROM `sertifikat` LIKE 'semester'");
if ($check_sertif_sem && mysqli_num_rows($check_sertif_sem) === 0) {
    mysqli_query($koneksi, "ALTER TABLE `sertifikat` ADD COLUMN `semester` INT(2) NOT NULL DEFAULT 1 AFTER `kategori`");
}

// Pastikan tabel catatan_kalender ada untuk catatan & acara kalender
$create_catatan_kal_query = "
CREATE TABLE IF NOT EXISTS `catatan_kalender` (
    `id` INT(11) AUTO_INCREMENT PRIMARY KEY,
    `tanggal` DATE NOT NULL,
    `judul_acara` VARCHAR(100) NOT NULL,
    `catatan` TEXT NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tanggal` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";
mysqli_query($koneksi, $create_catatan_kal_query);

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

// Helper karakter & animasi lucu untuk area/state kosong agar semangat belajar
if (!function_exists('renderCuteEmptyMascot')) {
    function renderCuteEmptyMascot(string $variant = 'study', string $size = 'sm'): string {
        $w = ($size === 'lg') ? 108 : 84;
        $h = ($size === 'lg') ? 92 : 72;

        if ($variant === 'trophy') {
            $svg = '<svg class="cute-mascot-svg" viewBox="0 0 120 100" width="' . $w . '" height="' . $h . '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
                 . '<ellipse cx="60" cy="91" rx="34" ry="5" fill="rgba(37,99,235,0.12)"/>'
                 . '<g class="cute-mascot-sparkle-1"><path d="M 18 28 L 20 22 L 22 28 L 28 30 L 22 32 L 20 38 L 18 32 L 12 30 Z" fill="#facc15"/></g>'
                 . '<g class="cute-mascot-sparkle-2"><path d="M 98 20 L 100 15 L 102 20 L 107 22 L 102 24 L 100 29 L 98 24 L 93 22 Z" fill="#60a5fa"/></g>'
                 . '<g class="cute-mascot-body">'
                 . '<polygon points="34,34 27,12 47,23" fill="#e0f2fe" stroke="#3b82f6" stroke-width="2" stroke-linejoin="round"/>'
                 . '<polygon points="35,30 30,17 44,24" fill="#fda4af"/>'
                 . '<polygon points="73,23 93,12 86,34" fill="#e0f2fe" stroke="#3b82f6" stroke-width="2" stroke-linejoin="round"/>'
                 . '<polygon points="76,24 90,17 85,30" fill="#fda4af"/>'
                 . '<ellipse cx="60" cy="67" rx="25" ry="21" fill="#ffffff" stroke="#3b82f6" stroke-width="2"/>'
                 . '<ellipse cx="60" cy="43" rx="27" ry="22" fill="#ffffff" stroke="#3b82f6" stroke-width="2"/>'
                 . '<ellipse cx="42" cy="48" rx="4.5" ry="2.8" fill="#fda4af" opacity="0.8"/>'
                 . '<ellipse cx="78" cy="48" rx="4.5" ry="2.8" fill="#fda4af" opacity="0.8"/>'
                 . '<g class="cute-mascot-eyes">'
                 . '<circle cx="49" cy="42" r="3.6" fill="#1e293b"/><circle cx="48" cy="40.6" r="1.2" fill="#ffffff"/>'
                 . '<circle cx="71" cy="42" r="3.6" fill="#1e293b"/><circle cx="70" cy="40.6" r="1.2" fill="#ffffff"/>'
                 . '</g>'
                 . '<polygon points="58,46 62,46 60,49" fill="#f43f5e"/>'
                 . '<path d="M 60 49 Q 57 52 54 50 M 60 49 Q 63 52 66 50" fill="none" stroke="#334155" stroke-width="1.6" stroke-linecap="round"/>'
                 . '<g class="cute-mascot-trophy">'
                 . '<path d="M 48 64 L 72 64 L 69 77 Q 60 82 51 77 Z" fill="#facc15" stroke="#ca8a04" stroke-width="1.8"/>'
                 . '<path d="M 48 66 Q 41 66 42 72 Q 44 76 50 74" fill="none" stroke="#ca8a04" stroke-width="1.8"/>'
                 . '<path d="M 72 66 Q 79 66 78 72 Q 76 76 70 74" fill="none" stroke="#ca8a04" stroke-width="1.8"/>'
                 . '<rect x="57" y="79" width="6" height="6" fill="#ca8a04"/>'
                 . '<rect x="52" y="84" width="16" height="4" rx="2" fill="#eab308" stroke="#ca8a04" stroke-width="1.2"/>'
                 . '</g>'
                 . '</g>'
                 . '</svg>';
        } elseif ($variant === 'search') {
            $svg = '<svg class="cute-mascot-svg" viewBox="0 0 120 100" width="' . $w . '" height="' . $h . '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
                 . '<ellipse cx="60" cy="91" rx="34" ry="5" fill="rgba(37,99,235,0.12)"/>'
                 . '<g class="cute-mascot-sparkle-1"><circle cx="20" cy="28" r="3" fill="#60a5fa"/></g>'
                 . '<g class="cute-mascot-sparkle-2"><path d="M 96 24 L 98 19 L 100 24 L 105 26 L 100 28 L 98 33 L 96 28 L 91 26 Z" fill="#facc15"/></g>'
                 . '<g class="cute-mascot-body">'
                 . '<polygon points="34,34 27,12 47,23" fill="#fde68a" stroke="#d97706" stroke-width="2" stroke-linejoin="round"/>'
                 . '<polygon points="73,23 93,12 86,34" fill="#fde68a" stroke="#d97706" stroke-width="2" stroke-linejoin="round"/>'
                 . '<ellipse cx="60" cy="67" rx="24" ry="20" fill="#fef3c7" stroke="#d97706" stroke-width="2"/>'
                 . '<ellipse cx="60" cy="43" rx="26" ry="21" fill="#fef3c7" stroke="#d97706" stroke-width="2"/>'
                 . '<g class="cute-mascot-eyes">'
                 . '<circle cx="50" cy="42" r="3.5" fill="#1e293b"/><circle cx="49" cy="40.8" r="1.2" fill="#ffffff"/>'
                 . '<circle cx="70" cy="42" r="3.5" fill="#1e293b"/><circle cx="69" cy="40.8" r="1.2" fill="#ffffff"/>'
                 . '</g>'
                 . '<path d="M 56 50 Q 60 53 64 50" fill="none" stroke="#92400e" stroke-width="1.8" stroke-linecap="round"/>'
                 . '<g class="cute-mascot-glass">'
                 . '<circle cx="79" cy="66" r="10" fill="#dbeafe" fill-opacity="0.7" stroke="#2563eb" stroke-width="2.5"/>'
                 . '<line x1="86" y1="73" x2="96" y2="83" stroke="#1e40af" stroke-width="3.5" stroke-linecap="round"/>'
                 . '</g>'
                 . '</g>'
                 . '</svg>';
        } else {
            $svg = '<svg class="cute-mascot-svg" viewBox="0 0 120 100" width="' . $w . '" height="' . $h . '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
                 . '<ellipse cx="60" cy="91" rx="35" ry="5" fill="rgba(37,99,235,0.12)"/>'
                 . '<g class="cute-mascot-sparkle-1"><path d="M 19 26 L 21 20 L 23 26 L 29 28 L 23 30 L 21 36 L 19 30 L 13 28 Z" fill="#facc15"/></g>'
                 . '<g class="cute-mascot-sparkle-2"><path d="M 97 22 L 99 17 L 101 22 L 106 24 L 101 26 L 99 31 L 97 26 L 92 24 Z" fill="#60a5fa"/></g>'
                 . '<g class="cute-mascot-body">'
                 . '<polygon points="34,34 27,11 47,23" fill="#fde68a" stroke="#d97706" stroke-width="2" stroke-linejoin="round"/>'
                 . '<polygon points="35,30 30,16 44,24" fill="#fda4af"/>'
                 . '<polygon points="73,23 93,11 86,34" fill="#fde68a" stroke="#d97706" stroke-width="2" stroke-linejoin="round"/>'
                 . '<polygon points="76,24 90,16 85,30" fill="#fda4af"/>'
                 . '<ellipse cx="60" cy="66" rx="24" ry="20" fill="#fef3c7" stroke="#d97706" stroke-width="2"/>'
                 . '<ellipse cx="60" cy="42" rx="27" ry="21" fill="#fef3c7" stroke="#d97706" stroke-width="2"/>'
                 . '<ellipse cx="42" cy="47" rx="4.5" ry="2.8" fill="#fda4af" opacity="0.85"/>'
                 . '<ellipse cx="78" cy="47" rx="4.5" ry="2.8" fill="#fda4af" opacity="0.85"/>'
                 . '<g class="cute-mascot-eyes">'
                 . '<circle cx="49" cy="41" r="3.7" fill="#1e293b"/><circle cx="48" cy="39.6" r="1.2" fill="#ffffff"/>'
                 . '<circle cx="71" cy="41" r="3.7" fill="#1e293b"/><circle cx="70" cy="39.6" r="1.2" fill="#ffffff"/>'
                 . '</g>'
                 . '<polygon points="58,45 62,45 60,48" fill="#f43f5e"/>'
                 . '<path d="M 60 48 Q 57 51 54 49 M 60 48 Q 63 51 66 49" fill="none" stroke="#92400e" stroke-width="1.6" stroke-linecap="round"/>'
                 . '<g class="cute-mascot-book">'
                 . '<path d="M 35 67 Q 48 62 60 68 L 60 85 Q 48 80 35 84 Z" fill="#ffffff" stroke="#2563eb" stroke-width="2" stroke-linejoin="round"/>'
                 . '<path d="M 85 67 Q 72 62 60 68 L 60 85 Q 72 80 85 84 Z" fill="#eff6ff" stroke="#2563eb" stroke-width="2" stroke-linejoin="round"/>'
                 . '<line x1="41" y1="72" x2="54" y2="74" stroke="#93c5fd" stroke-width="1.8" stroke-linecap="round"/>'
                 . '<line x1="66" y1="74" x2="79" y2="72" stroke="#93c5fd" stroke-width="1.8" stroke-linecap="round"/>'
                 . '</g>'
                 . '</g>'
                 . '</svg>';
        }

        return '<div class="cute-mascot-wrap cute-mascot-' . e($size) . ' mx-auto mb-2">' . $svg . '</div>';
    }
}
