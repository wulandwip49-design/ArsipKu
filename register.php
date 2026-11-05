<?php
// ==============================================================
// File: register.php
// Halaman Registrasi Akun Mahasiswa Baru (ArsipKuliahKu)
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Jika pengguna sudah login, alihkan ke halaman utama
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$pesan_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $password     = trim($_POST['password'] ?? '');
    $konfirmasi   = trim($_POST['konfirmasi_password'] ?? '');

    // Validasi
    if (empty($nama_lengkap) || empty($username) || empty($password) || empty($konfirmasi)) {
        $pesan_error = 'Semua field formulir wajib diisi!';
    } elseif (strlen($username) < 3 || strlen($username) > 30) {
        $pesan_error = 'Username harus terdiri dari 3 hingga 30 karakter!';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $pesan_error = 'Username hanya boleh memuat huruf, angka, dan garis bawah (_)!';
    } elseif (strlen($password) < 6) {
        $pesan_error = 'Kata sandi minimal 6 karakter!';
    } elseif ($password !== $konfirmasi) {
        $pesan_error = 'Konfirmasi kata sandi tidak cocok dengan kata sandi!';
    } else {
        // Cek apakah username sudah ada
        $stmt_cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_cek, "s", $username);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);

        if (mysqli_num_rows($res_cek) > 0) {
            $pesan_error = 'Username sudah digunakan oleh akun lain! Silakan pilih username yang berbeda.';
        } else {
            // Hash password dan simpan ke database
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $role   = 'mahasiswa';

            $stmt_ins = mysqli_prepare($koneksi, "INSERT INTO users (nama_lengkap, username, password, role) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt_ins, "ssss", $nama_lengkap, $username, $hashed, $role);

            if (mysqli_stmt_execute($stmt_ins)) {
                header('Location: login.php?pesan=register_sukses');
                exit;
            } else {
                $pesan_error = 'Gagal menyimpan data akun: ' . mysqli_error($koneksi);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Baru - ArsipKuliahKu</title>
    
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
            --header-gradient: linear-gradient(135deg, #1e1b4b 0%, #312e81 50%, #4338ca 100%);
            --card-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.1), 0 10px 20px -10px rgba(0, 0, 0, 0.04);
        }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #f0f4ff 0%, #ede9fe 50%, #f8fafc 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #1e293b;
            padding: 2.5rem 1rem;
        }
        .register-card {
            background: #ffffff;
            border-radius: 20px;
            border: 1px solid rgba(226, 232, 240, 0.8);
            box-shadow: var(--card-shadow);
            overflow: hidden;
            max-width: 500px;
            width: 100%;
        }
        .register-header {
            background: var(--header-gradient);
            color: #ffffff;
            padding: 2.2rem 2rem 1.8rem 2rem;
            text-align: center;
            position: relative;
        }
        .form-control {
            border-radius: 10px;
            padding: 0.7rem 0.95rem;
            border-color: #cbd5e1;
            font-size: 0.93rem;
        }
        .form-control:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.18);
        }
        .input-group-text {
            border-radius: 10px 0 0 10px;
            border-color: #cbd5e1;
            background-color: #f8fafc;
            color: #64748b;
        }
        .input-group .form-control {
            border-radius: 0 10px 10px 0;
        }
        .btn-gradient {
            background: var(--primary-gradient);
            color: #ffffff;
            border: none;
            padding: 0.8rem 1.4rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);
        }
        .btn-gradient:hover {
            opacity: 0.94;
            color: #ffffff;
            transform: translateY(-1px);
        }
    </style>
<body class="auth-page-bg">

    <!-- Tombol Pengalih Mode Gelap / Terang Melayang -->
    <button type="button" class="btn-theme-toggle btn-theme-toggle-floating" id="themeToggleBtn" aria-label="Ganti Tema" title="Ganti Mode Gelap / Terang">
        <i class="bi bi-moon-stars-fill theme-icon-dark"></i>
        <i class="bi bi-sun-fill theme-icon-light"></i>
    </button>

    <div class="register-card">
        <!-- Header -->
        <div class="register-header">
            <span class="badge bg-white bg-opacity-10 text-white-50 px-3 py-1.5 rounded-pill small mb-2">
                <i class="bi bi-person-plus-fill text-warning me-1"></i> Pendaftaran Akun
            </span>
            <h2 class="fw-bold mb-1">Buat Akun Mahasiswa</h2>
            <p class="text-white-50 small mb-0">Mulai arsipkan seluruh dokumen perkuliahan Anda</p>
        </div>

        <!-- Form Body -->
        <div class="p-4">
            <?php if (!empty($pesan_error)): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 py-2.5 px-3 rounded-3 small mb-3" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <div><?= e($pesan_error) ?></div>
                </div>
            <?php endif; ?>

            <form action="register.php" method="POST" autocomplete="off">
                <!-- Nama Lengkap -->
                <div class="mb-3">
                    <label for="nama_lengkap" class="form-label fw-semibold small mb-1">Nama Lengkap</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-card-heading"></i></span>
                        <input type="text" class="form-control" id="nama_lengkap" name="nama_lengkap" placeholder="Contoh: Wulan Permata" value="<?= isset($_POST['nama_lengkap']) ? e($_POST['nama_lengkap']) : '' ?>" required autofocus>
                    </div>
                </div>

                <!-- Username -->
                <div class="mb-3">
                    <label for="username" class="form-label fw-semibold small mb-1">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Contoh: wulan_p" value="<?= isset($_POST['username']) ? e($_POST['username']) : '' ?>" required>
                    </div>
                    <small class="text-muted" style="font-size: 0.75rem;">Hanya huruf, angka, dan garis bawah (_)</small>
                </div>

                <!-- Kata Sandi -->
                <div class="mb-3">
                    <label for="password" class="form-label fw-semibold small mb-1">Kata Sandi</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Minimal 6 karakter" required>
                    </div>
                </div>

                <!-- Konfirmasi Kata Sandi -->
                <div class="mb-4">
                    <label for="konfirmasi_password" class="form-label fw-semibold small mb-1">Konfirmasi Kata Sandi</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                        <input type="password" class="form-control" id="konfirmasi_password" name="konfirmasi_password" placeholder="Ulangi kata sandi" required>
                    </div>
                </div>

                <!-- Tombol Submit -->
                <button type="submit" class="btn btn-gradient w-100 d-flex align-items-center justify-content-center gap-2 mb-3">
                    <i class="bi bi-check2-circle"></i>
                    <span>Daftar Sekarang</span>
                </button>
            </form>

            <div class="text-center">
                <span class="text-muted small">Sudah memiliki akun?</span>
                <a href="login.php" class="text-decoration-none fw-semibold small text-primary ms-1">Masuk ke Sini</a>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5.3 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Script Tema Gelap / Terang -->
    <script src="theme.js"></script>
</body>
</html>
