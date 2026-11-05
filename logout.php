<?php
// ==============================================================
// File: logout.php
// Menghancurkan Session & Keluar dari Sistem (ArsipKuliahKu)
// ==============================================================

require_once 'auth.php';

// Hapus seluruh variabel sesi
$_SESSION = [];

// Jika sesi menggunakan cookie, hapus juga cookie sesi dari browser
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Hancurkan sesi
session_destroy();

// Alihkan kembali ke halaman login dengan parameter notifikasi
header('Location: login.php?pesan=logout_sukses');
exit;
