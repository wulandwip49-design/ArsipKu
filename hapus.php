<?php
// ==============================================================
// File: hapus.php
// Menghapus data arsip dari MySQL dan file fisik di folder uploads
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Pastikan pengguna sudah login sebelum dapat menghapus arsip
cek_login();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header('Location: index.php?pesan=invalid_id');
    exit;
}

// Cari nama file fisik sebelum menghapus dari database
$stmt = mysqli_prepare($koneksi, "SELECT nama_file FROM arsip WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

if ($data) {
    $nama_file = basename($data['nama_file']);
    $file_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $nama_file;

    // Hapus file fisik jika masih ada di folder uploads/
    if (!empty($nama_file) && file_exists($file_path) && is_file($file_path)) {
        @unlink($file_path);
    }

    // Hapus data baris dari database
    $del_stmt = mysqli_prepare($koneksi, "DELETE FROM arsip WHERE id = ?");
    mysqli_stmt_bind_param($del_stmt, "i", $id);
    
    if (mysqli_stmt_execute($del_stmt)) {
        header('Location: index.php?pesan=hapus_sukses');
        exit;
    } else {
        header('Location: index.php?pesan=hapus_gagal');
        exit;
    }
} else {
    header('Location: index.php?pesan=tidak_ditemukan');
    exit;
}
