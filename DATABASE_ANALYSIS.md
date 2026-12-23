# DATABASE ANALYSIS — Struktur Database dan Relasi Tabel

> **Catatan Audit & Keamanan:** Analisis ini disusun berdasarkan pemeriksaan langsung terhadap file skema `DATABASE/BACKUP_DATABASE_tarkam_db.sql`, `WEBSITE/database/migration_2026_10_update.sql`, serta seluruh kueri SQL pada kode sumber aplikasi. Nilai kredensial koneksi pada `WEBSITE/config/database.php` (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`) **disembunyikan (`[REDACTED]`)** sesuai instruksi keamanan.

---

## 1. Ikhtisar Arsitektur Database

- **DBMS & Storage Engine:** MySQL / MariaDB dengan engine **InnoDB** (mendukung *Foreign Key Constraints* dan *ACID Transactions*).
- **Charset & Collation:** `utf8mb4` (`utf8mb4_unicode_ci` / `utf8mb4_general_ci` pada tabel aktif; beberapa tabel *legacy* menggunakan `latin1_swedish_ci`).
- **Klasifikasi Tabel (Total 23 Tabel di dalam Backup SQL):**
  1. **13 Tabel Aktif:** Digunakan secara aktif oleh aplikasi web saat ini (`admins`, `site_settings`, `clubs`, `players`, `player_ratings`, `player_bonus_points`, `events`, `event_participants`, `bracket_matches`, `event_challonge_links`, `matches`, `match_players`, `articles`).
  2. **10 Tabel Warisan (*Deprecated / Legacy Shuttlecock Module*):** Masih terdapat di dalam dump database untuk keperluan arsip historis, namun sudah tidak digunakan oleh kode aplikasi.

---

## 2. Diagram Relasi Entitas (ERD — Tabel Aktif)

```mermaid
erDiagram
    clubs ||--o{ players : "club_id (ON DELETE SET NULL)"
    players ||--o{ player_ratings : "player_id (ON DELETE CASCADE)"
    players ||--o{ player_bonus_points : "player_id (ON DELETE CASCADE)"
    players ||--o{ match_players : "player_id (ON DELETE CASCADE)"
    players ||--o{ event_participants : "player_id (CASCADE) / partner_id (SET NULL)"

    events ||--o{ event_participants : "event_id (ON DELETE CASCADE)"
    events ||--o{ bracket_matches : "event_id (ON DELETE CASCADE)"
    events ||--o{ event_challonge_links : "event_id (ON DELETE CASCADE)"
    events ||--o{ matches : "event_id (ON DELETE SET NULL)"
    events ||--o{ player_bonus_points : "event_id (ON DELETE SET NULL)"

    event_participants ||--o{ bracket_matches : "slot1_participant_id / slot2_participant_id (SET NULL)"
    bracket_matches ||--o{ bracket_matches : "slot1_source_match_id / slot2_source_match_id (SET NULL)"
    bracket_matches ||--o| matches : "bracket_match_id (UNIQUE, ON DELETE CASCADE)"

    matches ||--|{ match_players : "match_id (ON DELETE CASCADE)"
```

---

## 3. Spesifikasi Lengkap Tabel Aktif (13 Tabel)

### 3.1. Tabel `admins`
Menyimpan akun pengguna yang mengelola panel administrasi.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik administrator |
| `username` | `varchar(50)` | `NOT NULL` | — | `UNIQUE KEY (username)` | Username login |
| `password` | `varchar(255)` | `NOT NULL` | — | — | Hash password (`password_hash()`) |
| `fullname` | `varchar(100)` | `NOT NULL` | — | — | Nama lengkap tampilan |
| `role` | `enum('admin','kasir')` | `NOT NULL` | `'admin'` | — | `'admin'` (aktif), `'kasir'` (legacy/diblokir) |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembuatan akun |

---

### 3.2. Tabel `site_settings`
Tabel *singleton* (`id = 1`) untuk menyimpan konfigurasi konten halaman publik dan bahasa bawaan.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | — | `PRIMARY KEY` | Selalu bernilai `1` |
| `site_name` | `varchar(150)` | `NOT NULL` | `'Badminton Player Database System'` | — | Nama situs di header/footer publik |
| `default_language` | `enum('id','en')` | `NOT NULL` | `'id'` | — | Bahasa default pengunjung baru |
| `hero_eyebrow` | `varchar(150)` | `NOT NULL` | `'Badminton Community Platform'` | — | Label kecil di atas judul hero beranda |
| `hero_title` | `varchar(255)` | `NOT NULL` | `'Find Players, Clubs & Stories...'` | — | Judul utama banner beranda |
| `hero_description` | `text` | `NULL` | `NULL` | — | Sub-deskripsi pada hero beranda |
| `about_title` | `varchar(150)` | `NOT NULL` | `'About Us'` | — | Judul halaman Tentang Kami |
| `about_subtitle` | `varchar(255)` | `NULL` | `NULL` | — | Subjudul halaman Tentang Kami |
| `about_mission_eyebrow` | `varchar(150)` | `NOT NULL` | `'Our Mission'` | — | Label kecil seksi misi |
| `about_mission_title` | `varchar(255)` | `NOT NULL` | `'Connecting the Badminton Community'` | — | Judul seksi misi |
| `about_paragraph_1` | `text` | `NULL` | `NULL` | — | Paragraf 1 halaman Tentang Kami |
| `about_paragraph_2` | `text` | `NULL` | `NULL` | — | Paragraf 2 halaman Tentang Kami |
| `contact_address` | `varchar(255)` | `NULL` | `NULL` | — | Alamat sekretariat/GOR |
| `contact_email` | `varchar(150)` | `NULL` | `NULL` | — | Alamat email kontak |
| `contact_phone` | `varchar(50)` | `NULL` | `NULL` | — | Nomor telepon/WhatsApp kontak |
| `social_facebook` | `varchar(255)` | `NULL` | `NULL` | — | Tautan Facebook |
| `social_instagram` | `varchar(255)` | `NULL` | `NULL` | — | Tautan Instagram |
| `social_youtube` | `varchar(255)` | `NULL` | `NULL` | — | Tautan YouTube |
| `social_twitter` | `varchar(255)` | `NULL` | `NULL` | — | Tautan Twitter / X |
| `updated_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembaruan terakhir (`ON UPDATE`) |

---

### 3.3. Tabel `clubs`
Menyimpan data induk Perkumpulan Bulutangkis (PB / Klub).

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik klub |
| `club_name` | `varchar(150)` | `NOT NULL` | — | — | Nama klub / PB |
| `slug` | `varchar(191)` | `NOT NULL` | — | `UNIQUE KEY (slug)` | Slug URL ramah SEO (`/club/{slug}`) |
| `city` | `varchar(100)` | `NOT NULL` | — | — | Kota asal klub |
| `description` | `text` | `NULL` | `NULL` | — | Profil singkat klub |
| `logo` | `varchar(255)` | `NULL` | `NULL` | — | Nama file logo di `uploads/clubs/` |
| `primary_color` | `varchar(7)` | `NOT NULL` | `'#1d5fd6'` | — | Warna utama hex (`#rrggbb`) untuk bingkai foto & tema kartu |
| `secondary_color` | `varchar(7)` | `NOT NULL` | `'#0b2c6b'` | — | Warna sekunder hex (`#rrggbb`) |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembuatan data |

---

### 3.4. Tabel `players`
Menyimpan data profil individu pemain bulutangkis.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik pemain |
| `club_id` | `int(11)` | `NULL` | `NULL` | `FK -> clubs.id` (`SET NULL`) | Klub tempat bernaung (`NULL` = independen) |
| `photo` | `varchar(255)` | `NULL` | `NULL` | — | Nama file foto di `uploads/players/` |
| `full_name` | `varchar(150)` | `NOT NULL` | — | — | Nama lengkap pemain |
| `slug` | `varchar(191)` | `NOT NULL` | — | `UNIQUE KEY (slug)` | Slug URL profil (`/player/{slug}`) |
| `gender` | `enum('Male','Female')` | `NOT NULL` | — | — | Jenis kelamin (menentukan kelayakan kategori ELO) |
| `birth_date` | `date` | `NOT NULL` | — | — | Tanggal lahir (menentukan batas kategori Junior ≤ 19 tahun) |
| `phone` | `varchar(20)` | `NULL` | `NULL` | — | Nomor telepon/HP pemain |
| `address` | `text` | `NULL` | `NULL` | — | Alamat tempat tinggal |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pendaftaran pemain |

---

### 3.5. Tabel `player_ratings`
Menyimpan posisi ELO Rating terkini, Grade manual, dan rekap jumlah menang/kalah setiap pemain **per kategori ELO**.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID baris rating |
| `player_id` | `int(11)` | `NOT NULL` | — | `FK -> players.id` (`CASCADE`) | Pemain pemilik rating |
| `category` | `enum('singles', 'mens_doubles', 'womens_doubles', 'mixed_doubles', 'mens_doubles_junior', 'womens_doubles_junior')` | `NOT NULL` | — | `UNIQUE KEY player_category (player_id, category)` | Kategori nomor pertandingan |
| `rating` | `int(11)` | `NOT NULL` | `1500` (di-override kode ke `GRADE_STARTING_RATING`) | — | Poin ELO saat ini (`A=1000`, `B=800`, `C=500`, `D=0`, atau `0` jika beda gender) |
| `grade` | `enum('A','B','C','D')` | `NOT NULL` | `'C'` | — | Grade manual yang ditetapkan Admin |
| `matches_played` | `int(11)` | `NOT NULL` | `0` | — | Total pertandingan selesai di kategori ini |
| `wins` | `int(11)` | `NOT NULL` | `0` | — | Total menang di kategori ini |
| `losses` | `int(11)` | `NOT NULL` | `0` | — | Total kalah di kategori ini |
| `updated_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembaruan rating terakhir |

---

### 3.6. Tabel `player_bonus_points`
Menyimpan poin bonus ELO dari prestasi turnamen (`Juara 1` = +150, `Juara 2` = +100, `Semifinalis` = +50) secara terpisah dari hasil pertandingan agar poin bonus tetap bertahan ketika dilakukan *Recalculate All Ratings*.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik bonus poin |
| `player_id` | `int(11)` | `NOT NULL` | — | `FK -> players.id` (`CASCADE`) | Pemain penerima bonus |
| `category` | `enum('singles', 'mens_doubles', 'womens_doubles', 'mixed_doubles', 'mens_doubles_junior', 'womens_doubles_junior')` | `NOT NULL` | — | `UNIQUE KEY uniq_bonus (player_id, category, event_id, reason)` | Kategori ELO yang menerima tambahan poin |
| `event_id` | `int(11)` | `NULL` | `NULL` | `FK -> events.id` (`SET NULL`) | Turnamen tempat prestasi diraih |
| `points` | `int(11)` | `NOT NULL` | — | — | Nilai poin bonus (`150`, `100`, `50`) |
| `reason` | `varchar(150)` | `NOT NULL` | — | — | Label pencapaian (`'Juara 1'`, `'Juara 2'`, `'Semifinalis'`) |
| `created_at` | `timestamp` | `NULL` | `current_timestamp()` | — | Waktu pencatatan bonus |

---

### 3.7. Tabel `events`
Menyimpan informasi induk turnamen/kejuaraan.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik event |
| `event_name` | `varchar(191)` | `NOT NULL` | — | — | Nama kejuaraan/turnamen |
| `slug` | `varchar(191)` | `NOT NULL` | — | `UNIQUE KEY (slug)` | Slug URL publik (`/event/{slug}`) |
| `location` | `varchar(191)` | `NULL` | `NULL` | — | Lokasi/GOR tempat pertandingan |
| `start_date` | `date` | `NOT NULL` | — | — | Tanggal mulai turnamen |
| `end_date` | `date` | `NULL` | `NULL` | — | Tanggal berakhir turnamen |
| `description` | `text` | `NULL` | `NULL` | — | Deskripsi/info pendaftaran turnamen |
| `banner` | `varchar(255)` | `NULL` | `NULL` | — | File gambar poster/banner di `uploads/events/` |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembuatan event |

---

### 3.8. Tabel `event_participants`
Menyimpan daftar peserta (atau pasangan ganda) yang terdaftar pada suatu kategori di dalam event.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID kepesertaan (direferensikan oleh slot bagan) |
| `event_id` | `int(11)` | `NOT NULL` | — | `FK -> events.id` (`CASCADE`) | Event tempat peserta mendaftar |
| `player_id` | `int(11)` | `NOT NULL` | — | `FK -> players.id` (`CASCADE`) | Pemain pertama (utama) |
| `category` | `varchar(100)` | `NOT NULL` | — | `UNIQUE KEY event_player_category (event_id, player_id, category)` | Nama kategori event (mis. `'Ganda Putra'`, `'Ganda Putri'`, `'Ganda Putra Junior'`) |
| `partner_id` | `int(11)` | `NULL` | `NULL` | `FK -> players.id` (`SET NULL`) | Pemain kedua (pasangan ganda), `NULL` jika nomor tunggal |
| `seed_number` | `int(11)` | `NULL` | `NULL` | — | Nomor urut hasil undian (*seed*) |
| `achievement` | `varchar(100)` | `NULL` | `NULL` | — | Capaian prestasi (`'Juara 1'`, `'Juara 2'`, `'Semifinalis'`, dll.) |
| `notes` | `varchar(255)` | `NULL` | `NULL` | — | Catatan kepesertaan |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pendaftaran peserta |

---

### 3.9. Tabel `bracket_matches`
Menyimpan pohon pertandingan gugur (*single-elimination bracket*), penjadwalan lapangan, indikator *live*, skor, dan pemenang untuk setiap partai di dalam event.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik partai di bagan |
| `event_id` | `int(11)` | `NOT NULL` | — | `FK -> events.id` (`CASCADE`) | Event pemilik bagan |
| `category` | `varchar(100)` | `NOT NULL` | — | — | Kategori pertandingan pada event |
| `round_number` | `int(11)` | `NOT NULL` | `1` | — | Urutan babak (`1`, `2`, `3`, ..., babak tertinggi = Final) |
| `round_name` | `varchar(100)` | `NOT NULL` | — | — | Nama babak (`'Babak 1'`, `'Perempat Final'`, `'Semifinal'`, `'Final'`) |
| `match_order` | `int(11)` | `NOT NULL` | `1` | — | Nomor urut partai di dalam babak tersebut (`#1`, `#2`, dst.) |
| `slot1_participant_id` | `int(11)` | `NULL` | `NULL` | `FK -> event_participants.id` (`SET NULL`) | Peserta langsung di Slot 1 (untuk Babak 1 / *seeded bye*) |
| `slot1_source_match_id` | `int(11)` | `NULL` | `NULL` | `FK -> bracket_matches.id` (`SET NULL`) | *Self-referencing FK*: Slot 1 diisi oleh pemenang dari partai `bracket_matches.id` ini |
| `slot2_participant_id` | `int(11)` | `NULL` | `NULL` | `FK -> event_participants.id` (`SET NULL`) | Peserta langsung di Slot 2 |
| `slot2_source_match_id` | `int(11)` | `NULL` | `NULL` | `FK -> bracket_matches.id` (`SET NULL`) | *Self-referencing FK*: Slot 2 diisi oleh pemenang dari partai `bracket_matches.id` ini |
| `match_date` | `date` | `NULL` | `NULL` | — | Tanggal jadwal pertandingan |
| `match_time` | `time` | `NULL` | `NULL` | — | Jam jadwal pertandingan |
| `court` | `varchar(50)` | `NULL` | `NULL` | — | Lapangan tempat bertanding (mis. `'Lapangan 1'`) |
| `status` | `enum('scheduled', 'ongoing', 'completed', 'walkover')` | `NOT NULL` | `'scheduled'` | — | Status partai (`ongoing` memicu lencana **LIVE**) |
| `score` | `varchar(50)` | `NULL` | `NULL` | — | String skor set lengkap (mis. `'21-15, 21-18'`) |
| `winner_slot` | `tinyint(4)` | `NULL` | `NULL` | — | Pemenang partai: `1` (Slot 1) atau `2` (Slot 2) |
| `notes` | `varchar(255)` | `NULL` | `NULL` | — | Catatan tambahan partai |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembuatan partai |
| `updated_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembaruan terakhir (`ON UPDATE`) |

---

### 3.10. Tabel `event_challonge_links`
Menyimpan tautan turnamen publik Challonge yang disematkan sebagai *iframe* pada halaman event publik.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik tautan Challonge |
| `event_id` | `int(11)` | `NOT NULL` | — | `FK -> events.id` (`CASCADE`) | Event terkait |
| `category` | `varchar(100)` | `NULL` | `NULL` | — | Kategori spesifik, atau `NULL` jika tampil untuk seluruh event |
| `title` | `varchar(150)` | `NOT NULL` | `''` | — | Judul kotak bagan Challonge |
| `challonge_url` | `varchar(255)` | `NOT NULL` | — | — | URL turnamen Challonge yang telah dinormalisasi (`https://challonge.com/{id}`) |
| `sort_order` | `int(11)` | `NOT NULL` | `0` | — | Urutan tampilan |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu penambahan tautan |

---

### 3.11. Tabel `matches`
Menyimpan catatan pertandingan resmi (*Rated Match Record*) yang menjadi sumber perhitungan ELO Rating. Baris pada tabel ini dapat berasal dari input mandiri (`admin/matches/create.php`) atau hasil sinkronisasi otomatis dari `bracket_matches` (`sync_bracket_category_results()`).

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik pertandingan resmi |
| `event_id` | `int(11)` | `NULL` | `NULL` | `FK -> events.id` (`SET NULL`) | Turnamen terkait (`NULL` jika pertandingan mandiri/persahabatan) |
| `bracket_match_id` | `int(11)` | `NULL` | `NULL` | `UNIQUE KEY`, `FK -> bracket_matches.id` (`CASCADE`) | Tautan 1-ke-1 ke partai bagan. Jika tidak `NULL`, baris dikunci dari edit/hapus manual di menu Matches |
| `category` | `enum('singles', 'mens_doubles', 'womens_doubles', 'mixed_doubles', 'mens_doubles_junior', 'womens_doubles_junior')` | `NOT NULL` | — | — | Kategori ELO pertandingan |
| `match_date` | `date` | `NOT NULL` | — | — | Tanggal pertandingan (acuan urutan kronologis *replay* ELO) |
| `score_team1` | `varchar(50)` | `NULL` | `NULL` | — | Skor Tim 1 (diisi pada input match mandiri) |
| `score_team2` | `varchar(50)` | `NULL` | `NULL` | — | Skor Tim 2 (diisi pada input match mandiri) |
| `winner_team` | `tinyint(4)` | `NOT NULL` | — | — | Tim pemenang (`1` atau `2`) |
| `notes` | `varchar(255)` | `NULL` | `NULL` | — | Catatan (atau info sinkronisasi & skor dari bracket) |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pencatatan |

---

### 3.12. Tabel `match_players`
Tabel *junction* yang memetakan pemain ke dalam Tim 1 atau Tim 2 pada setiap pertandingan di `matches`, sekaligus menyimpan *snapshot* perubahan ELO Rating dari pertandingan tersebut.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID baris keterlibatan pemain |
| `match_id` | `int(11)` | `NOT NULL` | — | `FK -> matches.id` (`CASCADE`) | Referensi ke pertandingan |
| `player_id` | `int(11)` | `NOT NULL` | — | `FK -> players.id` (`CASCADE`) | Referensi ke pemain |
| `team` | `tinyint(4)` | `NOT NULL` | — | — | Nomor tim (`1` atau `2`) |
| `rating_before` | `int(11)` | `NOT NULL` | `1500` | — | Nilai ELO pemain sebelum pertandingan ini |
| `rating_after` | `int(11)` | `NOT NULL` | `1500` | — | Nilai ELO pemain setelah pertandingan ini |
| `rating_change` | `int(11)` | `NOT NULL` | `0` | — | Selisih poin ELO (`+` / `-`) yang diperoleh dari pertandingan ini |

---

### 3.13. Tabel `articles`
Menyimpan konten berita dan artikel pada portal publik.

| Kolom | Tipe Data Aktual | Nullable | Default | Kunci / Indeks | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `int(11)` | `NOT NULL` | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik artikel |
| `title` | `varchar(200)` | `NOT NULL` | — | — | Judul artikel |
| `slug` | `varchar(191)` | `NOT NULL` | — | `UNIQUE KEY (slug)` | Slug URL artikel (`/article/{slug}`) |
| `thumbnail` | `varchar(255)` | `NULL` | `NULL` | — | Nama file gambar di `uploads/articles/` |
| `excerpt` | `varchar(300)` | `NULL` | `NULL` | — | Ringkasan singkat artikel |
| `content` | `mediumtext` | `NOT NULL` | — | — | Isi lengkap artikel |
| `author` | `varchar(100)` | `NOT NULL` | — | — | Nama penulis |
| `status` | `enum('draft','published')` | `NOT NULL` | `'draft'` | — | Status publikasi |
| `created_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembuatan |
| `updated_at` | `timestamp` | `NOT NULL` | `current_timestamp()` | — | Waktu pembaruan (`ON UPDATE`) |

---

## 4. Ringkasan Foreign Key Constraints & Perilaku Penghapusan (`ON DELETE`)

Pemahaman atas aturan `ON DELETE` pada database ini sangat krusial sebelum merancang fitur impor atau mutasi data:

1. **Penghapusan Event (`DELETE FROM events`):**
   - `event_participants` → **`ON DELETE CASCADE`** (seluruh peserta event tersebut ikut terhapus).
   - `bracket_matches` → **`ON DELETE CASCADE`** (seluruh bagan partai di event tersebut ikut terhapus, dan karena `matches.bracket_match_id` juga `ON DELETE CASCADE`, seluruh *Match Record* yang berasal dari bagan event tersebut ikut terhapus).
   - `event_challonge_links` → **`ON DELETE CASCADE`**.
   - `matches.event_id` → **`ON DELETE SET NULL`** (untuk pertandingan manual di luar bagan yang hanya ditautkan ke nama event).
   - `player_bonus_points.event_id` → **`ON DELETE SET NULL`**.
2. **Penghapusan Peserta Event (`DELETE FROM event_participants`):**
   - `bracket_matches.slot1_participant_id` & `slot2_participant_id` → **`ON DELETE SET NULL`** (slot pada bagan otomatis kosong kembali tanpa menghapus baris partainya).
3. **Penghapusan Partai Bagan (`DELETE FROM bracket_matches`):**
   - `bracket_matches.slot1_source_match_id` & `slot2_source_match_id` pada babak berikutnya → **`ON DELETE SET NULL`**.
   - `matches.bracket_match_id` → **`ON DELETE CASCADE`** (catatan pertandingan di *Match Record* beserta `match_players`-nya otomatis ikut terhapus).
4. **Penghapusan Pemain (`DELETE FROM players`):**
   - `player_ratings`, `player_bonus_points`, `match_players` → **`ON DELETE CASCADE`**.
   - `event_participants.player_id` → **`ON DELETE CASCADE`**, sedangkan `event_participants.partner_id` → **`ON DELETE SET NULL`**.

---

## 5. Daftar Tabel Warisan (*Deprecated / Legacy Tables — 10 Tabel*)

Di dalam `DATABASE/BACKUP_DATABASE_tarkam_db.sql`, masih terdapat 10 tabel dari fitur lama **Manajemen Shuttlecock, Kasir, dan Dompet Pemain (Saldo/Bon)** yang telah dideprekasi (dan disiapkan skrip penghapusannya secara dikomentari di `WEBSITE/database/migration_2026_10_update.sql`):

| Nama Tabel Legacy | Fungsi Lama | Relasi Foreign Key |
| :--- | :--- | :--- |
| `shuttlecock_products` | Master produk kok & harga per biji | — |
| `shuttlecock_stock_transactions` | Mutasi stok kok (`IN`, `USED`, `DAMAGED`, dll.) | `product_id -> shuttlecock_products.id`, `created_by -> admins.id` |
| `shuttlecock_usage` | Pencatatan pemakaian kok per gim | `product_id -> shuttlecock_products.id`, `created_by -> admins.id` |
| `shuttlecock_usage_players` | Pembagian tagihan kok ke pemain (`LUNAS`, `BON`, dll.) | `usage_id -> shuttlecock_usage.id`, `player_id -> players.id` |
| `shuttlecock_receipts` | Nota harian pemakaian kok | `created_by -> admins.id` |
| `shuttlecock_receipt_games` | Detail gim di dalam nota kok | `receipt_id -> shuttlecock_receipts.id` |
| `shuttlecock_receipt_game_players` | Daftar nama pemain per gim pada nota kok | `game_id -> shuttlecock_receipt_games.id` |
| `shuttlecock_player_payments` | Pembayaran tagihan kok oleh pemain | `player_id -> players.id`, `created_by -> admins.id` |
| `player_wallets` | Saldo deposit dan utang (`bon`) pemain | `player_id -> players.id` |
| `player_financial_transactions` | Buku besar mutasi saldo dan bon pemain | `player_id -> players.id`, `created_by -> admins.id` |
