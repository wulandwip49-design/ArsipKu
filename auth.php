<?php
// ==============================================================
// File: auth.php
// Middleware & Session Guard untuk Autentikasi ArsipKuliahKu
// ==============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Cek apakah pengguna saat ini sudah login
 * @return bool
 */
function is_logged_in(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Guard proteksi halaman: jika belum login, alihkan ke login.php
 */
function cek_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php?pesan=belum_login');
        exit;
    }
}

/**
 * Ambil data profil pengguna yang sedang aktif/login
 * @return array
 */
function user_aktif(): array {
    return [
        'id'           => $_SESSION['user_id'] ?? null,
        'username'     => $_SESSION['username'] ?? 'Tamu',
        'nama_lengkap' => $_SESSION['nama_lengkap'] ?? 'Pengguna',
        'role'         => $_SESSION['role'] ?? 'mahasiswa',
        'foto_profil'  => $_SESSION['foto_profil'] ?? null,
    ];
}
