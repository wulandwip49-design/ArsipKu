-- ==============================================================
-- Database & Tabel untuk Aplikasi ArsipKuliahKu
-- Product Requirements Document (PRD) v1.1
-- ==============================================================

CREATE DATABASE IF NOT EXISTS db_arsip_kuliah CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_arsip_kuliah;

CREATE TABLE IF NOT EXISTS arsip (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    mata_kuliah VARCHAR(100) NOT NULL,
    semester INT(2) NOT NULL,
    kategori ENUM('Materi', 'Tugas', 'Jurnal', 'Lainnya') NOT NULL,
    nama_file VARCHAR(255) NOT NULL,
    tanggal_upload TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Mata Kuliah (Pengorganisasian per Semester)
CREATE TABLE IF NOT EXISTS mata_kuliah (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    semester INT(2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_matkul_sem (nama, semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Sertifikat (Simpan Sertifikat & Penghargaan)
CREATE TABLE IF NOT EXISTS sertifikat (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    penyelenggara VARCHAR(150) NOT NULL,
    kategori ENUM('Seminar', 'Pelatihan', 'Lomba', 'Magang', 'Organisasi', 'Lainnya') NOT NULL DEFAULT 'Seminar',
    semester INT(2) NOT NULL DEFAULT 1,
    tanggal_terbit DATE NULL DEFAULT NULL,
    nomor_sertifikat VARCHAR(100) NULL DEFAULT NULL,
    nama_file VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Catatan Kalender (Acara & Pengingat Harian)
CREATE TABLE IF NOT EXISTS catatan_kalender (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    tanggal DATE NOT NULL,
    judul_acara VARCHAR(100) NOT NULL,
    catatan TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Pengguna (Autentikasi & Multi-User)
CREATE TABLE IF NOT EXISTS users (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'mahasiswa') DEFAULT 'mahasiswa',
    foto_profil VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Akun Bawaan (Default Seeder)
-- Password default: admin123 (untuk admin) & wulan123 (untuk wulan)
INSERT INTO users (nama_lengkap, username, password, role) VALUES 
('Administrator', 'admin', '$2y$10$oXhZ6p38oR6k0j9nI.f54.k0m/50P15bT0aP3k6bL9aC9ZJ1M1w2O', 'admin'),
('Wulan', 'wulan', '$2y$10$eE.P27fC5J2P1L6l2H3iYeY6gB3B4K6z1e1P8l9Q7j3K1r4M7l2jK', 'mahasiswa')
ON DUPLICATE KEY UPDATE id=id;

