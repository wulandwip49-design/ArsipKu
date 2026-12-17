<?php
// ==============================================================
// File: sertifikat.php
// Halaman Penyimpanan & Manajemen Sertifikat (ArsipKuliahKu)
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Proteksi Autentikasi Pengguna
cek_login();
$user_sekarang = user_aktif();

// Sinkronkan profil & foto_profil terbaru dari database
if (!empty($user_sekarang['id'])) {
    $stmt_user_sync = mysqli_prepare($koneksi, "SELECT nama_lengkap, role, foto_profil FROM users WHERE id = ? LIMIT 1");
    if ($stmt_user_sync) {
        $uid_sync = (int)$user_sekarang['id'];
        mysqli_stmt_bind_param($stmt_user_sync, "i", $uid_sync);
        mysqli_stmt_execute($stmt_user_sync);
        $res_user_sync = mysqli_stmt_get_result($stmt_user_sync);
        if ($row_user_sync = mysqli_fetch_assoc($res_user_sync)) {
            $user_sekarang['nama_lengkap'] = $row_user_sync['nama_lengkap'];
            $user_sekarang['role']         = $row_user_sync['role'];
            $user_sekarang['foto_profil']  = $row_user_sync['foto_profil'] ?? null;
            $_SESSION['nama_lengkap']      = $user_sekarang['nama_lengkap'];
            $_SESSION['role']              = $user_sekarang['role'];
            $_SESSION['foto_profil']       = $user_sekarang['foto_profil'];
        }
        mysqli_stmt_close($stmt_user_sync);
    }
}

$sertif_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sertifikat' . DIRECTORY_SEPARATOR;

// --------------------------------------------------------------
// 0. Handler Unduh & Preview Sertifikat yang Aman
// --------------------------------------------------------------
if (isset($_GET['unduh']) || isset($_GET['lihat'])) {
    $is_inline = isset($_GET['lihat']);
    $id_file = (int)($is_inline ? $_GET['lihat'] : $_GET['unduh']);

    if ($id_file <= 0) {
        die('ID sertifikat tidak valid.');
    }

    $stmt_dl = mysqli_prepare($koneksi, "SELECT judul, nama_file FROM sertifikat WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_dl, "i", $id_file);
    mysqli_stmt_execute($stmt_dl);
    $res_dl = mysqli_stmt_get_result($stmt_dl);
    $row_dl = mysqli_fetch_assoc($res_dl);
    mysqli_stmt_close($stmt_dl);

    if (!$row_dl) {
        die('Data sertifikat tidak ditemukan.');
    }

    $nama_file = basename($row_dl['nama_file']);
    $file_path = $sertif_dir . $nama_file;

    if (!is_file($file_path)) {
        die('File fisik sertifikat tidak ditemukan di server.');
    }

    $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
    $mime_types = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];
    $content_type = $mime_types[$ext] ?? 'application/octet-stream';
    $download_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $row_dl['judul']) . '.' . $ext;

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $content_type);
    header('Content-Disposition: ' . ($is_inline ? 'inline' : 'attachment') . '; filename="' . $download_name . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header('Content-Length: ' . filesize($file_path));

    if (ob_get_level()) {
        ob_end_clean();
    }
    readfile($file_path);
    exit;
}

$kategori_valid = ['Seminar', 'Pelatihan', 'Lomba', 'Magang', 'Organisasi', 'Lainnya'];
$pesan_error = '';
$modal_error_target = '';
$from_index = (($_POST['redirect_to'] ?? '') === 'index');

function sertifikat_redirect(string $pesan, bool $from_index, string $err = ''): void {
    if ($from_index) {
        $url = 'index.php?pesan=' . urlencode('sertif_' . $pesan);
        if ($err !== '') {
            $url .= '&err=' . urlencode($err);
        }
        header('Location: ' . $url . '#section-sertifikat');
        exit;
    }
    header('Location: sertifikat.php?pesan=' . urlencode($pesan));
    exit;
}

// --------------------------------------------------------------
// 1. Tambah Sertifikat Baru
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah_sertifikat') {
    $judul         = trim($_POST['judul'] ?? '');
    $penyelenggara = trim($_POST['penyelenggara'] ?? '');
    $kategori      = trim($_POST['kategori'] ?? 'Seminar');
    $semester      = (int)($_POST['semester'] ?? 1);
    $tanggal_raw   = trim($_POST['tanggal_terbit'] ?? '');
    $nomor_sertif  = trim($_POST['nomor_sertifikat'] ?? '');
    $tanggal_terbit = ($tanggal_raw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_raw)) ? $tanggal_raw : null;

    if ($judul === '' || $penyelenggara === '') {
        $pesan_error = 'Judul sertifikat dan nama penyelenggara wajib diisi!';
        $modal_error_target = 'modalTambahSertifikat';
    } elseif ($semester < 1 || $semester > 8) {
        $pesan_error = 'Semester tidak valid (harus antara 1 sampai 8).';
        $modal_error_target = 'modalTambahSertifikat';
    } elseif (!in_array($kategori, $kategori_valid, true)) {
        $pesan_error = 'Kategori sertifikat tidak valid.';
        $modal_error_target = 'modalTambahSertifikat';
    } elseif (!isset($_FILES['file_sertifikat']) || $_FILES['file_sertifikat']['error'] === UPLOAD_ERR_NO_FILE) {
        $pesan_error = 'Silakan pilih file sertifikat (PDF atau Gambar) yang akan disimpan!';
        $modal_error_target = 'modalTambahSertifikat';
    } else {
        $file = $_FILES['file_sertifikat'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $pesan_error = 'Gagal mengunggah file sertifikat (Kode error: ' . $file['error'] . ').';
            $modal_error_target = 'modalTambahSertifikat';
        } else {
            $allowed_ext = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $is_img_valid = ($ext === 'pdf') ? true : (@getimagesize($file['tmp_name']) !== false);

            if (!in_array($ext, $allowed_ext, true) || !$is_img_valid) {
                $pesan_error = 'Format file tidak didukung! Gunakan PDF, JPG, JPEG, PNG, atau WEBP.';
                $modal_error_target = 'modalTambahSertifikat';
            } elseif ($file['size'] > 10 * 1024 * 1024) {
                $pesan_error = 'Ukuran file sertifikat maksimal 10 MB!';
                $modal_error_target = 'modalTambahSertifikat';
            } else {
                if (!is_dir($sertif_dir)) {
                    @mkdir($sertif_dir, 0777, true);
                }
                $clean_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
                $nama_file_baru = 'sertifikat_' . time() . '_' . $clean_name . '.' . $ext;
                $target_file = $sertif_dir . $nama_file_baru;

                if (move_uploaded_file($file['tmp_name'], $target_file)) {
                    $stmt_ins = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO sertifikat (judul, penyelenggara, kategori, semester, tanggal_terbit, nomor_sertifikat, nama_file) VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );
                    $nomor_val = ($nomor_sertif !== '') ? $nomor_sertif : null;
                    mysqli_stmt_bind_param($stmt_ins, "sssisss", $judul, $penyelenggara, $kategori, $semester, $tanggal_terbit, $nomor_val, $nama_file_baru);
                    if (mysqli_stmt_execute($stmt_ins)) {
                        mysqli_stmt_close($stmt_ins);
                        sertifikat_redirect('tambah_sukses', $from_index);
                    }
                    mysqli_stmt_close($stmt_ins);
                    @unlink($target_file);
                    $pesan_error = 'Gagal menyimpan data sertifikat ke database.';
                    $modal_error_target = 'modalTambahSertifikat';
                } else {
                    $pesan_error = 'Gagal menyimpan file ke folder uploads/sertifikat.';
                    $modal_error_target = 'modalTambahSertifikat';
                }
            }
        }
    }
}

// --------------------------------------------------------------
// 2. Edit Sertifikat
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_sertifikat') {
    $id_edit       = (int)($_POST['id_sertifikat'] ?? 0);
    $judul         = trim($_POST['judul'] ?? '');
    $penyelenggara = trim($_POST['penyelenggara'] ?? '');
    $kategori      = trim($_POST['kategori'] ?? 'Seminar');
    $semester      = (int)($_POST['semester'] ?? 1);
    $tanggal_raw   = trim($_POST['tanggal_terbit'] ?? '');
    $nomor_sertif  = trim($_POST['nomor_sertifikat'] ?? '');
    $tanggal_terbit = ($tanggal_raw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_raw)) ? $tanggal_raw : null;
    $nomor_val      = ($nomor_sertif !== '') ? $nomor_sertif : null;

    if ($id_edit <= 0 || $judul === '' || $penyelenggara === '') {
        $pesan_error = 'Data sertifikat tidak valid. Judul dan penyelenggara wajib diisi!';
    } elseif ($semester < 1 || $semester > 8) {
        $pesan_error = 'Semester tidak valid (harus antara 1 sampai 8).';
    } elseif (!in_array($kategori, $kategori_valid, true)) {
        $pesan_error = 'Kategori sertifikat tidak valid.';
    } else {
        $stmt_old = mysqli_prepare($koneksi, "SELECT nama_file FROM sertifikat WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_old, "i", $id_edit);
        mysqli_stmt_execute($stmt_old);
        $old_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
        mysqli_stmt_close($stmt_old);

        if (!$old_row) {
            $pesan_error = 'Sertifikat tidak ditemukan.';
        } else {
            $nama_file_update = $old_row['nama_file'];
            $uploaded_new = false;

            if (isset($_FILES['file_sertifikat']) && $_FILES['file_sertifikat']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['file_sertifikat'];
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $pesan_error = 'Gagal mengunggah file baru (Kode error: ' . $file['error'] . ').';
                } else {
                    $allowed_ext = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $is_img_valid = ($ext === 'pdf') ? true : (@getimagesize($file['tmp_name']) !== false);

                    if (!in_array($ext, $allowed_ext, true) || !$is_img_valid) {
                        $pesan_error = 'Format file baru tidak valid! Gunakan PDF, JPG, JPEG, PNG, atau WEBP.';
                    } elseif ($file['size'] > 10 * 1024 * 1024) {
                        $pesan_error = 'Ukuran file baru maksimal 10 MB!';
                    } else {
                        if (!is_dir($sertif_dir)) {
                            @mkdir($sertif_dir, 0777, true);
                        }
                        $clean_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
                        $nama_file_baru = 'sertifikat_' . time() . '_' . $clean_name . '.' . $ext;
                        if (move_uploaded_file($file['tmp_name'], $sertif_dir . $nama_file_baru)) {
                            $nama_file_update = $nama_file_baru;
                            $uploaded_new = true;
                        } else {
                            $pesan_error = 'Gagal menyimpan file sertifikat baru.';
                        }
                    }
                }
            }

            if ($pesan_error === '') {
                $stmt_upd = mysqli_prepare(
                    $koneksi,
                    "UPDATE sertifikat SET judul = ?, penyelenggara = ?, kategori = ?, semester = ?, tanggal_terbit = ?, nomor_sertifikat = ?, nama_file = ? WHERE id = ?"
                );
                mysqli_stmt_bind_param($stmt_upd, "sssisssi", $judul, $penyelenggara, $kategori, $semester, $tanggal_terbit, $nomor_val, $nama_file_update, $id_edit);
                if (mysqli_stmt_execute($stmt_upd)) {
                    mysqli_stmt_close($stmt_upd);
                    if ($uploaded_new && !empty($old_row['nama_file'])) {
                        $old_path = $sertif_dir . basename($old_row['nama_file']);
                        if (is_file($old_path)) {
                            @unlink($old_path);
                        }
                    }
                    sertifikat_redirect('edit_sukses', $from_index);
                }
                mysqli_stmt_close($stmt_upd);
                if ($uploaded_new) {
                    @unlink($sertif_dir . $nama_file_update);
                }
                $pesan_error = 'Gagal memperbarui data sertifikat.';
            }
        }
    }
}

// --------------------------------------------------------------
// 3. Hapus Sertifikat
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'hapus_sertifikat') {
    $id_hapus = (int)($_POST['id_sertifikat'] ?? 0);
    if ($id_hapus > 0) {
        $stmt_get = mysqli_prepare($koneksi, "SELECT nama_file FROM sertifikat WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_get, "i", $id_hapus);
        mysqli_stmt_execute($stmt_get);
        $row_del = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_get));
        mysqli_stmt_close($stmt_get);

        if ($row_del) {
            $stmt_del = mysqli_prepare($koneksi, "DELETE FROM sertifikat WHERE id = ?");
            mysqli_stmt_bind_param($stmt_del, "i", $id_hapus);
            if (mysqli_stmt_execute($stmt_del)) {
                mysqli_stmt_close($stmt_del);
                $file_del = $sertif_dir . basename($row_del['nama_file']);
                if (is_file($file_del)) {
                    @unlink($file_del);
                }
                sertifikat_redirect('hapus_sukses', $from_index);
            }
            mysqli_stmt_close($stmt_del);
        }
    }
    $pesan_error = 'Gagal menghapus sertifikat.';
}

if ($from_index && $pesan_error !== '') {
    sertifikat_redirect('error', true, $pesan_error);
}

// --------------------------------------------------------------
// 4. Filter, Pencarian & Statistik
// --------------------------------------------------------------
$keyword         = trim($_GET['cari'] ?? '');
$filter_kategori = trim($_GET['kategori'] ?? '');

$sql_where = " WHERE 1=1";
$params = [];
$types  = "";

if ($keyword !== '') {
    $sql_where .= " AND (judul LIKE ? OR penyelenggara LIKE ? OR nomor_sertifikat LIKE ?)";
    $kw_param = '%' . $keyword . '%';
    $params[] = $kw_param;
    $params[] = $kw_param;
    $params[] = $kw_param;
    $types   .= "sss";
}

if ($filter_kategori !== '' && in_array($filter_kategori, $kategori_valid, true)) {
    $sql_where .= " AND kategori = ?";
    $params[] = $filter_kategori;
    $types   .= "s";
}

$sql_list = "SELECT * FROM sertifikat" . $sql_where . " ORDER BY COALESCE(tanggal_terbit, DATE(created_at)) DESC, id DESC";
if (!empty($params)) {
    $stmt_list = mysqli_prepare($koneksi, $sql_list);
    mysqli_stmt_bind_param($stmt_list, $types, ...$params);
    mysqli_stmt_execute($stmt_list);
    $res_list = mysqli_stmt_get_result($stmt_list);
} else {
    $res_list = mysqli_query($koneksi, $sql_list);
}

$daftar_sertifikat = [];
if ($res_list) {
    while ($r = mysqli_fetch_assoc($res_list)) {
        $daftar_sertifikat[] = $r;
    }
}

// Statistik ringkas
$stat_materi = 0;
$stat_tugas  = 0;
$q_arsip_stat = mysqli_query($koneksi, "SELECT SUM(CASE WHEN kategori='Materi' THEN 1 ELSE 0 END) as materi, SUM(CASE WHEN kategori='Tugas' THEN 1 ELSE 0 END) as tugas FROM arsip");
if ($q_arsip_stat && ($rs = mysqli_fetch_assoc($q_arsip_stat))) {
    $stat_materi = (int)$rs['materi'];
    $stat_tugas  = (int)$rs['tugas'];
}

$total_sertifikat = 0;
$q_total_s = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM sertifikat");
if ($q_total_s && ($rts = mysqli_fetch_assoc($q_total_s))) {
    $total_sertifikat = (int)$rts['total'];
}

// Foto profil aktif
$foto_profil_file = !empty($user_sekarang['foto_profil']) ? basename($user_sekarang['foto_profil']) : '';
$foto_profil_url = ($foto_profil_file !== '' && is_file(__DIR__ . '/uploads/profiles/' . $foto_profil_file))
    ? 'uploads/profiles/' . rawurlencode($foto_profil_file)
    : '';

function getSertifikatCategoryBadge($kategori) {
    $styles = [
        'Seminar'    => ['bg' => '#e0e7ff', 'color' => '#3730a3', 'border' => '#c7d2fe', 'icon' => 'bi-mic-fill'],
        'Pelatihan'  => ['bg' => '#dcfce7', 'color' => '#166534', 'border' => '#bbf7d0', 'icon' => 'bi-patch-check-fill'],
        'Lomba'      => ['bg' => '#fef3c7', 'color' => '#92400e', 'border' => '#fde68a', 'icon' => 'bi-trophy-fill'],
        'Magang'     => ['bg' => '#e0f2fe', 'color' => '#075985', 'border' => '#bae6fd', 'icon' => 'bi-briefcase-fill'],
        'Organisasi' => ['bg' => '#f3e8ff', 'color' => '#6b21a8', 'border' => '#e9d5ff', 'icon' => 'bi-people-fill'],
        'Lainnya'    => ['bg' => '#f1f5f9', 'color' => '#475569', 'border' => '#cbd5e1', 'icon' => 'bi-award-fill'],
    ];
    $s = $styles[$kategori] ?? $styles['Lainnya'];
    return "<span class='sertifikat-cat-badge' style='background: {$s['bg']}; color: {$s['color']}; border: 1px solid {$s['border']};'><i class='bi {$s['icon']}'></i>" . e($kategori) . "</span>";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simpan Sertifikat - ArsipKuliahKu</title>

    <script>
        (function() {
            const savedTheme = localStorage.getItem('arsipkuliah_theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-bs-theme', savedTheme);
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="theme.css?v=<?= filemtime(__DIR__ . '/theme.css'); ?>">

    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            --card-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.05), 0 8px 10px -6px rgba(15, 23, 42, 0.02);
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }

        .shadcn-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.07);
            padding: 0.85rem 0;
            z-index: 1040;
            transition: all 0.25s ease;
        }

        .brand-shadcn {
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }

        .brand-text {
            font-weight: 800;
            font-size: 1.25rem;
            letter-spacing: -0.6px;
            color: #09090b;
        }

        .brand-dot {
            color: #09090b;
            font-size: 1.35rem;
        }

        .floating-pill-nav {
            background: #f4f4f5;
            border: 1px solid #e4e4e7;
            border-radius: 9999px;
            padding: 4px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            margin: 0 auto;
        }

        .pill-link {
            color: #71717a;
            font-size: 0.85rem;
            font-weight: 500;
            padding: 6px 14px;
            border-radius: 9999px;
            text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: transparent;
            white-space: nowrap;
        }

        .pill-link:hover {
            color: #09090b;
        }

        .pill-link.active {
            background: #ffffff;
            color: #09090b;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .pill-count {
            font-size: 0.68rem;
            background: #e4e4e7;
            color: #52525b;
            border-radius: 999px;
            padding: 1px 6px;
            font-weight: 700;
        }

        .pill-link.active .pill-count {
            background: #f4f4f5;
            color: #09090b;
        }

        .btn-shadcn-cta {
            background: #09090b;
            color: #ffffff;
            border: none;
            border-radius: 9999px;
            padding: 7px 14px 7px 18px;
            font-size: 0.86rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.14);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            text-decoration: none;
        }

        .btn-shadcn-cta:hover {
            background: #27272a;
            transform: translateY(-1px);
            color: #ffffff;
        }

        .cta-arrow-box {
            width: 25px;
            height: 25px;
            border-radius: 50%;
            background: #ffffff;
            color: #09090b;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
            font-weight: 800;
        }

        .user-pill-btn {
            background: #f4f4f5;
            border: 1px solid #e4e4e7;
            border-radius: 9999px;
            padding: 3px 12px 3px 4px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .user-pill-btn:hover {
            background: #e4e4e7;
        }

        .user-avatar-mini {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #09090b;
            color: #ffffff;
            font-size: 0.8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .clean-hero {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 2rem 0 1.6rem 0;
        }

        .card-custom {
            border: none;
            border-radius: 16px;
            box-shadow: var(--card-shadow);
            background: #ffffff;
        }

        .btn-table-action {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            font-size: 0.9rem;
            border: 1px solid transparent;
            text-decoration: none;
        }

        .btn-act-download {
            background: #ecfdf5;
            color: #059669;
            border-color: #a7f3d0;
        }

        .btn-act-download:hover {
            background: #059669;
            color: #ffffff;
        }

        .btn-act-edit {
            background: #eef2ff;
            color: #4f46e5;
            border-color: #c7d2fe;
        }

        .btn-act-edit:hover {
            background: #4f46e5;
            color: #ffffff;
        }

        .btn-act-delete {
            background: #fff1f2;
            color: #e11d48;
            border-color: #fecdd3;
        }

        .btn-act-delete:hover {
            background: #e11d48;
            color: #ffffff;
        }
    </style>
</head>
<body>

    <!-- HEADER SHADCN FLOATING PILL -->
    <header class="shadcn-header sticky-top">
        <div class="container d-flex align-items-center justify-content-between">
            <a class="brand-shadcn" href="index.php">
                <span class="brand-text">ArsipKuliahKu<span class="brand-dot">.</span></span>
            </a>

            <nav class="floating-pill-nav d-none d-lg-flex align-items-center">
                <a href="index.php" class="pill-link">Home</a>
                <a href="index.php?kategori=Materi" class="pill-link">
                    Materi <span class="pill-count"><?= $stat_materi ?></span>
                </a>
                <a href="index.php?kategori=Tugas" class="pill-link">
                    Tugas <span class="pill-count"><?= $stat_tugas ?></span>
                </a>
                <a href="index.php?kategori=Jurnal" class="pill-link">Jurnal</a>
                <a href="sertifikat.php" class="pill-link active">
                    Sertifikat <span class="pill-count"><?= $total_sertifikat ?></span>
                </a>
                <a href="index.php" class="pill-link">Semester</a>
            </nav>

            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn-shadcn-cta" data-bs-toggle="modal" data-bs-target="#modalTambahSertifikat">
                    <span>Simpan Sertifikat</span>
                    <span class="cta-arrow-box"><i class="bi bi-plus-lg"></i></span>
                </button>

                <button type="button" class="btn-theme-toggle" id="themeToggleBtn" aria-label="Ganti Tema" title="Ganti Mode Gelap / Terang">
                    <i class="bi bi-moon-stars-fill theme-icon-dark"></i>
                    <i class="bi bi-sun-fill theme-icon-light"></i>
                </button>

                <div class="dropdown">
                    <button class="user-pill-btn dropdown-toggle border-0" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="<?= e($user_sekarang['nama_lengkap']) ?>">
                        <div class="user-avatar-mini">
                            <?php if ($foto_profil_url !== ''): ?>
                                <img src="<?= e($foto_profil_url) ?>" alt="Foto Profil" class="user-avatar-img">
                            <?php else: ?>
                                <?= strtoupper(substr($user_sekarang['nama_lengkap'], 0, 1)) ?>
                            <?php endif; ?>
                        </div>
                        <span class="d-none d-sm-inline fw-semibold small text-dark"><?= e($user_sekarang['username']) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-2 mt-2" style="min-width: 240px;">
                        <li class="px-3 py-2 border-bottom mb-1">
                            <div class="d-flex align-items-center gap-2">
                                <div class="dropdown-avatar-thumb">
                                    <?php if ($foto_profil_url !== ''): ?>
                                        <img src="<?= e($foto_profil_url) ?>" alt="Foto Profil" class="user-avatar-img">
                                    <?php else: ?>
                                        <?= strtoupper(substr($user_sekarang['nama_lengkap'], 0, 1)) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <div class="fw-bold text-dark text-truncate"><?= e($user_sekarang['nama_lengkap']) ?></div>
                                    <div class="text-muted small text-truncate">@<?= e($user_sekarang['username']) ?></div>
                                </div>
                            </div>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="index.php">
                                <i class="bi bi-collection me-2 text-primary"></i>Arsip Kuliah (Semester 1-8)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small active" href="sertifikat.php">
                                <i class="bi bi-award me-2"></i>Simpan Sertifikat
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small js-theme-toggle" href="javascript:void(0);">
                                <i class="bi bi-moon-stars me-2 text-warning theme-icon-dark"></i>
                                <i class="bi bi-sun me-2 text-warning theme-icon-light"></i>
                                <span>Ganti Mode Tema</span>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small text-danger" href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari sistem?')">
                                <i class="bi bi-box-arrow-right me-2"></i>Keluar (Logout)
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </header>

    <!-- HERO SECTION -->
    <section class="clean-hero">
        <div class="container">
            <div class="row align-items-center g-3">
                <div class="col-lg-7">
                    <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-light border text-secondary small mb-2">
                        <i class="bi bi-award-fill text-primary"></i>
                        <span>Portofolio & Sertifikat &bull; Total <strong><?= $total_sertifikat ?></strong> Sertifikat</span>
                    </div>
                    <h1 class="display-6 fw-bold text-dark mb-2" style="letter-spacing: -0.5px;">Gudang Sertifikat & Penghargaan</h1>
                    <p class="text-muted mb-0" style="font-size: 0.96rem;">
                        Simpan sertifikat seminar, pelatihan, lomba, magang, dan organisasi agar rapi, mudah dicari, dan siap diunduh kapan saja.
                    </p>
                </div>
                <div class="col-lg-5">
                    <form action="sertifikat.php" method="GET" class="card hero-search-card border p-2 rounded-4 shadow-sm">
                        <?php if ($filter_kategori !== ''): ?>
                            <input type="hidden" name="kategori" value="<?= e($filter_kategori) ?>">
                        <?php endif; ?>
                        <div class="input-group align-items-center">
                            <span class="input-group-text bg-transparent border-0 ps-3 hero-search-icon">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" class="form-control bg-transparent border-0 py-2 hero-search-input" name="cari" placeholder="Cari judul, penyelenggara, nomor..." value="<?= e($keyword); ?>">
                            <?php if ($keyword !== ''): ?>
                                <a href="sertifikat.php<?= $filter_kategori !== '' ? '?kategori=' . urlencode($filter_kategori) : '' ?>" class="btn btn-link px-2 border-0 text-decoration-none hero-search-clear" title="Hapus pencarian">
                                    <i class="bi bi-x-circle-fill"></i>
                                </a>
                            <?php endif; ?>
                            <button class="btn btn-dark fw-semibold px-3 rounded-3 hero-search-btn" type="submit">Cari</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- KONTEN UTAMA -->
    <main class="container py-4">
        <?php if ($pesan_error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                <i class="bi bi-exclamation-octagon-fill me-2"></i><?= e($pesan_error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['pesan'])): ?>
            <?php if ($_GET['pesan'] === 'tambah_sukses'): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><strong>Berhasil!</strong> Sertifikat baru telah disimpan ke koleksi Anda.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'edit_sukses'): ?>
                <div class="alert alert-info alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <i class="bi bi-info-circle-fill me-2"></i><strong>Berhasil!</strong> Data sertifikat telah diperbarui.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'hapus_sukses'): ?>
                <div class="alert alert-warning alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <i class="bi bi-trash3-fill me-2"></i><strong>Terhapus!</strong> Sertifikat berhasil dihapus dari sistem.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Filter Kategori & Tombol Tambah -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="sertifikat.php<?= $keyword !== '' ? '?cari=' . urlencode($keyword) : '' ?>" class="btn btn-sm rounded-pill px-3 <?= $filter_kategori === '' ? 'btn-primary fw-semibold' : 'btn-outline-secondary' ?>">
                    Semua
                </a>
                <?php foreach ($kategori_valid as $kat): ?>
                    <a href="sertifikat.php?kategori=<?= urlencode($kat) ?><?= $keyword !== '' ? '&cari=' . urlencode($keyword) : '' ?>"
                       class="btn btn-sm rounded-pill px-3 <?= $filter_kategori === $kat ? 'btn-primary fw-semibold' : 'btn-outline-secondary' ?>">
                        <?= e($kat) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                    <i class="bi bi-arrow-left me-1"></i>Kembali ke Arsip Kuliah
                </a>
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalTambahSertifikat">
                    <i class="bi bi-plus-circle me-1"></i>Tambah Sertifikat
                </button>
            </div>
        </div>

        <!-- Daftar Sertifikat (Grid 3 Kolom) -->
        <?php if (empty($daftar_sertifikat)): ?>
            <div class="card card-custom p-5 text-center empty-search-state mb-4">
                <?= renderCuteEmptyMascot($keyword !== '' ? 'search' : 'trophy', 'lg'); ?>
                <h5 class="fw-bold empty-search-title">Belum Ada Sertifikat Tersimpan</h5>
                <p class="empty-search-text text-muted small mb-3">
                    <?php if ($keyword !== '' || $filter_kategori !== ''): ?>
                        Tidak ada sertifikat yang cocok dengan filter atau kata kunci pencarian saat ini.
                    <?php else: ?>
                        Mulai simpan sertifikat seminar, pelatihan, lomba, atau magang Anda di sini.
                    <?php endif; ?>
                </p>
                <div class="d-flex justify-content-center gap-2">
                    <?php if ($keyword !== '' || $filter_kategori !== ''): ?>
                        <a href="sertifikat.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filter
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary btn-sm rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalTambahSertifikat">
                            <i class="bi bi-cloud-arrow-up-fill me-1"></i>Simpan Sertifikat Pertama
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
                <?php foreach ($daftar_sertifikat as $s):
                    $ext = strtolower(pathinfo($s['nama_file'], PATHINFO_EXTENSION));
                    $is_image = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                    $file_url_inline = 'sertifikat.php?lihat=' . (int)$s['id'];
                    $file_url_thumb = 'uploads/sertifikat/' . rawurlencode(basename($s['nama_file']));
                    $tgl_label = !empty($s['tanggal_terbit']) ? date('d M Y', strtotime($s['tanggal_terbit'])) : date('d M Y', strtotime($s['created_at']));
                ?>
                    <div class="col">
                        <div class="card card-custom h-100 sertifikat-card shadow-sm d-flex flex-column">
                            <!-- Preview Gambar / PDF -->
                            <div class="sertifikat-preview-box"
                                 onclick="bukaPreviewSertifikat(<?= (int)$s['id'] ?>, '<?= e(addslashes($s['judul'])) ?>', '<?= $is_image ? 'image' : 'pdf' ?>', '<?= e($file_url_inline) ?>')">
                                <?php if ($is_image && is_file($sertif_dir . basename($s['nama_file']))): ?>
                                    <img src="<?= e($file_url_thumb) ?>" alt="<?= e($s['judul']) ?>" class="sertifikat-preview-img">
                                <?php else: ?>
                                    <div class="sertifikat-preview-pdf">
                                        <i class="bi bi-file-earmark-pdf-fill text-danger" style="font-size: 2.75rem;"></i>
                                        <div class="fw-semibold small mt-2 text-muted">Dokumen Sertifikat (<?= strtoupper($ext) ?>)</div>
                                    </div>
                                <?php endif; ?>
                                <div class="sertifikat-preview-overlay">
                                    <i class="bi bi-eye-fill"></i>
                                    <span>Lihat Sertifikat</span>
                                </div>
                            </div>

                            <!-- Info Sertifikat -->
                            <div class="card-body p-3 d-flex flex-column flex-grow-1">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <?= getSertifikatCategoryBadge($s['kategori']) ?>
                                        <span class="badge sem-count-pill">Semester <?= (int)($s['semester'] ?? 1) ?></span>
                                    </div>
                                    <span class="small text-muted text-nowrap" style="font-size: 0.74rem;">
                                        <i class="bi bi-calendar3 me-1"></i><?= e($tgl_label) ?>
                                    </span>
                                </div>

                                <h6 class="fw-bold mb-1 text-dark" style="line-height: 1.35;"><?= e($s['judul']) ?></h6>
                                <p class="small text-muted mb-2">
                                    <i class="bi bi-building me-1 text-primary"></i><?= e($s['penyelenggara']) ?>
                                </p>

                                <?php if (!empty($s['nomor_sertifikat'])): ?>
                                    <div class="small text-muted mb-2" style="font-size: 0.75rem;">
                                        <i class="bi bi-hash me-1"></i>No: <code><?= e($s['nomor_sertifikat']) ?></code>
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex align-items-center justify-content-between pt-2.5 mt-auto border-top">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold"
                                            onclick="bukaPreviewSertifikat(<?= (int)$s['id'] ?>, '<?= e(addslashes($s['judul'])) ?>', '<?= $is_image ? 'image' : 'pdf' ?>', '<?= e($file_url_inline) ?>')">
                                        <i class="bi bi-eye me-1"></i>Lihat
                                    </button>
                                    <div class="d-inline-flex gap-2">
                                        <a href="sertifikat.php?unduh=<?= (int)$s['id'] ?>" class="btn-table-action btn-act-download" title="Unduh Sertifikat">
                                            <i class="bi bi-download"></i>
                                        </a>
                                        <button type="button"
                                                class="btn-table-action btn-act-edit"
                                                title="Edit Sertifikat"
                                                onclick="bukaModalEditSertifikat(
                                                    <?= (int)$s['id'] ?>,
                                                    '<?= e(addslashes($s['judul'])) ?>',
                                                    '<?= e(addslashes($s['penyelenggara'])) ?>',
                                                    '<?= e(addslashes($s['kategori'])) ?>',
                                                    <?= (int)($s['semester'] ?? 1) ?>,
                                                    '<?= e($s['tanggal_terbit'] ?? '') ?>',
                                                    '<?= e(addslashes($s['nomor_sertifikat'] ?? '')) ?>'
                                                )">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <button type="button"
                                                class="btn-table-action btn-act-delete"
                                                title="Hapus Sertifikat"
                                                onclick="konfirmasiHapusSertifikat(<?= (int)$s['id'] ?>, '<?= e(addslashes($s['judul'])) ?>')">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- MODAL TAMBAH SERTIFIKAT -->
    <div class="modal fade" id="modalTambahSertifikat" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 text-dark">
                        <i class="bi bi-award-fill text-primary"></i>
                        <span>Simpan Sertifikat Baru</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="sertifikat.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="tambah_sertifikat">
                    <div class="modal-body px-4 py-3">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama / Judul Sertifikat <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="judul" required placeholder="Contoh: Sertifikat Juara 1 UI/UX Design" value="<?= isset($_POST['judul']) ? e($_POST['judul']) : '' ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Penyelenggara / Penerbit <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="penyelenggara" required placeholder="Contoh: Dicoding Indonesia / BEM Fakultas" value="<?= isset($_POST['penyelenggara']) ? e($_POST['penyelenggara']) : '' ?>">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                                <select class="form-select" name="semester" required>
                                    <?php for ($sem_opt = 1; $sem_opt <= 8; $sem_opt++): ?>
                                        <option value="<?= $sem_opt ?>">Semester <?= $sem_opt ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Kategori <span class="text-danger">*</span></label>
                                <select class="form-select" name="kategori" required>
                                    <?php foreach ($kategori_valid as $kat): ?>
                                        <option value="<?= e($kat) ?>"><?= e($kat) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Tanggal Terbit</label>
                                <input type="date" class="form-control" name="tanggal_terbit">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Nomor Sertifikat (Opsional)</label>
                                <input type="text" class="form-control" name="nomor_sertifikat" placeholder="NO. 123/SK/2026">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small">File Sertifikat <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" name="file_sertifikat" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                            <div class="form-text small text-muted mt-1">
                                Format diizinkan: <code>PDF, JPG, JPEG, PNG, WEBP</code> (Maks. 10 MB)
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top py-3 px-4">
                        <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">
                            <i class="bi bi-save2 me-1"></i>Simpan Sertifikat
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT SERTIFIKAT -->
    <div class="modal fade" id="modalEditSertifikat" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 text-dark">
                        <i class="bi bi-pencil-square text-primary"></i>
                        <span>Edit Data Sertifikat</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="sertifikat.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="edit_sertifikat">
                    <input type="hidden" name="id_sertifikat" id="editSertifikatId">
                    <div class="modal-body px-4 py-3">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama / Judul Sertifikat <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="judul" id="editSertifikatJudul" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Penyelenggara / Penerbit <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="penyelenggara" id="editSertifikatPenyelenggara" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                                <select class="form-select" name="semester" id="editSertifikatSemester" required>
                                    <?php for ($sem_opt = 1; $sem_opt <= 8; $sem_opt++): ?>
                                        <option value="<?= $sem_opt ?>">Semester <?= $sem_opt ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Kategori <span class="text-danger">*</span></label>
                                <select class="form-select" name="kategori" id="editSertifikatKategori" required>
                                    <?php foreach ($kategori_valid as $kat): ?>
                                        <option value="<?= e($kat) ?>"><?= e($kat) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Tanggal Terbit</label>
                                <input type="date" class="form-control" name="tanggal_terbit" id="editSertifikatTanggal">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Nomor Sertifikat (Opsional)</label>
                                <input type="text" class="form-control" name="nomor_sertifikat" id="editSertifikatNomor">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small">Ganti File Sertifikat (Opsional)</label>
                            <input type="file" class="form-control" name="file_sertifikat" accept=".pdf,.jpg,.jpeg,.png,.webp">
                            <div class="form-text small text-muted mt-1">
                                Kosongkan jika tidak ingin mengganti file lama.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top py-3 px-4">
                        <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL PREVIEW SERTIFIKAT -->
    <div class="modal fade" id="modalPreviewSertifikat" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <h5 class="modal-title fw-bold fs-6 text-truncate pe-3" id="previewSertifikatTitle">Preview Sertifikat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3 text-center" id="previewSertifikatBody" style="min-height: 360px;"></div>
                <div class="modal-footer border-top py-2.5 px-4">
                    <a href="#" id="previewSertifikatDownloadBtn" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                        <i class="bi bi-download me-1"></i>Unduh Sertifikat
                    </a>
                    <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden Form Hapus Sertifikat -->
    <form id="formHapusSertifikat" action="sertifikat.php" method="POST" style="display: none;">
        <input type="hidden" name="action" value="hapus_sertifikat">
        <input type="hidden" name="id_sertifikat" id="inputHapusSertifikatId">
    </form>

    <footer class="container py-4 mt-5 text-center text-muted small border-top">
        <p class="mb-0">
            <strong>ArsipKuliahKu</strong> &bull; Gudang Sertifikat & Dokumen Perkuliahan &copy; <?= date('Y') ?>
        </p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="theme.js?v=<?= filemtime(__DIR__ . '/theme.js'); ?>"></script>

    <script>
        function bukaPreviewSertifikat(id, judul, tipe, urlInline) {
            const titleEl = document.getElementById('previewSertifikatTitle');
            const bodyEl = document.getElementById('previewSertifikatBody');
            const dlBtn = document.getElementById('previewSertifikatDownloadBtn');

            if (titleEl) titleEl.textContent = judul;
            if (dlBtn) dlBtn.href = 'sertifikat.php?unduh=' + id;

            if (bodyEl) {
                if (tipe === 'image') {
                    bodyEl.innerHTML = '';
                    const img = document.createElement('img');
                    img.src = urlInline;
                    img.alt = judul;
                    img.className = 'img-fluid rounded-3 shadow-sm';
                    img.style.maxHeight = '70vh';
                    bodyEl.appendChild(img);
                } else {
                    bodyEl.innerHTML = '';
                    const frame = document.createElement('iframe');
                    frame.src = urlInline;
                    frame.className = 'w-100 rounded-3 border';
                    frame.style.height = '70vh';
                    bodyEl.appendChild(frame);
                }
            }

            const modalEl = document.getElementById('modalPreviewSertifikat');
            if (modalEl) {
                const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                modal.show();
            }
        }

        function bukaModalEditSertifikat(id, judul, penyelenggara, kategori, semester, tanggal, nomor) {
            document.getElementById('editSertifikatId').value = id;
            document.getElementById('editSertifikatJudul').value = judul;
            document.getElementById('editSertifikatPenyelenggara').value = penyelenggara;
            document.getElementById('editSertifikatKategori').value = kategori;
            document.getElementById('editSertifikatSemester').value = semester || 1;
            document.getElementById('editSertifikatTanggal').value = tanggal || '';
            document.getElementById('editSertifikatNomor').value = nomor || '';

            const modalEl = document.getElementById('modalEditSertifikat');
            if (modalEl) {
                const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                modal.show();
            }
        }

        function konfirmasiHapusSertifikat(id, judul) {
            if (confirm('Apakah Anda yakin ingin menghapus sertifikat "' + judul + '"?')) {
                document.getElementById('inputHapusSertifikatId').value = id;
                document.getElementById('formHapusSertifikat').submit();
            }
        }
    </script>

    <?php if ($pesan_error !== '' && $modal_error_target !== ''): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modalEl = document.getElementById('<?= e($modal_error_target) ?>');
            if (modalEl) {
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>
