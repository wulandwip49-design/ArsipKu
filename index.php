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

// Sinkronkan foto_profil terbaru dari database untuk sesi yang sudah aktif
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

$pesan_error = '';
$modal_error_target = '';

// --------------------------------------------------------------
// 0a. Endpoint AJAX Tambah & Hapus Catatan Kalender
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['tambah_catatan_kal', 'hapus_catatan_kal'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    $act_kal = $_POST['action'];

    if ($act_kal === 'tambah_catatan_kal') {
        $tgl_kal   = trim($_POST['tanggal'] ?? '');
        $judul_kal = trim($_POST['judul_acara'] ?? '');
        $isi_kal   = trim($_POST['catatan'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_kal)) {
            echo json_encode(['ok' => false, 'message' => 'Format tanggal tidak valid.']);
            exit;
        }
        if ($judul_kal === '') {
            echo json_encode(['ok' => false, 'message' => 'Judul acara / catatan wajib diisi!']);
            exit;
        }

        $judul_kal = mb_substr($judul_kal, 0, 100);
        $isi_val = ($isi_kal !== '') ? $isi_kal : null;
        $stmt_kal = mysqli_prepare($koneksi, "INSERT INTO catatan_kalender (tanggal, judul_acara, catatan) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($stmt_kal, "sss", $tgl_kal, $judul_kal, $isi_val);
        $ok = mysqli_stmt_execute($stmt_kal);
        $new_id = mysqli_insert_id($koneksi);
        mysqli_stmt_close($stmt_kal);

        echo json_encode([
            'ok' => (bool)$ok,
            'note' => [
                'id'          => (int)$new_id,
                'tanggal'     => $tgl_kal,
                'judul_acara' => $judul_kal,
                'catatan'     => $isi_val ?? '',
            ],
        ]);
        exit;
    }

    if ($act_kal === 'hapus_catatan_kal') {
        $id_kal = (int)($_POST['id_catatan'] ?? 0);
        if ($id_kal <= 0) {
            echo json_encode(['ok' => false, 'message' => 'ID catatan tidak valid.']);
            exit;
        }
        $stmt_del_k = mysqli_prepare($koneksi, "DELETE FROM catatan_kalender WHERE id = ?");
        mysqli_stmt_bind_param($stmt_del_k, "i", $id_kal);
        $ok = mysqli_stmt_execute($stmt_del_k);
        mysqli_stmt_close($stmt_del_k);
        echo json_encode(['ok' => (bool)$ok]);
        exit;
    }
}

// --------------------------------------------------------------
// 0. Endpoint Live Search Autocomplete (?ajax_cari=...)
// --------------------------------------------------------------
if (isset($_GET['ajax_cari'])) {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim((string)$_GET['ajax_cari']);
    $kw_like = '%' . $q . '%';

    // Hitung jumlah per kategori arsip & sertifikat
    $cat_counts = ['Materi' => 0, 'Tugas' => 0, 'Jurnal' => 0, 'Lainnya' => 0];
    $q_cat = mysqli_query($koneksi, "SELECT kategori, COUNT(*) as total FROM arsip GROUP BY kategori");
    if ($q_cat) {
        while ($rc = mysqli_fetch_assoc($q_cat)) {
            if (isset($cat_counts[$rc['kategori']])) {
                $cat_counts[$rc['kategori']] = (int)$rc['total'];
            }
        }
    }
    $cert_total = 0;
    $q_ct = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM sertifikat");
    if ($q_ct && ($rct = mysqli_fetch_assoc($q_ct))) {
        $cert_total = (int)$rct['total'];
    }

    $categories = [];
    foreach ($cat_counts as $cat_name => $cnt) {
        if ($q === '' || stripos($cat_name, $q) !== false) {
            $categories[] = [
                'label' => $cat_name,
                'count' => $cnt,
                'url'   => 'index.php?kategori=' . urlencode($cat_name),
            ];
        }
    }
    if ($q === '' || stripos('Sertifikat', $q) !== false) {
        $categories[] = [
            'label' => 'Sertifikat',
            'count' => $cert_total,
            'url'   => 'index.php#section-sertifikat',
        ];
    }

    // Dokumen Arsip (hingga 12 hasil cocok, atau 5 terbaru jika kosong)
    $documents = [];
    if ($q === '') {
        $res_docs = mysqli_query($koneksi, "SELECT id, judul, mata_kuliah, semester, kategori, nama_file FROM arsip ORDER BY tanggal_upload DESC LIMIT 5");
    } else {
        $stmt_docs = mysqli_prepare($koneksi, "SELECT id, judul, mata_kuliah, semester, kategori, nama_file FROM arsip WHERE judul LIKE ? OR mata_kuliah LIKE ? OR kategori LIKE ? ORDER BY tanggal_upload DESC LIMIT 12");
        mysqli_stmt_bind_param($stmt_docs, "sss", $kw_like, $kw_like, $kw_like);
        mysqli_stmt_execute($stmt_docs);
        $res_docs = mysqli_stmt_get_result($stmt_docs);
    }
    if ($res_docs) {
        while ($rd = mysqli_fetch_assoc($res_docs)) {
            $documents[] = [
                'id'           => (int)$rd['id'],
                'judul'        => $rd['judul'],
                'mata_kuliah'  => $rd['mata_kuliah'],
                'semester'     => (int)$rd['semester'],
                'kategori'     => $rd['kategori'],
                'url'          => 'index.php?cari=' . urlencode($rd['judul']) . '&semester=' . (int)$rd['semester'],
                'download_url' => 'unduh.php?id=' . (int)$rd['id'],
            ];
        }
    }

    // Mata Kuliah (jika ada kata kunci)
    $matkuls = [];
    if ($q !== '') {
        $stmt_mk = mysqli_prepare($koneksi, "SELECT nama, semester FROM mata_kuliah WHERE nama LIKE ? ORDER BY semester ASC, nama ASC LIMIT 8");
        mysqli_stmt_bind_param($stmt_mk, "s", $kw_like);
        mysqli_stmt_execute($stmt_mk);
        $res_mk = mysqli_stmt_get_result($stmt_mk);
        if ($res_mk) {
            while ($rm = mysqli_fetch_assoc($res_mk)) {
                $matkuls[] = [
                    'nama'     => $rm['nama'],
                    'semester' => (int)$rm['semester'],
                    'url'      => 'index.php?cari=' . urlencode($rm['nama']) . '&semester=' . (int)$rm['semester'],
                ];
            }
        }
    }

    // Sertifikat (jika ada kata kunci)
    $certificates = [];
    if ($q !== '') {
        $stmt_sf = mysqli_prepare($koneksi, "SELECT id, judul, penyelenggara, kategori, semester FROM sertifikat WHERE judul LIKE ? OR penyelenggara LIKE ? OR kategori LIKE ? ORDER BY id DESC LIMIT 8");
        mysqli_stmt_bind_param($stmt_sf, "sss", $kw_like, $kw_like, $kw_like);
        mysqli_stmt_execute($stmt_sf);
        $res_sf = mysqli_stmt_get_result($stmt_sf);
        if ($res_sf) {
            while ($rs = mysqli_fetch_assoc($res_sf)) {
                $certificates[] = [
                    'id'            => (int)$rs['id'],
                    'judul'         => $rs['judul'],
                    'penyelenggara' => $rs['penyelenggara'],
                    'kategori'      => $rs['kategori'],
                    'semester'      => (int)$rs['semester'],
                    'url'           => 'index.php?cari=' . urlencode($rs['judul']) . '#section-sertifikat',
                ];
            }
        }
    }

    echo json_encode([
        'query'        => $q,
        'categories'   => $categories,
        'documents'    => $documents,
        'matkuls'      => $matkuls,
        'certificates' => $certificates,
    ]);
    exit;
}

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
        $modal_error_target = 'modalTambahArsip';
    } elseif ($semester < 1 || $semester > 8) {
        $pesan_error = 'Semester tidak valid (pilihan harus antara 1 sampai 8).';
        $modal_error_target = 'modalTambahArsip';
    } elseif (!in_array($kategori, ['Materi', 'Tugas', 'Jurnal', 'Lainnya'])) {
        $pesan_error = 'Kategori yang dipilih tidak valid.';
        $modal_error_target = 'modalTambahArsip';
    } elseif (!isset($_FILES['file_dokumen']) || $_FILES['file_dokumen']['error'] === UPLOAD_ERR_NO_FILE) {
        $pesan_error = 'Silakan pilih berkas dokumen yang akan diunggah!';
        $modal_error_target = 'modalTambahArsip';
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
    $m_nama = trim($_POST['nama_matkul_hapus'] ?? '');
    $m_sem  = (int)($_POST['semester_matkul_hapus'] ?? 0);

    if ($id_matkul > 0) {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT nama, semester FROM mata_kuliah WHERE id = ?");
        mysqli_stmt_bind_param($stmt_cek, "i", $id_matkul);
        mysqli_stmt_execute($stmt_cek);
        $res_cek = mysqli_stmt_get_result($stmt_cek);
        if ($row_cek = mysqli_fetch_assoc($res_cek)) {
            $m_nama = $row_cek['nama'];
            $m_sem  = (int)$row_cek['semester'];
        }
        mysqli_stmt_close($stmt_cek);
    }

    if ($m_nama !== '' && $m_sem >= 1 && $m_sem <= 8) {
        // Hapus seluruh berkas fisik & data arsip milik mata kuliah ini di semester terkait
        $stmt_docs = mysqli_prepare($koneksi, "SELECT nama_file FROM arsip WHERE mata_kuliah = ? AND semester = ?");
        mysqli_stmt_bind_param($stmt_docs, "si", $m_nama, $m_sem);
        mysqli_stmt_execute($stmt_docs);
        $res_docs = mysqli_stmt_get_result($stmt_docs);
        while ($doc_row = mysqli_fetch_assoc($res_docs)) {
            $nama_file_fisik = basename($doc_row['nama_file'] ?? '');
            $file_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $nama_file_fisik;
            if (!empty($nama_file_fisik) && file_exists($file_path) && is_file($file_path)) {
                @unlink($file_path);
            }
        }
        mysqli_stmt_close($stmt_docs);

        $stmt_del_docs = mysqli_prepare($koneksi, "DELETE FROM arsip WHERE mata_kuliah = ? AND semester = ?");
        mysqli_stmt_bind_param($stmt_del_docs, "si", $m_nama, $m_sem);
        mysqli_stmt_execute($stmt_del_docs);
        mysqli_stmt_close($stmt_del_docs);

        if ($id_matkul > 0) {
            $stmt_del_m = mysqli_prepare($koneksi, "DELETE FROM mata_kuliah WHERE id = ?");
            mysqli_stmt_bind_param($stmt_del_m, "i", $id_matkul);
        } else {
            $stmt_del_m = mysqli_prepare($koneksi, "DELETE FROM mata_kuliah WHERE nama = ? AND semester = ?");
            mysqli_stmt_bind_param($stmt_del_m, "si", $m_nama, $m_sem);
        }
        mysqli_stmt_execute($stmt_del_m);
        mysqli_stmt_close($stmt_del_m);

        header('Location: index.php?pesan=hapus_matkul_sukses');
        exit;
    }
}

// --------------------------------------------------------------
// 1c. Logika Ubah & Hapus Foto Profil Pengguna
// --------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_foto_profil') {
    $uid_profil = (int)($user_sekarang['id'] ?? 0);
    if ($uid_profil <= 0) {
        $pesan_error = 'Sesi pengguna tidak valid.';
    } elseif (!isset($_FILES['foto_profil']) || $_FILES['foto_profil']['error'] === UPLOAD_ERR_NO_FILE) {
        $pesan_error = 'Silakan pilih file foto profil terlebih dahulu!';
        $modal_error_target = 'modalInfoUser';
    } else {
        $foto = $_FILES['foto_profil'];
        if ($foto['error'] !== UPLOAD_ERR_OK) {
            $pesan_error = 'Gagal mengunggah foto profil. Kode error: ' . $foto['error'];
            $modal_error_target = 'modalInfoUser';
        } else {
            $allowed_img_ext = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $ext_foto = strtolower(pathinfo($foto['name'], PATHINFO_EXTENSION));
            $img_info = @getimagesize($foto['tmp_name']);

            if (!in_array($ext_foto, $allowed_img_ext) || $img_info === false) {
                $pesan_error = 'Format foto tidak valid! Gunakan gambar JPG, JPEG, PNG, WEBP, atau GIF.';
                $modal_error_target = 'modalInfoUser';
            } elseif ($foto['size'] > 3 * 1024 * 1024) {
                $pesan_error = 'Ukuran foto profil maksimal 3 MB!';
                $modal_error_target = 'modalInfoUser';
            } else {
                $profile_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR;
                if (!is_dir($profile_dir)) {
                    @mkdir($profile_dir, 0777, true);
                }

                $nama_foto_baru = 'avatar_' . $uid_profil . '_' . time() . '.' . $ext_foto;
                $target_foto = $profile_dir . $nama_foto_baru;

                if (move_uploaded_file($foto['tmp_name'], $target_foto)) {
                    $foto_lama = $user_sekarang['foto_profil'] ?? '';
                    $stmt_up_foto = mysqli_prepare($koneksi, "UPDATE users SET foto_profil = ? WHERE id = ?");
                    if ($stmt_up_foto) {
                        mysqli_stmt_bind_param($stmt_up_foto, "si", $nama_foto_baru, $uid_profil);
                        if (mysqli_stmt_execute($stmt_up_foto)) {
                            mysqli_stmt_close($stmt_up_foto);
                            if (!empty($foto_lama)) {
                                $path_foto_lama = $profile_dir . basename($foto_lama);
                                if (is_file($path_foto_lama)) {
                                    @unlink($path_foto_lama);
                                }
                            }
                            $_SESSION['foto_profil'] = $nama_foto_baru;
                            header('Location: index.php?pesan=foto_sukses');
                            exit;
                        }
                        mysqli_stmt_close($stmt_up_foto);
                    }
                    @unlink($target_foto);
                    $pesan_error = 'Gagal menyimpan foto profil ke database.';
                    $modal_error_target = 'modalInfoUser';
                } else {
                    $pesan_error = 'Gagal menyimpan file foto profil ke folder uploads/profiles.';
                    $modal_error_target = 'modalInfoUser';
                }
            }
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'hapus_foto_profil') {
    $uid_profil = (int)($user_sekarang['id'] ?? 0);
    if ($uid_profil > 0) {
        $foto_lama = $user_sekarang['foto_profil'] ?? '';
        $stmt_del_foto = mysqli_prepare($koneksi, "UPDATE users SET foto_profil = NULL WHERE id = ?");
        if ($stmt_del_foto) {
            mysqli_stmt_bind_param($stmt_del_foto, "i", $uid_profil);
            mysqli_stmt_execute($stmt_del_foto);
            mysqli_stmt_close($stmt_del_foto);
        }
        if (!empty($foto_lama)) {
            $path_foto_lama = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR . basename($foto_lama);
            if (is_file($path_foto_lama)) {
                @unlink($path_foto_lama);
            }
        }
        $_SESSION['foto_profil'] = null;
        header('Location: index.php?pesan=hapus_foto_sukses');
        exit;
    }
}

// URL foto profil aktif (jika tersedia di disk)
$foto_profil_file = !empty($user_sekarang['foto_profil']) ? basename($user_sekarang['foto_profil']) : '';
$foto_profil_url = ($foto_profil_file !== '' && is_file(__DIR__ . '/uploads/profiles/' . $foto_profil_file))
    ? 'uploads/profiles/' . rawurlencode($foto_profil_file)
    : '';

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
    $sql_base .= " AND (judul LIKE ? OR mata_kuliah LIKE ? OR kategori LIKE ?)";
    $search_param = '%' . $keyword . '%';
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types   .= "sss";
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

$stat_sertifikat = 0;
$q_stat_sertif = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM sertifikat");
if ($q_stat_sertif && ($row_sertif = mysqli_fetch_assoc($q_stat_sertif))) {
    $stat_sertifikat = (int)$row_sertif['total'];
}

// Ambil daftar sertifikat per semester (1 - 8) untuk section Sertifikat di bawah Semester 1-8
$sertifikat_kategori_list = ['Seminar', 'Pelatihan', 'Lomba', 'Magang', 'Organisasi', 'Lainnya'];
$sertifikat_by_sem = [];
for ($s = 1; $s <= 8; $s++) {
    $sertifikat_by_sem[$s] = [];
}
if (!empty($keyword)) {
    $stmt_sertif = mysqli_prepare($koneksi, "SELECT * FROM sertifikat WHERE judul LIKE ? OR penyelenggara LIKE ? OR nomor_sertifikat LIKE ? OR kategori LIKE ? ORDER BY COALESCE(tanggal_terbit, DATE(created_at)) DESC, id DESC");
    $kw_sertif = '%' . $keyword . '%';
    mysqli_stmt_bind_param($stmt_sertif, "ssss", $kw_sertif, $kw_sertif, $kw_sertif, $kw_sertif);
    mysqli_stmt_execute($stmt_sertif);
    $res_sertif = mysqli_stmt_get_result($stmt_sertif);
} else {
    $res_sertif = mysqli_query($koneksi, "SELECT * FROM sertifikat ORDER BY COALESCE(tanggal_terbit, DATE(created_at)) DESC, id DESC");
}
$total_sertif_tampil = 0;
$all_sertif_tampil = [];
if ($res_sertif) {
    while ($rs = mysqli_fetch_assoc($res_sertif)) {
        $sem_s = (int)($rs['semester'] ?? 1);
        if ($sem_s < 1 || $sem_s > 8) {
            $sem_s = 1;
        }
        $rs['semester'] = $sem_s;
        $sertifikat_by_sem[$sem_s][] = $rs;
        if ($filter_semester === '' || $filter_semester === $sem_s) {
            $total_sertif_tampil++;
            $all_sertif_tampil[] = $rs;
        }
    }
}

// Kumpulkan ringkasan tanggal aktivitas unggahan untuk Kalender Belajar
$calendar_activity = [];
$q_cal_arsip = mysqli_query($koneksi, "SELECT DATE(tanggal_upload) AS tgl, COUNT(*) AS total FROM arsip GROUP BY DATE(tanggal_upload)");
if ($q_cal_arsip) {
    while ($rc_a = mysqli_fetch_assoc($q_cal_arsip)) {
        if (!empty($rc_a['tgl'])) {
            $calendar_activity[$rc_a['tgl']] = ['docs' => (int)$rc_a['total'], 'certs' => 0];
        }
    }
}
$q_cal_sertif = mysqli_query($koneksi, "SELECT DATE(COALESCE(tanggal_terbit, created_at)) AS tgl, COUNT(*) AS total FROM sertifikat GROUP BY DATE(COALESCE(tanggal_terbit, created_at))");
if ($q_cal_sertif) {
    while ($rc_s = mysqli_fetch_assoc($q_cal_sertif)) {
        if (!empty($rc_s['tgl'])) {
            if (!isset($calendar_activity[$rc_s['tgl']])) {
                $calendar_activity[$rc_s['tgl']] = ['docs' => 0, 'certs' => 0];
            }
            $calendar_activity[$rc_s['tgl']]['certs'] += (int)$rc_s['total'];
        }
    }
}

// Kumpulkan daftar catatan & acara kalender dikelompokkan per tanggal (YYYY-MM-DD)
$calendar_notes = [];
$q_cal_notes = mysqli_query($koneksi, "SELECT id, tanggal, judul_acara, catatan FROM catatan_kalender ORDER BY tanggal ASC, id ASC");
if ($q_cal_notes) {
    while ($rc_n = mysqli_fetch_assoc($q_cal_notes)) {
        $tgl_n = $rc_n['tanggal'];
        if (!isset($calendar_notes[$tgl_n])) {
            $calendar_notes[$tgl_n] = [];
        }
        $calendar_notes[$tgl_n][] = [
            'id'          => (int)$rc_n['id'],
            'tanggal'     => $tgl_n,
            'judul_acara' => $rc_n['judul_acara'],
            'catatan'     => $rc_n['catatan'] ?? '',
        ];
    }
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
    <link rel="stylesheet" href="theme.css?v=<?= filemtime(__DIR__ . '/theme.css'); ?>">
    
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
            padding: 1.15rem 0 1rem 0;
            position: relative;
        }

        .clean-hero h1 {
            font-size: clamp(1.45rem, 2.2vw, 1.9rem);
        }

        /* -------------------------------------------------------------
           STAT CARDS (COMPACT HORIZONTAL)
        ------------------------------------------------------------- */
        .stat-card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: var(--card-shadow);
            transition: all 0.25s ease;
            text-decoration: none;
            color: inherit;
            display: block;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--card-shadow-hover);
            border-color: #cbd5e1;
        }

        .stat-card-compact {
            padding: 0.5rem 0.75rem;
        }

        .stat-compact-inner {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            min-width: 0;
        }

        .stat-icon {
            width: 32px;
            height: 32px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
        }

        .stat-compact-value {
            font-size: 1.05rem;
            line-height: 1;
            flex-shrink: 0;
        }

        .stat-compact-label {
            font-size: 0.8rem;
            font-weight: 600;
            line-height: 1.2;
            min-width: 0;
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
                <a href="#section-sertifikat" class="pill-link">
                    Sertifikat
                    <span class="pill-count"><?= $stat_sertifikat ?></span>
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
                            <span class="badge <?= $user_sekarang['role'] === 'admin' ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary' ?> rounded-pill mt-2" style="font-size: 0.68rem; text-transform: capitalize;">
                                <?= e($user_sekarang['role']) ?>
                            </span>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="sertifikat.php">
                                <i class="bi bi-award me-2 text-primary"></i>Simpan Sertifikat
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="#" data-bs-toggle="modal" data-bs-target="#modalInfoUser">
                                <i class="bi bi-camera me-2 text-primary"></i>Ganti Foto Profil
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small" href="#" data-bs-toggle="modal" data-bs-target="#modalInfoUser">
                                <i class="bi bi-person-badge me-2 text-primary"></i>Informasi Akun
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-2 py-2 small js-theme-toggle" href="javascript:void(0);">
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
                <div class="col-lg-9">
                    <?php
                    $jam_skrg = (int)date('G');
                    if ($jam_skrg >= 4 && $jam_skrg < 11) {
                        $sapaan_waktu = 'Selamat Pagi,';
                        $sapaan_emoji = '☀️';
                    } elseif ($jam_skrg >= 11 && $jam_skrg < 15) {
                        $sapaan_waktu = 'Selamat Siang,';
                        $sapaan_emoji = '🌤️';
                    } elseif ($jam_skrg >= 15 && $jam_skrg < 18) {
                        $sapaan_waktu = 'Selamat Sore,';
                        $sapaan_emoji = '🌅';
                    } else {
                        $sapaan_waktu = 'Selamat Malam,';
                        $sapaan_emoji = '🌙';
                    }
                    ?>
                    <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-light border text-secondary small mb-1">
                        <i class="bi bi-mortarboard-fill text-primary"></i>
                        <span><span id="heroGreetingText"><?= $sapaan_waktu ?></span> <strong><?= e($user_sekarang['nama_lengkap']) ?></strong> <span id="heroGreetingEmoji"><?= $sapaan_emoji ?></span></span>
                    </div>
                    <h1 class="fw-bold text-dark mb-1" style="letter-spacing: -0.4px;">Pusat Arsip Dokumen Perkuliahan</h1>
                    <p class="text-muted mb-0" style="font-size: 0.92rem;">
                        Kelola dan akses seluruh arsip materi, tugas, serta jurnal kuliah dari semester 1 hingga 8.
                    </p>
                </div>
                <div class="col-lg-3 d-none d-lg-flex justify-content-end align-items-end">
                    <!-- Animasi Kucing Lucu di Sisi Kanan Hero -->
                    <div class="hero-cat-widget hero-cat-inline" id="heroCuteCat" role="button" tabindex="0" title="Klik si Mpus!" aria-label="Animasi kucing lucu">
                        <div class="hero-cat-bubble" id="heroCatBubble">Meow! Semangat belajar! 🐾</div>
                        <svg class="hero-cat-svg" viewBox="0 0 130 78" width="124" height="74" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                            <!-- Ekor bergoyang -->
                            <path class="cat-tail" d="M 102 64 Q 124 54 121 34 Q 119 23 111 26" fill="none" stroke="#f59e0b" stroke-width="8" stroke-linecap="round"/>
                            <path class="cat-tail" d="M 111 26 Q 115 24 118 28" fill="none" stroke="#fff7ed" stroke-width="4" stroke-linecap="round"/>
                            <!-- Badan -->
                            <ellipse cx="64" cy="66" rx="34" ry="18" fill="#fbbf24"/>
                            <!-- Telinga kiri & kanan -->
                            <g class="cat-ear-left">
                                <polygon points="34,34 26,8 49,22" fill="#f59e0b" stroke="#d97706" stroke-width="1.5" stroke-linejoin="round"/>
                                <polygon points="35,29 30,14 45,23" fill="#fda4af"/>
                            </g>
                            <g class="cat-ear-right">
                                <polygon points="79,22 102,8 94,34" fill="#f59e0b" stroke="#d97706" stroke-width="1.5" stroke-linejoin="round"/>
                                <polygon points="83,23 98,14 93,29" fill="#fda4af"/>
                            </g>
                            <!-- Kepala bulat -->
                            <ellipse cx="64" cy="41" rx="32" ry="25" fill="#fbbf24" stroke="#d97706" stroke-width="1.5"/>
                            <!-- Garis dahi -->
                            <path d="M 59 19 L 59 25 M 64 17 L 64 25 M 69 19 L 69 25" stroke="#d97706" stroke-width="2.4" stroke-linecap="round"/>
                            <!-- Pipi putih & merona -->
                            <ellipse cx="64" cy="48" rx="18" ry="12" fill="#fffbeb"/>
                            <ellipse cx="43" cy="46" rx="5.2" ry="3.2" fill="#fda4af" opacity="0.8"/>
                            <ellipse cx="85" cy="46" rx="5.2" ry="3.2" fill="#fda4af" opacity="0.8"/>
                            <!-- Mata berkedip -->
                            <g class="cat-eyes">
                                <ellipse cx="49" cy="39" rx="4.4" ry="5.2" fill="#1e293b"/>
                                <circle cx="47.5" cy="37" r="1.6" fill="#ffffff"/>
                                <ellipse cx="79" cy="39" rx="4.4" ry="5.2" fill="#1e293b"/>
                                <circle cx="77.5" cy="37" r="1.6" fill="#ffffff"/>
                            </g>
                            <!-- Hidung & mulut -->
                            <polygon points="61,44 67,44 64,48" fill="#f43f5e"/>
                            <path d="M 64 48 Q 60 52 56 49 M 64 48 Q 68 52 72 49" fill="none" stroke="#92400e" stroke-width="1.8" stroke-linecap="round"/>
                            <!-- Kumis -->
                            <path d="M 35 42 L 22 40 M 35 46 L 21 47 M 93 42 L 106 40 M 93 46 L 107 47" stroke="#92400e" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
                            <!-- Syal biru kecil -->
                            <path d="M 41 60 Q 64 68 87 60" fill="none" stroke="#2563eb" stroke-width="5" stroke-linecap="round"/>
                            <circle cx="64" cy="65" r="3.4" fill="#facc15" stroke="#ca8a04" stroke-width="1"/>
                            <!-- Kaki depan -->
                            <ellipse class="cat-paw-left" cx="44" cy="69" rx="8.5" ry="6.2" fill="#fffbeb" stroke="#d97706" stroke-width="1.5"/>
                            <ellipse class="cat-paw-right" cx="84" cy="69" rx="8.5" ry="6.2" fill="#fffbeb" stroke="#d97706" stroke-width="1.5"/>
                        </svg>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ==============================================================
         KONTEN UTAMA
    ============================================================== -->
    <main class="container py-3">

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
            <?php elseif ($_GET['pesan'] === 'foto_sukses'): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-person-circle fs-5 text-success"></i>
                        <div><strong>Berhasil!</strong> Foto profil Anda telah diperbarui.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'hapus_foto_sukses'): ?>
                <div class="alert alert-info alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-info-circle-fill fs-5"></i>
                        <div><strong>Foto Dihapus!</strong> Foto profil dikembalikan ke avatar inisial default.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'sertif_tambah_sukses'): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-award-fill fs-5 text-success"></i>
                        <div><strong>Berhasil!</strong> Sertifikat baru berhasil disimpan.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'sertif_edit_sukses'): ?>
                <div class="alert alert-info alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-info-circle-fill fs-5"></i>
                        <div><strong>Berhasil!</strong> Data sertifikat berhasil diperbarui.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'sertif_hapus_sukses'): ?>
                <div class="alert alert-warning alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-trash3-fill fs-5"></i>
                        <div><strong>Terhapus!</strong> Sertifikat berhasil dihapus dari sistem.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php elseif ($_GET['pesan'] === 'sertif_error' && !empty($_GET['err'])): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                        <div><?= e($_GET['err']); ?></div>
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

        <!-- Kartu Statistik Interaktif (Compact Horizontal) -->
        <div class="row row-cols-2 row-cols-sm-3 row-cols-lg-5 g-2 mb-3">
            <div class="col">
                <a href="index.php" class="stat-card stat-card-compact h-100" title="Total Dokumen: <?= number_format($stat_total); ?>">
                    <div class="stat-compact-inner">
                        <div class="stat-icon flex-shrink-0" style="background-color: #e0e7ff; color: #4338ca;">
                            <i class="bi bi-folder2-open"></i>
                        </div>
                        <span class="stat-compact-value fw-bold text-dark"><?= number_format($stat_total); ?></span>
                        <span class="stat-compact-label text-muted text-truncate">Total Dokumen</span>
                    </div>
                </a>
            </div>
            <div class="col">
                <a href="index.php?kategori=Materi" class="stat-card stat-card-compact h-100" title="Modul / Materi: <?= number_format($stat_materi); ?>">
                    <div class="stat-compact-inner">
                        <div class="stat-icon flex-shrink-0" style="background-color: #dbeafe; color: #1d4ed8;">
                            <i class="bi bi-book"></i>
                        </div>
                        <span class="stat-compact-value fw-bold text-dark"><?= number_format($stat_materi); ?></span>
                        <span class="stat-compact-label text-muted text-truncate">Modul / Materi</span>
                    </div>
                </a>
            </div>
            <div class="col">
                <a href="index.php?kategori=Tugas" class="stat-card stat-card-compact h-100" title="Tugas Kuliah: <?= number_format($stat_tugas); ?>">
                    <div class="stat-compact-inner">
                        <div class="stat-icon flex-shrink-0" style="background-color: #fef3c7; color: #b45309;">
                            <i class="bi bi-clipboard-check"></i>
                        </div>
                        <span class="stat-compact-value fw-bold text-dark"><?= number_format($stat_tugas); ?></span>
                        <span class="stat-compact-label text-muted text-truncate">Tugas Kuliah</span>
                    </div>
                </a>
            </div>
            <div class="col">
                <a href="index.php?kategori=Jurnal" class="stat-card stat-card-compact h-100" title="Jurnal &amp; Lainnya: <?= number_format($stat_jurnal); ?>">
                    <div class="stat-compact-inner">
                        <div class="stat-icon flex-shrink-0" style="background-color: #f3e8ff; color: #7e22ce;">
                            <i class="bi bi-journal-bookmark"></i>
                        </div>
                        <span class="stat-compact-value fw-bold text-dark"><?= number_format($stat_jurnal); ?></span>
                        <span class="stat-compact-label text-muted text-truncate">Jurnal &amp; Lainnya</span>
                    </div>
                </a>
            </div>
            <div class="col col-12 col-sm-6 col-lg">
                <a href="#section-sertifikat" class="stat-card stat-card-compact h-100" title="Sertifikat: <?= number_format($stat_sertifikat); ?>">
                    <div class="stat-compact-inner">
                        <div class="stat-icon flex-shrink-0" style="background-color: #dcfce7; color: #15803d;">
                            <i class="bi bi-award"></i>
                        </div>
                        <span class="stat-compact-value fw-bold text-dark"><?= number_format($stat_sertifikat); ?></span>
                        <span class="stat-compact-label text-muted text-truncate">Sertifikat</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- Header Konten Utama & Tombol Tambah Arsip Dokumen -->
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
            <div>
                <h4 class="fw-bold mb-0 text-dark d-flex flex-wrap align-items-center gap-2">
                    <i class="bi bi-collection-fill text-primary section-icon-bounce"></i>
                    <span>Daftar Dokumen Perkuliahan</span>
                </h4>
                <p class="text-muted small mb-0">Kelola, cari, dan unduh dokumen materi, tugas, dan referensi perkuliahan.</p>
            </div>
            <div>
                <button type="button" class="btn btn-gradient rounded-3 d-inline-flex align-items-center gap-2 px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambahArsip">
                    <i class="bi bi-cloud-arrow-up-fill fs-5"></i>
                    <span class="fw-semibold">Tambah Arsip Dokumen</span>
                </button>
            </div>
        </div>

        <!-- Bagian Filter Cepat & Tabel Arsip (Full Width) -->
        <div class="w-100">

                <!-- Card Pencarian & Filter Terpadu (Satu Baris) -->
                <div class="card card-custom p-2 px-3 mb-3 filter-search-card">
                    <form method="GET" action="index.php" class="row g-2 align-items-center">
                        <div class="col-12 col-md-5 position-relative search-autocomplete-wrap">
                            <div class="input-group search-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted search-addon">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="text" class="form-control border-start-0 ps-0 search-input-field js-live-search" name="cari" autocomplete="off" placeholder="Cari judul, tugas, materi, matkul..." value="<?= e($keyword); ?>">
                                <?php if (!empty($keyword)): ?>
                                    <a href="index.php?<?= http_build_query(array_merge($_GET, ['cari' => null])) ?>" class="btn btn-outline-secondary border-start-0 text-muted search-clear-btn" title="Hapus teks pencarian">
                                        <i class="bi bi-x-lg"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="search-autocomplete-dropdown d-none" role="listbox" aria-label="Saran pencarian"></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <select class="form-select filter-select" name="semester">
                                <option value="">Semua Semester</option>
                                <?php for ($s = 1; $s <= 8; $s++): ?>
                                    <option value="<?= $s; ?>" <?= ($filter_semester === $s) ? 'selected' : ''; ?>>
                                        Semester <?= $s; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <select class="form-select filter-select" name="kategori">
                                <option value="">Semua Kategori</option>
                                <option value="Materi" <?= ($filter_kategori === 'Materi') ? 'selected' : ''; ?>>Materi</option>
                                <option value="Tugas" <?= ($filter_kategori === 'Tugas') ? 'selected' : ''; ?>>Tugas</option>
                                <option value="Jurnal" <?= ($filter_kategori === 'Jurnal') ? 'selected' : ''; ?>>Jurnal</option>
                                <option value="Lainnya" <?= ($filter_kategori === 'Lainnya') ? 'selected' : ''; ?>>Lainnya</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary w-100 rounded-3 btn-filter-submit text-nowrap">
                                <i class="bi bi-search me-1"></i>Cari &amp; Filter
                            </button>
                            <?php if (!empty($keyword) || $filter_semester !== '' || !empty($filter_kategori)): ?>
                                <a href="index.php" class="btn btn-outline-secondary rounded-3 btn-filter-reset flex-shrink-0" title="Reset Filter">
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
                        <div class="p-2 rounded-3 bg-primary-subtle text-primary section-icon-bounce">
                            <i class="bi bi-mortarboard-fill fs-5"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">
                                Arsip Mata Kuliah Semester 1 s/d 8
                            </h5>
                            <small class="text-muted">Total <strong><?= number_format($total_data); ?></strong> berkas materi, tugas, dan jurnal mata kuliah</small>
                        </div>
                    </div>

                    <!-- Toggle Switcher: Grid Semester (1 - 8) vs Tabel -->
                    <div class="d-flex align-items-center gap-2">
                        <div class="btn-group p-1 rounded-3 border view-toggle-group shadow-sm" role="group" aria-label="Pilihan Tampilan">
                            <button type="button" class="btn btn-sm rounded-2 active" id="btnToggleGrid" onclick="setTampilanView('grid')" title="Model Grid Terstruktur Semester 1 sampai 8">
                                <i class="bi bi-grid-3x3-gap-fill me-2 text-primary"></i>Grid Semester (1 - 8)
                            </button>
                            <button type="button" class="btn btn-sm rounded-2 text-muted" id="btnToggleTable" onclick="setTampilanView('table')" title="Model Tabel Standar">
                                <i class="bi bi-table me-2"></i>Tabel Daftar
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
                            <?= renderCuteEmptyMascot(!empty($keyword) ? 'search' : 'study', 'lg'); ?>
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
                        <!-- Grid 8 Kartu Semester (3 Kolom di Desktop = 3 Baris, 2 di Tablet, 1 di HP) -->
                        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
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
                                        <div class="card-header semester-grid-header d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-bottom">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                <span class="sem-badge-pill text-nowrap">
                                                    <i class="bi bi-mortarboard-fill me-2"></i>Semester <?= $s ?>
                                                </span>
                                                <span class="badge sem-count-pill text-nowrap">
                                                    <?= count($docs_in_sem) ?> Berkas
                                                </span>
                                            </div>
                                            <div class="d-flex align-items-center flex-shrink-0">
                                                <button type="button" class="btn btn-sm btn-outline-secondary sem-header-btn text-nowrap" title="Tambah Mata Kuliah di Semester <?= $s ?>" onclick="bukaModalTambahMatkul(<?= $s ?>)">
                                                    <i class="bi bi-journal-plus me-1"></i>+ Matkul
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Body Berkas Semester -->
                                        <div class="card-body p-3 d-flex flex-column gap-2 semester-grid-body">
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
                                                    $collapse_id = 'matkulDocs_' . $s . '_' . $displayed_matkul_count;
                                                    $auto_expand = (!empty($keyword) || !empty($filter_kategori)) && $count_matkul_docs > 0;
                                            ?>
                                                    <div class="sem-matkul-group rounded-3 border <?= $auto_expand ? 'is-expanded' : ''; ?>">
                                                        <!-- Header Mata Kuliah (Seluruh area baris dapat diklik untuk buka/tutup detail) -->
                                                        <div class="sem-matkul-header sem-matkul-toggle d-flex flex-column gap-2 px-3 py-2"
                                                             role="button"
                                                             tabindex="0"
                                                             data-bs-toggle="collapse"
                                                             data-bs-target="#<?= $collapse_id; ?>"
                                                             aria-expanded="<?= $auto_expand ? 'true' : 'false'; ?>"
                                                             aria-controls="<?= $collapse_id; ?>"
                                                             title="Klik untuk membuka detail <?= e($matkul_nama); ?> (<?= $count_matkul_docs; ?> berkas)">
                                                            <div class="d-flex align-items-start justify-content-between gap-2 w-100">
                                                                <div class="d-flex align-items-start gap-2 min-w-0 flex-grow-1">
                                                                    <i class="bi bi-journal-bookmark-fill text-primary flex-shrink-0 mt-1" style="font-size: 0.92rem;"></i>
                                                                    <span class="sem-matkul-title fw-bold">
                                                                        <?= highlight_search($matkul_nama, $keyword); ?>
                                                                    </span>
                                                                </div>
                                                                <span class="sem-matkul-chevron-wrap flex-shrink-0" aria-hidden="true">
                                                                    <i class="bi bi-chevron-down sem-matkul-chevron"></i>
                                                                </span>
                                                            </div>
                                                            <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                                                                <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                                                                    <span class="badge sem-matkul-pill flex-shrink-0 text-nowrap">
                                                                        <?= $count_matkul_docs; ?> berkas
                                                                    </span>
                                                                    <span class="sem-matkul-hint text-muted text-truncate d-none d-xl-inline">
                                                                        <?= $count_matkul_docs > 0 ? 'Klik lihat' : 'Lihat'; ?>
                                                                    </span>
                                                                </div>
                                                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                                                    <button type="button" class="btn btn-sm sem-btn-quick-upload-label text-nowrap" 
                                                                            title="Tambah Berkas ke <?= e($matkul_nama); ?>" 
                                                                            onclick="event.stopPropagation(); bukaModalSemesterMatkul(<?= $s; ?>, '<?= e(addslashes($matkul_nama)); ?>')">
                                                                        <i class="bi bi-plus-circle me-1"></i>Tambah Berkas
                                                                    </button>
                                                                    <button type="button" class="btn btn-sm sem-btn-del-matkul" 
                                                                            title="Hapus Mata Kuliah <?= e($matkul_nama); ?>" 
                                                                            onclick="event.stopPropagation(); konfirmasiHapusMatkul(<?= (int)$matkul_id; ?>, '<?= e(addslashes($matkul_nama)); ?>', <?= (int)$s; ?>, <?= (int)$count_matkul_docs; ?>)">
                                                                        <i class="bi bi-trash3"></i>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <!-- Body Berkas Mata Kuliah (Tersembunyi sampai Mata Kuliah diklik) -->
                                                        <div id="<?= $collapse_id; ?>" class="collapse <?= $auto_expand ? 'show' : ''; ?>">
                                                            <div class="sem-matkul-body p-2 d-flex flex-column gap-2 border-top border-light-subtle">
                                                                <?php if ($count_matkul_docs > 0): ?>
                                                                    <?php foreach ($docs_for_this_matkul as $doc): ?>
                                                                        <div class="sem-file-card rounded-2 border">
                                                                            <div class="d-flex align-items-start gap-2 mb-2">
                                                                                <div class="flex-shrink-0">
                                                                                    <?= getFileBadge($doc['nama_file']); ?>
                                                                                </div>
                                                                                <div class="flex-grow-1 sem-doc-content">
                                                                                    <a href="unduh.php?id=<?= (int)$doc['id']; ?>" class="sem-doc-title d-block fw-semibold" title="Klik untuk mengunduh: <?= e($doc['judul']); ?>">
                                                                                        <?= highlight_search($doc['judul'], $keyword); ?>
                                                                                    </a>
                                                                                    <div class="small text-muted mt-0.5" style="font-size: 0.72rem;">
                                                                                        <i class="bi bi-clock-history me-1"></i><?= date('d M Y, H:i', strtotime($doc['tanggal_upload'])); ?>
                                                                                    </div>
                                                                                </div>
                                                                            </div>

                                                                            <div class="d-flex align-items-center justify-content-between pt-1.5 border-top border-light-subtle">
                                                                                <div class="flex-shrink-0" style="max-width: 55%; overflow: hidden;">
                                                                                    <?= getCategoryBadge($doc['kategori']); ?>
                                                                                </div>
                                                                                <div class="d-inline-flex gap-2 flex-shrink-0">
                                                                                    <a href="unduh.php?id=<?= (int)$doc['id']; ?>" class="btn-table-action btn-act-download" title="Unduh Berkas">
                                                                                        <i class="bi bi-download"></i>
                                                                                    </a>
                                                                                    <a href="edit.php?id=<?= (int)$doc['id']; ?>" class="btn-table-action btn-act-edit" title="Edit Info / Ganti Berkas">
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
                                                                    <div class="sem-matkul-empty-row d-flex align-items-center justify-content-between gap-2 py-1.5 px-2.5 rounded-2">
                                                                        <span class="small text-muted text-nowrap" style="font-size: 0.75rem;">
                                                                            <i class="bi bi-folder2 me-1 opacity-75"></i>Belum ada berkas
                                                                        </span>
                                                                        <button type="button" class="btn btn-sm btn-outline-primary sem-btn-upload-empty rounded-pill fw-semibold text-nowrap" 
                                                                                onclick="bukaModalSemesterMatkul(<?= $s; ?>, '<?= e(addslashes($matkul_nama)); ?>')">
                                                                            <i class="bi bi-cloud-arrow-up me-1"></i>Unggah Berkas
                                                                        </button>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>

                                            <?php if ($displayed_matkul_count === 0): ?>
                                                <div class="text-center py-3 my-auto sem-empty-state">
                                                    <?= renderCuteEmptyMascot(!empty($keyword) ? 'search' : 'study', 'sm'); ?>
                                                    <p class="text-muted small mb-2"><?= !empty($keyword) ? 'Tidak ada mata kuliah yang cocok' : 'Semester ' . $s . ' masih santai nih! Yuk tambah matkul' ?></p>
                                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 small" onclick="bukaModalTambahMatkul(<?= $s ?>)" style="font-size: 0.78rem;">
                                                        <i class="bi bi-plus-circle me-1"></i>Tambah Mata Kuliah
                                                    </button>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Tombol Tambah Mata Kuliah di Bagian Bawah Semester Card -->
                                            <button type="button" class="btn btn-sm btn-outline-secondary w-100 rounded-3 mt-auto py-2 small sem-btn-add-matkul-bottom" onclick="bukaModalTambahMatkul(<?= $s; ?>)">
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
                                                    <div class="d-inline-flex align-items-center gap-2">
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
                                <?= renderCuteEmptyMascot(!empty($keyword) ? 'search' : 'study', 'lg'); ?>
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

        <!-- ==============================================================
             SECTION SERTIFIKAT SEMESTER 1 S/D 8 (MODEL KARTU SEPERTI ARSIP KULIAH)
        ============================================================== -->
        <section id="section-sertifikat" class="mt-4 pt-3 border-top">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-3 bg-primary-subtle text-primary section-icon-sparkle">
                        <i class="bi bi-award-fill fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark d-flex flex-wrap align-items-center gap-2">
                            <span>Arsip Sertifikat Semester 1 s/d 8</span>
                            <span class="study-cheer-pill"><span class="study-cheer-emoji">🏆</span> Kumpulkan prestasimu!</span>
                        </h5>
                        <small class="text-muted">Total <strong><?= number_format($total_sertif_tampil); ?></strong> sertifikat tersimpan</small>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <a href="sertifikat.php" class="btn btn-sm btn-outline-secondary rounded-3 px-3">
                        <i class="bi bi-arrows-fullscreen me-1"></i>Kelola Penuh
                    </a>
                    <button type="button" class="btn btn-sm btn-primary rounded-3 px-3 fw-semibold" onclick="bukaModalTambahSertifikat(1)">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i>Tambah Sertifikat
                    </button>
                </div>
            </div>

            <!-- 1. Tampilan Grid Semester (1 - 8) untuk Sertifikat -->
            <div id="sertifikatViewGrid">
            <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
                <?php for ($s = 1; $s <= 8; $s++):
                    if ($filter_semester !== '' && (int)$filter_semester !== $s) {
                        continue;
                    }
                    $certs_in_sem = $sertifikat_by_sem[$s] ?? [];
                    $has_certs = !empty($certs_in_sem);
                ?>
                    <div class="col">
                        <div class="card card-custom h-100 semester-grid-card shadow-sm <?= $has_certs ? 'has-docs' : 'is-empty' ?>">
                            <!-- Header Semester Sertifikat -->
                            <div class="card-header semester-grid-header d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2.5 border-bottom">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="sem-badge-pill text-nowrap">
                                        <i class="bi bi-award-fill me-2"></i>Semester <?= $s ?>
                                    </span>
                                    <span class="badge sem-count-pill text-nowrap">
                                        <?= count($certs_in_sem) ?> Sertifikat
                                    </span>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <button type="button" class="btn btn-sm btn-primary sem-header-upload-btn text-nowrap" title="Simpan sertifikat ke Semester <?= $s ?>" onclick="bukaModalTambahSertifikat(<?= $s ?>)">
                                        <i class="bi bi-cloud-arrow-up me-1"></i>Unggah
                                    </button>
                                </div>
                            </div>

                            <!-- Body Daftar Sertifikat Semester (Model Collapsible Seperti Mata Kuliah) -->
                            <div class="card-body p-3 d-flex flex-column gap-2 semester-grid-body">
                                <?php if ($has_certs): ?>
                                    <?php
                                    $certs_by_kat_in_sem = [];
                                    foreach ($certs_in_sem as $cert_item) {
                                        $k_name = $cert_item['kategori'] ?? 'Lainnya';
                                        if (!isset($certs_by_kat_in_sem[$k_name])) {
                                            $certs_by_kat_in_sem[$k_name] = [];
                                        }
                                        $certs_by_kat_in_sem[$k_name][] = $cert_item;
                                    }
                                    $kat_icons_map = [
                                        'Seminar'    => 'bi-mic-fill',
                                        'Pelatihan'  => 'bi-patch-check-fill',
                                        'Lomba'      => 'bi-trophy-fill',
                                        'Magang'     => 'bi-briefcase-fill',
                                        'Organisasi' => 'bi-people-fill',
                                        'Lainnya'    => 'bi-award-fill',
                                    ];
                                    $sertif_kat_idx = 0;
                                    foreach ($certs_by_kat_in_sem as $kat_nama => $kat_certs):
                                        $sertif_kat_idx++;
                                        $sertif_collapse_id = 'sertifKat_' . $s . '_' . $sertif_kat_idx;
                                        $sertif_auto_expand = !empty($keyword);
                                        $kat_icon_cls = $kat_icons_map[$kat_nama] ?? 'bi-award-fill';
                                        $count_kat_certs = count($kat_certs);
                                    ?>
                                        <div class="sem-matkul-group rounded-3 border <?= $sertif_auto_expand ? 'is-expanded' : ''; ?>">
                                            <div class="sem-matkul-header sem-matkul-toggle d-flex flex-column gap-2 px-3 py-2"
                                                 role="button"
                                                 tabindex="0"
                                                 data-bs-toggle="collapse"
                                                 data-bs-target="#<?= $sertif_collapse_id; ?>"
                                                 aria-expanded="<?= $sertif_auto_expand ? 'true' : 'false'; ?>"
                                                 aria-controls="<?= $sertif_collapse_id; ?>"
                                                 title="Klik untuk melihat <?= $count_kat_certs; ?> sertifikat kategori <?= e($kat_nama); ?>">
                                                <div class="d-flex align-items-start justify-content-between gap-2 w-100">
                                                    <div class="d-flex align-items-start gap-2 min-w-0 flex-grow-1">
                                                        <i class="bi <?= $kat_icon_cls; ?> text-primary flex-shrink-0 mt-1" style="font-size: 0.92rem;"></i>
                                                        <span class="sem-matkul-title fw-bold">
                                                            Sertifikat <?= e($kat_nama); ?>
                                                        </span>
                                                    </div>
                                                    <span class="sem-matkul-chevron-wrap flex-shrink-0" aria-hidden="true">
                                                        <i class="bi bi-chevron-down sem-matkul-chevron"></i>
                                                    </span>
                                                </div>
                                                <div class="d-flex align-items-center justify-content-between gap-2 w-100">
                                                    <div class="d-flex align-items-center gap-2 min-w-0">
                                                        <span class="badge sem-matkul-pill flex-shrink-0 text-nowrap">
                                                            <?= $count_kat_certs; ?> sertifikat
                                                        </span>
                                                        <span class="sem-matkul-hint text-muted text-nowrap">Klik untuk lihat</span>
                                                    </div>
                                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                                        <button type="button" class="btn btn-sm sem-btn-quick-upload-label text-nowrap"
                                                                title="Tambah Sertifikat <?= e($kat_nama); ?> di Semester <?= $s; ?>"
                                                                onclick="event.stopPropagation(); bukaModalTambahSertifikat(<?= $s; ?>, '<?= e(addslashes($kat_nama)); ?>')">
                                                            <i class="bi bi-plus-circle me-1"></i>Tambah
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div id="<?= $sertif_collapse_id; ?>" class="collapse <?= $sertif_auto_expand ? 'show' : ''; ?>">
                                                <div class="sem-matkul-body p-2 d-flex flex-column gap-2 border-top border-light-subtle">
                                                    <?php foreach ($kat_certs as $cert):
                                                        $c_ext = strtolower(pathinfo($cert['nama_file'], PATHINFO_EXTENSION));
                                                        $c_is_img = in_array($c_ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                                                        $c_inline_url = 'sertifikat.php?lihat=' . (int)$cert['id'];
                                                        $c_tgl = !empty($cert['tanggal_terbit']) ? date('d M Y', strtotime($cert['tanggal_terbit'])) : date('d M Y', strtotime($cert['created_at']));
                                                    ?>
                                                        <div class="sem-file-card rounded-2 border">
                                                            <div class="d-flex align-items-start gap-2 mb-2">
                                                                <div class="flex-shrink-0">
                                                                    <?= getFileBadge($cert['nama_file']); ?>
                                                                </div>
                                                                <div class="flex-grow-1 sem-doc-content">
                                                                    <a href="javascript:void(0);"
                                                                       class="sem-doc-title d-block fw-semibold"
                                                                       title="Klik untuk melihat sertifikat: <?= e($cert['judul']); ?>"
                                                                       onclick="bukaPreviewSertifikat(<?= (int)$cert['id'] ?>, '<?= e(addslashes($cert['judul'])) ?>', '<?= $c_is_img ? 'image' : 'pdf' ?>', '<?= e($c_inline_url) ?>')">
                                                                        <?= highlight_search($cert['judul'], $keyword); ?>
                                                                    </a>
                                                                    <div class="small text-muted text-truncate" style="font-size: 0.74rem;">
                                                                        <i class="bi bi-building me-1"></i><?= highlight_search($cert['penyelenggara'], $keyword); ?>
                                                                    </div>
                                                                    <div class="small text-muted mt-0.5" style="font-size: 0.71rem;">
                                                                        <i class="bi bi-calendar3 me-1"></i><?= e($c_tgl) ?>
                                                                        <?php if (!empty($cert['nomor_sertifikat'])): ?>
                                                                            &bull; No: <?= e($cert['nomor_sertifikat']) ?>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <div class="d-flex align-items-center justify-content-between pt-1.5 border-top border-light-subtle">
                                                                <button type="button"
                                                                        class="btn btn-xs btn-outline-primary rounded-pill px-2.5 py-0.5 fw-semibold"
                                                                        style="font-size: 0.72rem;"
                                                                        onclick="bukaPreviewSertifikat(<?= (int)$cert['id'] ?>, '<?= e(addslashes($cert['judul'])) ?>', '<?= $c_is_img ? 'image' : 'pdf' ?>', '<?= e($c_inline_url) ?>')">
                                                                    <i class="bi bi-eye me-1"></i>Lihat
                                                                </button>
                                                                <div class="d-inline-flex gap-2 flex-shrink-0">
                                                                    <a href="sertifikat.php?unduh=<?= (int)$cert['id'] ?>" class="btn-table-action btn-act-download" title="Unduh Sertifikat">
                                                                        <i class="bi bi-download"></i>
                                                                    </a>
                                                                    <button type="button"
                                                                            class="btn-table-action btn-act-edit"
                                                                            title="Edit Sertifikat"
                                                                            onclick="bukaModalEditSertifikat(
                                                                                <?= (int)$cert['id'] ?>,
                                                                                '<?= e(addslashes($cert['judul'])) ?>',
                                                                                '<?= e(addslashes($cert['penyelenggara'])) ?>',
                                                                                '<?= e(addslashes($cert['kategori'])) ?>',
                                                                                <?= (int)($cert['semester'] ?? 1) ?>,
                                                                                '<?= e($cert['tanggal_terbit'] ?? '') ?>',
                                                                                '<?= e(addslashes($cert['nomor_sertifikat'] ?? '')) ?>'
                                                                            )">
                                                                        <i class="bi bi-pencil-square"></i>
                                                                    </button>
                                                                    <button type="button"
                                                                            class="btn-table-action btn-act-delete"
                                                                            title="Hapus Sertifikat"
                                                                            onclick="konfirmasiHapusSertifikat(<?= (int)$cert['id'] ?>, '<?= e(addslashes($cert['judul'])) ?>')">
                                                                        <i class="bi bi-trash3"></i>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-3 my-auto sem-empty-state">
                                        <?= renderCuteEmptyMascot(!empty($keyword) ? 'search' : 'trophy', 'sm'); ?>
                                        <p class="text-muted small mb-2"><?= !empty($keyword) ? 'Tidak ada sertifikat yang cocok' : 'Belum ada sertifikat — yuk kumpulkan prestasimu!' ?></p>
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 small" onclick="bukaModalTambahSertifikat(<?= $s ?>)" style="font-size: 0.78rem;">
                                            <i class="bi bi-plus-circle me-1"></i>Simpan Sertifikat
                                        </button>
                                    </div>
                                <?php endif; ?>

                                <button type="button" class="btn btn-sm btn-outline-secondary w-100 rounded-3 mt-auto py-2 small sem-btn-add-matkul-bottom" onclick="bukaModalTambahSertifikat(<?= $s ?>)">
                                    <i class="bi bi-plus-circle me-1"></i>Tambah Sertifikat
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endfor; ?>
            </div>
            </div>

            <!-- 2. Tampilan Model Tabel Daftar untuk Sertifikat (Sama Persis dengan Tabel Arsip Kuliah) -->
            <div id="sertifikatViewTable" class="d-none">
                <div class="card card-custom overflow-hidden mb-4">
                    <div class="d-flex align-items-center justify-content-between px-4 py-3 table-custom-header border-bottom">
                        <div class="fw-bold d-flex align-items-center gap-2 table-title-text text-dark">
                            <i class="bi bi-award-fill text-primary"></i>
                            <span>Daftar Arsip Sertifikat</span>
                        </div>
                        <div class="badge table-count-pill border px-3 py-1.5 rounded-pill small">
                            Total <strong><?= number_format($total_sertif_tampil); ?></strong> Sertifikat
                        </div>
                    </div>

                    <?php if (!empty($all_sertif_tampil)): ?>
                        <div class="table-responsive">
                            <table class="table table-custom align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 55px;" class="text-center">No</th>
                                        <th>Informasi Sertifikat</th>
                                        <th style="width: 140px;" class="text-center">Kategori</th>
                                        <th style="width: 145px;" class="text-center">Semester</th>
                                        <th style="width: 175px;" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $no_s = 1;
                                    foreach ($all_sertif_tampil as $cert):
                                        $c_ext = strtolower(pathinfo($cert['nama_file'], PATHINFO_EXTENSION));
                                        $c_is_img = in_array($c_ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                                        $c_inline_url = 'sertifikat.php?lihat=' . (int)$cert['id'];
                                        $c_tgl = !empty($cert['tanggal_terbit']) ? date('d M Y', strtotime($cert['tanggal_terbit'])) : date('d M Y', strtotime($cert['created_at']));
                                    ?>
                                        <tr>
                                            <td class="text-center">
                                                <span class="row-num-badge"><?= $no_s++; ?></span>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-3">
                                                    <?= getFileBadge($cert['nama_file']); ?>
                                                    <div class="flex-grow-1 min-w-0">
                                                        <a href="javascript:void(0);"
                                                           class="doc-title-link"
                                                           title="Klik untuk melihat sertifikat: <?= e($cert['judul']); ?>"
                                                           onclick="bukaPreviewSertifikat(<?= (int)$cert['id'] ?>, '<?= e(addslashes($cert['judul'])) ?>', '<?= $c_is_img ? 'image' : 'pdf' ?>', '<?= e($c_inline_url) ?>')">
                                                            <?= highlight_search($cert['judul'], $keyword); ?>
                                                        </a>
                                                        <div class="doc-meta-row">
                                                            <span class="doc-matkul-chip">
                                                                <i class="bi bi-building me-1 text-primary"></i><?= highlight_search($cert['penyelenggara'], $keyword); ?>
                                                            </span>
                                                            <span class="doc-date-chip">
                                                                <i class="bi bi-calendar3 me-1"></i><?= e($c_tgl) ?>
                                                            </span>
                                                            <?php if (!empty($cert['nomor_sertifikat'])): ?>
                                                                <span class="doc-date-chip">
                                                                    <i class="bi bi-hash me-1"></i><?= e($cert['nomor_sertifikat']) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge badge-kategori" style="background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe;">
                                                    <i class="bi bi-award"></i><?= e($cert['kategori']) ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge-sem">
                                                    <i class="bi bi-award-fill" style="font-size: 0.72rem;"></i>Semester <?= (int)$cert['semester']; ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <div class="d-inline-flex align-items-center gap-2">
                                                    <button type="button"
                                                            class="btn-table-action btn-act-edit"
                                                            title="Lihat Sertifikat"
                                                            onclick="bukaPreviewSertifikat(<?= (int)$cert['id'] ?>, '<?= e(addslashes($cert['judul'])) ?>', '<?= $c_is_img ? 'image' : 'pdf' ?>', '<?= e($c_inline_url) ?>')">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <a href="sertifikat.php?unduh=<?= (int)$cert['id'] ?>" class="btn-table-action btn-act-download" title="Unduh Sertifikat">
                                                        <i class="bi bi-download"></i>
                                                    </a>
                                                    <button type="button"
                                                            class="btn-table-action btn-act-edit"
                                                            title="Edit Sertifikat"
                                                            onclick="bukaModalEditSertifikat(
                                                                <?= (int)$cert['id'] ?>,
                                                                '<?= e(addslashes($cert['judul'])) ?>',
                                                                '<?= e(addslashes($cert['penyelenggara'])) ?>',
                                                                '<?= e(addslashes($cert['kategori'])) ?>',
                                                                <?= (int)($cert['semester'] ?? 1) ?>,
                                                                '<?= e($cert['tanggal_terbit'] ?? '') ?>',
                                                                '<?= e(addslashes($cert['nomor_sertifikat'] ?? '')) ?>'
                                                            )">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </button>
                                                    <button type="button"
                                                            class="btn-table-action btn-act-delete"
                                                            title="Hapus Sertifikat"
                                                            onclick="konfirmasiHapusSertifikat(<?= (int)$cert['id'] ?>, '<?= e(addslashes($cert['judul'])) ?>')">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-between align-items-center px-4 py-3 table-footer-bar border-top">
                            <div class="small text-muted">
                                Menampilkan <strong>1</strong> &ndash; <strong><?= count($all_sertif_tampil); ?></strong> dari <strong><?= number_format($total_sertif_tampil); ?></strong> sertifikat
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5 px-3 empty-search-state">
                            <?= renderCuteEmptyMascot(!empty($keyword) ? 'search' : 'trophy', 'lg'); ?>
                            <h5 class="fw-bold empty-search-title">Belum Ada Sertifikat Ditemukan</h5>
                            <p class="empty-search-text text-muted small mb-3">
                                <?= !empty($keyword) ? 'Tidak ada sertifikat yang cocok dengan kata kunci pencarian saat ini.' : 'Belum ada sertifikat yang disimpan.' ?>
                            </p>
                            <button type="button" class="btn btn-primary btn-sm rounded-pill px-4" onclick="bukaModalTambahSertifikat(1)">
                                <i class="bi bi-cloud-arrow-up-fill me-1"></i>Simpan Sertifikat Pertama
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- ==============================================================
             SECTION KALENDER BELAJAR OTOMATIS + EMOJI (BAGIAN BAWAH)
        ============================================================== -->
        <section id="section-kalender" class="mt-4 pt-3 border-top">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-3 bg-primary-subtle text-primary section-icon-bounce">
                        <i class="bi bi-calendar-heart-fill fs-5"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark d-flex flex-wrap align-items-center gap-2">
                            <span>Kalender</span>
                        </h5>
                        <small class="text-muted" id="calLiveDateSub">Memuat tanggal hari ini...</small>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <span class="badge cal-clock-badge px-3 py-2 rounded-pill" id="calLiveClock">⏰ --:--:--</span>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <!-- Grid Kalender Bulanan -->
                <div class="col-lg-8">
                    <div class="card card-custom cal-card p-3 p-md-4 h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h6 class="fw-bold mb-0 d-flex align-items-center gap-2" id="calMonthTitle">
                                <span>🗓️</span><span>Memuat Bulan...</span>
                            </h6>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5" id="calBtnPrev" title="Bulan Sebelumnya">
                                    <i class="bi bi-chevron-left"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" id="calBtnToday" title="Kembali ke Hari Ini">
                                    🌟 Hari Ini
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5" id="calBtnNext" title="Bulan Berikutnya">
                                    <i class="bi bi-chevron-right"></i>
                                </button>
                            </div>
                        </div>

                        <div class="cal-weekdays-grid mb-2">
                            <div class="cal-weekday cal-weekend">Min ☀️</div>
                            <div class="cal-weekday">Sen 💪</div>
                            <div class="cal-weekday">Sel 📚</div>
                            <div class="cal-weekday">Rab 🚀</div>
                            <div class="cal-weekday">Kam ✨</div>
                            <div class="cal-weekday">Jum 🎉</div>
                            <div class="cal-weekday cal-weekend">Sab 🌈</div>
                        </div>

                        <div class="cal-days-grid" id="calDaysGrid"></div>
                    </div>
                </div>

                <!-- Panel Info Tanggal Terpilih & Penyemangat -->
                <div class="col-lg-4">
                    <div class="card card-custom cal-card cal-side-card p-3 p-md-4 h-100 d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="badge sem-count-pill" id="calSelectedBadge">📌 Detail Tanggal</span>
                            <span class="fs-4 study-cheer-emoji" id="calSelectedEmoji">😺</span>
                        </div>

                        <h5 class="fw-bold mb-1" id="calSelectedDateTitle">-</h5>
                        <p class="small text-muted mb-3" id="calSelectedQuote">Klik tanggal pada kalender untuk melihat aktivitas & semangat harian.</p>

                        <div class="cal-activity-box rounded-3 p-3 mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="small fw-semibold">📄 Dokumen Diunggah</span>
                                <span class="badge sem-matkul-pill" id="calActivityDocs">0 berkas</span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="small fw-semibold">🏆 Sertifikat</span>
                                <span class="badge sem-matkul-pill" id="calActivityCerts">0 sertifikat</span>
                            </div>
                        </div>

                        <div class="cal-motivation-box rounded-3 p-3 mb-3">
                            <div class="small fw-bold mb-1 d-flex align-items-center gap-1" id="calMotivationHeading">
                                <span>💡</span><span>Motivasi Hari Ini</span>
                            </div>
                            <p class="small mb-0 fst-italic" id="calDailyMotivationText" style="line-height: 1.45;">
                                "Langkah kecil hari ini membawa hasil besar di masa depan."
                            </p>
                        </div>

                        <!-- Catatan / Acara Tanggal Terpilih -->
                        <div class="cal-notes-box rounded-3 p-3 mb-3">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <span class="small fw-bold d-flex align-items-center gap-1">
                                    <span>📝</span><span>Catatan / Acara</span>
                                </span>
                                <span class="badge sem-matkul-pill" id="calNotesCountBadge">0 acara</span>
                            </div>

                            <div class="d-flex flex-column gap-1.5 mb-2" id="calDateNotesList"></div>

                            <form id="calNoteForm" class="d-flex flex-column gap-2 mt-2 pt-2 border-top">
                                <input type="hidden" id="calNoteDateInput" name="tanggal" value="">
                                <input type="text" class="form-control form-control-sm" id="calNoteTitleInput" name="judul_acara" maxlength="100" placeholder="Tulis nama acara (mis: UAS Basis Data)..." required>
                                <div class="d-flex gap-2">
                                    <input type="text" class="form-control form-control-sm" id="calNoteDetailInput" name="catatan" placeholder="Catatan tambahan (opsional)">
                                    <button type="submit" class="btn btn-sm btn-primary rounded-3 px-3 fw-semibold text-nowrap" id="calNoteSaveBtn">
                                        <i class="bi bi-plus-circle me-1"></i>Simpan
                                    </button>
                                </div>
                            </form>
                        </div>

                        <div class="mt-auto p-3 rounded-3 cal-usage-card small">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <span class="fw-bold d-flex align-items-center gap-1">
                                    <span>📊</span><span>Lama Membuka Web</span>
                                </span>
                                <span class="badge sem-matkul-pill" id="usageTodayBadge">⏱️ 0d</span>
                            </div>
                            <div class="usage-chart-grid" id="usageBarChart" aria-label="Grafik durasi membuka web 7 hari terakhir"></div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top text-muted" style="font-size: 0.72rem;">
                                <span id="usageSessionText">Sesi ini: 0d</span>
                                <span id="usageWeekText">7 hari: 0d</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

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
                        <button type="submit" class="btn btn-gradient rounded-pill px-4 d-inline-flex align-items-center gap-2">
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

    <!-- Hidden Form untuk Menghapus Mata Kuliah -->
    <form id="formHapusMatkul" method="POST" action="index.php" style="display: none;">
        <input type="hidden" name="action" value="hapus_matkul">
        <input type="hidden" name="id_matkul" id="inputHapusMatkulId" value="">
        <input type="hidden" name="nama_matkul_hapus" id="inputHapusMatkulNama" value="">
        <input type="hidden" name="semester_matkul_hapus" id="inputHapusMatkulSemester" value="">
    </form>

    <!-- ==============================================================
         MODAL DETAIL INFORMASI AKUN & FOTO PROFIL PENGGUNA
    ============================================================== -->
    <div class="modal fade" id="modalInfoUser" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header border-bottom py-3 px-4">
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 fs-6">
                        <i class="bi bi-person-badge text-primary"></i>
                        <span>Profil & Foto Akun</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center p-4">
                    <div class="profile-avatar-wrap mb-3">
                        <div class="profile-avatar-circle">
                            <img id="previewFotoProfilImg"
                                 src="<?= $foto_profil_url !== '' ? e($foto_profil_url) : '' ?>"
                                 alt="Foto Profil"
                                 class="user-avatar-img <?= $foto_profil_url !== '' ? '' : 'd-none' ?>">
                            <span id="previewFotoProfilInitial" class="<?= $foto_profil_url !== '' ? 'd-none' : '' ?>">
                                <?= strtoupper(substr($user_sekarang['nama_lengkap'], 0, 1)) ?>
                            </span>
                        </div>
                        <label for="inputFotoProfil" class="profile-avatar-edit-badge" title="Pilih foto profil baru">
                            <i class="bi bi-camera-fill"></i>
                        </label>
                    </div>

                    <h5 class="fw-bold mb-1"><?= e($user_sekarang['nama_lengkap']) ?></h5>
                    <p class="text-muted small mb-2">@<?= e($user_sekarang['username']) ?></p>
                    <span class="badge <?= $user_sekarang['role'] === 'admin' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?> rounded-pill px-3 py-1 mb-3 text-capitalize">
                        Peran: <?= e($user_sekarang['role']) ?>
                    </span>

                    <!-- Form Unggah / Ganti Foto Profil -->
                    <form action="index.php" method="POST" enctype="multipart/form-data" class="text-start border rounded-3 p-3 mb-3">
                        <input type="hidden" name="action" value="update_foto_profil">
                        <label for="inputFotoProfil" class="form-label fw-semibold small mb-1.5">
                            <i class="bi bi-image me-1 text-primary"></i>Ganti Foto Profil
                        </label>
                        <input type="file" class="form-control form-control-sm mb-2" id="inputFotoProfil" name="foto_profil" accept=".jpg,.jpeg,.png,.webp,.gif" required>
                        <div class="form-text small text-muted mb-2.5" style="font-size: 0.72rem;">
                            Format: JPG, JPEG, PNG, WEBP, GIF (Maks. 3 MB)
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold flex-grow-1">
                                <i class="bi bi-check2-circle me-1"></i>Simpan Foto Profil
                            </button>
                            <?php if ($foto_profil_url !== ''): ?>
                                <button type="submit" form="formHapusFotoProfil" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="return confirm('Hapus foto profil saat ini dan kembali ke inisial default?')">
                                    <i class="bi bi-trash3 me-1"></i>Hapus
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>

                    <?php if ($foto_profil_url !== ''): ?>
                        <form id="formHapusFotoProfil" action="index.php" method="POST" style="display: none;">
                            <input type="hidden" name="action" value="hapus_foto_profil">
                        </form>
                    <?php endif; ?>

                    <div class="d-flex justify-content-between small text-muted mb-2">
                        <span>Status Sesi:</span>
                        <span class="text-success fw-bold"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i>Aktif</span>
                    </div>
                    <div class="d-flex justify-content-between small text-muted mb-3">
                        <span>Akses Dokumen:</span>
                        <span class="fw-semibold">Penuh (Semester 1 - 8)</span>
                    </div>
                    <button type="button" class="btn btn-light w-100 rounded-pill small" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ==============================================================
         MODAL TAMBAH, EDIT & PREVIEW SERTIFIKAT
    ============================================================== -->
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
                    <input type="hidden" name="redirect_to" value="index">
                    <div class="modal-body px-4 py-3">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama / Judul Sertifikat <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="judul" required placeholder="Contoh: Sertifikat Juara 1 UI/UX Design">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Penyelenggara / Penerbit <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="penyelenggara" required placeholder="Contoh: Dicoding Indonesia / BEM Fakultas">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                                <select class="form-select" name="semester" id="tambahSertifikatSemester" required>
                                    <?php for ($sem_opt = 1; $sem_opt <= 8; $sem_opt++): ?>
                                        <option value="<?= $sem_opt ?>">Semester <?= $sem_opt ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Kategori <span class="text-danger">*</span></label>
                                <select class="form-select" name="kategori" id="tambahSertifikatKategori" required>
                                    <?php foreach ($sertifikat_kategori_list as $kat): ?>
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
                    <input type="hidden" name="redirect_to" value="index">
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
                                    <?php foreach ($sertifikat_kategori_list as $kat): ?>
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

    <form id="formHapusSertifikat" action="sertifikat.php" method="POST" style="display: none;">
        <input type="hidden" name="action" value="hapus_sertifikat">
        <input type="hidden" name="redirect_to" value="index">
        <input type="hidden" name="id_sertifikat" id="inputHapusSertifikatId">
    </form>

    <!-- Footer -->
    <footer class="container py-4 mt-5 text-center text-muted small border-top">
        <p class="mb-0">
            <strong>ArsipKuliahKu</strong> &bull; Sistem Pengarsipan Perkuliahan Modern &copy; <?= date('Y') ?> &bull; Dikelola via MySQL & Bootstrap 5
        </p>
    </footer>

    <!-- Bootstrap 5.3 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Data Mata Kuliah & Aktivitas Kalender -->
    <script>
        window.MATKUL_BY_SEMESTER = <?= json_encode($all_matkul_by_sem); ?>;
        window.CALENDAR_ACTIVITY = <?= json_encode($calendar_activity); ?>;
        window.CALENDAR_NOTES = <?= json_encode($calendar_notes); ?>;
    </script>

    <!-- Script Tema Gelap / Terang -->
    <script src="theme.js?v=<?= filemtime(__DIR__ . '/theme.js'); ?>"></script>

    <script>
        function bukaModalTambahSertifikat(semester, kategori) {
            const modalEl = document.getElementById('modalTambahSertifikat');
            const selSem = document.getElementById('tambahSertifikatSemester');
            const selKat = document.getElementById('tambahSertifikatKategori');
            if (selSem && semester) {
                selSem.value = semester;
            }
            if (selKat && kategori) {
                selKat.value = kategori;
            }
            if (modalEl) {
                const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                modal.show();
            }
        }

        function bukaPreviewSertifikat(id, judul, tipe, urlInline) {
            const titleEl = document.getElementById('previewSertifikatTitle');
            const bodyEl = document.getElementById('previewSertifikatBody');
            const dlBtn = document.getElementById('previewSertifikatDownloadBtn');

            if (titleEl) titleEl.textContent = judul;
            if (dlBtn) dlBtn.href = 'sertifikat.php?unduh=' + id;

            if (bodyEl) {
                bodyEl.innerHTML = '';
                if (tipe === 'image') {
                    const img = document.createElement('img');
                    img.src = urlInline;
                    img.alt = judul;
                    img.className = 'img-fluid rounded-3 shadow-sm';
                    img.style.maxHeight = '70vh';
                    bodyEl.appendChild(img);
                } else {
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

    <?php if (!empty($pesan_error) && !empty($modal_error_target)): ?>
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
