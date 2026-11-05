<?php
// ==============================================================
// File: index.php
// Halaman Utama Sistem Arsip Perkuliahan (ArsipKuliahKu)
// Versi 1.2 - Layout Profesional & Top Navigation Bar
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Proteksi Autentikasi Pengguna
cek_login();
$user_sekarang = user_aktif();

$pesan_error = '';

// --------------------------------------------------------------
// 1. Logika Tambah Data & Unggah File (Create)
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah') {
    $judul       = trim($_POST['judul'] ?? '');
    $mata_kuliah = trim($_POST['mata_kuliah'] ?? '');
    $semester    = (int)($_POST['semester'] ?? 1);
    $kategori    = trim($_POST['kategori'] ?? 'Materi');

    if (empty($judul) || empty($mata_kuliah)) {
        $pesan_error = 'Judul dokumen dan nama mata kuliah wajib diisi!';
    } elseif ($semester < 1 || $semester > 8) {
        $pesan_error = 'Semester tidak valid (pilihan harus antara 1 sampai 8).';
    } elseif (!in_array($kategori, ['Materi', 'Tugas', 'Jurnal', 'Lainnya'])) {
        $pesan_error = 'Kategori yang dipilih tidak valid.';
    } elseif (!isset($_FILES['file_dokumen']) || $_FILES['file_dokumen']['error'] === UPLOAD_ERR_NO_FILE) {
        $pesan_error = 'Silakan pilih berkas dokumen yang akan diunggah!';
    } else {
        $file = $_FILES['file_dokumen'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $pesan_error = 'Gagal mengunggah file. Kode error upload: ' . $file['error'];
        } else {
            $nama_asli = $file['name'];
            $ukuran    = $file['size'];
            $tmp_name  = $file['tmp_name'];

            // Validasi Ekstensi
            $allowed_ext = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'rar', 'jpg', 'png'];
            $ext = strtolower(pathinfo($nama_asli, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed_ext)) {
                $pesan_error = 'Ekstensi file tidak didukung! Format yang diizinkan: ' . implode(', ', $allowed_ext);
            } elseif ($ukuran > 10 * 1024 * 1024) { // Batas 10 MB
                $pesan_error = 'Ukuran file melebihi batas maksimal 10 MB!';
            } else {
                // Beri prefix timestamp unik
                $clean_filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', pathinfo($nama_asli, PATHINFO_FILENAME));
                $nama_file_baru = time() . '_' . $clean_filename . '.' . $ext;
                $target_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
                $target_file = $target_dir . $nama_file_baru;

                if (!is_dir($target_dir)) {
                    @mkdir($target_dir, 0777, true);
                }

                if (move_uploaded_file($tmp_name, $target_file)) {
                    // Simpan ke database dengan prepared statement
                    $stmt = mysqli_prepare($koneksi, "INSERT INTO arsip (judul, mata_kuliah, semester, kategori, nama_file) VALUES (?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmt, "ssiss", $judul, $mata_kuliah, $semester, $kategori, $nama_file_baru);

                    if (mysqli_stmt_execute($stmt)) {
                        // Pastikan nama mata kuliah tercatat pada tabel mata_kuliah semester terkait
                        $stmt_mk = mysqli_prepare($koneksi, "INSERT IGNORE INTO mata_kuliah (nama, semester) VALUES (?, ?)");
                        if ($stmt_mk) {
                            mysqli_stmt_bind_param($stmt_mk, "si", $mata_kuliah, $semester);
                            mysqli_stmt_execute($stmt_mk);
                            mysqli_stmt_close($stmt_mk);
                        }
                        header('Location: index.php?pesan=tambah_sukses');
                        exit;
                    } else {
                        $pesan_error = 'Gagal menyimpan data ke database: ' . mysqli_error($koneksi);
                        @unlink($target_file);
                    }
                } else {
                    $pesan_error = 'Gagal memindahkan file ke folder uploads. Periksa izin direktori.';
                }
            }
        }
    }
}

// --------------------------------------------------------------
// 1b. Logika Tambah & Hapus Mata Kuliah
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah_matkul') {
    $nama_matkul = trim($_POST['nama_matkul'] ?? '');
    $sem_matkul  = (int)($_POST['semester_matkul'] ?? 1);

    if (empty($nama_matkul)) {
        $pesan_error = 'Nama mata kuliah tidak boleh kosong!';
    } elseif ($sem_matkul < 1 || $sem_matkul > 8) {
        $pesan_error = 'Semester tidak valid (pilihan harus antara 1 sampai 8).';
    } else {
        $stmt_ins_m = mysqli_prepare($koneksi, "INSERT IGNORE INTO mata_kuliah (nama, semester) VALUES (?, ?)");
        if ($stmt_ins_m) {
            mysqli_stmt_bind_param($stmt_ins_m, "si", $nama_matkul, $sem_matkul);
            mysqli_stmt_execute($stmt_ins_m);
            mysqli_stmt_close($stmt_ins_m);
            header('Location: index.php?pesan=matkul_sukses');
            exit;
        } else {
            $pesan_error = 'Gagal menambahkan mata kuliah: ' . mysqli_error($koneksi);
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'hapus_matkul') {
    $id_matkul = (int)($_POST['id_matkul'] ?? 0);
    if ($id_matkul > 0) {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT nama, semester FROM mata_kuliah WHERE id = ?");
        mysqli_stmt_bind_param($stmt_cek, "i", $id_matkul);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        if ($row_cek = mysqli_fetch_assoc($res_cek)) {
            $m_nama = $row_cek['nama'];
            $m_sem  = (int)$row_cek['semester'];

            $stmt_cek_docs = mysqli_prepare($koneksi, "SELECT COUNT(*) as total FROM arsip WHERE mata_kuliah = ? AND semester = ?");
            mysqli_stmt_bind_param($stmt_cek_docs, "si", $m_nama, $m_sem);
            mysqli_stmt_execute($stmt_cek_docs);
            $count_docs = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek_docs))['total'];

            if ($count_docs > 0) {
                $pesan_error = "Tidak dapat menghapus mata kuliah '$m_nama' karena masih memiliki $count_docs berkas arsip.";
            } else {
                $stmt_del_m = mysqli_prepare($koneksi, "DELETE FROM mata_kuliah WHERE id = ?");
                mysqli_stmt_bind_param($stmt_del_m, "i", $id_matkul);
                mysqli_stmt_execute($stmt_del_m);
                mysqli_stmt_close($stmt_del_m);
                header('Location: index.php?pesan=hapus_matkul_sukses');
                exit;
            }
        }
    }
}

// --------------------------------------------------------------
// 2. Logika Pencarian, Filter Data & Pagination (5 Data / Halaman)
// --------------------------------------------------------------
$keyword         = trim($_GET['cari'] ?? '');
$filter_semester = isset($_GET['semester']) && $_GET['semester'] !== '' ? (int)$_GET['semester'] : '';
$filter_kategori = trim($_GET['kategori'] ?? '');

$sql_base = " FROM arsip WHERE 1=1";
$params = [];
$types  = "";

if (!empty($keyword)) {
    $sql_base .= " AND (judul LIKE ? OR mata_kuliah LIKE ?)";
    $search_param = '%' . $keyword . '%';
    $params[] = $search_param;
    $params[] = $search_param;
    $types   .= "ss";
}

if ($filter_semester !== '') {
    $sql_base .= " AND semester = ?";
    $params[] = $filter_semester;
    $types   .= "i";
}

if (!empty($filter_kategori) && in_array($filter_kategori, ['Materi', 'Tugas', 'Jurnal', 'Lainnya'])) {
    $sql_base .= " AND kategori = ?";
    $params[] = $filter_kategori;
    $types   .= "s";
}

// 1) Hitung total data yang cocok dengan kriteria filter
$sql_count = "SELECT COUNT(*) as total" . $sql_base;
if (!empty($params)) {
    $stmt_count = mysqli_prepare($koneksi, $sql_count);
    mysqli_stmt_bind_param($stmt_count, $types, ...$params);
    mysqli_stmt_execute($stmt_count);
    $res_count = mysqli_stmt_get_result($stmt_count);
    $total_data = (int)(mysqli_fetch_assoc($res_count)['total'] ?? 0);
} else {
    $res_count = mysqli_query($koneksi, $sql_count);
    $total_data = (int)(mysqli_fetch_assoc($res_count)['total'] ?? 0);
}

// 2) Konfigurasi Pagination (Maksimal 5 data per halaman)
$limit = 5;
$total_halaman = $total_data > 0 ? (int)ceil($total_data / $limit) : 1;
$halaman = isset($_GET['halaman']) ? (int)$_GET['halaman'] : 1;
if ($halaman < 1) $halaman = 1;
if ($halaman > $total_halaman) $halaman = $total_halaman;
$offset = ($halaman - 1) * $limit;

// 3) Ambil data arsip sesuai pagination (LIMIT ? OFFSET ?)
$sql_data = "SELECT *" . $sql_base . " ORDER BY tanggal_upload DESC LIMIT ? OFFSET ?";
$params_data = $params;
$params_data[] = $limit;
$params_data[] = $offset;
$types_data = $types . "ii";

$stmt_data = mysqli_prepare($koneksi, $sql_data);
mysqli_stmt_bind_param($stmt_data, $types_data, ...$params_data);
mysqli_stmt_execute($stmt_data);
$result_arsip = mysqli_stmt_get_result($stmt_data);

// 4) Ambil daftar seluruh mata kuliah per semester
$all_matkul_by_sem = [];
for ($s = 1; $s <= 8; $s++) {
    $all_matkul_by_sem[$s] = [];
}
$res_all_matkul = mysqli_query($koneksi, "SELECT id, nama, semester FROM mata_kuliah ORDER BY semester ASC, nama ASC");
if ($res_all_matkul) {
    while ($rm = mysqli_fetch_assoc($res_all_matkul)) {
        $s = (int)$rm['semester'];
        if ($s >= 1 && $s <= 8) {
            $all_matkul_by_sem[$s][$rm['nama']] = [
                'id' => (int)$rm['id'],
                'nama' => $rm['nama']
            ];
        }
    }
}

// 5) Ambil seluruh data dokumen untuk Tampilan Model Grid Semester 1 - 8
$sql_grid = "SELECT *" . $sql_base . " ORDER BY semester ASC, tanggal_upload DESC";
if (!empty($params)) {
    $stmt_grid = mysqli_prepare($koneksi, $sql_grid);
    mysqli_stmt_bind_param($stmt_grid, $types, ...$params);
    mysqli_stmt_execute($stmt_grid);
    $res_grid = mysqli_stmt_get_result($stmt_grid);
} else {
    $res_grid = mysqli_query($koneksi, $sql_grid);
}

$arsip_by_semester = [];
$docs_by_sem_matkul = [];
for ($s = 1; $s <= 8; $s++) {
    $arsip_by_semester[$s] = [];
    $docs_by_sem_matkul[$s] = [];
}
$all_filtered_docs = [];
while ($r_grid = mysqli_fetch_assoc($res_grid)) {
    $all_filtered_docs[] = $r_grid;
    $sem = (int)$r_grid['semester'];
    $mk  = trim($r_grid['mata_kuliah']);
    if ($sem >= 1 && $sem <= 8) {
        $arsip_by_semester[$sem][] = $r_grid;
        if (!isset($docs_by_sem_matkul[$sem][$mk])) {
            $docs_by_sem_matkul[$sem][$mk] = [];
        }
        $docs_by_sem_matkul[$sem][$mk][] = $r_grid;

        // Pastikan nama mata kuliah yang ada di arsip juga terdaftar pada daftar semester
        if (!isset($all_matkul_by_sem[$sem][$mk])) {
            $all_matkul_by_sem[$sem][$mk] = [
                'id' => 0,
                'nama' => $mk
            ];
        }
    }
}

// Helper pembuat URL navigasi halaman dengan mempertahankan parameter filter
function url_halaman($p) {
    $query = $_GET;
    $query['halaman'] = $p;
    return 'index.php?' . http_build_query($query);
}

// --------------------------------------------------------------
// 3. Menghitung Statistik Ringkasan
// --------------------------------------------------------------
$stat_total   = 0;
$stat_materi  = 0;
$stat_tugas   = 0;
$stat_jurnal  = 0;

$q_stats = mysqli_query($koneksi, "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN kategori = 'Materi' THEN 1 ELSE 0 END) as materi,
        SUM(CASE WHEN kategori = 'Tugas' THEN 1 ELSE 0 END) as tugas,
        SUM(CASE WHEN kategori IN ('Jurnal', 'Lainnya') THEN 1 ELSE 0 END) as jurnal_lainnya
    FROM arsip
");

if ($row_stats = mysqli_fetch_assoc($q_stats)) {
    $stat_total   = (int)$row_stats['total'];
    $stat_materi  = (int)$row_stats['materi'];
    $stat_tugas   = (int)$row_stats['tugas'];
    $stat_jurnal  = (int)$row_stats['jurnal_lainnya'];
}

// --------------------------------------------------------------
// Helper Tampilan Ikon & Badge
// --------------------------------------------------------------
function getFileBadge($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $map = [
        'pdf'  => ['icon' => 'bi-file-earmark-pdf-fill', 'color' => '#dc2626', 'bg' => '#fef2f2', 'border' => '#fecaca', 'label' => 'PDF'],
        'doc'  => ['icon' => 'bi-file-earmark-word-fill', 'color' => '#2563eb', 'bg' => '#eff6ff', 'border' => '#bfdbfe', 'label' => 'DOC'],
        'docx' => ['icon' => 'bi-file-earmark-word-fill', 'color' => '#2563eb', 'bg' => '#eff6ff', 'border' => '#bfdbfe', 'label' => 'DOCX'],
        'ppt'  => ['icon' => 'bi-file-earmark-ppt-fill', 'color' => '#ea580c', 'bg' => '#fff7ed', 'border' => '#fed7aa', 'label' => 'PPT'],
        'pptx' => ['icon' => 'bi-file-earmark-ppt-fill', 'color' => '#ea580c', 'bg' => '#fff7ed', 'border' => '#fed7aa', 'label' => 'PPTX'],
        'xls'  => ['icon' => 'bi-file-earmark-excel-fill', 'color' => '#16a34a', 'bg' => '#f0fdf4', 'border' => '#bbf7d0', 'label' => 'XLS'],
        'xlsx' => ['icon' => 'bi-file-earmark-excel-fill', 'color' => '#16a34a', 'bg' => '#f0fdf4', 'border' => '#bbf7d0', 'label' => 'XLSX'],
        'zip'  => ['icon' => 'bi-file-earmark-zip-fill', 'color' => '#d97706', 'bg' => '#fffbeb', 'border' => '#fde68a', 'label' => 'ZIP'],
        'rar'  => ['icon' => 'bi-file-earmark-zip-fill', 'color' => '#d97706', 'bg' => '#fffbeb', 'border' => '#fde68a', 'label' => 'RAR'],
        'jpg'  => ['icon' => 'bi-file-earmark-image-fill', 'color' => '#9333ea', 'bg' => '#faf5ff', 'border' => '#e9d5ff', 'label' => 'JPG'],
        'jpeg' => ['icon' => 'bi-file-earmark-image-fill', 'color' => '#9333ea', 'bg' => '#faf5ff', 'border' => '#e9d5ff', 'label' => 'JPEG'],
        'png'  => ['icon' => 'bi-file-earmark-image-fill', 'color' => '#9333ea', 'bg' => '#faf5ff', 'border' => '#e9d5ff', 'label' => 'PNG'],
    ];

    $info = $map[$ext] ?? ['icon' => 'bi-file-earmark-text-fill', 'color' => '#64748b', 'bg' => '#f8fafc', 'border' => '#e2e8f0', 'label' => strtoupper($ext)];
    
    return "<div class='file-avatar-box' style='background-color: {$info['bg']}; color: {$info['color']}; border: 1px solid {$info['border']};' title='Berkas: {$info['label']}'>
                <i class='bi {$info['icon']} fs-5'></i>
                <span class='file-avatar-label'>{$info['label']}</span>
            </div>";
}

function getCategoryBadge($kategori) {
    switch ($kategori) {
        case 'Materi':
            return '<span class="badge badge-kategori badge-kategori-materi" style="background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe;"><i class="bi bi-book-half"></i>Materi</span>';
        case 'Tugas':
            return '<span class="badge badge-kategori badge-kategori-tugas" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;"><i class="bi bi-pen"></i>Tugas</span>';
        case 'Jurnal':
            return '<span class="badge badge-kategori badge-kategori-jurnal" style="background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;"><i class="bi bi-journal-text"></i>Jurnal</span>';
        default:
            return '<span class="badge badge-kategori badge-kategori-lainnya" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;"><i class="bi bi-folder"></i>Lainnya</span>';
    }
}

/**
 * Highlight kata kunci pencarian dalam teks secara aman (XSS-safe)
 */
function highlight_search($text, $kw) {
    if ($kw === null || trim((string)$kw) === '') {
        return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
    }
    $escaped_text = htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
    $escaped_kw = htmlspecialchars(trim((string)$kw), ENT_QUOTES, 'UTF-8');
    $pattern = '/' . preg_quote($escaped_kw, '/') . '/iu';
    return preg_replace_callback($pattern, function($m) {
        return '<mark class="search-highlight">' . $m[0] . '</mark>';
    }, $escaped_text);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ArsipKuliahKu - Manajemen Dokumen Perkuliahan</title>
    
    <!-- Script Anti-Flicker Mode Gelap / Terang (Dijalankan sebelum render) -->
    <script>
        (function() {
            const savedTheme = localStorage.getItem('arsipkuliah_theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-bs-theme', savedTheme);
        })();
    </script>
    
    <!-- Google Font: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- Custom Theme (Dark & Light Mode) -->
    <link rel="stylesheet" href="theme.css">
    
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            --accent-gradient: linear-gradient(135deg, #06b6d4 0%, #3b82f6 100%);
            --header-gradient: linear-gradient(135deg, #0f172a 0%, #1e1b4b 60%, #312e81 100%);
            --card-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.05), 0 8px 10px -6px rgba(15, 23, 42, 0.02);
            --card-shadow-hover: 0 20px 25px -5px rgba(15, 23, 42, 0.08), 0 10px 10px -5px rgba(15, 23, 42, 0.03);
        }
        
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
        }

        /* -------------------------------------------------------------
           SHADCN FLOATING PILL HEADER (SESUAI GAMBAR REFERENSI)
        ------------------------------------------------------------- */
        .shadcn-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.07);
            padding: 0.85rem 0;
            z-index: 1040;
            transition: all 0.25s ease;
        }

        /* Brand Logo Kiri (e.g. adcnspace.) */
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

        /* Floating Pill Nav Capsule Tengah */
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
            font-size: 0.88rem;
            font-weight: 500;
            padding: 6px 18px;
            border-radius: 9999px;
            text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: transparent;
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

        .pill-dropdown-btn::after {
            margin-left: 4px;
            vertical-align: 0.15em;
        }

        /* High Contrast CTA Button Kanan (model Let's Collaborate ↗) */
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
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.22);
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
            transition: transform 0.2s ease;
        }

        .btn-shadcn-cta:hover .cta-arrow-box {
            transform: translate(2px, -2px);
        }

        /* User Pill Button */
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

        /* -------------------------------------------------------------
           CLEAN HERO SECTION
        ------------------------------------------------------------- */
        .clean-hero {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 2.2rem 0 1.8rem 0;
            position: relative;
        }

        /* -------------------------------------------------------------
           STAT CARDS
        ------------------------------------------------------------- */
        .stat-card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #ffffff;
            box-shadow: var(--card-shadow);
            transition: all 0.25s ease;
            text-decoration: none;
            color: inherit;
            display: block;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--card-shadow-hover);
            border-color: #cbd5e1;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
        }

        /* -------------------------------------------------------------
           CARDS & FORMS
        ------------------------------------------------------------- */
        .card-custom {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: var(--card-shadow);
            background: #ffffff;
        }

        .form-control, .form-select {
            border-radius: 10px;
            padding: 0.65rem 0.95rem;
            border-color: #cbd5e1;
            font-size: 0.92rem;
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }

        .form-control:focus, .form-select:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
        }

        .btn-gradient {
            background: var(--primary-gradient);
            color: #ffffff;
            border: none;
            padding: 0.72rem 1.4rem;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);
        }

        .btn-gradient:hover {
            opacity: 0.94;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.35);
        }

        /* -------------------------------------------------------------
           TABLE STYLING (MODERN & RAPI)
        ------------------------------------------------------------- */
        .table-custom {
            margin-bottom: 0;
            vertical-align: middle;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table-custom th {
            background-color: #f8fafc;
            color: #475569;
            font-size: 0.76rem;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-weight: 700;
            padding: 1rem 1.15rem;
            border-bottom: 2px solid #e2e8f0;
            white-space: nowrap;
        }

        .table-custom td {
            padding: 1.1rem 1.15rem;
            border-bottom: 1px solid #f1f5f9;
            background-color: #ffffff;
            transition: background-color 0.15s ease;
        }

        .table-custom tr:hover td {
            background-color: #f8fafc !important;
        }

        /* File Avatar Box */
        .file-avatar-box {
            width: 44px;
            height: 44px;
            min-width: 44px;
            border-radius: 12px;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            line-height: 1;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.03);
            flex-shrink: 0;
        }

        .file-avatar-label {
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            margin-top: 2px;
        }

        /* Document Title & Meta */
        .doc-title-link {
            font-weight: 700;
            font-size: 0.95rem;
            color: #0f172a;
            text-decoration: none;
            display: block;
            line-height: 1.35;
            transition: color 0.15s ease;
        }

        .doc-title-link:hover {
            color: #4f46e5;
        }

        .doc-meta-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 4px;
            font-size: 0.8rem;
        }

        .doc-matkul-chip {
            color: #475569;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 2px 9px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
        }

        .doc-date-chip {
            color: #94a3b8;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
        }

        /* Row Number Badge */
        .row-num-badge {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: #f1f5f9;
            color: #64748b;
            font-weight: 700;
            font-size: 0.82rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        /* Kategori Pill Badge */
        .badge-kategori {
            white-space: nowrap !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            padding: 6px 14px !important;
            border-radius: 999px !important;
            font-weight: 600 !important;
            font-size: 0.8rem !important;
        }

        /* Semester Pill Badge (NO WRAPPING) */
        .badge-sem {
            background-color: #eef2ff !important;
            color: #4338ca !important;
            border: 1px solid #c7d2fe !important;
            font-weight: 700 !important;
            padding: 6px 14px !important;
            border-radius: 999px !important;
            font-size: 0.8rem !important;
            white-space: nowrap !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            box-shadow: 0 1px 2px rgba(67, 56, 202, 0.05);
        }

        /* Modern Action Buttons */
        .btn-table-action {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            font-size: 0.95rem;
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
            border-color: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(5, 150, 105, 0.25);
        }

        .btn-act-edit {
            background: #eef2ff;
            color: #4f46e5;
            border-color: #c7d2fe;
        }

        .btn-act-edit:hover {
            background: #4f46e5;
            color: #ffffff;
            border-color: #4f46e5;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(79, 70, 229, 0.25);
        }

        .btn-act-delete {
            background: #fff1f2;
            color: #e11d48;
            border-color: #fecdd3;
        }

        .btn-act-delete:hover {
            background: #e11d48;
            color: #ffffff;
            border-color: #e11d48;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(225, 29, 72, 0.25);
        }

        .filter-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            background: #e2e8f0;
            color: #334155;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .filter-chip a {
            color: #64748b;
            text-decoration: none;
        }
        
        .filter-chip a:hover {
            color: #0f172a;
        }
    </style>
</head>
<body>

    <!-- ==============================================================
         HEADER MODEL SHADCN FLOATING PILL (SESUAI GAMBAR REFERENSI)
    ============================================================== -->
    <header class="shadcn-header sticky-top">
        <div class="container d-flex align-items-center justify-content-between">
            
            <!-- Brand Logo Kiri (e.g. adcnspace.) -->
            <a class="brand-shadcn" href="index.php">
                <span class="brand-text">ArsipKuliahKu<span class="brand-dot">.</span></span>
            </a>

            <!-- Floating Pill Navigation Tengah (Capsule Bar) -->
            <nav class="floating-pill-nav d-none d-lg-flex align-items-center">
                <a href="index.php" class="pill-link <?= (empty($filter_kategori) && $filter_semester === '' && empty($keyword)) ? 'active' : '' ?>">
                    Home
                </a>
                <a href="index.php?kategori=Materi" class="pill-link <?= ($filter_kategori === 'Materi') ? 'active' : '' ?>">
                    Materi
                    <span class="pill-count"><?= $stat_materi ?></span>
                </a>
                <a href="index.php?kategori=Tugas" class="pill-link <?= ($filter_kategori === 'Tugas') ? 'active' : '' ?>">
                    Tugas
                    <span class="pill-count"><?= $stat_tugas ?></span>
                </a>
                <a href="index.php?kategori=Jurnal" class="pill-link <?= ($filter_kategori === 'Jurnal') ? 'active' : '' ?>">
                    Jurnal
                </a>
                <a href="#" class="pill-link" data-bs-toggle="modal" data-bs-target="#modalInfoUser">
                    Tentang
                </a>
                
                <!-- Dropdown Semester di dalam Capsule Pill -->
                <div class="dropdown d-inline-block">
                    <button class="pill-link pill-dropdown-btn dropdown-toggle border-0 <?= ($filter_semester !== '') ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <?= ($filter_semester !== '') ? "Semester $filter_semester" : 'Semester' ?>
                    </button>
                    <ul class="dropdown-menu shadow-lg border-0 rounded-4 p-2 mt-2" style="min-width: 170px;">
                        <li><h6 class="dropdown-header text-muted small">Pilih Semester</h6></li>
                        <li><a class="dropdown-item rounded-2 small <?= ($filter_semester === '') ? 'active' : '' ?>" href="index.php">Semua Semester</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <?php for ($s = 1; $s <= 8; $s++): ?>
                            <li>
                                <a class="dropdown-item rounded-2 small d-flex justify-content-between align-items-center <?= ($filter_semester === $s) ? 'active' : '' ?>" href="index.php?semester=<?= $s ?><?= !empty($filter_kategori) ? '&kategori='.urlencode($filter_kategori) : '' ?>">
                                    <span>Semester <?= $s ?></span>
                                    <?php if ($filter_semester === $s): ?>
                                        <i class="bi bi-check2 text-primary"></i>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </div>
            </nav>

            <!-- Kanan: Tombol Hitam Capsule CTA (Let's Collaborate ↗) + Theme Toggle + User Profile -->
            <div class="d-flex align-items-center gap-2">
                <!-- Tombol CTA Unggah Dokumen Model Capsule dengan Panah Lingkaran -->
                <button type="button" class="btn-shadcn-cta" data-bs-toggle="modal" data-bs-target="#modalTambahArsip">
                    <span>Unggah Dokumen</span>
                    <span class="cta-arrow-box">
                        <i class="bi bi-arrow-up-right"></i>
                    </span>
                </button>

                <!-- Tombol Pengalih Tema Gelap / Terang -->
                <button type="button" class="btn-theme-toggle" id="themeToggleBtn" aria-label="Ganti Tema" title="Ganti Mode Gelap / Terang">
                    <i class="bi bi-moon-stars-fill theme-icon-dark"></i>
                    <i class="bi bi-sun-fill theme-icon-light"></i>
                </button>

                <!-- User Profile Dropdown -->
                <div class="dropdown">
                    <button class="user-pill-btn dropdown-toggle border-0" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="<?= e($user_sekarang['nama_lengkap']) ?>">
                        <div class="user-avatar-mini">
                            <?= strtoupper(substr($user_sekarang['nama_lengkap'], 0, 1)) ?>
                        </div>
                        <span class="d-none d-sm-inline fw-semibold small text-dark"><?= e($user_sekarang['username']) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-2 mt-2" style="min-width: 220px;">
                        <li class="px-3 py-2 border-bottom mb-1">
                            <div class="fw-bold text-dark"><?= e($user_sekarang['nama_lengkap']) ?></div>
                            <div class="text-muted small">@<?= e($user_sekarang['username']) ?></div>
                            <span class="badge <?= $user_sekarang['role'] === 'admin' ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary' ?> rounded-pill mt-1" style="font-size: 0.68rem; text-transform: capitalize;">
                                <?= e($user_sekarang['role']) ?>
                            </span>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="#" data-bs-toggle="modal" data-bs-target="#modalInfoUser">
                                <i class="bi bi-person-badge me-2 text-primary"></i>Informasi Akun
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small btn-theme-toggle" href="javascript:void(0);">
                                <i class="bi bi-moon-stars me-2 text-warning theme-icon-dark"></i>
                                <i class="bi bi-sun me-2 text-warning theme-icon-light"></i>
                                <span>Ganti Mode Tema</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="index.php">
                                <i class="bi bi-arrow-repeat me-2 text-secondary"></i>Segarkan Halaman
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

    <!-- ==============================================================
         SUBTLE CLEAN HERO & QUICK SEARCH
    ============================================================== -->
    <section class="clean-hero">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-7">
                    <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-light border text-secondary small mb-2">
                        <i class="bi bi-mortarboard-fill text-primary"></i>
                        <span>Portal Dokumen Perkuliahan &bull; Halo, <strong><?= e($user_sekarang['nama_lengkap']) ?></strong></span>
                    </div>
                    <h1 class="display-6 fw-bold text-dark mb-2" style="letter-spacing: -0.5px;">Pusat Arsip Dokumen Perkuliahan</h1>
                    <p class="text-muted mb-0" style="font-size: 0.98rem;">
                        Akses modul materi, tugas kuliah, dan jurnal semester 1 s/d 8 secara cepat, aman, dan terpusat.
                    </p>
                </div>
                <div class="col-lg-5 mt-3 mt-lg-0">
                    <!-- Quick Search Card (Hero) -->
                    <form action="index.php" method="GET" class="card hero-search-card border p-2 rounded-4 shadow-sm">
                        <?php if ($filter_semester !== ''): ?>
                            <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                        <?php endif; ?>
                        <?php if (!empty($filter_kategori)): ?>
                            <input type="hidden" name="kategori" value="<?= e($filter_kategori) ?>">
                        <?php endif; ?>
                        <div class="input-group align-items-center">
                            <span class="input-group-text bg-transparent border-0 ps-3 hero-search-icon">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" class="form-control bg-transparent border-0 py-2 hero-search-input" name="cari" placeholder="Cari judul materi / mata kuliah..." value="<?= e($keyword); ?>">
                            <?php if (!empty($keyword)): ?>
                                <a href="index.php?<?= http_build_query(array_merge($_GET, ['cari' => null])) ?>" class="btn btn-link px-2 border-0 text-decoration-none hero-search-clear" title="Hapus pencarian">
                                    <i class="bi bi-x-circle-fill"></i>
                                </a>
                            <?php endif; ?>
                            <button class="btn btn-dark fw-semibold px-3 rounded-3 hero-search-btn" type="submit">
                                Cari
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- ==============================================================
         KONTEN UTAMA
    ============================================================== -->
    <main class="container py-4">

        <!-- Notifikasi Alerts -->
        <?php if (!empty($pesan_error)): ?>
            <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                    <div><?= e($pesan_error); ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['pesan'])): ?>
            <?php if ($_GET['pesan'] === 'login_sukses'): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-person-check-fill fs-5 text-success"></i>
                        <div><strong>Selamat datang kembali, <?= e($user_sekarang['nama_lengkap']); ?>!</strong> Anda berhasil login ke sistem ArsipKuliahKu.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'tambah_sukses'): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill fs-5"></i>
                        <div><strong>Berhasil!</strong> Dokumen perkuliahan berhasil diunggah dan disimpan ke arsip.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'edit_sukses'): ?>
                <div class="alert alert-info alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-info-circle-fill fs-5"></i>
                        <div><strong>Berhasil!</strong> Informasi dokumen berhasil diperbarui.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'hapus_sukses'): ?>
                <div class="alert alert-warning alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-trash3-fill fs-5"></i>
                        <div><strong>Terhapus!</strong> Dokumen dan berkas fisik berhasil dihapus dari sistem.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'matkul_sukses'): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-journal-check fs-5 text-success"></i>
                        <div><strong>Berhasil!</strong> Mata kuliah baru berhasil ditambahkan ke semester terkait.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'hapus_matkul_sukses'): ?>
                <div class="alert alert-warning alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-journal-x fs-5"></i>
                        <div><strong>Mata Kuliah Dihapus!</strong> Mata kuliah berhasil dihapus dari daftar semester.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Filter Chips Aktif -->
        <?php if (!empty($keyword) || $filter_semester !== '' || !empty($filter_kategori)): ?>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-4 p-3 active-filter-bar rounded-4 border">
                <span class="text-muted small fw-semibold active-filter-label"><i class="bi bi-funnel-fill text-primary me-1"></i>Filter Aktif:</span>
                <?php if (!empty($keyword)): ?>
                    <span class="filter-chip">
                        Kata Kunci: "<strong><?= e($keyword) ?></strong>"
                        <a href="index.php?<?= http_build_query(array_merge($_GET, ['cari' => null])) ?>" title="Hapus kata kunci pencarian"><i class="bi bi-x-circle-fill"></i></a>
                    </span>
                <?php endif; ?>
                <?php if ($filter_semester !== ''): ?>
                    <span class="filter-chip">
                        Semester <?= (int)$filter_semester ?>
                        <a href="index.php?<?= http_build_query(array_merge($_GET, ['semester' => null])) ?>" title="Hapus filter semester"><i class="bi bi-x-circle-fill"></i></a>
                    </span>
                <?php endif; ?>
                <?php if (!empty($filter_kategori)): ?>
                    <span class="filter-chip">
                        Kategori: <?= e($filter_kategori) ?>
                        <a href="index.php?<?= http_build_query(array_merge($_GET, ['kategori' => null])) ?>" title="Hapus filter kategori"><i class="bi bi-x-circle-fill"></i></a>
                    </span>
                <?php endif; ?>
                <a href="index.php" class="btn btn-sm btn-link text-danger text-decoration-none ms-auto py-0 small fw-bold filter-reset-all">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Semua Filter
                </a>
            </div>
        <?php endif; ?>

        <!-- Kartu Statistik Interaktif -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <a href="index.php" class="stat-card p-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="stat-icon" style="background-color: #e0e7ff; color: #4338ca;">
                            <i class="bi bi-folder2-open"></i>
                        </div>
                        <div>
                            <div class="text-muted small fw-medium">Total Dokumen</div>
                            <h3 class="fw-bold mb-0 text-dark"><?= number_format($stat_total); ?></h3>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="index.php?kategori=Materi" class="stat-card p-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="stat-icon" style="background-color: #dbeafe; color: #1d4ed8;">
                            <i class="bi bi-book"></i>
                        </div>
                        <div>
                            <div class="text-muted small fw-medium">Modul / Materi</div>
                            <h3 class="fw-bold mb-0 text-dark"><?= number_format($stat_materi); ?></h3>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="index.php?kategori=Tugas" class="stat-card p-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="stat-icon" style="background-color: #fef3c7; color: #b45309;">
                            <i class="bi bi-clipboard-check"></i>
                        </div>
                        <div>
                            <div class="text-muted small fw-medium">Tugas Kuliah</div>
                            <h3 class="fw-bold mb-0 text-dark"><?= number_format($stat_tugas); ?></h3>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="index.php?kategori=Jurnal" class="stat-card p-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="stat-icon" style="background-color: #f3e8ff; color: #7e22ce;">
                            <i class="bi bi-journal-bookmark"></i>
                        </div>
                        <div>
                            <div class="text-muted small fw-medium">Jurnal & Lainnya</div>
                            <h3 class="fw-bold mb-0 text-dark"><?= number_format($stat_jurnal); ?></h3>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Header Konten Utama & Tombol Tambah Arsip Dokumen -->
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-collection-fill text-primary"></i>
                    <span>Daftar Dokumen Perkuliahan</span>
                </h4>
                <p class="text-muted small mb-0">Kelola, cari, dan unduh dokumen materi, tugas, dan referensi perkuliahan.</p>
            </div>
            <div>
                <button type="button" class="btn btn-gradient rounded-3 d-inline-flex align-items-center gap-2 px-3.5 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambahArsip">
                    <i class="bi bi-cloud-arrow-up-fill fs-5"></i>
                    <span class="fw-semibold">Tambah Arsip Dokumen</span>
                </button>
            </div>
        </div>

        <!-- Bagian Filter Cepat & Tabel Arsip (Full Width) -->
        <div class="w-100">

                <!-- Card Filter Cepat Halaman -->
                <div class="card card-custom p-3 mb-4 filter-search-card">
                    <form method="GET" action="index.php" class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <div class="input-group search-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted search-addon">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="text" class="form-control border-start-0 ps-0 search-input-field" name="cari" placeholder="Cari judul / mata kuliah..." value="<?= e($keyword); ?>">
                                <?php if (!empty($keyword)): ?>
                                    <a href="index.php?<?= http_build_query(array_merge($_GET, ['cari' => null])) ?>" class="btn btn-outline-secondary border-start-0 text-muted search-clear-btn" title="Hapus teks pencarian">
                                        <i class="bi bi-x-lg"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <select class="form-select filter-select" name="semester">
                                <option value="">Semua Semester</option>
                                <?php for ($s = 1; $s <= 8; $s++): ?>
                                    <option value="<?= $s; ?>" <?= ($filter_semester === $s) ? 'selected' : ''; ?>>
                                        Semester <?= $s; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-2">
                            <select class="form-select filter-select" name="kategori">
                                <option value="">Semua Kategori</option>
                                <option value="Materi" <?= ($filter_kategori === 'Materi') ? 'selected' : ''; ?>>Materi</option>
                                <option value="Tugas" <?= ($filter_kategori === 'Tugas') ? 'selected' : ''; ?>>Tugas</option>
                                <option value="Jurnal" <?= ($filter_kategori === 'Jurnal') ? 'selected' : ''; ?>>Jurnal</option>
                                <option value="Lainnya" <?= ($filter_kategori === 'Lainnya') ? 'selected' : ''; ?>>Lainnya</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-2 d-flex gap-1">
                            <button type="submit" class="btn btn-primary w-100 rounded-3 btn-filter-submit">
                                <i class="bi bi-funnel"></i> Filter
                            </button>
                            <?php if (!empty($keyword) || $filter_semester !== '' || !empty($filter_kategori)): ?>
                                <a href="index.php" class="btn btn-outline-secondary rounded-3 btn-filter-reset" title="Reset Filter">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- ==============================================================
                     HEADER KONTEN & SWITCHER TAMPILAN (GRID SEMESTER 1-8 VS TABEL)
                ============================================================== -->
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="p-2 rounded-3 bg-primary-subtle text-primary">
                            <i class="bi bi-mortarboard-fill fs-5"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">
                                Arsip Perkuliahan Semester 1 s/d 8
                            </h5>
                            <small class="text-muted">Total <strong><?= number_format($total_data); ?></strong> berkas dokumen perkuliahan</small>
                        </div>
                    </div>

                    <!-- Toggle Switcher: Grid Semester (1 - 8) vs Tabel -->
                    <div class="d-flex align-items-center gap-2">
                        <div class="btn-group p-1 rounded-3 border view-toggle-group shadow-sm" role="group" aria-label="Pilihan Tampilan">
                            <button type="button" class="btn btn-sm rounded-2 active" id="btnToggleGrid" onclick="setTampilanView('grid')" title="Model Grid Terstruktur Semester 1 sampai 8">
                                <i class="bi bi-grid-3x3-gap-fill me-1.5 text-primary"></i>Grid Semester (1 - 8)
                            </button>
                            <button type="button" class="btn btn-sm rounded-2 text-muted" id="btnToggleTable" onclick="setTampilanView('table')" title="Model Tabel Standar">
                                <i class="bi bi-table me-1.5"></i>Tabel Daftar
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ==============================================================
                     1. TAMPILAN MODEL GRID: SEMESTER 1 SAMPAI 8 (DEFAULT)
                ============================================================== -->
                <div id="viewContainerGrid">
                    <?php if ($total_data === 0): ?>
                        <!-- Empty State Jika Seluruh Data Filter Kosong -->
                        <div class="card card-custom p-5 text-center empty-search-state mb-4">
                            <div class="d-inline-flex p-4 rounded-circle empty-search-icon mb-3 mx-auto" style="font-size: 2.5rem; width: 85px; height: 85px; align-items: center; justify-content: center;">
                                <i class="bi bi-search"></i>
                            </div>
                            <h5 class="fw-bold empty-search-title">Tidak Ada Dokumen Ditemukan</h5>
                            <p class="empty-search-text text-muted small mb-3">
                                <?php if (!empty($keyword) || $filter_semester !== '' || !empty($filter_kategori)): ?>
                                    Tidak ada arsip dokumen yang cocok dengan kata kunci atau filter saat ini.
                                <?php else: ?>
                                    Belum ada berkas dokumen perkuliahan yang diunggah ke sistem.
                                <?php endif; ?>
                            </p>
                            <div class="d-flex justify-content-center gap-2">
                                <?php if (!empty($keyword) || $filter_semester !== '' || !empty($filter_kategori)): ?>
                                    <a href="index.php" class="btn btn-outline-primary btn-sm rounded-pill px-3 empty-search-reset-btn">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Semua Filter
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalTambahArsip">
                                        <i class="bi bi-cloud-arrow-up-fill me-1"></i>Unggah Dokumen Pertama
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <!-- Grid 8 Kolom Semester (Responsive: 4 Kolom di Desktop/XL, 2 di Tablet, 1 di HP) -->
                        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-4">
                            <?php for ($s = 1; $s <= 8; $s++): 
                                if ($filter_semester !== '' && (int)$filter_semester !== $s) {
                                    continue;
                                }
                                $docs_in_sem = $arsip_by_semester[$s] ?? [];
                                $has_docs = !empty($docs_in_sem);
                            ?>
                                <div class="col">
                                    <div class="card card-custom h-100 semester-grid-card shadow-sm <?= $has_docs ? 'has-docs' : 'is-empty' ?>">
                                        <!-- Header Semester -->
                                        <div class="card-header semester-grid-header d-flex align-items-center justify-content-between px-3 py-2.5 border-bottom">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="sem-badge-pill">
                                                    <i class="bi bi-mortarboard-fill me-1"></i>Semester <?= $s ?>
                                                </span>
                                                <span class="badge sem-count-pill small">
                                                    <?= count($docs_in_sem) ?> Berkas
                                                </span>
                                            </div>
                                            <div class="d-flex align-items-center gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-secondary sem-header-btn" title="Tambah Mata Kuliah di Semester <?= $s ?>" onclick="bukaModalTambahMatkul(<?= $s ?>)">
                                                    <i class="bi bi-journal-plus me-1"></i><span class="d-none d-sm-inline">Matkul</span>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-primary rounded-circle sem-add-btn" title="Unggah berkas ke Semester <?= $s ?>" onclick="bukaModalSemester(<?= $s ?>)" style="width: 28px; height: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; font-size: 0.75rem;">
                                                    <i class="bi bi-plus-lg"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Body Berkas Semester -->
                                        <div class="card-body p-2.5 d-flex flex-column gap-2 semester-grid-body">
                                            <?php 
                                            $matkuls_in_sem = $all_matkul_by_sem[$s] ?? [];
                                            $displayed_matkul_count = 0;
                                            
                                            if (!empty($matkuls_in_sem)):
                                                foreach ($matkuls_in_sem as $matkul_info):
                                                    $matkul_nama = $matkul_info['nama'];
                                                    $matkul_id   = $matkul_info['id'] ?? 0;
                                                    $docs_for_this_matkul = $docs_by_sem_matkul[$s][$matkul_nama] ?? [];
                                                    $count_matkul_docs = count($docs_for_this_matkul);

                                                    // Jika sedang dalam mode pencarian kata kunci, sembunyikan matkul kosong yang tidak cocok
                                                    if (!empty($keyword) && $count_matkul_docs === 0 && stripos($matkul_nama, $keyword) === false) {
                                                        continue;
                                                    }
                                                    $displayed_matkul_count++;
                                            ?>
                                                    <div class="sem-matkul-group rounded-3 border">
                                                        <!-- Header Mata Kuliah -->
                                                        <div class="sem-matkul-header d-flex align-items-center justify-content-between p-2">
                                                            <div class="d-flex align-items-center gap-1.5" style="min-width: 0; overflow: hidden;">
                                                                <i class="bi bi-journal-bookmark-fill text-primary flex-shrink-0" style="font-size: 0.85rem;"></i>
                                                                <span class="sem-matkul-title fw-bold" title="<?= e($matkul_nama); ?>">
                                                                    <?= highlight_search($matkul_nama, $keyword); ?>
                                                                </span>
                                                                <span class="badge sem-matkul-pill flex-shrink-0">
                                                                    <?= $count_matkul_docs; ?>
                                                                </span>
                                                            </div>
                                                            <div class="d-flex align-items-center gap-1 flex-shrink-0 ms-1">
                                                                <button type="button" class="btn btn-xs sem-btn-quick-upload" 
                                                                        title="Tambah Berkas ke <?= e($matkul_nama); ?>" 
                                                                        onclick="bukaModalSemesterMatkul(<?= $s; ?>, '<?= e(addslashes($matkul_nama)); ?>')">
                                                                    <i class="bi bi-plus-lg"></i>
                                                                </button>
                                                                <?php if ($count_matkul_docs === 0 && $matkul_id > 0): ?>
                                                                    <button type="button" class="btn btn-xs sem-btn-del-matkul" 
                                                                            title="Hapus Mata Kuliah <?= e($matkul_nama); ?>" 
                                                                            onclick="konfirmasiHapusMatkul(<?= $matkul_id; ?>, '<?= e(addslashes($matkul_nama)); ?>')">
                                                                        <i class="bi bi-trash3"></i>
                                                                    </button>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>

                                                        <!-- Body Berkas Mata Kuliah -->
                                                        <div class="sem-matkul-body p-2 d-flex flex-column gap-1.5">
                                                            <?php if ($count_matkul_docs > 0): ?>
                                                                <?php foreach ($docs_for_this_matkul as $doc): ?>
                                                                    <div class="sem-file-card rounded-2 border">
                                                                        <div class="d-flex align-items-start gap-2 mb-1.5">
                                                                            <div class="flex-shrink-0">
                                                                                <?= getFileBadge($doc['nama_file']); ?>
                                                                            </div>
                                                                            <div class="flex-grow-1 sem-doc-content" style="min-width: 0; overflow: hidden;">
                                                                                <a href="unduh.php?id=<?= (int)$doc['id']; ?>" class="sem-doc-title d-block fw-semibold" title="Klik untuk mengunduh: <?= e($doc['judul']); ?>">
                                                                                    <?= highlight_search($doc['judul'], $keyword); ?>
                                                                                </a>
                                                                                <div class="small text-muted mt-0.5" style="font-size: 0.70rem;">
                                                                                    <i class="bi bi-clock-history me-1"></i><?= date('d M Y, H:i', strtotime($doc['tanggal_upload'])); ?>
                                                                                </div>
                                                                            </div>
                                                                        </div>

                                                                        <div class="d-flex align-items-center justify-content-between pt-1 border-top border-light-subtle">
                                                                            <div class="flex-shrink-0" style="max-width: 55%; overflow: hidden;">
                                                                                <?= getCategoryBadge($doc['kategori']); ?>
                                                                            </div>
                                                                            <div class="d-inline-flex gap-1 flex-shrink-0">
                                                                                <a href="unduh.php?id=<?= (int)$doc['id']; ?>" class="btn-table-action btn-act-download" title="Unduh File">
                                                                                    <i class="bi bi-download"></i>
                                                                                </a>
                                                                                <a href="edit.php?id=<?= (int)$doc['id']; ?>" class="btn-table-action btn-act-edit" title="Ubah Data">
                                                                                    <i class="bi bi-pencil-square"></i>
                                                                                </a>
                                                                                <button type="button" class="btn-table-action btn-act-delete" title="Hapus Dokumen" data-bs-toggle="modal" data-bs-target="#modalHapus<?= (int)$doc['id']; ?>">
                                                                                    <i class="bi bi-trash3"></i>
                                                                                </button>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            <?php else: ?>
                                                                <div class="sem-matkul-empty-row d-flex align-items-center justify-content-between py-1 px-2 rounded">
                                                                    <span class="small text-muted" style="font-size: 0.73rem;">
                                                                        <i class="bi bi-file-earmark-arrow-up me-1 opacity-50"></i>Belum ada berkas
                                                                    </span>
                                                                    <button type="button" class="btn btn-xs btn-outline-primary py-0.5 px-2 rounded-pill fw-semibold" 
                                                                            style="font-size: 0.70rem;" 
                                                                            onclick="bukaModalSemesterMatkul(<?= $s; ?>, '<?= e(addslashes($matkul_nama)); ?>')">
                                                                        <i class="bi bi-plus-circle me-1"></i>Upload PDF
                                                                    </button>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>

                                            <?php if ($displayed_matkul_count === 0): ?>
                                                <div class="text-center py-4 my-auto sem-empty-state">
                                                    <i class="bi bi-journal-x text-muted fs-3 mb-1 d-block opacity-50"></i>
                                                    <p class="text-muted small mb-2"><?= !empty($keyword) ? 'Tidak ada mata kuliah yang cocok' : 'Belum ada mata kuliah di semester ini' ?></p>
                                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 small" onclick="bukaModalTambahMatkul(<?= $s ?>)" style="font-size: 0.78rem;">
                                                        <i class="bi bi-plus-circle me-1"></i>Tambah Mata Kuliah
                                                    </button>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Tombol Tambah Mata Kuliah di Bagian Bawah Semester Card -->
                                            <button type="button" class="btn btn-sm btn-outline-secondary w-100 rounded-3 mt-1 py-1.5 small sem-btn-add-matkul-bottom" onclick="bukaModalTambahMatkul(<?= $s; ?>)">
                                                <i class="bi bi-plus-circle me-1"></i>Tambah Mata Kuliah
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- ==============================================================
                     2. TAMPILAN MODEL TABEL (OPSIONAL VIA TOGGLE)
                ============================================================== -->
                <div id="viewContainerTable" class="d-none">
                    <!-- Card Tabel Dokumen -->
                    <div class="card card-custom overflow-hidden">
                        <div class="d-flex align-items-center justify-content-between px-4 py-3 table-custom-header border-bottom">
                            <div class="fw-bold d-flex align-items-center gap-2 table-title-text text-dark">
                                <i class="bi bi-files text-primary"></i>
                                <span>Daftar Arsip Dokumen Perkuliahan</span>
                            </div>
                            <div class="badge table-count-pill border px-3 py-1.5 rounded-pill small">
                                Total <strong><?= number_format($total_data); ?></strong> Berkas
                            </div>
                        </div>

                        <?php if (mysqli_num_rows($result_arsip) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-custom align-middle">
                                    <thead>
                                        <tr>
                                            <th style="width: 55px;" class="text-center">No</th>
                                            <th>Informasi Dokumen</th>
                                            <th style="width: 140px;" class="text-center">Kategori</th>
                                            <th style="width: 145px;" class="text-center">Semester</th>
                                            <th style="width: 145px;" class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $no = $offset + 1; 
                                        while ($row = mysqli_fetch_assoc($result_arsip)): 
                                        ?>
                                            <tr>
                                                <td class="text-center">
                                                    <span class="row-num-badge"><?= $no++; ?></span>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-3">
                                                        <?= getFileBadge($row['nama_file']); ?>
                                                        <div class="flex-grow-1 min-w-0">
                                                            <a href="unduh.php?id=<?= (int)$row['id']; ?>" class="doc-title-link" title="Klik untuk mengunduh: <?= e($row['judul']); ?>">
                                                                <?= highlight_search($row['judul'], $keyword); ?>
                                                            </a>
                                                            <div class="doc-meta-row">
                                                                <span class="doc-matkul-chip">
                                                                    <i class="bi bi-book-half me-1 text-primary"></i><?= highlight_search($row['mata_kuliah'], $keyword); ?>
                                                                </span>
                                                                <span class="doc-date-chip">
                                                                    <i class="bi bi-clock-history me-1"></i><?= date('d M Y, H:i', strtotime($row['tanggal_upload'])); ?>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <?= getCategoryBadge($row['kategori']); ?>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge-sem">
                                                        <i class="bi bi-mortarboard-fill" style="font-size: 0.72rem;"></i>Semester <?= (int)$row['semester']; ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <div class="d-inline-flex align-items-center gap-1.5">
                                                        <a href="unduh.php?id=<?= (int)$row['id']; ?>" class="btn-table-action btn-act-download" title="Unduh Berkas">
                                                            <i class="bi bi-download"></i>
                                                        </a>
                                                        <a href="edit.php?id=<?= (int)$row['id']; ?>" class="btn-table-action btn-act-edit" title="Ubah Data">
                                                            <i class="bi bi-pencil-square"></i>
                                                        </a>
                                                        <button type="button" class="btn-table-action btn-act-delete" title="Hapus Berkas" data-bs-toggle="modal" data-bs-target="#modalHapus<?= (int)$row['id']; ?>">
                                                            <i class="bi bi-trash3"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- PAGINATION FOOTER (PER 5 DATA) -->
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 px-4 py-3 table-custom-footer border-top">
                                <div class="text-muted small">
                                    Menampilkan <strong><?= $total_data > 0 ? $offset + 1 : 0; ?></strong> &ndash; <strong><?= min($offset + $limit, $total_data); ?></strong> dari <strong><?= number_format($total_data); ?></strong> dokumen
                                    <?php if ($total_halaman > 1): ?>
                                        &bull; Halaman <strong><?= $halaman; ?></strong> dari <strong><?= $total_halaman; ?></strong>
                                    <?php endif; ?>
                                </div>

                                <?php if ($total_halaman > 1): ?>
                                    <nav aria-label="Navigasi Halaman Arsip">
                                        <ul class="pagination pagination-sm mb-0 gap-1">
                                            <?php if ($halaman > 2): ?>
                                                <li class="page-item">
                                                    <a class="page-link rounded-2" href="<?= url_halaman(1); ?>" title="Halaman Pertama">
                                                        <i class="bi bi-chevron-double-left"></i>
                                                    </a>
                                                </li>
                                            <?php endif; ?>

                                            <li class="page-item <?= ($halaman <= 1) ? 'disabled' : ''; ?>">
                                                <a class="page-link rounded-2" href="<?= ($halaman > 1) ? url_halaman($halaman - 1) : '#'; ?>" aria-label="Sebelumnya" title="Halaman Sebelumnya">
                                                    <i class="bi bi-chevron-left"></i>
                                                </a>
                                            </li>

                                            <?php
                                            $start_page = max(1, $halaman - 2);
                                            $end_page   = min($total_halaman, $halaman + 2);

                                            if ($start_page > 1) {
                                                echo '<li class="page-item"><a class="page-link rounded-2" href="' . url_halaman(1) . '">1</a></li>';
                                                if ($start_page > 2) {
                                                    echo '<li class="page-item disabled"><span class="page-link border-0">...</span></li>';
                                                }
                                            }

                                            for ($p = $start_page; $p <= $end_page; $p++):
                                            ?>
                                                <li class="page-item <?= ($p === $halaman) ? 'active' : ''; ?>">
                                                    <a class="page-link rounded-2 <?= ($p === $halaman) ? 'fw-bold' : ''; ?>" href="<?= url_halaman($p); ?>">
                                                        <?= $p; ?>
                                                    </a>
                                                </li>
                                            <?php endfor; ?>

                                            <?php
                                            if ($end_page < $total_halaman) {
                                                if ($end_page < $total_halaman - 1) {
                                                    echo '<li class="page-item disabled"><span class="page-link border-0">...</span></li>';
                                                }
                                                echo '<li class="page-item"><a class="page-link rounded-2" href="' . url_halaman($total_halaman) . '">' . $total_halaman . '</a></li>';
                                            }
                                            ?>

                                            <li class="page-item <?= ($halaman >= $total_halaman) ? 'disabled' : ''; ?>">
                                                <a class="page-link rounded-2" href="<?= ($halaman < $total_halaman) ? url_halaman($halaman + 1) : '#'; ?>" aria-label="Selanjutnya" title="Halaman Selanjutnya">
                                                    <i class="bi bi-chevron-right"></i>
                                                </a>
                                            </li>

                                            <?php if ($halaman < $total_halaman - 1): ?>
                                                <li class="page-item">
                                                    <a class="page-link rounded-2" href="<?= url_halaman($total_halaman); ?>" title="Halaman Terakhir">
                                                        <i class="bi bi-chevron-double-right"></i>
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </nav>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5 px-3 empty-search-state">
                                <div class="d-inline-flex p-4 rounded-circle empty-search-icon mb-3" style="font-size: 2.5rem;">
                                    <i class="bi bi-search"></i>
                                </div>
                                <h5 class="fw-bold empty-search-title">Tidak Ada Dokumen Ditemukan</h5>
                                <p class="empty-search-text text-muted small mb-3">
                                    <?php if (!empty($keyword) || $filter_semester !== '' || !empty($filter_kategori)): ?>
                                        Tidak ada arsip yang cocok dengan kriteria filter saat ini.
                                    <?php else: ?>
                                        Belum ada berkas dokumen perkuliahan yang diunggah.
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ==============================================================
                     MODAL KONFIRMASI HAPUS UNTUK SELURUH ARSIP
                ============================================================== -->
                <?php 
                $rendered_hapus = [];
                foreach ($all_filtered_docs as $m_doc): 
                    $m_id = (int)$m_doc['id'];
                    if (isset($rendered_hapus[$m_id])) continue;
                    $rendered_hapus[$m_id] = true;
                ?>
                    <div class="modal fade" id="modalHapus<?= $m_id; ?>" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content rounded-4 border-0 shadow">
                                <div class="modal-header border-0 pb-0">
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body text-center px-4 pb-4">
                                    <div class="d-inline-flex p-3 rounded-circle bg-danger-subtle text-danger mb-3">
                                        <i class="bi bi-exclamation-triangle-fill fs-2"></i>
                                    </div>
                                    <h5 class="fw-bold mb-2">Hapus Dokumen Arsip?</h5>
                                    <p class="text-muted small mb-3">
                                        Apakah Anda yakin ingin menghapus arsip <strong>"<?= e($m_doc['judul']); ?>"</strong>?<br>
                                        File dokumen fisik di server juga akan dihapus secara permanen.
                                    </p>
                                    <div class="d-flex justify-content-center gap-2">
                                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                                        <a href="hapus.php?id=<?= $m_id; ?>" class="btn btn-danger rounded-pill px-4">
                                            <i class="bi bi-trash me-1"></i> Ya, Hapus
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

        </div>

    </main>

    <!-- ==============================================================
         MODAL POPUP TAMBAH ARSIP DOKUMEN
    ============================================================== -->
    <div class="modal fade" id="modalTambahArsip" tabindex="-1" aria-labelledby="modalTambahArsipLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 text-dark" id="modalTambahArsipLabel">
                        <i class="bi bi-cloud-arrow-up-fill text-primary"></i>
                        <span id="modalTambahArsipTitleText">Tambah Arsip Dokumen</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="index.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="tambah">
                    <div class="modal-body px-4 py-3">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Judul Dokumen <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="judul" required placeholder="Contoh: Modul Pertemuan 1 - ERD" value="<?= isset($_POST['judul']) ? e($_POST['judul']) : ''; ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama Mata Kuliah <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="mata_kuliah" id="modalInputMataKuliah" list="listMataKuliah" required placeholder="Pilih atau ketik nama mata kuliah..." value="<?= isset($_POST['mata_kuliah']) ? e($_POST['mata_kuliah']) : ''; ?>">
                            <datalist id="listMataKuliah"></datalist>
                            <div class="form-text small text-muted">Pilih dari daftar mata kuliah semester terkait atau ketik mata kuliah baru.</div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                                <select class="form-select" name="semester" id="modalSelectSemester" required onchange="updateMatkulDatalist()">
                                    <?php for ($s = 1; $s <= 8; $s++): ?>
                                        <option value="<?= $s ?>" <?= (isset($_POST['semester']) && (int)$_POST['semester'] === $s) ? 'selected' : ($s === 1 ? 'selected' : ''); ?>>
                                            Semester <?= $s ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Kategori Dokumen <span class="text-danger">*</span></label>
                                <select class="form-select" name="kategori" required>
                                    <option value="Materi" <?= (isset($_POST['kategori']) && $_POST['kategori'] === 'Materi') ? 'selected' : ''; ?>>📘 Materi Perkuliahan</option>
                                    <option value="Tugas" <?= (isset($_POST['kategori']) && $_POST['kategori'] === 'Tugas') ? 'selected' : ''; ?>>📝 Tugas / Praktikum</option>
                                    <option value="Jurnal" <?= (isset($_POST['kategori']) && $_POST['kategori'] === 'Jurnal') ? 'selected' : ''; ?>>📑 Jurnal / Referensi</option>
                                    <option value="Lainnya" <?= (isset($_POST['kategori']) && $_POST['kategori'] === 'Lainnya') ? 'selected' : ''; ?>>📂 Lainnya</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small">Pilih Berkas Dokumen <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" name="file_dokumen" required accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.rar,.jpg,.png">
                            <div class="form-text small text-muted mt-2">
                                <i class="bi bi-info-circle me-1"></i>Format diizinkan: <code>pdf, doc, docx, ppt, pptx, xls, xlsx, zip, rar, jpg, png</code> (Maks. 10 MB)
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top py-3 px-4">
                        <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-gradient rounded-pill px-4 d-inline-flex align-items-center gap-1.5">
                            <i class="bi bi-save2"></i>
                            <span>Simpan & Upload Arsip</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==============================================================
         MODAL TAMBAH MATA KULIAH BARU
    ============================================================== -->
    <div class="modal fade" id="modalTambahMatkul" tabindex="-1" aria-labelledby="modalTambahMatkulLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 text-dark fs-6" id="modalTambahMatkulLabel">
                        <i class="bi bi-journal-plus text-primary"></i>
                        <span>Tambah Mata Kuliah</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="index.php" method="POST">
                    <input type="hidden" name="action" value="tambah_matkul">
                    <div class="modal-body px-4 py-3">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                            <select class="form-select" name="semester_matkul" id="modalSelectSemesterMatkul" required>
                                <?php for ($s = 1; $s <= 8; $s++): ?>
                                    <option value="<?= $s; ?>">Semester <?= $s; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small">Nama Mata Kuliah <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_matkul" required placeholder="Contoh: Pemrograman Mobile">
                            <div class="form-text small text-muted" style="font-size: 0.72rem;">Mata kuliah ini akan langsung tampil di dalam kotak semester terkait.</div>
                        </div>
                    </div>
                    <div class="modal-footer border-top py-2.5 px-4">
                        <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
                            <i class="bi bi-plus-lg me-1"></i>Simpan Matkul
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Hidden Form untuk Menghapus Mata Kuliah Kosong -->
    <form id="formHapusMatkul" method="POST" action="index.php" style="display: none;">
        <input type="hidden" name="action" value="hapus_matkul">
        <input type="hidden" name="id_matkul" id="inputHapusMatkulId" value="">
    </form>

    <!-- ==============================================================
         MODAL DETAIL INFORMASI AKUN PENGGUNA
    ============================================================== -->
    <div class="modal fade" id="modalInfoUser" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-body text-center p-4">
                    <div class="avatar-circle mx-auto mb-3" style="width: 60px; height: 60px; font-size: 1.5rem;">
                        <?= strtoupper(substr($user_sekarang['nama_lengkap'], 0, 1)) ?>
                    </div>
                    <h5 class="fw-bold mb-1"><?= e($user_sekarang['nama_lengkap']) ?></h5>
                    <p class="text-muted small mb-2">@<?= e($user_sekarang['username']) ?></p>
                    <span class="badge <?= $user_sekarang['role'] === 'admin' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?> rounded-pill px-3 py-1 mb-3 text-capitalize">
                        Peran: <?= e($user_sekarang['role']) ?>
                    </span>
                    <hr class="my-3">
                    <div class="d-flex justify-content-between small text-muted mb-2">
                        <span>Status Sesi:</span>
                        <span class="text-success fw-bold"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i>Aktif</span>
                    </div>
                    <div class="d-flex justify-content-between small text-muted mb-3">
                        <span>Akses Dokumen:</span>
                        <span class="text-dark fw-semibold">Penuh (Semester 1 - 8)</span>
                    </div>
                    <button type="button" class="btn btn-light w-100 rounded-pill small" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="container py-4 mt-5 text-center text-muted small border-top">
        <p class="mb-0">
            <strong>ArsipKuliahKu</strong> &bull; Sistem Pengarsipan Perkuliahan Modern &copy; <?= date('Y') ?> &bull; Dikelola via MySQL & Bootstrap 5
        </p>
    </footer>

    <!-- Bootstrap 5.3 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Data Mata Kuliah untuk Dynamic Datalist -->
    <script>
        window.MATKUL_BY_SEMESTER = <?= json_encode($all_matkul_by_sem); ?>;
    </script>

    <!-- Script Tema Gelap / Terang -->
    <script src="theme.js"></script>

    <?php if (!empty($pesan_error)): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modalEl = document.getElementById('modalTambahArsip');
            if (modalEl) {
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>
