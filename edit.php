<?php
// ==============================================================
// File: edit.php
// Halaman Ubah Data Arsip & Ganti Dokumen (ArsipKuliahKu)
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Pastikan pengguna sudah login sebelum dapat mengedit arsip
cek_login();
$user_sekarang = user_aktif();

$pesan_error = '';
$pesan_sukses = '';

// Ambil ID dari GET atau POST
$id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;

if ($id <= 0) {
    header('Location: index.php?pesan=invalid_id');
    exit;
}

// Ambil data arsip yang ada
$stmt = mysqli_prepare($koneksi, "SELECT * FROM arsip WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);

if (!$data) {
    header('Location: index.php?pesan=tidak_ditemukan');
    exit;
}

// Proses Form Submit (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $judul       = trim($_POST['judul'] ?? '');
    $mata_kuliah = trim($_POST['mata_kuliah'] ?? '');
    $semester    = (int)($_POST['semester'] ?? 1);
    $kategori    = trim($_POST['kategori'] ?? 'Materi');

    // Validasi input teks
    if (empty($judul) || empty($mata_kuliah)) {
        $pesan_error = 'Judul dokumen dan nama mata kuliah tidak boleh kosong!';
    } elseif ($semester < 1 || $semester > 8) {
        $pesan_error = 'Semester harus antara 1 sampai 8!';
    } elseif (!in_array($kategori, ['Materi', 'Tugas', 'Jurnal', 'Lainnya'])) {
        $pesan_error = 'Kategori yang dipilih tidak valid!';
    } else {
        // Cek apakah ada file baru yang diunggah
        if (isset($_FILES['file_dokumen']) && $_FILES['file_dokumen']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['file_dokumen'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $pesan_error = 'Terjadi kesalahan saat mengunggah file baru (Kode: ' . $file['error'] . ').';
            } else {
                $file_name = $file['name'];
                $file_size = $file['size'];
                $file_tmp  = $file['tmp_name'];
                
                $allowed_extensions = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'rar', 'jpg', 'png'];
                $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

                if (!in_array($ext, $allowed_extensions)) {
                    $pesan_error = 'Ekstensi file tidak diizinkan! Hanya diperbolehkan: ' . implode(', ', $allowed_extensions);
                } elseif ($file_size > 10 * 1024 * 1024) { // 10 MB
                    $pesan_error = 'Ukuran file terlalu besar! Maksimal 10 MB.';
                } else {
                    // Buat nama file unik baru
                    $clean_name = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', pathinfo($file_name, PATHINFO_FILENAME));
                    $new_file_name = time() . '_' . $clean_name . '.' . $ext;
                    $target_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
                    $target_path = $target_dir . $new_file_name;

                    if (move_uploaded_file($file_tmp, $target_path)) {
                        // Hapus file fisik lama
                        $old_file_path = $target_dir . basename($data['nama_file']);
                        if (!empty($data['nama_file']) && file_exists($old_file_path) && is_file($old_file_path)) {
                            @unlink($old_file_path);
                        }

                        // Update database dengan file baru
                        $up_stmt = mysqli_prepare($koneksi, "UPDATE arsip SET judul = ?, mata_kuliah = ?, semester = ?, kategori = ?, nama_file = ? WHERE id = ?");
                        mysqli_stmt_bind_param($up_stmt, "ssissi", $judul, $mata_kuliah, $semester, $kategori, $new_file_name, $id);
                        
                        if (mysqli_stmt_execute($up_stmt)) {
                            $stmt_mk = mysqli_prepare($koneksi, "INSERT IGNORE INTO mata_kuliah (nama, semester) VALUES (?, ?)");
                            if ($stmt_mk) {
                                mysqli_stmt_bind_param($stmt_mk, "si", $mata_kuliah, $semester);
                                mysqli_stmt_execute($stmt_mk);
                                mysqli_stmt_close($stmt_mk);
                            }
                            header('Location: index.php?pesan=edit_sukses');
                            exit;
                        } else {
                            $pesan_error = 'Gagal memperbarui database: ' . mysqli_error($koneksi);
                        }
                    } else {
                        $pesan_error = 'Gagal menyimpan file ke folder uploads. Pastikan permission folder sesuai.';
                    }
                }
            }
        } else {
            // Update tanpa mengganti file fisik
            $up_stmt = mysqli_prepare($koneksi, "UPDATE arsip SET judul = ?, mata_kuliah = ?, semester = ?, kategori = ? WHERE id = ?");
            mysqli_stmt_bind_param($up_stmt, "ssisi", $judul, $mata_kuliah, $semester, $kategori, $id);

            if (mysqli_stmt_execute($up_stmt)) {
                $stmt_mk = mysqli_prepare($koneksi, "INSERT IGNORE INTO mata_kuliah (nama, semester) VALUES (?, ?)");
                if ($stmt_mk) {
                    mysqli_stmt_bind_param($stmt_mk, "si", $mata_kuliah, $semester);
                    mysqli_stmt_execute($stmt_mk);
                    mysqli_stmt_close($stmt_mk);
                }
                header('Location: index.php?pesan=edit_sukses');
                exit;
            } else {
                $pesan_error = 'Gagal memperbarui database: ' . mysqli_error($koneksi);
            }
        }
    }

    // Refresh data form jika terdapat error
    $data['judul']       = $judul;
    $data['mata_kuliah'] = $mata_kuliah;
    $data['semester']    = $semester;
    $data['kategori']    = $kategori;
}

// Cek status file fisik lama
$existing_file_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . basename($data['nama_file']);
$existing_file_exists = file_exists($existing_file_path) && is_file($existing_file_path);
$existing_file_size = $existing_file_exists ? round(filesize($existing_file_path) / 1024, 1) . ' KB' : 'Tidak ditemukan';
$existing_ext = strtolower(pathinfo($data['nama_file'], PATHINFO_EXTENSION));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Arsip Dokumen - ArsipKuliahKu</title>
    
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
            --card-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
            --card-shadow-hover: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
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
            transform: translate(-2px, 0);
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
    </style>
</head>
<body>

    <!-- ==============================================================
         HEADER MODEL SHADCN FLOATING PILL (SESUAI GAMBAR REFERENSI)
    ============================================================== -->
    <header class="shadcn-header sticky-top">
        <div class="container d-flex align-items-center justify-content-between">
            
            <!-- Brand Logo Kiri -->
            <a class="brand-shadcn" href="index.php">
                <span class="brand-text">ArsipKuliahKu<span class="brand-dot">.</span></span>
            </a>

            <!-- Floating Pill Navigation Tengah -->
            <nav class="floating-pill-nav d-none d-lg-flex align-items-center">
                <a href="index.php" class="pill-link">
                    Home
                </a>
                <a href="index.php?kategori=Materi" class="pill-link">
                    Materi
                </a>
                <a href="index.php?kategori=Tugas" class="pill-link">
                    Tugas
                </a>
                <a href="index.php?kategori=Jurnal" class="pill-link">
                    Jurnal
                </a>
                <span class="pill-link active">
                    Edit Dokumen
                </span>
            </nav>

            <!-- Kanan: Tombol Hitam Capsule CTA + Theme Toggle + User Profile -->
            <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn-shadcn-cta">
                    <span>Kembali</span>
                    <span class="cta-arrow-box">
                        <i class="bi bi-arrow-left"></i>
                    </span>
                </a>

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
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="index.php">
                                <i class="bi bi-grid-fill me-2 text-primary"></i>Semua Arsip
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small btn-theme-toggle" href="javascript:void(0);">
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

    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-7 col-md-9">

                <?php if (!empty($pesan_error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <?= e($pesan_error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="card card-custom p-4 p-md-5">
                    <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom">
                        <div>
                            <h4 class="fw-bold mb-1">
                                <i class="bi bi-pencil-square text-primary me-2"></i>Edit Arsip Dokumen
                            </h4>
                            <p class="text-muted small mb-0">Perbarui informasi arsip kuliah atau ganti berkas dokumen.</p>
                        </div>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill">
                            ID #<?= (int)$data['id']; ?>
                        </span>
                    </div>

                    <form action="edit.php?id=<?= (int)$data['id']; ?>" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="id" value="<?= (int)$data['id']; ?>">

                        <!-- Judul Dokumen -->
                        <div class="mb-3">
                            <label for="judul" class="form-label fw-semibold">Judul Dokumen <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="judul" name="judul" value="<?= e($data['judul']); ?>" required placeholder="Contoh: Modul Pertemuan 5 - Normalisasi Database">
                        </div>

                        <!-- Mata Kuliah -->
                        <div class="mb-3">
                            <label for="mata_kuliah" class="form-label fw-semibold">Mata Kuliah <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="mata_kuliah" name="mata_kuliah" value="<?= e($data['mata_kuliah']); ?>" required placeholder="Contoh: Basis Data Lanjut">
                        </div>

                        <!-- Semester & Kategori (Grid 2 Kolom) -->
                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
                                <label for="semester" class="form-label fw-semibold">Semester <span class="text-danger">*</span></label>
                                <select class="form-select" id="semester" name="semester" required>
                                    <?php for ($s = 1; $s <= 8; $s++): ?>
                                        <option value="<?= $s; ?>" <?= ($data['semester'] == $s) ? 'selected' : ''; ?>>
                                            Semester <?= $s; ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label for="kategori" class="form-label fw-semibold">Kategori Dokumen <span class="text-danger">*</span></label>
                                <select class="form-select" id="kategori" name="kategori" required>
                                    <option value="Materi" <?= ($data['kategori'] === 'Materi') ? 'selected' : ''; ?>>📘 Materi Perkuliahan</option>
                                    <option value="Tugas" <?= ($data['kategori'] === 'Tugas') ? 'selected' : ''; ?>>📝 Tugas / Praktikum</option>
                                    <option value="Jurnal" <?= ($data['kategori'] === 'Jurnal') ? 'selected' : ''; ?>>📑 Jurnal / Referensi</option>
                                    <option value="Lainnya" <?= ($data['kategori'] === 'Lainnya') ? 'selected' : ''; ?>>📂 Lainnya</option>
                                </select>
                            </div>
                        </div>

                        <!-- File Saat Ini -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold">File Dokumen Saat Ini</label>
                            <div class="file-info-box d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="fs-3 text-secondary">
                                        <i class="bi bi-file-earmark-check"></i>
                                    </span>
                                    <div>
                                        <div class="fw-bold text-break"><?= e($data['nama_file']); ?></div>
                                        <div class="text-muted small">
                                            Ukuran: <?= $existing_file_size; ?> &bull; Ekstensi: .<?= strtoupper($existing_ext); ?>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <a href="unduh.php?id=<?= (int)$data['id']; ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                        <i class="bi bi-download me-1"></i> Unduh File Ini
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Ganti File Dokumen (Opsional) -->
                        <div class="mb-4">
                            <label for="file_dokumen" class="form-label fw-semibold">
                                Ganti File Dokumen <span class="badge bg-secondary-subtle text-secondary fw-normal">Opsional</span>
                            </label>
                            <input class="form-control" type="file" id="file_dokumen" name="file_dokumen">
                            <div class="form-text small text-muted">
                                <i class="bi bi-info-circle me-1"></i> Biarkan kosong jika tidak ingin mengubah file dokumen saat ini.
                                <br>Format diizinkan: <code>pdf, doc, docx, ppt, pptx, xls, xlsx, zip, rar, jpg, png</code> (Maks. 10 MB).
                            </div>
                        </div>

                        <hr class="my-4 text-muted">

                        <!-- Tombol Aksi -->
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <a href="index.php" class="btn btn-light px-4 py-2 rounded-3 text-muted">
                                Batal
                            </a>
                            <button type="submit" class="btn btn-gradient px-4 py-2">
                                <i class="bi bi-check-circle me-1"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5.3 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Script Tema Gelap / Terang -->
    <script src="theme.js"></script>
</body>
</html>
