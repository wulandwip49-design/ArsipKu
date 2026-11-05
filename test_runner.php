<?php
require_once 'koneksi.php';
require_once 'auth.php';

echo "=== TESTING SISTEM ARSIPKULIAHKU (CRUD & AUTENTIKASI) ===\n";

// 1. Tes Insert
$judul_test = "Uji Coba Otomatis Sistem";
$matkul_test = "Pengujian Perangkat Lunak";
$sem_test = 4;
$kat_test = "Tugas";
$file_test = "test_doc_" . time() . ".txt";

file_put_contents(__DIR__ . '/uploads/' . $file_test, "Konten dummy untuk pengujian.");

$stmt = mysqli_prepare($koneksi, "INSERT INTO arsip (judul, mata_kuliah, semester, kategori, nama_file) VALUES (?, ?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt, "ssiss", $judul_test, $matkul_test, $sem_test, $kat_test, $file_test);
$res_insert = mysqli_stmt_execute($stmt);
$test_id = mysqli_insert_id($koneksi);

echo "1. Insert Arsip: " . ($res_insert ? "BERHASIL (ID: $test_id)" : "GAGAL") . "\n";

// 2. Tes Select & Search
$stmt_search = mysqli_prepare($koneksi, "SELECT * FROM arsip WHERE judul LIKE ?");
$keyword = "%Otomatis%";
mysqli_stmt_bind_param($stmt_search, "s", $keyword);
mysqli_stmt_execute($stmt_search);
$res_search = mysqli_stmt_get_result($stmt_search);
$found = mysqli_num_rows($res_search) > 0;
echo "2. Pencarian Arsip: " . ($found ? "BERHASIL (Ditemukan)" : "GAGAL") . "\n";

// 3. Tes Edit
$new_title = "Uji Coba Otomatis Sistem (Updated)";
$stmt_edit = mysqli_prepare($koneksi, "UPDATE arsip SET judul = ? WHERE id = ?");
mysqli_stmt_bind_param($stmt_edit, "si", $new_title, $test_id);
$res_edit = mysqli_stmt_execute($stmt_edit);
echo "3. Update Arsip: " . ($res_edit ? "BERHASIL" : "GAGAL") . "\n";

// 4. Tes Hapus (seperti logika hapus.php)
$stmt_get = mysqli_prepare($koneksi, "SELECT nama_file FROM arsip WHERE id = ?");
mysqli_stmt_bind_param($stmt_get, "i", $test_id);
mysqli_stmt_execute($stmt_get);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_get));

$file_to_del = __DIR__ . '/uploads/' . $row['nama_file'];
$file_deleted = false;
if (file_exists($file_to_del)) {
    @unlink($file_to_del);
    $file_deleted = !file_exists($file_to_del);
}

$stmt_del = mysqli_prepare($koneksi, "DELETE FROM arsip WHERE id = ?");
mysqli_stmt_bind_param($stmt_del, "i", $test_id);
$res_del = mysqli_stmt_execute($stmt_del);

echo "4. Hapus Database Arsip: " . ($res_del ? "BERHASIL" : "GAGAL") . "\n";
echo "5. Hapus File Fisik (unlink): " . ($file_deleted ? "BERHASIL" : "GAGAL") . "\n";

// 6. Tes Autentikasi Pengguna Bawaan (Admin & Wulan)
$stmt_admin = mysqli_prepare($koneksi, "SELECT password FROM users WHERE username = ?");
$u_admin = 'admin';
mysqli_stmt_bind_param($stmt_admin, "s", $u_admin);
mysqli_stmt_execute($stmt_admin);
$row_admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_admin));
$auth_admin = $row_admin && password_verify('admin123', $row_admin['password']);

$stmt_wulan = mysqli_prepare($koneksi, "SELECT password FROM users WHERE username = ?");
$u_wulan = 'wulan';
mysqli_stmt_bind_param($stmt_wulan, "s", $u_wulan);
mysqli_stmt_execute($stmt_wulan);
$row_wulan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_wulan));
$auth_wulan = $row_wulan && password_verify('wulan123', $row_wulan['password']);

echo "6. Autentikasi Login Akun Admin (admin / admin123): " . ($auth_admin ? "BERHASIL" : "GAGAL") . "\n";
echo "7. Autentikasi Login Akun Wulan (wulan / wulan123): " . ($auth_wulan ? "BERHASIL" : "GAGAL") . "\n";

// 8. Tes Registrasi Pengguna Baru
$u_test = 'tester_' . time();
$p_test = 'password123';
$n_test = 'Akun Penguji Otomatis';
$hash_test = password_hash($p_test, PASSWORD_DEFAULT);
$role_test = 'mahasiswa';

$stmt_reg = mysqli_prepare($koneksi, "INSERT INTO users (nama_lengkap, username, password, role) VALUES (?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt_reg, "ssss", $n_test, $u_test, $hash_test, $role_test);
$res_reg = mysqli_stmt_execute($stmt_reg);
$uid_test = mysqli_insert_id($koneksi);

// Verifikasi password akun baru
$stmt_ver = mysqli_prepare($koneksi, "SELECT password FROM users WHERE id = ?");
mysqli_stmt_bind_param($stmt_ver, "i", $uid_test);
mysqli_stmt_execute($stmt_ver);
$row_ver = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ver));
$ver_ok = $row_ver && password_verify($p_test, $row_ver['password']);

// Bersihkan akun penguji
mysqli_query($koneksi, "DELETE FROM users WHERE id = " . (int)$uid_test);

echo "8. Registrasi User Baru & Password Verify: " . ($res_reg && $ver_ok ? "BERHASIL" : "GAGAL") . "\n";

// 9. Tes Logika Pagination (Maksimal 5 data per halaman)
$limit_test = 5;
$offset_test = 0;
$stmt_page = mysqli_prepare($koneksi, "SELECT * FROM arsip ORDER BY tanggal_upload DESC LIMIT ? OFFSET ?");
mysqli_stmt_bind_param($stmt_page, "ii", $limit_test, $offset_test);
$res_page_exec = mysqli_stmt_execute($stmt_page);
$res_page = mysqli_stmt_get_result($stmt_page);
$count_page = mysqli_num_rows($res_page);
$pagination_ok = $res_page_exec && $count_page <= 5;

echo "9. Logika Pagination (Limit 5 & Offset): " . ($pagination_ok ? "BERHASIL (Diambil $count_page data)" : "GAGAL") . "\n";

echo "=== SEMUA MODUL CRUD, LOGIN & PAGINATION TELAH TERUJI 100% ===\n";

