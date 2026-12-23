# PROJECT OVERVIEW — Sistem Manajemen Bulutangkis (Tarkam / PB Kuda Terbang)

> **Catatan Audit:** Dokumen ini disusun berdasarkan hasil audit menyeluruh terhadap arsitektur, kode sumber (`WEBSITE/`), dan skema cadangan database (`DATABASE/BACKUP_DATABASE_tarkam_db.sql`) tanpa mengubah kode aplikasi, database, maupun menjalankan migrasi. Seluruh kredensial sensitif pada file konfigurasi telah disamarkan (`[REDACTED]`).

---

## 1. Gambaran Umum Sistem

Aplikasi ini adalah platform manajemen komunitas, klub, peringkat pemain, dan turnamen bulutangkis (**Tarkam** — sedang dikembangkan untuk **PB Kuda Terbang**) yang terdiri atas dua bagian utama:

1. **Portal Publik (*Front-Facing Website*):**
   - **Beranda (`index.php`):** Menampilkan statistik ringkas, pertandingan yang sedang berlangsung (*LIVE*), turnamen terbaru, papan peringkat teratas, profil klub, dan berita terbaru.
   - **Direktori & Profil Pemain (`players.php`, `player.php`):** Pencarian dan filter pemain berdasarkan klub, gender, maupun grade; menampilkan kartu profil pemain dengan warna aksen klub, ELO Rating per kategori, *Win Rate*, riwayat keikutsertaan turnamen & pencapaian (*achievement*), riwayat pertandingan (*Match History* beserta delta perubahan ELO), rekan duet tersering (*Partner History*), dan rekor pertemuan lawan (*Head-to-Head*).
   - **Papan Peringkat (`rankings.php`):** *Leaderboard* ELO Rating yang dapat difilter per kategori aktif (`Men's Doubles`, `Women's Doubles`, `Men's Doubles Junior`) dan per Grade (`A`, `B`, `C`, `D`).
   - **Direktori & Detail Klub (`clubs.php`, `club.php`):** Daftar PB/klub beserta daftar pemain anggota klub tersebut.
   - **Turnamen / Event (`events.php`, `event.php`):** Informasi kejuaraan, indikator *LIVE* untuk partai yang sedang berjalan di lapangan, daftar pasangan/undian (*seed*), jadwal pertandingan, bagan gugur visual (*Single-Elimination Bracket*) dengan garis konektor SVG otomatis, *iframe* bagan Challonge, dan riwayat hasil pertandingan per kategori.
   - **Artikel & Informasi (`articles.php`, `article.php`, `about.php`, `contact.php`, `search.php`):** Berita komunitas, halaman profil organisasi, kontak, serta pencarian global pemain/klub/artikel.

2. **Panel Administrasi (*Back-Office Admin Panel*):**
   - **Dashboard (`pages/dashboard.php`):** Ringkasan jumlah klub, pemain, pertandingan, event, artikel, daftar pemain terbaru, dan aktivitas pertandingan terakhir.
   - **Manajemen Klub (`admin/clubs/`):** CRUD data klub, unggah logo, dan pengaturan warna identitas klub (`primary_color` & `secondary_color`).
   - **Manajemen Pemain (`admin/players/`):** CRUD biodata pemain, penentuan Grade manual (`A`/`B`/`C`/`D`) per kategori, serta fitur **Bulk Import CSV** 3-langkah (*Upload → Preview & Validasi → Confirm*).
   - **Manajemen Pertandingan & ELO (`admin/matches/`):** Pencatatan hasil pertandingan mandiri di luar bagan, daftar seluruh riwayat pertandingan, serta tombol utilitas **Recalculate All Ratings** untuk menghitung ulang seluruh rating dan menyinkronkan aturan gender/grade dari awal.
   - **Manajemen Event & Bagan (`admin/events/`):** CRUD turnamen, pendaftaran peserta/pasangan ganda beserta nomor undian (*seed*), penyematan link Challonge, serta **Bracket Manager** untuk menyusun pohon pertandingan per babak, jadwal lapangan, tombol cepat status *LIVE* (`ongoing`), pencatatan skor, dan sinkronisasi otomatis ke perhitungan ELO Rating & poin bonus juara.
   - **Manajemen Artikel, Admin, & Pengaturan Situs (`admin/articles/`, `admin/users/`, `admin/settings/`):** Publikasi berita, pengelolaan akun admin, serta kustomisasi teks beranda, tentang kami, kontak, media sosial, dan bahasa default situs (`id`/`en`).

---

## 2. Teknologi dan Framework

| Lapisan | Teknologi / Pustaka | Detail Implementasi pada Proyek |
| :--- | :--- | :--- |
| **Bahasa Backend** | PHP 8.x (Native Procedural-Modular) | Tanpa framework MVC eksternal. Memanfaatkan fitur modern PHP 8 seperti *typed arguments & return types*, *nullable types* (`?int`, `?string`), `match()` expression, `str_starts_with()`, `str_ends_with()`, dan *arrow functions* (`fn()`). |
| **Database & Driver** | MySQL / MariaDB (`mysqli` OOP) | Koneksi menggunakan ekstensi `mysqli` berorientasi objek dengan karakter set `utf8mb4` (`utf8mb4_unicode_ci`). Seluruh operasi SQL dinamis menggunakan *Prepared Statements* (`$conn->prepare()` & `bind_param()`). |
| **Transaksi Database** | InnoDB ACID Transactions | Digunakan pada operasi kritis multi-tabel seperti pembuatan/pengeditan pertandingan (`admin/matches/create.php`, `edit.php`) dan *bulk import* pemain (`admin/players/import.php`) via `$conn->begin_transaction()`, `commit()`, dan `rollback()`. |
| **Frontend CSS** | Bootstrap 5.3.3 & Bootstrap Icons 1.11.3 | Dimuat via CDN (`cdn.jsdelivr.net`), dikombinasikan dengan stylesheet kustom `assets/css/style.css` (panel admin) dan `assets/css/public.css` (portal publik dengan tipografi Google Fonts *Plus Jakarta Sans*). |
| **Frontend JavaScript** | Vanilla JavaScript (ES5/ES6) | Tanpa dependensi jQuery atau SPA framework. Terdiri atas `assets/js/bracket.js` (kalkulasi geometri DOM & render garis konektor SVG pada bagan), `assets/js/script.js` (interaksi sidebar admin, konfirmasi modal hapus, preview upload gambar), dan `assets/js/public.js` (animasi *scroll fade-up*). |
| **Multibahasa (i18n)** | Sistem Kamus Kustom (`includes/lang.php`) | Mendukung Bahasa Indonesia (`id`) dan Bahasa Inggris (`en`) pada seluruh halaman publik melalui helper `t()`, `t_category()`, dan `t_bracket_status()`. |
| **SEO & Social Graph** | OpenGraph & Dynamic SVG/PNG (`includes/public/header.php`, `assets/img/og-default.php`) | Mendukung *canonical URL*, meta description dinamis, OpenGraph tags (`og:title`, `og:description`, `og:image`), dan Twitter Card. |

---

## 3. Struktur Folder dan File

Berdasarkan pemeriksaan seluruh ruang kerja (`d:\WIJAYAS PROJECT\TARKAM_BACKUP`), berikut adalah peta lengkap direktori dan file proyek:

```text
TARKAM_BACKUP/
├── DATABASE/
│   └── BACKUP_DATABASE_tarkam_db.sql       # Dump SQL lengkap (23 tabel: 13 tabel aktif + 10 tabel legacy shuttlecock)
├── DOKUMENTASI/                            # Folder penyimpanan dokumentasi arsitektur & hasil audit
└── WEBSITE/                                # Root kode sumber aplikasi web (DocumentRoot)
    ├── admin/                              # Modul Back-Office Admin (wajib autentikasi includes/auth.php)
    │   ├── articles/
    │   │   ├── index.php                   # Daftar artikel, pencarian, filter status (draft/published)
    │   │   ├── create.php                  # Form pembuatan artikel & upload thumbnail
    │   │   ├── edit.php                    # Form edit artikel
    │   │   └── delete.php                  # Hapus artikel & file gambar thumbnail
    │   ├── clubs/
    │   │   ├── index.php                   # Daftar klub/PB & jumlah pemain
    │   │   ├── create.php                  # Form tambah klub, upload logo, pilih primary & secondary color
    │   │   ├── edit.php                    # Form ubah klub
    │   │   └── delete.php                  # Hapus klub (players.club_id otomatis menjadi NULL)
    │   ├── events/
    │   │   ├── index.php                   # Daftar event/turnamen
    │   │   ├── create.php / edit.php       # Form tambah & edit event beserta upload banner
    │   │   ├── delete.php                  # Hapus event & banner
    │   │   ├── view.php                    # Detail event: form tambah peserta, link Challonge, kartu kategori, daftar match
    │   │   ├── add_participant.php         # Handler POST pendaftaran peserta/pasangan ganda ke kategori event
    │   │   ├── edit_participant.php        # Form edit peserta, pasangan, nomor seed, dan achievement
    │   │   ├── delete_participant.php      # Handler POST hapus peserta + trigger sync_bracket_category_results()
    │   │   ├── bracket.php                 # Halaman kelola bagan per kategori (daftar seed, form match, daftar partai, bagan visual)
    │   │   ├── bracket_save_match.php      # Handler POST tambah/edit partai di bagan + trigger sync ELO & achievement
    │   │   ├── bracket_delete_match.php    # Handler POST hapus partai di bagan + trigger sync ELO & achievement
    │   │   ├── bracket_set_status.php      # Handler POST toggle cepat status 'scheduled' <-> 'ongoing' (LIVE)
    │   │   ├── challonge_save.php          # Handler POST simpan URL publik Challonge ke event_challonge_links
    │   │   └── challonge_delete.php        # Handler POST hapus URL Challonge
    │   ├── matches/
    │   │   ├── index.php                   # Riwayat pertandingan dengan filter kategori, event, dan pemain
    │   │   ├── create.php                  # Input pertandingan mandiri (di luar bracket) + kalkulasi ELO
    │   │   ├── edit.php                    # Edit pertandingan mandiri (dikunci jika berasal dari bracket_match_id)
    │   │   ├── delete.php                  # Hapus pertandingan mandiri + recalculate_category_ratings()
    │   │   └── recalculate.php             # Endpoint POST untuk hitung ulang seluruh rating & sinkronisasi semua pemain
    │   ├── players/
    │   │   ├── index.php                   # Daftar pemain, filter klub & gender, tombol menuju Import CSV
    │   │   ├── create.php / edit.php       # Form biodata pemain, upload foto, pilih klub, set Grade manual per kategori
    │   │   ├── delete.php                  # Hapus pemain & file foto
    │   │   ├── view.php                    # Profil detail pemain di sisi admin
    │   │   ├── import.php                  # Fitur Bulk Import Pemain dari CSV (Upload -> Preview -> Confirm)
    │   │   └── import_template.php         # Generator unduhan file contoh template_import_pemain.csv
    │   ├── settings/
    │   │   └── index.php                   # Pengaturan konten situs publik (site_settings)
    │   └── users/
    │       ├── index.php                   # Daftar akun administrator
    │       ├── create.php / edit.php       # Tambah & edit akun admin (username, fullname, password)
    │       └── delete.php                  # Hapus akun admin (dilindungi agar tidak bisa menghapus diri sendiri / admin terakhir)
    ├── assets/
    │   ├── css/
    │   │   ├── style.css                   # Stylesheet panel admin & visualisasi bracket
    │   │   └── public.css                  # Stylesheet portal publik & responsivitas bagan
    │   ├── img/
    │   │   ├── article-placeholder.svg     # Placeholder gambar artikel
    │   │   ├── default-avatar.svg          # Placeholder foto profil pemain
    │   │   ├── event-placeholder.svg       # Placeholder banner event
    │   │   └── og-default.php              # Generator gambar OpenGraph default
    │   └── js/
    │       ├── bracket.js                  # Script penggambaran garis konektor SVG antar kotak match di bagan
    │       ├── public.js                   # Script animasi halaman publik
    │       └── script.js                   # Script utilitas admin (sidebar toggle, modal delete, preview foto)
    ├── config/
    │   ├── config.php                      # Konfigurasi global, konstanta ELO/Grade/Kategori, session timeout, auto-loader helper
    │   └── database.php                    # Koneksi MySQLi & auto-seed admin pertama [KREDENSIAL DISEMBUNYIKAN]
    ├── database/
    │   └── migration_2026_10_update.sql    # Migrasi pembuatan tabel event_challonge_links & skrip opsional drop tabel shuttlecock
    ├── includes/
    │   ├── public/
    │   │   ├── header.php                  # Header navigasi & meta SEO halaman publik
    │   │   └── footer.php                  # Footer halaman publik & informasi kontak/sosmed dari site_settings
    │   ├── auth.php                        # Middleware proteksi halaman admin & pemblokiran role legacy 'kasir'
    │   ├── bracket.php                     # Mesin resolusi slot bracket, preloader memori, renderer HTML bracket & Challonge
    │   ├── elo.php                         # Mesin perhitungan ELO, chronological replay, validasi pemain, & sinkronisasi bracket
    │   ├── functions.php                   # Fungsi keamanan (CSRF, XSS, upload gambar), slug generator, pagination, site_settings
    │   ├── header.php / footer.php         # Kerangka HTML halaman admin
    │   ├── lang.php                        # Kamus terjemahan dwibahasa (ID & EN)
    │   └── sidebar.php                     # Menu navigasi samping panel admin
    ├── pages/
    │   └── dashboard.php                   # Halaman dashboard utama setelah login admin
    ├── uploads/
    │   ├── articles/                       # Penyimpanan gambar thumbnail artikel
    │   ├── clubs/                          # Penyimpanan file logo klub
    │   ├── events/                         # Penyimpanan file banner event
    │   └── players/                        # Penyimpanan file foto profil pemain
    └── [File-File Portal Publik di Root]
        ├── index.php                       # Halaman beranda publik
        ├── players.php / player.php        # Direktori & halaman profil detail pemain
        ├── clubs.php / club.php            # Direktori & halaman detail klub
        ├── events.php / event.php          # Daftar event & halaman detail event/bracket/jadwal
        ├── rankings.php                    # Halaman papan peringkat (Leaderboard ELO)
        ├── articles.php / article.php      # Daftar berita & halaman baca artikel
        ├── about.php / contact.php         # Halaman tentang kami & kontak
        ├── search.php                      # Pencarian terpadu
        └── login.php / logout.php          # Halaman autentikasi & pengakhiran sesi admin
```

---

## 4. Sistem Pemain, Grade, dan Pasangan Ganda

### 4.1. Pemisahan Grade Manual dan ELO Rating Dinamis
Sistem menerapkan kebijakan unik yang dirancang sesuai realitas komunitas bulutangkis:
- **Grade Pemain (`A`, `B`, `C`, `D`):**
  - Disimpan di `player_ratings.grade` per kategori ELO.
  - Ditetapkan **secara manual** oleh Admin saat mendaftarkan atau mengedit pemain (`admin/players/create.php`, `edit.php`, atau `import.php`), dengan nilai default `'C'` (`PLAYER_GRADE_DEFAULT`).
  - Mesin perhitungan ELO **tidak pernah mengubah huruf Grade secara otomatis** (`set_player_grade()` adalah satu-satunya fungsi yang menulis nilai `grade`).
- **Titik Awal Rating Berdasarkan Grade (`GRADE_STARTING_RATING` di `config/config.php`):**
  - **Grade A:** `1000` poin
  - **Grade B:** `800` poin
  - **Grade C:** `500` poin
  - **Grade D:** `0` poin
  - Saat pemain pertama kali dibuat atau saat dilakukan *Recalculate All Ratings*, nilai `rating` pemain di-reset ke angka awal sesuai Grade masing-masing sebelum seluruh riwayat pertandingannya dihitung ulang (*replay*).

### 4.2. Kategori dan Aturan Usia / Gender
- **Daftar Kategori Sistem (`ELO_CATEGORIES`):**
  1. `mens_doubles` (*Men's Doubles*) — **Aktif** (Khusus pemain `gender = 'Male'`, usia `> 19` tahun pada tampilan profil).
  2. `womens_doubles` (*Women's Doubles*) — **Aktif** (Khusus pemain `gender = 'Female'`, usia `> 19` tahun).
  3. `mens_doubles_junior` (*Men's Doubles Junior*) — **Aktif** (Khusus pemain `gender = 'Male'`, usia `≤ 19` tahun sesuai `JUNIOR_MAX_AGE = 19`).
  4. `singles`, `mixed_doubles`, `womens_doubles_junior` — **Dinonaktifkan sementara** (`ELO_CATEGORIES_DISABLED`) dari pilihan form UI dan filter publik karena belum ada turnamen untuk nomor tersebut, namun skema dan datanya tetap dipertahankan di database.
- **Aturan Kesesuaian Gender (`sync_player_category_ratings()`):**
  - Kategori yang tidak mungkin dimainkan oleh gender tertentu (misalnya *Women's Doubles* untuk pemain pria, atau *Men's Doubles* untuk pemain wanita) otomatis dipaksa bernilai `rating = 0`.

### 4.3. Sistem Pasangan Ganda (*Doubles Pairing System*)
Dalam turnamen komunitas/*tarkam*, pemain sering berganti pasangan dari satu turnamen ke turnamen lain (misalnya pemain Grade A dipasangkan dengan pemain Grade B). Oleh karena itu:
1. **Tidak Ada Tabel Pasangan Permanen untuk Rating:** Rating selalu melekat pada **individu pemain** (`player_ratings`).
2. **Perhitungan Kekuatan Tim Ganda:** Saat dua pemain berpasangan dalam sebuah pertandingan, rating tim dihitung dari **rata-rata aritmatika** rating individu kedua pemain tersebut pada saat pertandingan berlangsung:
   $$R_{\text{team}} = \frac{R_{\text{pemain 1}} + R_{\text{pemain 2}}}{2}$$
3. **Pembagian Poin ELO Sama Rata:** Perubahan poin ELO ($\Delta$) hasil pertandingan diberikan dalam jumlah yang **sama persis** kepada kedua pemain di dalam tim yang sama.
4. **Representasi Pasangan di Turnamen (`event_participants`):**
   - Satu pasangan ganda yang mendaftar ke suatu kategori event direpresentasikan sebagai **1 baris** di tabel `event_participants` menggunakan kolom `player_id` (pemain 1) dan `partner_id` (pemain 2).
   - Fungsi `get_player_event_history()` di `includes/elo.php` memeriksa kedua kolom (`ep.player_id = ? OR ep.partner_id = ?`) sehingga riwayat turnamen tetap muncul secara simetris baik di halaman profil Pemain 1 maupun Pemain 2.
5. **Representasi Pasangan di Riwayat Pertandingan (`match_players`):**
   - Setiap pertandingan ganda pada tabel `matches` memiliki **4 baris anak** di tabel `match_players` (2 baris dengan `team = 1`, dan 2 baris dengan `team = 2`).
   - Dari struktur ini, fungsi `get_partner_history()` dan `get_head_to_head()` melakukan *self-join* pada `match_players` (`mp1.team = mp2.team` untuk partner, dan `mp1.team != mp2.team` untuk lawan) guna menyajikan statistik pasangan terbaik dan rivalitas di halaman publik `player.php`.

---

## 5. Sistem Autentikasi dan Hak Akses

### 5.1. Konfigurasi Kredensial & Keamanan File Konfigurasi
- File `WEBSITE/config/database.php` menyimpan konstanta koneksi database (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`). Sesuai kebijakan keamanan audit, nilai kredensial tersebut **tidak ditampilkan** dalam dokumentasi ini (`[REDACTED]`).
- Apabila tabel `admins` kosong saat aplikasi pertama kali dijalankan, `config/database.php` memiliki fitur *auto-seeding* yang membuat akun admin awal dengan password yang di-hash menggunakan `password_hash(..., PASSWORD_DEFAULT)`.

### 5.2. Alur Login dan Manajemen Sesi
1. **Verifikasi Kredensial (`WEBSITE/login.php`):**
   - Memvalidasi token CSRF (`verify_csrf_token()`).
   - Mencari pengguna di tabel `admins` berdasarkan `username` menggunakan *prepared statement*.
   - Memverifikasi kecocokan kata sandi dengan hash Bcrypt di database menggunakan `password_verify()`.
2. **Pencegahan *Session Fixation*:**
   - Sesaat setelah autentikasi berhasil, sistem memanggil `session_regenerate_id(true)` sebelum mengisi variabel sesi `$_SESSION['admin_id']`, `$_SESSION['admin_username']`, `$_SESSION['admin_fullname']`, dan `$_SESSION['admin_role']`.
3. **Batas Waktu Sesi Tidak Aktif (*Inactivity Timeout*):**
   - Dikonfigurasi selama **30 menit (1.800 detik)** di `config/config.php` melalui `ini_set('session.gc_maxlifetime', 1800)` dan `session_set_cookie_params(1800)`.
   - Setiap kali halaman dimuat oleh admin yang sedang login, sistem memeriksa selisih `time() - $_SESSION['last_activity']`. Jika melebihi `1800` detik, sesi langsung dihapus (`session_unset()`, `session_destroy()`) dan pengguna diarahkan ke `/login.php?timeout=1`.

### 5.3. Otorisasi Peran (*Role-Based Access Control*)
- **Proteksi Halaman (`WEBSITE/includes/auth.php`):**
  - Seluruh file di bawah direktori `WEBSITE/admin/**` dan `WEBSITE/pages/dashboard.php` memuat `require_once .../includes/auth.php`.
  - Pengguna yang belum login (`!isset($_SESSION['admin_id'])`) langsung dialihkan ke `login.php`.
- **Peran Pengguna (`admins.role` — `ENUM('admin','kasir')`):**
  - **`admin` (Aktif):** Memiliki hak akses penuh ke seluruh modul administrasi. Pada modul `admin/users/delete.php`, terdapat pengaman agar admin yang sedang login tidak dapat menghapus akunnya sendiri dan tidak dapat menghapus akun admin terakhir di sistem.
  - **`kasir` (Legacy / Dinonaktifkan):** Merupakan peran warisan dari modul *Manajemen Shuttlecock/Kasir* yang kini telah dihapus dari aplikasi. Baik `login.php` maupun `includes/auth.php` secara eksplisit menolak dan menghentikan sesi akun apa pun yang memiliki `role === 'kasir'`.

### 5.4. Pertahanan Keamanan Aplikasi (*Defense-in-Depth*)
- **CSRF Protection:** Seluruh form mutasi data (`POST`) menggunakan token acak 32-byte (`bin2hex(random_bytes(32))`) yang diverifikasi secara *timing-attack safe* menggunakan `hash_equals()`.
- **SQL Injection Prevention:** Konsisten menggunakan *prepared statements* (`mysqli::prepare`) di seluruh modul.
- **XSS Prevention:** Seluruh variabel yang dicetak ke template HTML disanitasi melalui fungsi `e()` (`htmlspecialchars($string, ENT_QUOTES, 'UTF-8')`), serta validasi ketat format hex warna (`is_valid_hex_color()`) sebelum disisipkan ke atribut `style`.
- **Secure File Upload:** Fungsi `handle_photo_upload()` dan `handle_image_upload()` membatasi ukuran maksimal 2MB, membatasi ekstensi (`jpg`, `jpeg`, `png`), memeriksa MIME type fisik melalui ekstensi `fileinfo` (`finfo_file`), memvalidasi header gambar dengan `getimagesize()`, mengganti nama file dengan `uniqid()`, dan menerapkan izin file non-eksekusi (`chmod 0644`).
