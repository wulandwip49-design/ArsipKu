/**
 * ==============================================================
 * File: theme.js
 * Logika Pengatur Tema Gelap & Terang (Dark / Light Mode)
 * ArsipKuliahKu - Mendukung LocalStorage & Sinkronisasi Realtime
 * ==============================================================
 */

(function () {
    'use strict';

    const STORAGE_KEY = 'arsipkuliah_theme';

    /**
     * Dapatkan tema aktif yang tersimpan atau preferensi sistem
     */
    function getPreferredTheme() {
        const storedTheme = localStorage.getItem(STORAGE_KEY);
        if (storedTheme) {
            return storedTheme;
        }
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    /**
     * Terapkan tema ke elemen <html> dan perbarui status tombol
     */
    function applyTheme(theme, withTransition = false) {
        const root = document.documentElement;

        if (withTransition) {
            root.classList.add('theme-transition');
        }

        root.setAttribute('data-bs-theme', theme);
        updateToggleButtons(theme);

        if (withTransition) {
            setTimeout(function () {
                root.classList.remove('theme-transition');
            }, 300);
        }
    }

    /**
     * Perbarui title/tooltip dan aksesibilitas tombol pengalih tema
     */
    function updateToggleButtons(theme) {
        const toggleButtons = document.querySelectorAll('.btn-theme-toggle, #themeToggleBtn');
        const isDark = theme === 'dark';
        const label = isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap';

        toggleButtons.forEach(function (btn) {
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
        });
    }

    /**
     * Alihkan antara tema terang dan gelap
     */
    function toggleTheme() {
        const currentTheme = document.documentElement.getAttribute('data-bs-theme') || getPreferredTheme();
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

        localStorage.setItem(STORAGE_KEY, newTheme);
        applyTheme(newTheme, true);
    }

    // Eksekusi inisialisasi tema segera saat script dimuat
    const initialTheme = getPreferredTheme();
    applyTheme(initialTheme, false);

    // Pasang event listener setelah DOM siap
    document.addEventListener('DOMContentLoaded', function () {
        updateToggleButtons(document.documentElement.getAttribute('data-bs-theme') || initialTheme);

        document.querySelectorAll('.btn-theme-toggle, #themeToggleBtn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                toggleTheme();
            });
        });

        // Pintasan keyboard: Tekan '/' atau 'Ctrl+K' / 'Cmd+K' untuk langsung fokus ke input pencarian
        document.addEventListener('keydown', function (e) {
            const activeTag = document.activeElement ? document.activeElement.tagName : '';
            if ((e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(activeTag)) || 
                ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) {
                e.preventDefault();
                const searchInput = document.querySelector('.search-input-field, .hero-search-input');
                if (searchInput) {
                    searchInput.focus();
                    searchInput.select();
                }
            }
        });

        // Tangani tombol Escape untuk membersihkan input pencarian
        document.querySelectorAll('.hero-search-input, .search-input-field').forEach(function(input) {
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    if (this.value) {
                        this.value = '';
                    } else {
                        this.blur();
                    }
                }
            });
        });

        // Pulihkan preferensi tampilan (Grid Semester 1-8 atau Tabel)
        const savedView = localStorage.getItem('arsipkuliah_view') || 'grid';
        if (typeof window.setTampilanView === 'function') {
            window.setTampilanView(savedView);
        }
        // Inisialisasi datalist mata kuliah
        if (typeof window.updateMatkulDatalist === 'function') {
            window.updateMatkulDatalist();
        }

        // Reset title modal upload saat ditutup
        const modalTambahArsip = document.getElementById('modalTambahArsip');
        if (modalTambahArsip) {
            modalTambahArsip.addEventListener('hidden.bs.modal', function () {
                const titleEl = document.getElementById('modalTambahArsipTitleText');
                if (titleEl) {
                    titleEl.textContent = 'Tambah Arsip Dokumen';
                }
            });
        }
    });

    // Fungsi Global untuk Mengatur Mode Tampilan (Grid Semester 1-8 vs Tabel)
    window.setTampilanView = function (view) {
        const gridEl = document.getElementById('viewContainerGrid');
        const tableEl = document.getElementById('viewContainerTable');
        const btnGrid = document.getElementById('btnToggleGrid');
        const btnTable = document.getElementById('btnToggleTable');

        if (!gridEl || !tableEl) return;

        if (view === 'table') {
            gridEl.classList.add('d-none');
            tableEl.classList.remove('d-none');
            if (btnGrid) {
                btnGrid.classList.remove('active');
                btnGrid.classList.add('text-muted');
            }
            if (btnTable) {
                btnTable.classList.add('active');
                btnTable.classList.remove('text-muted');
            }
            localStorage.setItem('arsipkuliah_view', 'table');
        } else {
            gridEl.classList.remove('d-none');
            tableEl.classList.add('d-none');
            if (btnGrid) {
                btnGrid.classList.add('active');
                btnGrid.classList.remove('text-muted');
            }
            if (btnTable) {
                btnTable.classList.remove('active');
                btnTable.classList.add('text-muted');
            }
            localStorage.setItem('arsipkuliah_view', 'grid');
        }
    };

    // Fungsi Global untuk Mengisi Datalist Mata Kuliah Berdasarkan Semester Terpilih
    window.updateMatkulDatalist = function () {
        const modalEl = document.getElementById('modalTambahArsip');
        if (!modalEl) return;
        const selectSem = modalEl.querySelector('select[name="semester"]');
        const datalist = document.getElementById('listMataKuliah');
        if (!selectSem || !datalist || !window.MATKUL_BY_SEMESTER) return;

        const sem = selectSem.value;
        const matkuls = window.MATKUL_BY_SEMESTER[sem] || {};

        datalist.innerHTML = '';
        Object.keys(matkuls).forEach(function (nama) {
            const opt = document.createElement('option');
            opt.value = nama;
            datalist.appendChild(opt);
        });
    };

    // Fungsi Global untuk Membuka Modal Tambah Dokumen dengan Semester Terpilih
    window.bukaModalSemester = function (sem) {
        const modalEl = document.getElementById('modalTambahArsip');
        if (!modalEl) return;
        const selectSem = modalEl.querySelector('select[name="semester"]');
        const inputMatkul = modalEl.querySelector('input[name="mata_kuliah"]');
        const titleEl = document.getElementById('modalTambahArsipTitleText');

        if (selectSem && sem) {
            selectSem.value = sem;
        }
        if (typeof window.updateMatkulDatalist === 'function') {
            window.updateMatkulDatalist();
        }
        if (inputMatkul) {
            inputMatkul.value = '';
        }
        if (titleEl) {
            titleEl.textContent = sem ? 'Tambah Arsip Dokumen (Semester ' + sem + ')' : 'Tambah Arsip Dokumen';
        }
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();

        setTimeout(() => {
            if (inputMatkul) inputMatkul.focus();
        }, 350);
    };

    // Fungsi Global untuk Membuka Modal Tambah Dokumen Langsung ke Mata Kuliah Spesifik
    window.bukaModalSemesterMatkul = function (sem, matkul) {
        const modalEl = document.getElementById('modalTambahArsip');
        if (!modalEl) return;
        const selectSem = modalEl.querySelector('select[name="semester"]');
        const inputMatkul = modalEl.querySelector('input[name="mata_kuliah"]');
        const titleEl = document.getElementById('modalTambahArsipTitleText');

        if (selectSem && sem) {
            selectSem.value = sem;
        }
        if (typeof window.updateMatkulDatalist === 'function') {
            window.updateMatkulDatalist();
        }
        if (inputMatkul && matkul) {
            inputMatkul.value = matkul;
        }
        if (titleEl) {
            titleEl.textContent = 'Unggah Berkas: ' + matkul + ' (Semester ' + sem + ')';
        }
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();

        setTimeout(() => {
            const inputJudul = modalEl.querySelector('input[name="judul"]');
            if (inputJudul) inputJudul.focus();
        }, 350);
    };

    // Fungsi Global untuk Membuka Modal Tambah Mata Kuliah Baru
    window.bukaModalTambahMatkul = function (sem) {
        const modalEl = document.getElementById('modalTambahMatkul');
        if (!modalEl) return;
        const selectSem = modalEl.querySelector('select[name="semester_matkul"]');
        if (selectSem && sem) {
            selectSem.value = sem;
        }
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();

        setTimeout(() => {
            const inputNama = modalEl.querySelector('input[name="nama_matkul"]');
            if (inputNama) inputNama.focus();
        }, 350);
    };

    // Fungsi Global untuk Konfirmasi Hapus Mata Kuliah Kosong
    window.konfirmasiHapusMatkul = function (id, nama) {
        if (confirm('Apakah Anda yakin ingin menghapus mata kuliah "' + nama + '" dari semester ini?')) {
            const form = document.getElementById('formHapusMatkul');
            const inputId = document.getElementById('inputHapusMatkulId');
            if (form && inputId) {
                inputId.value = id;
                form.submit();
            }
        }
    };

    // Deteksi perubahan preferensi tema sistem OS secara otomatis jika pengguna belum memilih manual
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
        if (!localStorage.getItem(STORAGE_KEY)) {
            applyTheme(e.matches ? 'dark' : 'light', true);
        }
    });

    // Expose ke global window untuk debugging atau pemanggilan manual jika dibutuhkan
    window.ArsipTheme = {
        getTheme: function () {
            return document.documentElement.getAttribute('data-bs-theme') || getPreferredTheme();
        },
        setTheme: function (theme) {
            localStorage.setItem(STORAGE_KEY, theme);
            applyTheme(theme, true);
        },
        toggleTheme: toggleTheme
    };
})();
