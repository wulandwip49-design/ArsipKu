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
        $stmt = mysqli_prepare($koneksi, "SELECT id, nama_lengkap, username, password, role FROM users WHERE username = ? LIMIT 1");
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
            padding: 2rem 1rem;
        }
        .login-card {
            background: #ffffff;
            border-radius: 20px;
            border: 1px solid rgba(226, 232, 240, 0.8);
            box-shadow: var(--card-shadow);
            overflow: hidden;
            max-width: 480px;
            width: 100%;
        }
        .login-header {
            background: var(--header-gradient);
            color: #ffffff;
            padding: 2.2rem 2rem 2rem 2rem;
            text-align: center;
            position: relative;
        }
        .login-header::after {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 140px;
            height: 140px;
            background: radial-gradient(circle, rgba(124, 58, 237, 0.4) 0%, rgba(255, 255, 255, 0) 70%);
            border-radius: 50%;
        }
        .brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.12);
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.82rem;
            margin-bottom: 0.8rem;
        }
        .form-control {
            border-radius: 10px;
            padding: 0.72rem 1rem;
            border-color: #cbd5e1;
            font-size: 0.95rem;
            transition: all 0.2s ease;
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
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.35);
        }
        .demo-box {
            background-color: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 1rem;
            font-size: 0.85rem;
        }
        .quick-btn {
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
        }
    </style>
<body class="auth-page-bg">

    <!-- Tombol Pengalih Mode Gelap / Terang Melayang -->
    <button type="button" class="btn-theme-toggle btn-theme-toggle-floating" id="themeToggleBtn" aria-label="Ganti Tema" title="Ganti Mode Gelap / Terang">
        <i class="bi bi-moon-stars-fill theme-icon-dark"></i>
        <i class="bi bi-sun-fill theme-icon-light"></i>
    </button>

    <div class="login-card">
        <!-- Header -->
        <div class="login-header">
            <div class="brand-badge">
                <i class="bi bi-mortarboard-fill text-warning"></i>
                <span>ArsipKuliahKu v1.1</span>
            </div>
            <h2 class="fw-bold mb-1">Selamat Datang</h2>
            <p class="text-white-50 small mb-0">Masuk untuk mengelola dokumen dan berkas perkuliahan Anda</p>
        </div>

        <!-- Body Form -->
        <div class="p-4 p-md-4">
            <?php if (!empty($pesan_error)): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 py-2.5 px-3 rounded-3 small mb-3" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <div><?= e($pesan_error) ?></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($pesan_sukses)): ?>
                <div class="alert alert-success d-flex align-items-center gap-2 py-2.5 px-3 rounded-3 small mb-3" role="alert">
                    <i class="bi bi-check-circle-fill fs-5"></i>
                    <div><?= e($pesan_sukses) ?></div>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" autocomplete="off">
                <!-- Username Input -->
                <div class="mb-3">
                    <label for="username" class="form-label fw-semibold small mb-1">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Masukkan username" value="<?= isset($_POST['username']) ? e($_POST['username']) : '' ?>" required autofocus>
                    </div>
                </div>

                <!-- Password Input -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="password" class="form-label fw-semibold small mb-0">Kata Sandi</label>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Masukkan kata sandi" required>
                        <button class="btn btn-outline-secondary" type="button" id="btnTogglePassword" style="border-radius: 0 10px 10px 0; border-color: #cbd5e1;">
                            <i class="bi bi-eye" id="iconEye"></i>
                        </button>
                    </div>
                </div>

                <!-- Tombol Submit -->
                <button type="submit" class="btn btn-gradient w-100 d-flex align-items-center justify-content-center gap-2 mb-3">
                    <i class="bi bi-box-arrow-in-right"></i>
                    <span>Masuk ke Sistem</span>
                </button>
            </form>

            <div class="text-center mb-3">
                <span class="text-muted small">Belum memiliki akun?</span>
                <a href="register.php" class="text-decoration-none fw-semibold small text-primary ms-1">Daftar Akun Baru</a>
            </div>

            <!-- Kartu Bantuan Akun Demo -->
            <div class="demo-box mt-4">
                <div class="d-flex align-items-center gap-2 fw-semibold text-secondary mb-2 small">
                    <i class="bi bi-key-fill text-warning"></i>
                    <span>Akun Demo Bawaan:</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <div>
                        <strong>Wulan</strong> <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill">Mahasiswa</span><br>
                        <span class="text-muted small">User: <code>wulan</code> | Sandi: <code>wulan123</code></span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary quick-btn" onclick="isiAkun('wulan', 'wulan123')">
                        Gunakan
                    </button>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <strong>Admin</strong> <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">Administrator</span><br>
                        <span class="text-muted small">User: <code>admin</code> | Sandi: <code>admin123</code></span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger quick-btn" onclick="isiAkun('admin', 'admin123')">
                        Gunakan
                    </button>
                </div>
            </div>

            <div class="text-center mt-3 text-muted" style="font-size: 0.78rem;">
                &copy; <?= date('Y') ?> ArsipKuliahKu &bull; Sistem Terlindungi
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
    <script src="theme.js"></script>
</body>
</html>
