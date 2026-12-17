<?php
// ==============================================================
// File: login.php
// Halaman Masuk / Autentikasi Pengguna (ArsipKuliahKu)
// ==============================================================

require_once 'koneksi.php';
require_once 'auth.php';

// Jika pengguna sudah login, langsung alihkan ke halaman utama
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$pesan_error = '';
$pesan_sukses = '';

// Cek parameter notifikasi dari URL
$pesan_url = $_GET['pesan'] ?? '';
if ($pesan_url === 'belum_login') {
    $pesan_error = 'Silakan masuk (login) terlebih dahulu untuk mengakses sistem arsip.';
} elseif ($pesan_url === 'logout_sukses') {
    $pesan_sukses = 'Anda telah berhasil keluar (logout) dari sistem. Sampai jumpa kembali!';
} elseif ($pesan_url === 'register_sukses') {
    $pesan_sukses = 'Pendaftaran akun berhasil! Silakan masuk dengan akun baru Anda.';
}

// Proses Form Login (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $pesan_error = 'Username dan kata sandi wajib diisi!';
    } else {
        $stmt = mysqli_prepare($koneksi, "SELECT id, nama_lengkap, username, password, role, foto_profil FROM users WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user && password_verify($password, $user['password'])) {
            // Login Berhasil
            session_regenerate_id(true);
            $_SESSION['user_id']      = $user['id'];
            $_SESSION['username']     = $user['username'];
            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
            $_SESSION['role']         = $user['role'];
            $_SESSION['foto_profil']  = $user['foto_profil'] ?? null;

            header('Location: index.php?pesan=login_sukses');
            exit;
        } else {
            $pesan_error = 'Username atau kata sandi tidak cocok. Silakan periksa kembali!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - ArsipKuliahKu</title>
    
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
    <link rel="stylesheet" href="theme.css?v=<?= filemtime(__DIR__ . '/theme.css'); ?>">
    
    <style>
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 45%, #f8fafc 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #0f172a;
            padding: 1.5rem 1rem;
        }
        .login-shell {
            max-width: 960px;
            width: 100%;
            background: #ffffff;
            border-radius: 24px;
            border: 1px solid #bfdbfe;
            box-shadow: 0 24px 55px -15px rgba(30, 58, 138, 0.16), 0 8px 20px -8px rgba(37, 99, 235, 0.08);
            overflow: hidden;
        }
        .login-brand-pane {
            background: linear-gradient(155deg, #0f172a 0%, #1e3a8a 52%, #2563eb 100%);
            color: #ffffff;
            padding: 2.5rem 2.25rem;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .login-brand-pane::before {
            content: '';
            position: absolute;
            width: 280px;
            height: 280px;
            top: -110px;
            right: -110px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(96, 165, 250, 0.28) 0%, rgba(37, 99, 235, 0) 70%);
            pointer-events: none;
        }
        .login-brand-pane::after {
            content: '';
            position: absolute;
            width: 220px;
            height: 220px;
            bottom: -90px;
            left: -80px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(56, 189, 248, 0.22) 0%, rgba(37, 99, 235, 0) 70%);
            pointer-events: none;
        }
        .login-brand-logo {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 1.25rem;
            letter-spacing: -0.4px;
        }
        .login-brand-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.22);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
        }
        .login-feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            font-size: 0.85rem;
            color: #e0f2fe;
        }
        .login-feature-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .login-form-pane {
            padding: 2.5rem 2.5rem 2rem;
            background: #ffffff;
        }
        @media (max-width: 575.98px) {
            .login-form-pane,
            .login-brand-pane {
                padding: 1.75rem 1.35rem;
            }
        }
        .auth-input-group {
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            overflow: hidden;
            background: #ffffff;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .auth-input-group:focus-within {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.16);
        }
        .auth-input-group .input-group-text {
            border: none;
            background: transparent;
            color: #64748b;
            padding-left: 0.95rem;
            padding-right: 0.5rem;
        }
        .auth-input-group .form-control {
            border: none !important;
            box-shadow: none !important;
            background: transparent !important;
            padding: 0.72rem 0.75rem 0.72rem 0.35rem;
            font-size: 0.94rem;
        }
        .auth-input-group .btn-eye-toggle {
            border: none;
            background: transparent;
            color: #64748b;
            padding: 0 0.95rem;
        }
        .auth-input-group .btn-eye-toggle:hover {
            color: #2563eb;
        }
        .btn-login-submit {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: #ffffff;
            border: none;
            padding: 0.8rem 1.4rem;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.96rem;
            transition: all 0.2s ease;
            box-shadow: 0 8px 18px -4px rgba(37, 99, 235, 0.38);
        }
        .btn-login-submit:hover {
            background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%);
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 12px 22px -4px rgba(37, 99, 235, 0.45);
        }
        .demo-box {
            background-color: #f8fbff;
            border: 1px solid #dbeafe;
            border-radius: 14px;
            padding: 0.85rem 1rem;
            font-size: 0.82rem;
        }
        .demo-account-pill {
            background: #ffffff;
            border: 1px solid #dbeafe;
            border-radius: 10px;
            padding: 0.55rem 0.75rem;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .demo-account-pill:hover {
            border-color: #93c5fd;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.08);
        }
        .quick-btn {
            font-size: 0.75rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 8px;
        }
    </style>
</head>
<body class="auth-page-bg">

    <!-- Tombol Pengalih Mode Gelap / Terang Melayang -->
    <button type="button" class="btn-theme-toggle btn-theme-toggle-floating" id="themeToggleBtn" aria-label="Ganti Tema" title="Ganti Mode Gelap / Terang">
        <i class="bi bi-moon-stars-fill theme-icon-dark"></i>
        <i class="bi bi-sun-fill theme-icon-light"></i>
    </button>

    <div class="login-shell">
        <div class="row g-0">
            <!-- Panel Kiri: Identitas Portal & Keunggulan -->
            <div class="col-lg-5 login-brand-pane">
                <div class="position-relative" style="z-index: 1;">
                    <div class="login-brand-logo mb-4">
                        <span class="login-brand-icon">
                            <i class="bi bi-mortarboard-fill"></i>
                        </span>
                        <span>ArsipKuliahKu<span class="text-info">.</span></span>
                    </div>

                    <h2 class="fw-bold mb-2" style="font-size: 1.65rem; line-height: 1.25; letter-spacing: -0.4px;">
                        Portal Arsip Kuliah &amp; Sertifikat Terpadu
                    </h2>
                    <p class="small mb-4" style="color: #bfdbfe; line-height: 1.55;">
                        Simpan, kelompokkan, dan akses seluruh dokumen mata kuliah serta sertifikat Anda dari semester 1 hingga 8 dengan cepat dan aman.
                    </p>

                    <div class="d-flex flex-column gap-2">
                        <div class="login-feature-item">
                            <span class="login-feature-icon"><i class="bi bi-collection-fill"></i></span>
                            <span>Arsip Mata Kuliah Semester 1 s/d 8</span>
                        </div>
                        <div class="login-feature-item">
                            <span class="login-feature-icon"><i class="bi bi-award-fill"></i></span>
                            <span>Penyimpanan Sertifikat &amp; Penghargaan</span>
                        </div>
                        <div class="login-feature-item">
                            <span class="login-feature-icon"><i class="bi bi-shield-check"></i></span>
                            <span>Akses Aman &amp; Pencarian Instan</span>
                        </div>
                    </div>
                </div>

                <div class="position-relative pt-4 mt-4 border-top border-white border-opacity-10 small" style="z-index: 1; color: #bfdbfe; font-size: 0.78rem;">
                    &copy; <?= date('Y') ?> ArsipKuliahKu &bull; Manajemen Dokumen Akademik
                </div>
            </div>

            <!-- Panel Kanan: Form Masuk -->
            <div class="col-lg-7 login-form-pane d-flex flex-column justify-content-center">
                <div class="mb-3">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1 mb-2" style="font-size: 0.74rem;">
                        <i class="bi bi-lock-fill me-1"></i>Akses Sistem
                    </span>
                    <h3 class="fw-bold mb-1 text-dark" style="letter-spacing: -0.4px;">Selamat Datang Kembali</h3>
                    <p class="text-muted small mb-0">Silakan masukkan username dan kata sandi akun Anda.</p>
                </div>

                <?php if (!empty($pesan_error)): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 py-2 px-3 rounded-3 small mb-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill fs-6 flex-shrink-0"></i>
                        <div><?= e($pesan_error) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($pesan_sukses)): ?>
                    <div class="alert alert-success d-flex align-items-center gap-2 py-2 px-3 rounded-3 small mb-3" role="alert">
                        <i class="bi bi-check-circle-fill fs-6 flex-shrink-0"></i>
                        <div><?= e($pesan_sukses) ?></div>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="POST" autocomplete="off">
                    <!-- Username Input -->
                    <div class="mb-3">
                        <label for="username" class="form-label fw-semibold small mb-1">Username</label>
                        <div class="input-group auth-input-group">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control" id="username" name="username" placeholder="Masukkan username" value="<?= isset($_POST['username']) ? e($_POST['username']) : '' ?>" required autofocus>
                        </div>
                    </div>

                    <!-- Password Input -->
                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold small mb-1">Kata Sandi</label>
                        <div class="input-group auth-input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" placeholder="Masukkan kata sandi" required>
                            <button class="btn btn-eye-toggle" type="button" id="btnTogglePassword" title="Tampilkan / Sembunyikan Kata Sandi">
                                <i class="bi bi-eye" id="iconEye"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Tombol Submit -->
                    <button type="submit" class="btn btn-login-submit w-100 d-flex align-items-center justify-content-center gap-2 mb-3">
                        <i class="bi bi-box-arrow-in-right"></i>
                        <span>Masuk ke Sistem</span>
                    </button>
                </form>

                <div class="text-center mb-3">
                    <span class="text-muted small">Belum memiliki akun?</span>
                    <a href="register.php" class="text-decoration-none fw-semibold small text-primary ms-1">Daftar Akun Baru</a>
                </div>

                <!-- Kartu Bantuan Akun Demo (Ringkas 2 Kolom) -->
                <div class="demo-box mt-1">
                    <div class="d-flex align-items-center gap-2 fw-semibold text-secondary mb-2" style="font-size: 0.78rem;">
                        <i class="bi bi-key-fill text-primary"></i>
                        <span>Akses Cepat Akun Demo:</span>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <div class="demo-account-pill d-flex justify-content-between align-items-center gap-2">
                                <div class="min-w-0">
                                    <div class="fw-bold text-dark text-truncate">Wulan <span class="badge bg-primary-subtle text-primary rounded-pill" style="font-size: 0.65rem;">Mahasiswa</span></div>
                                    <div class="text-muted" style="font-size: 0.74rem;"><code>wulan</code> / <code>wulan123</code></div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-btn flex-shrink-0" onclick="isiAkun('wulan', 'wulan123')">
                                    Pakai
                                </button>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="demo-account-pill d-flex justify-content-between align-items-center gap-2">
                                <div class="min-w-0">
                                    <div class="fw-bold text-dark text-truncate">Admin <span class="badge bg-danger-subtle text-danger rounded-pill" style="font-size: 0.65rem;">Admin</span></div>
                                    <div class="text-muted" style="font-size: 0.74rem;"><code>admin</code> / <code>admin123</code></div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-danger quick-btn flex-shrink-0" onclick="isiAkun('admin', 'admin123')">
                                    Pakai
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Script Interaktif -->
    <script>
        // Toggle Show/Hide Password
        const btnToggle = document.getElementById('btnTogglePassword');
        const inputPassword = document.getElementById('password');
        const iconEye = document.getElementById('iconEye');

        btnToggle.addEventListener('click', function() {
            if (inputPassword.type === 'password') {
                inputPassword.type = 'text';
                iconEye.classList.remove('bi-eye');
                iconEye.classList.add('bi-eye-slash');
            } else {
                inputPassword.type = 'password';
                iconEye.classList.remove('bi-eye-slash');
                iconEye.classList.add('bi-eye');
            }
        });

        // Autofill akun demo
        function isiAkun(user, pass) {
            document.getElementById('username').value = user;
            document.getElementById('password').value = pass;
            document.getElementById('password').focus();
        }
    </script>
    <!-- Script Tema Gelap / Terang -->
    <script src="theme.js?v=<?= filemtime(__DIR__ . '/theme.js'); ?>"></script>
</body>
</html>
