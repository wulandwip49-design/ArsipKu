<?php
// ==============================================================
// File: unduh.php
// Handler Unduh Berkas Arsip Perkuliahan yang Aman
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Pastikan pengguna sudah login sebelum dapat mengunduh berkas
cek_login();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    die("ID berkas tidak valid.");
}

// Ambil data file dari database menggunakan prepared statement
$stmt = mysqli_prepare($koneksi, "SELECT judul, nama_file FROM arsip WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

if (!$data) {
    die("Data arsip tidak ditemukan.");
}

// Bersihkan nama file untuk mencegah path traversal
$nama_file = basename($data['nama_file']);
$file_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $nama_file;

if (!file_exists($file_path)) {
    die("File fisik tidak ditemukan di server (folder uploads).");
}

// Ekstrak ekstensi asli
$file_info = pathinfo($file_path);
$ext = strtolower($file_info['extension'] ?? '');

// Tentukan MIME Type
$mime_types = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'zip'  => 'application/zip',
    'rar'  => 'application/x-rar-compressed',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png'
];

$content_type = $mime_types[$ext] ?? 'application/octet-stream';

// Bersihkan judul untuk dijadikan nama file saat didownload
$download_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $data['judul']) . '.' . $ext;

// Set HTTP headers untuk force download
header('Content-Description: File Transfer');
header('Content-Type: ' . $content_type);
header('Content-Disposition: attachment; filename="' . $download_name . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . filesize($file_path));

// Bersihkan buffer sebelum membaca file
if (ob_get_level()) {
    ob_end_clean();
}

readfile($file_path);
exit;
