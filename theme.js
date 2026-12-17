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
        const toggleButtons = document.querySelectorAll('.btn-theme-toggle, .js-theme-toggle, #themeToggleBtn');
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

        document.querySelectorAll('.btn-theme-toggle, .js-theme-toggle, #themeToggleBtn').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                toggleTheme();
            });
        });

        // Preview langsung foto profil sebelum disimpan
        const inputFotoProfil = document.getElementById('inputFotoProfil');
        if (inputFotoProfil) {
            inputFotoProfil.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) return;
                const previewImg = document.getElementById('previewFotoProfilImg');
                const previewInitial = document.getElementById('previewFotoProfilInitial');
                const reader = new FileReader();
                reader.onload = function (ev) {
                    if (previewImg) {
                        previewImg.src = ev.target.result;
                        previewImg.classList.remove('d-none');
                    }
                    if (previewInitial) {
                        previewInitial.classList.add('d-none');
                    }
                };
                reader.readAsDataURL(file);
            });
        }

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
                    const wrap = this.closest('.search-autocomplete-wrap');
                    const dd = wrap ? wrap.querySelector('.search-autocomplete-dropdown') : null;
                    if (dd && !dd.classList.contains('d-none')) {
                        dd.classList.add('d-none');
                        return;
                    }
                    if (this.value) {
                        this.value = '';
                    } else {
                        this.blur();
                    }
                }
            });
        });

        // Live Search Autocomplete untuk semua input .js-live-search
        initLiveSearchAutocomplete();

        // Kalender Belajar Otomatis (Berganti hari otomatis + emoji)
        initStudyCalendar();

        // Grafik Lama Membuka Web (7 Hari Terakhir, Realtime)
        initWebUsageChart();

        // Sapaan Waktu Otomatis di Hero (Pagi / Siang / Sore / Malam)
        initHeroTimeGreeting();

        // Seluruh area/baris mata kuliah & sertifikat dapat diklik/Enter untuk buka detail
        initClickableMatkulRows();

        // Interaksi animasi kucing lucu di Hero Section
        const heroCat = document.getElementById('heroCuteCat');
        const heroCatBubble = document.getElementById('heroCatBubble');
        if (heroCat && heroCatBubble) {
            const catQuotes = [
                'Meow! Cari apa? 🐾',
                'Semangat kuliahnya! 💙',
                'Purr~ Jangan lupa tugas 📚',
                'Ada sertifikat baru? 🏆',
                'Meow~ Aku jagain arsipmu ✨'
            ];
            let quoteIdx = 0;
            let bubbleTimer = null;

            function triggerCatReaction() {
                quoteIdx = (quoteIdx + 1) % catQuotes.length;
                heroCatBubble.textContent = catQuotes[quoteIdx];
                heroCat.classList.remove('is-excited');
                void heroCat.offsetWidth;
                heroCat.classList.add('is-excited', 'show-bubble');
                clearTimeout(bubbleTimer);
                bubbleTimer = setTimeout(function () {
                    heroCat.classList.remove('show-bubble');
                }, 2600);
            }

            heroCat.addEventListener('click', triggerCatReaction);
            heroCat.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    triggerCatReaction();
                }
            });
        }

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
        const sertifGridEl = document.getElementById('sertifikatViewGrid');
        const sertifTableEl = document.getElementById('sertifikatViewTable');
        const btnGrid = document.getElementById('btnToggleGrid');
        const btnTable = document.getElementById('btnToggleTable');

        if (!gridEl || !tableEl) return;

        if (view === 'table') {
            gridEl.classList.add('d-none');
            tableEl.classList.remove('d-none');
            if (sertifGridEl) sertifGridEl.classList.add('d-none');
            if (sertifTableEl) sertifTableEl.classList.remove('d-none');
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
            if (sertifGridEl) sertifGridEl.classList.remove('d-none');
            if (sertifTableEl) sertifTableEl.classList.add('d-none');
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

    // Fungsi Global untuk Konfirmasi Hapus Mata Kuliah
    window.konfirmasiHapusMatkul = function (id, nama, semester, jumlahDocs) {
        const docsCount = Number(jumlahDocs || 0);
        const msg = docsCount > 0
            ? 'Mata kuliah "' + nama + '" masih memiliki ' + docsCount + ' berkas dokumen.\n\nApakah Anda yakin ingin menghapus mata kuliah ini beserta seluruh berkas di dalamnya secara permanen?'
            : 'Apakah Anda yakin ingin menghapus mata kuliah "' + nama + '" dari semester ini?';
        if (confirm(msg)) {
            const form = document.getElementById('formHapusMatkul');
            const inputId = document.getElementById('inputHapusMatkulId');
            const inputNama = document.getElementById('inputHapusMatkulNama');
            const inputSem = document.getElementById('inputHapusMatkulSemester');
            if (form && inputId) {
                inputId.value = id || 0;
                if (inputNama) inputNama.value = nama || '';
                if (inputSem) inputSem.value = semester || 0;
                form.submit();
            }
        }
    };

    // Fungsi Inisialisasi Live Search Autocomplete
    function initLiveSearchAutocomplete() {
        const inputs = document.querySelectorAll('.js-live-search');
        if (!inputs.length) return;

        function createHighlightedText(text, query) {
            const frag = document.createDocumentFragment();
            const str = String(text || '');
            const q = String(query || '').trim();
            if (!q) {
                frag.appendChild(document.createTextNode(str));
                return frag;
            }
            const lowerStr = str.toLowerCase();
            const lowerQ = q.toLowerCase();
            let pos = 0;
            let idx = lowerStr.indexOf(lowerQ, pos);
            while (idx !== -1) {
                if (idx > pos) {
                    frag.appendChild(document.createTextNode(str.slice(pos, idx)));
                }
                const mark = document.createElement('mark');
                mark.className = 'search-highlight';
                mark.textContent = str.slice(idx, idx + q.length);
                frag.appendChild(mark);
                pos = idx + q.length;
                idx = lowerStr.indexOf(lowerQ, pos);
            }
            if (pos < str.length) {
                frag.appendChild(document.createTextNode(str.slice(pos)));
            }
            return frag;
        }

        function buildItem(iconClass, title, subtitle, badgeText, href, query) {
            const a = document.createElement('a');
            a.className = 'search-ac-item';
            a.href = href;

            const left = document.createElement('div');
            left.className = 'd-flex align-items-center gap-2 min-w-0 flex-grow-1';

            const iconBox = document.createElement('span');
            iconBox.className = 'search-ac-icon';
            const icon = document.createElement('i');
            icon.className = 'bi ' + iconClass;
            iconBox.appendChild(icon);

            const textWrap = document.createElement('div');
            textWrap.className = 'min-w-0 flex-grow-1';

            const titleEl = document.createElement('div');
            titleEl.className = 'search-ac-title text-truncate';
            titleEl.appendChild(createHighlightedText(title, query));

            const subEl = document.createElement('div');
            subEl.className = 'search-ac-sub text-truncate';
            subEl.textContent = subtitle;

            textWrap.appendChild(titleEl);
            textWrap.appendChild(subEl);
            left.appendChild(iconBox);
            left.appendChild(textWrap);
            a.appendChild(left);

            if (badgeText) {
                const badge = document.createElement('span');
                badge.className = 'search-ac-badge';
                badge.textContent = badgeText;
                a.appendChild(badge);
            }
            return a;
        }

        function renderDropdown(dropdown, data) {
            dropdown.innerHTML = '';
            const q = data.query || '';
            let totalRendered = 0;

            function addSection(title) {
                const sec = document.createElement('div');
                sec.className = 'search-ac-section-title';
                sec.textContent = title;
                dropdown.appendChild(sec);
            }

            if (Array.isArray(data.categories) && data.categories.length > 0) {
                addSection(q ? 'Filter Kategori' : 'Akses Cepat Kategori');
                data.categories.forEach(function (cat) {
                    const icon = cat.label === 'Sertifikat' ? 'bi-award-fill' : 'bi-funnel-fill';
                    dropdown.appendChild(
                        buildItem(
                            icon,
                            'Kategori: ' + cat.label,
                            'Tampilkan semua berkas ' + cat.label.toLowerCase(),
                            cat.count + ' berkas',
                            cat.url,
                            q
                        )
                    );
                    totalRendered++;
                });
            }

            if (Array.isArray(data.documents) && data.documents.length > 0) {
                addSection(q ? 'Dokumen Perkuliahan' : 'Dokumen Terbaru');
                data.documents.forEach(function (doc) {
                    dropdown.appendChild(
                        buildItem(
                            'bi-file-earmark-text-fill',
                            doc.judul,
                            doc.mata_kuliah + ' • Semester ' + doc.semester,
                            doc.kategori,
                            doc.url,
                            q
                        )
                    );
                    totalRendered++;
                });
            }

            if (Array.isArray(data.matkuls) && data.matkuls.length > 0) {
                addSection('Mata Kuliah');
                data.matkuls.forEach(function (mk) {
                    dropdown.appendChild(
                        buildItem(
                            'bi-journal-bookmark-fill',
                            mk.nama,
                            'Mata Kuliah • Semester ' + mk.semester,
                            'Sem ' + mk.semester,
                            mk.url,
                            q
                        )
                    );
                    totalRendered++;
                });
            }

            if (Array.isArray(data.certificates) && data.certificates.length > 0) {
                addSection('Sertifikat');
                data.certificates.forEach(function (sf) {
                    dropdown.appendChild(
                        buildItem(
                            'bi-award-fill',
                            sf.judul,
                            sf.penyelenggara + ' • Semester ' + sf.semester,
                            sf.kategori,
                            sf.url,
                            q
                        )
                    );
                    totalRendered++;
                });
            }

            if (totalRendered === 0) {
                const empty = document.createElement('div');
                empty.className = 'search-ac-empty';
                empty.textContent = 'Tidak ada saran yang cocok untuk "' + q + '". Tekan Enter untuk mencari.';
                dropdown.appendChild(empty);
            }

            dropdown.classList.remove('d-none');
        }

        inputs.forEach(function (input) {
            const wrap = input.closest('.search-autocomplete-wrap');
            const dropdown = wrap ? wrap.querySelector('.search-autocomplete-dropdown') : null;
            if (!dropdown) return;

            let debounceTimer = null;
            let activeIndex = -1;
            let lastController = null;

            function fetchSuggestions(query) {
                if (lastController) {
                    lastController.abort();
                }
                lastController = new AbortController();
                fetch('index.php?ajax_cari=' + encodeURIComponent(query), { signal: lastController.signal })
                    .then(function (res) {
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        return res.json();
                    })
                    .then(function (data) {
                        activeIndex = -1;
                        renderDropdown(dropdown, data);
                    })
                    .catch(function (err) {
                        if (err.name !== 'AbortError') {
                            dropdown.classList.add('d-none');
                        }
                    });
            }

            input.addEventListener('focus', function () {
                fetchSuggestions(this.value.trim());
            });

            input.addEventListener('input', function () {
                const val = this.value.trim();
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function () {
                    fetchSuggestions(val);
                }, 140);
            });

            input.addEventListener('keydown', function (e) {
                if (dropdown.classList.contains('d-none')) return;
                const items = dropdown.querySelectorAll('.search-ac-item');
                if (!items.length) return;

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    activeIndex = (activeIndex + 1) % items.length;
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    activeIndex = (activeIndex - 1 + items.length) % items.length;
                } else if (e.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
                    e.preventDefault();
                    window.location.href = items[activeIndex].href;
                    return;
                } else {
                    return;
                }

                items.forEach(function (el, idx) {
                    el.classList.toggle('active', idx === activeIndex);
                });
                if (items[activeIndex]) {
                    items[activeIndex].scrollIntoView({ block: 'nearest' });
                }
            });

            document.addEventListener('click', function (e) {
                if (!wrap.contains(e.target)) {
                    dropdown.classList.add('d-none');
                }
            });
        });
    }

    // Fungsi Inisialisasi Kalender Belajar Otomatis (Auto-update saat berganti hari)
    function initStudyCalendar() {
        const gridEl = document.getElementById('calDaysGrid');
        if (!gridEl) return;

        const monthTitleEl = document.getElementById('calMonthTitle');
        const liveSubEl = document.getElementById('calLiveDateSub');
        const liveClockEl = document.getElementById('calLiveClock');
        const selBadgeEl = document.getElementById('calSelectedBadge');
        const selEmojiEl = document.getElementById('calSelectedEmoji');
        const selTitleEl = document.getElementById('calSelectedDateTitle');
        const selQuoteEl = document.getElementById('calSelectedQuote');
        const motHeadingEl = document.getElementById('calMotivationHeading');
        const motTextEl = document.getElementById('calDailyMotivationText');
        const actDocsEl = document.getElementById('calActivityDocs');
        const actCertsEl = document.getElementById('calActivityCerts');
        const notesListEl = document.getElementById('calDateNotesList');
        const notesBadgeEl = document.getElementById('calNotesCountBadge');
        const noteForm = document.getElementById('calNoteForm');
        const noteDateInput = document.getElementById('calNoteDateInput');
        const noteTitleInput = document.getElementById('calNoteTitleInput');
        const noteDetailInput = document.getElementById('calNoteDetailInput');
        const btnPrev = document.getElementById('calBtnPrev');
        const btnNext = document.getElementById('calBtnNext');
        const btnToday = document.getElementById('calBtnToday');

        const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const monthNames = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        const dayMoods = [
            { emoji: '🌞', text: 'Minggu santai, siapin energi buat besok!' },
            { emoji: '💪', text: 'Senin semangat! Yuk mulai pekan dengan produktif' },
            { emoji: '📚', text: 'Selasa fokus belajar & rapikan catatan' },
            { emoji: '🚀', text: 'Rabu melesat! Setengah pekan terlewati' },
            { emoji: '✨', text: 'Kamis ceria, cek lagi tugas kuliahmu ya' },
            { emoji: '🎉', text: 'Jumat berkah! Sedikit lagi menuju akhir pekan' },
            { emoji: '🌈', text: 'Sabtu seru, waktunya review atau istirahat!' }
        ];
        const dailyMotivations = [
            '🌟 Langkah kecil setiap hari jauh lebih kuat daripada rencana besar yang ditunda.',
            '📚 Ilmu yang kamu kumpulkan hari ini adalah bekal terbaik untuk masa depanmu.',
            '💪 Tidak harus sempurna untuk mulai, cukup mulai dulu dan terus bertumbuh.',
            '✨ Capek boleh, berhenti jangan. Sedikit lagi kamu sampai di tujuan!',
            '🚀 Fokus pada progres hari ini, bukan seberapa jauh garis finisnya.',
            '🌱 Setiap halaman yang kamu baca membuatmu selangkah lebih siap menghadapi ujian.',
            '🎯 Kerjakan satu tugas dulu hari ini, sisanya akan terasa jauh lebih ringan.',
            '☀️ Hari baru, semangat baru! Percaya sama proses dan kerja kerasmu.',
            '🏆 Konsistensi mengalahkan bakat ketika bakat tidak mau berusaha.',
            '📝 Catatan rapi hari ini akan menyelamatkanmu saat minggu UAS nanti!',
            '🌈 Jangan bandingkan bab 1 milikmu dengan bab 10 milik orang lain.',
            '🔥 Kamu lebih kuat dan lebih pintar dari rasa ragu di kepalamu.',
            '💡 Kesalahan saat belajar adalah bukti nyata bahwa kamu sedang mencoba.',
            '🎓 Gelar dan prestasimu kelak sedang dibangun dari ketekunanmu hari ini.',
            '⏰ Mengatur waktu belajar 30 menit lebih baik daripada menunggu mood datang.',
            '🌻 Tetap tersenyum, tarik napas, dan selesaikan tugas dengan tenang.',
            '📖 Belajar bukan tentang siapa yang paling cepat, tapi siapa yang paling tekun.',
            '⚡ Tugas yang dicicil hari ini adalah ketenangan pikiran di akhir pekan.',
            '💎 Tekanan kuliah hari ini sedang membentukmu jadi pribadi yang tangguh.',
            '🌠 Percayalah, usaha yang tulus tidak pernah mengkhianati hasil.',
            '🧠 Otak juga butuh istirahat—belajar fokus lalu beri jeda sejenak ya!',
            '🏅 Setiap sertifikat dan tugas adalah jejak nyata perjalanan hebatmu.',
            '🌊 Pelan tidak apa-apa, yang penting tidak mundur ke belakang.',
            '🎨 Kreativitas muncul saat kamu berani mengeksplorasi hal baru.',
            '📅 Hari ini adalah kesempatan baru untuk memperbaiki target kemarin.',
            '🍀 Keberuntungan sering berpihak pada mahasiswa yang mempersiapkan diri.',
            '📌 Disiplin hari ini, bangga saat wisuda nanti!',
            '🌸 Jaga kesehatan, minum air putih, dan tetap semangat kuliahnya!',
            '🔑 Kunci sukses kuliah: niat baik, catatan rapi, dan pantang menyerah.',
            '🎵 Nikmati proses belajarmu hari ini dengan hati yang senang.',
            '🚀 Kamu sudah sejauh ini—jangan lupa apresiasi dirimu sendiri!',
            '💙 Terus melangkah, versi terbaik dirimu sedang menunggumu di depan.'
        ];
        function getMotivationForDate(dateObj) {
            const startOfYear = new Date(dateObj.getFullYear(), 0, 0);
            const diffDays = Math.floor((dateObj - startOfYear) / 86400000);
            const idx = Math.abs(dateObj.getFullYear() * 367 + diffDays) % dailyMotivations.length;
            return dailyMotivations[idx];
        }
        const activityMap = window.CALENDAR_ACTIVITY || {};
        const notesMap = (window.CALENDAR_NOTES && typeof window.CALENDAR_NOTES === 'object') ? window.CALENDAR_NOTES : {};

        function toDateKey(d) {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return y + '-' + m + '-' + day;
        }

        function formatFullDate(d) {
            return dayNames[d.getDay()] + ', ' + d.getDate() + ' ' + monthNames[d.getMonth()] + ' ' + d.getFullYear();
        }

        let now = new Date();
        let lastTodayKey = toDateKey(now);
        let viewYear = now.getFullYear();
        let viewMonth = now.getMonth();
        let selectedKey = lastTodayKey;

        function updateLiveClockAndCheckDayRollover() {
            const current = new Date();
            const hh = String(current.getHours()).padStart(2, '0');
            const mm = String(current.getMinutes()).padStart(2, '0');
            const ss = String(current.getSeconds()).padStart(2, '0');
            if (liveClockEl) {
                liveClockEl.textContent = '⏰ ' + hh + ':' + mm + ':' + ss;
            }

            const newTodayKey = toDateKey(current);
            if (newTodayKey !== lastTodayKey) {
                const wasViewingCurrentMonth = (viewYear === Number(lastTodayKey.slice(0, 4)) && viewMonth === Number(lastTodayKey.slice(5, 7)) - 1);
                const wasSelectingOldToday = (selectedKey === lastTodayKey);
                lastTodayKey = newTodayKey;
                if (wasViewingCurrentMonth) {
                    viewYear = current.getFullYear();
                    viewMonth = current.getMonth();
                }
                if (wasSelectingOldToday) {
                    selectedKey = newTodayKey;
                }
                renderCalendar();
            }
        }

        function updateHeaderInfo(todayDate) {
            if (liveSubEl) {
                liveSubEl.textContent = 'Hari ini: ' + formatFullDate(todayDate);
            }
        }

        function updateSelectedPanel(dateObj, key) {
            const isToday = (key === lastTodayKey);
            const mood = dayMoods[dateObj.getDay()] || dayMoods[0];
            const act = activityMap[key] || { docs: 0, certs: 0 };

            if (selBadgeEl) {
                selBadgeEl.textContent = isToday ? '🌟 Hari Ini' : '📌 Tanggal Dipilih';
            }
            if (selEmojiEl) {
                selEmojiEl.textContent = isToday ? '😺' : mood.emoji;
            }
            if (selTitleEl) {
                selTitleEl.textContent = formatFullDate(dateObj);
            }
            if (selQuoteEl) {
                selQuoteEl.textContent = mood.text;
            }
            if (motHeadingEl) {
                motHeadingEl.textContent = isToday ? '💡 Motivasi Hari Ini' : '💡 Motivasi Tanggal Ini';
            }
            if (motTextEl) {
                motTextEl.textContent = getMotivationForDate(dateObj);
            }
            if (actDocsEl) {
                actDocsEl.textContent = act.docs + ' berkas';
            }
            if (actCertsEl) {
                actCertsEl.textContent = act.certs + ' sertifikat';
            }
            if (noteDateInput) {
                noteDateInput.value = key;
            }
            renderNotesList(key);
        }

        function renderNotesList(key) {
            if (!notesListEl) return;
            const list = Array.isArray(notesMap[key]) ? notesMap[key] : [];
            if (notesBadgeEl) {
                notesBadgeEl.textContent = list.length + ' acara';
            }
            notesListEl.innerHTML = '';
            if (list.length === 0) {
                const emptyEl = document.createElement('div');
                emptyEl.className = 'small text-muted fst-italic';
                emptyEl.style.fontSize = '0.75rem';
                emptyEl.textContent = 'Belum ada catatan acara di tanggal ini.';
                notesListEl.appendChild(emptyEl);
                return;
            }
            list.forEach(function (item) {
                const row = document.createElement('div');
                row.className = 'cal-note-item d-flex align-items-start justify-content-between gap-2 mb-1';

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-grow-1';

                const titleEl = document.createElement('div');
                titleEl.className = 'small fw-bold text-truncate';
                titleEl.textContent = '📌 ' + item.judul_acara;
                info.appendChild(titleEl);

                if (item.catatan) {
                    const descEl = document.createElement('div');
                    descEl.className = 'text-muted';
                    descEl.style.fontSize = '0.72rem';
                    descEl.textContent = item.catatan;
                    info.appendChild(descEl);
                }

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-xs btn-outline-danger rounded-2 px-2 py-0 flex-shrink-0';
                delBtn.style.fontSize = '0.72rem';
                delBtn.title = 'Hapus catatan';
                delBtn.innerHTML = '<i class="bi bi-trash3"></i>';
                delBtn.addEventListener('click', function () {
                    deleteCalendarNote(key, item.id);
                });

                row.appendChild(info);
                row.appendChild(delBtn);
                notesListEl.appendChild(row);
            });
        }

        function deleteCalendarNote(key, id) {
            const fd = new FormData();
            fd.append('action', 'hapus_catatan_kal');
            fd.append('id_catatan', String(id));
            fetch('index.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res && res.ok) {
                        notesMap[key] = (notesMap[key] || []).filter(function (n) {
                            return Number(n.id) !== Number(id);
                        });
                        renderCalendar();
                    }
                })
                .catch(function () {});
        }

        function renderCalendar() {
            const todayDate = new Date();
            lastTodayKey = toDateKey(todayDate);
            updateHeaderInfo(todayDate);

            if (monthTitleEl) {
                monthTitleEl.textContent = '🗓️ ' + monthNames[viewMonth] + ' ' + viewYear;
            }

            gridEl.innerHTML = '';
            const firstOfMonth = new Date(viewYear, viewMonth, 1);
            const startDayOfWeek = firstOfMonth.getDay();
            const gridStartDate = new Date(viewYear, viewMonth, 1 - startDayOfWeek);

            let selectedDateObj = new Date();
            for (let i = 0; i < 42; i++) {
                const cellDate = new Date(gridStartDate.getFullYear(), gridStartDate.getMonth(), gridStartDate.getDate() + i);
                const cellKey = toDateKey(cellDate);
                const isOtherMonth = cellDate.getMonth() !== viewMonth;
                const isToday = cellKey === lastTodayKey;
                const isSelected = cellKey === selectedKey;
                const act = activityMap[cellKey] || { docs: 0, certs: 0 };
                const dayNotes = Array.isArray(notesMap[cellKey]) ? notesMap[cellKey] : [];

                if (isSelected) {
                    selectedDateObj = cellDate;
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'cal-day-cell';
                if (isOtherMonth) btn.classList.add('is-other-month');
                if (isToday) btn.classList.add('is-today');
                if (isSelected) btn.classList.add('is-selected');
                btn.setAttribute('aria-label', formatFullDate(cellDate));

                const topRow = document.createElement('div');
                topRow.className = 'cal-day-top';

                const numEl = document.createElement('span');
                numEl.className = 'cal-day-num';
                numEl.textContent = String(cellDate.getDate());

                const emojiRow = document.createElement('span');
                emojiRow.className = 'cal-day-emojis';
                let emojis = '';
                if (isToday) emojis += '🌟';
                if (act.docs > 0) emojis += '📄';
                if (act.certs > 0) emojis += '🏆';
                emojiRow.textContent = emojis;

                topRow.appendChild(numEl);
                topRow.appendChild(emojiRow);
                btn.appendChild(topRow);

                if (dayNotes.length > 0) {
                    const firstNote = dayNotes[0];
                    const evEl = document.createElement('span');
                    evEl.className = 'cal-day-event-label';
                    evEl.textContent = '📝 ' + firstNote.judul_acara;
                    evEl.title = dayNotes.map(function (n) { return n.judul_acara; }).join(', ');
                    btn.appendChild(evEl);

                    if (dayNotes.length > 1) {
                        const moreEl = document.createElement('span');
                        moreEl.className = 'cal-day-event-more';
                        moreEl.textContent = '+' + (dayNotes.length - 1) + ' lagi';
                        btn.appendChild(moreEl);
                    }
                }

                btn.addEventListener('click', function () {
                    selectedKey = cellKey;
                    if (isOtherMonth) {
                        viewYear = cellDate.getFullYear();
                        viewMonth = cellDate.getMonth();
                    }
                    renderCalendar();
                    if (noteTitleInput) {
                        noteTitleInput.focus();
                    }
                });

                gridEl.appendChild(btn);
            }

            const parsedSel = selectedKey.split('-');
            if (parsedSel.length === 3) {
                selectedDateObj = new Date(Number(parsedSel[0]), Number(parsedSel[1]) - 1, Number(parsedSel[2]));
            }
            updateSelectedPanel(selectedDateObj, selectedKey);
        }

        if (btnPrev) {
            btnPrev.addEventListener('click', function () {
                viewMonth--;
                if (viewMonth < 0) {
                    viewMonth = 11;
                    viewYear--;
                }
                renderCalendar();
            });
        }

        if (btnNext) {
            btnNext.addEventListener('click', function () {
                viewMonth++;
                if (viewMonth > 11) {
                    viewMonth = 0;
                    viewYear++;
                }
                renderCalendar();
            });
        }

        if (btnToday) {
            btnToday.addEventListener('click', function () {
                const t = new Date();
                viewYear = t.getFullYear();
                viewMonth = t.getMonth();
                selectedKey = toDateKey(t);
                renderCalendar();
            });
        }

        if (noteForm) {
            noteForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const tglVal = (noteDateInput && noteDateInput.value) ? noteDateInput.value : selectedKey;
                const titleVal = noteTitleInput ? noteTitleInput.value.trim() : '';
                const detailVal = noteDetailInput ? noteDetailInput.value.trim() : '';
                if (!titleVal) return;

                const fd = new FormData();
                fd.append('action', 'tambah_catatan_kal');
                fd.append('tanggal', tglVal);
                fd.append('judul_acara', titleVal);
                fd.append('catatan', detailVal);

                fetch('index.php', { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.ok && res.note) {
                            if (!Array.isArray(notesMap[tglVal])) {
                                notesMap[tglVal] = [];
                            }
                            notesMap[tglVal].push(res.note);
                            if (noteTitleInput) noteTitleInput.value = '';
                            if (noteDetailInput) noteDetailInput.value = '';
                            renderCalendar();
                        }
                    })
                    .catch(function () {});
            });
        }

        renderCalendar();
        updateLiveClockAndCheckDayRollover();
        setInterval(updateLiveClockAndCheckDayRollover, 1000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                updateLiveClockAndCheckDayRollover();
            }
        });
        window.addEventListener('focus', updateLiveClockAndCheckDayRollover);
    }

    // Fungsi Pelacak & Grafik Lama Membuka Web (7 Hari Terakhir)
    function initWebUsageChart() {
        const chartEl = document.getElementById('usageBarChart');
        if (!chartEl) return;

        const todayBadgeEl = document.getElementById('usageTodayBadge');
        const sessionTextEl = document.getElementById('usageSessionText');
        const weekTextEl = document.getElementById('usageWeekText');
        const USAGE_KEY = 'arsipkuliah_usage_daily';
        const shortDayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        function getDateKey(d) {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return y + '-' + m + '-' + day;
        }

        function formatDurationShort(sec) {
            sec = Math.max(0, Math.floor(sec || 0));
            if (sec < 60) return sec + 'd';
            const mins = Math.floor(sec / 60);
            if (mins < 60) return mins + 'm';
            const hrs = Math.floor(mins / 60);
            const remM = mins % 60;
            return remM > 0 ? hrs + 'j ' + remM + 'm' : hrs + 'j';
        }

        function formatDurationFull(sec) {
            sec = Math.max(0, Math.floor(sec || 0));
            const hrs = Math.floor(sec / 3600);
            const mins = Math.floor((sec % 3600) / 60);
            const s = sec % 60;
            if (hrs > 0) return hrs + 'j ' + mins + 'm ' + s + 'd';
            if (mins > 0) return mins + 'm ' + s + 'd';
            return s + 'd';
        }

        function loadUsageMap() {
            try {
                const raw = localStorage.getItem(USAGE_KEY);
                const parsed = raw ? JSON.parse(raw) : {};
                return (parsed && typeof parsed === 'object') ? parsed : {};
            } catch (e) {
                return {};
            }
        }

        function saveUsageMap(map) {
            try {
                // Simpan maksimal 30 hari terakhir agar localStorage tetap ringan
                const keys = Object.keys(map).sort();
                if (keys.length > 30) {
                    keys.slice(0, keys.length - 30).forEach(function (k) {
                        delete map[k];
                    });
                }
                localStorage.setItem(USAGE_KEY, JSON.stringify(map));
            } catch (e) {}
        }

        let usageMap = loadUsageMap();
        let sessionSeconds = 0;
        let ticksSinceSave = 0;

        function renderUsageChart() {
            const now = new Date();
            const todayKey = getDateKey(now);
            const days = [];
            let maxSec = 60; // minimal skala 60 detik agar grafik terlihat proporsional
            let weekTotal = 0;

            for (let offset = 6; offset >= 0; offset--) {
                const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - offset);
                const k = getDateKey(d);
                const val = Number(usageMap[k] || 0);
                if (val > maxSec) maxSec = val;
                weekTotal += val;
                days.push({
                    key: k,
                    dateObj: d,
                    seconds: val,
                    isToday: offset === 0,
                    label: offset === 0 ? 'Hr Ini' : shortDayNames[d.getDay()]
                });
            }

            const todaySec = Number(usageMap[todayKey] || 0);
            if (todayBadgeEl) todayBadgeEl.textContent = '⏱️ ' + formatDurationFull(todaySec);
            if (sessionTextEl) sessionTextEl.textContent = 'Sesi ini: ' + formatDurationFull(sessionSeconds);
            if (weekTextEl) weekTextEl.textContent = '7 hari: ' + formatDurationFull(weekTotal);

            chartEl.innerHTML = '';
            days.forEach(function (item) {
                const col = document.createElement('div');
                col.className = 'usage-bar-col' + (item.isToday ? ' is-today' : '');
                col.title = item.key + ': ' + formatDurationFull(item.seconds);

                const valEl = document.createElement('span');
                valEl.className = 'usage-bar-val';
                valEl.textContent = formatDurationShort(item.seconds);

                const track = document.createElement('div');
                track.className = 'usage-bar-track';

                const fill = document.createElement('div');
                fill.className = 'usage-bar-fill';
                const pct = item.seconds > 0 ? Math.max(10, Math.round((item.seconds / maxSec) * 100)) : (item.isToday ? 8 : 4);
                fill.style.height = pct + '%';

                track.appendChild(fill);

                const lblEl = document.createElement('span');
                lblEl.className = 'usage-bar-lbl';
                lblEl.textContent = item.label;

                col.appendChild(valEl);
                col.appendChild(track);
                col.appendChild(lblEl);
                chartEl.appendChild(col);
            });
        }

        renderUsageChart();
        setInterval(function () {
            if (document.hidden) return;
            const todayKey = getDateKey(new Date());
            usageMap[todayKey] = Number(usageMap[todayKey] || 0) + 1;
            sessionSeconds++;
            ticksSinceSave++;
            if (ticksSinceSave >= 5) {
                saveUsageMap(usageMap);
                ticksSinceSave = 0;
            }
            renderUsageChart();
        }, 1000);

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                saveUsageMap(usageMap);
            }
        });
        window.addEventListener('pagehide', function () {
            saveUsageMap(usageMap);
        });
    }

    // Fungsi Sapaan Waktu Otomatis di Hero (Selamat Pagi/Siang/Sore/Malam, [Nama])
    function initHeroTimeGreeting() {
        const textEl = document.getElementById('heroGreetingText');
        const emojiEl = document.getElementById('heroGreetingEmoji');
        if (!textEl) return;

        function updateGreeting() {
            const hr = new Date().getHours();
            let text = 'Selamat Malam,';
            let emoji = '🌙';
            if (hr >= 4 && hr < 11) {
                text = 'Selamat Pagi,';
                emoji = '☀️';
            } else if (hr >= 11 && hr < 15) {
                text = 'Selamat Siang,';
                emoji = '🌤️';
            } else if (hr >= 15 && hr < 18) {
                text = 'Selamat Sore,';
                emoji = '🌅';
            }
            textEl.textContent = text;
            if (emojiEl) emojiEl.textContent = emoji;
        }

        updateGreeting();
        setInterval(updateGreeting, 15000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                updateGreeting();
            }
        });
    }

    // Membuat seluruh baris item mata kuliah (dan sertifikat) responsif klik & keyboard
    function initClickableMatkulRows() {
        const toggles = document.querySelectorAll('.sem-matkul-toggle');
        if (!toggles.length) return;

        toggles.forEach(function (toggleEl) {
            const targetSelector = toggleEl.getAttribute('data-bs-target');
            const targetEl = targetSelector ? document.querySelector(targetSelector) : null;
            const groupEl = toggleEl.closest('.sem-matkul-group');

            if (targetEl && groupEl) {
                targetEl.addEventListener('shown.bs.collapse', function () {
                    groupEl.classList.add('is-expanded');
                });
                targetEl.addEventListener('hidden.bs.collapse', function () {
                    groupEl.classList.remove('is-expanded');
                });
            }

            // Keyboard accessibility (Enter / Space) untuk seluruh baris
            toggleEl.addEventListener('keydown', function (e) {
                if (e.target.closest('button, a, input, select, textarea')) return;
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggleEl.click();
                }
            });

            // Fallback aman jika Bootstrap Collapse belum termuat (mis. offline)
            toggleEl.addEventListener('click', function (e) {
                if (e.target.closest('button, a')) return;
                if (typeof window.bootstrap === 'undefined' || !window.bootstrap.Collapse) {
                    if (!targetEl) return;
                    const isShown = targetEl.classList.toggle('show');
                    toggleEl.setAttribute('aria-expanded', isShown ? 'true' : 'false');
                    if (groupEl) {
                        groupEl.classList.toggle('is-expanded', isShown);
                    }
                }
            });

            // Jika klik mengenai tepi luar .sem-matkul-group, teruskan ke toggle
            if (groupEl) {
                groupEl.addEventListener('click', function (e) {
                    if (e.target === groupEl) {
                        toggleEl.click();
                    }
                });
            }
        });
    }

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
