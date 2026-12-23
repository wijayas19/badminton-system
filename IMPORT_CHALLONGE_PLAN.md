# IMPORT CHALLONGE PLAN — Rencana Arsitektur & Implementasi Fitur Import Bagan Challonge

> **Catatan Arsitektur:** Dokumen ini berisi rancangan teknis lengkap untuk mengembangkan fitur **Import Turnamen Challonge** ke dalam sistem manajemen bulutangkis **PB Kuda Terbang**, berdasarkan hasil audit atas struktur database dan mesin `bracket.php` / `elo.php` yang sudah ada. Sesuai instruksi audit, **belum ada kode aplikasi atau database yang diubah pada tahap ini**.

---

## 1. Analisis Kondisi Saat Ini (*Status Quo*) vs Kebutuhan Pengembangan

### 1.1. Kondisi Saat Ini (Hanya *Iframe Embed*)
Saat ini, integrasi Challonge pada proyek (`WEBSITE/admin/events/challonge_save.php`, `challonge_delete.php`, dan fungsi `challonge_parse_url()` / `render_challonge_embed()` di `WEBSITE/includes/bracket.php`) hanya bekerja sebagai **penyemat tampilan (*Link-Only Iframe Embed*)**:
1. Admin menempelkan URL publik Challonge (mis. `https://challonge.com/namaturnamen`) ke tabel `event_challonge_links`.
2. Halaman publik `event.php` menampilkan `<iframe src="https://challonge.com/{id}/module">`.

**Keterbatasan Utama Pendekatan *Iframe Embed*:**
- **Tidak Terintegrasi dengan ELO Rating:** Hasil menang-kalah dan skor pertandingan di dalam *iframe* Challonge tidak tersimpan di tabel `bracket_matches`, `matches`, maupun `match_players`. Akibatnya, **ELO Rating pemain tidak berubah**.
- **Tidak Masuk ke Profil & Riwayat Pemain:** Pertandingan di Challonge tidak muncul pada tab *Match History*, *Event History*, statistik *Partner*, maupun *Head-to-Head* di halaman profil pemain (`player.php`).
- **Tidak Ada Deteksi Juara & Bonus Poin Otomatis:** Pemenang turnamen di Challonge tidak otomatis memperoleh label `achievement` (`Juara 1`, `Juara 2`, `Semifinalis`) di `event_participants` dan tidak mendapatkan poin bonus (+150 / +100 / +50) di `player_bonus_points`.

### 1.2. Tujuan Fitur *Import Challonge*
Membangun alur impor terstruktur yang menarik data **Peserta/Pasangan**, **Struktur Pohon Babak (*Bracket Tree*)**, **Jadwal**, **Skor**, dan **Pemenang** dari Challonge ke dalam tabel native sistem (`event_participants` & `bracket_matches`), lalu memanggil fungsi sinkronisasi yang sudah ada (`sync_bracket_category_results()`) sehingga:
1. Bagan visual native (`render_bracket_html()` + `bracket.js`) langsung terbentuk lengkap dengan garis konektor SVG.
2. Seluruh partai yang sudah selesai di Challonge otomatis masuk ke *Match Record* (`matches` & `match_players`).
3. Gelar `Juara 1`, `Juara 2`, dan `Semifinalis` beserta bonus poin ELO (+150, +100, +50) otomatis diberikan.
4. ELO Rating seluruh pemain yang terlibat otomatis dihitung ulang secara akurat (`recalculate_category_ratings()`).

---

## 2. Kesesuaian Arsitektur Database Saat Ini dengan Struktur Data Challonge

Hasil audit menunjukkan bahwa desain tabel `bracket_matches` di database PB Kuda Terbang **sudah 100% kompatibel** dengan struktur graf pertandingan milik Challonge tanpa memerlukan perombakan tabel inti:

| Konsep / Field di Challonge | Padanan di Sistem PB Kuda Terbang | Mekanisme Pemetaan (*Mapping*) |
| :--- | :--- | :--- |
| **Tournament URL / Slug** (`subdomain` + `tournament_id`) | `challonge_parse_url()` (`includes/bracket.php`) | Fungsi parser yang sudah ada dapat langsung digunakan kembali untuk mengekstrak `subdomain` dan `id` turnamen dari berbagai format URL Challonge. |
| **Participant** (`id`, `name` / `display_name`, `seed`) | `event_participants` (`id`, `player_id`, `partner_id`, `seed_number`) | Nama pasangan ganda di Challonge (mis. `"Pemain A / Pemain B"`) dipecah menjadi 2 nama individu, dicocokkan ke `players.id`, lalu disimpan sebagai 1 baris di `event_participants` beserta `seed_number = seed`. |
| **Match Round** (`round` integer: `1, 2, 3...`) | `bracket_matches.round_number` & `round_name` | Nilai `round` positif dipetakan langsung ke `round_number`. Nama babak (`round_name`) dihitung otomatis dari jarak terhadap babak puncak (`Final`, `Semifinal`, `Perempat Final`, `Babak 1`, dst.). |
| **Match Order** (`suggested_play_order` / urutan per babak) | `bracket_matches.match_order` | Diurutkan mulai dari `1..N` di dalam masing-masing `round_number`. |
| **Prerequisite Match** (`player1_prereq_match_id`, `player2_prereq_match_id`) | `bracket_matches.slot1_source_match_id`, `slot2_source_match_id` | **Identik secara arsitektural!** Jika sebuah slot di Challonge berasal dari pemenang partai sebelumnya (`prereq_match_id` ada dan bukan *loser*), maka `slot*_source_match_id` diisi dengan `bracket_matches.id` dari partai prasyarat tersebut. |
| **Direct Participant / Seeded Bye** (`player1_id` / `player2_id` tanpa `prereq_match_id`) | `bracket_matches.slot1_participant_id`, `slot2_participant_id` | Diisi dengan `event_participants.id` hasil pemetaan peserta (baik untuk partai Babak 1 maupun peserta unggulan yang mendapat *BYE* langsung ke Babak 2). |
| **Match State** (`pending`, `open`, `complete`) | `bracket_matches.status` (`scheduled`, `ongoing`, `completed`, `walkover`) | `complete` $\rightarrow$ `completed` (atau `walkover` jika skor kosong/WO); `open` / `pending` $\rightarrow$ `scheduled`. |
| **Match Score** (`scores_csv`, mis. `"21-15,21-18"`) | `bracket_matches.score` (`varchar(50)`) | Dinormalisasi menjadi `"21-15, 21-18"` (dengan spasi setelah koma agar rapi di UI). |
| **Match Winner** (`winner_id`) | `bracket_matches.winner_slot` (`1` atau `2`) | Jika `winner_id === player1_id` $\rightarrow$ `1`; jika `winner_id === player2_id` $\rightarrow$ `2`. |

---

## 3. Strategi Pengambilan Data Challonge (*Dual-Source Ingestion*)

Untuk memastikan fitur impor tetap dapat digunakan di berbagai kondisi (baik ketika Admin memiliki API Key Challonge maupun ketika mengimpor turnamen dari file/tautan publik), direkomendasikan mendukung **2 metode input**:

### Metode A: Integrasi Langsung via Challonge REST API v1 (Rekomendasi Utama)
- **Endpoint Resmi:**
  `GET https://api.challonge.com/v1/tournaments/{tournament_identifier}.json?include_participants=1&include_matches=1`
  - Jika URL memiliki subdomain organisasi (mis. `https://pbkudaterbang.challonge.com/gandaputra2026`), maka `{tournament_identifier}` otomatis diformat menjadi `pbkudaterbang-gandaputra2026`.
- **Autentikasi API Key:**
  - Menggunakan parameter query `?api_key=...` atau HTTP Basic Auth melalui `cURL` di sisi server PHP.
  - **Penyimpanan Kredensial Aman:** API Key disimpan di konfigurasi server (atau kolom terproteksi di pengaturan sistem dengan input bertipe `password` / disamarkan `********` di layar Admin) dan **tidak pernah** dikirim atau ditampilkan ke browser pengunjung publik.

### Metode B: Fallback Tanpa API Key (Ekstraksi JSON Publik / Upload File JSON)
- Apabila penyelenggara turnamen tidak memiliki API Key Challonge (hanya memiliki link publik seperti konsep `challonge_save.php` saat ini), sistem dapat menyediakan:
  1. **Parser Halaman/Data Publik Challonge:** Mengambil struktur JSON tersemat (`window._initialStoreState` / `TournamentStore`) dari halaman publik Challonge atau mengunggah file `.json` / `.csv` hasil ekspor turnamen.
  2. Kedua sumber (Metode A & Metode B) dinormalisasi ke dalam struktur array PHP standar yang sama (`NormalizedTournamentDTO`) sebelum masuk ke tahap pratinjau.

---

## 4. Desain Alur Kerja 3-Langkah (*3-Step Import Workflow*)

Mengikuti pola UX yang sudah terbukti aman pada modul **Import Pemain CSV (`WEBSITE/admin/players/import.php`)**, fitur Import Challonge dirancang dalam **3 langkah transaksional**:

```mermaid
flowchart TD
    S1["Langkah 1: Form Sumber Import (admin/events/challonge_import.php)"] --> S1A["Pilih Event, Kategori Event, & Masukkan URL Challonge / File JSON"]
    S1A --> S2["Langkah 2: Halaman Preview & Pemetaan Pemain (Belum Ada Data Disimpan ke DB)"]
    S2 --> S2A["Parser memecah nama pasangan ganda Challonge ('Pemain 1 / Pemain 2')"]
    S2A --> S2B["Pencocokan otomatis (Auto-Match) ke tabel players berdasarkan nama & gender kategori"]
    S2B --> S2C["Admin meninjau/mengubah dropdown pemetaan pemain atau mencentang 'Buat Pemain Baru Otomatis'"]
    S2C --> S2D["Pratinjau struktur babak (Round 1..Final), jumlah match selesai, & calon penerima Juara 1/2/Semifinalis"]
    S2D --> S3["Langkah 3: Konfirmasi & Eksekusi Transaksi Database (mysqli::begin_transaction)"]
    S3 --> S3A["1. Buat pemain baru (jika dicentang) + initialize_player_grades() + sync_player_category_ratings()"]
    S3A --> S3B["2. Insert/Update event_participants & simpan peta challonge_participant_id -> ep.id"]
    S3B --> S3C["3. Insert bracket_matches urut dari Round 1..Final & petakan prereq_match_id -> slot*_source_match_id"]
    S3C --> S3D["4. Panggil sync_bracket_category_results($conn, $eventId, $category)"]
    S3D --> S3E["5. Commit Transaksi & Redirect ke bracket.php dengan laporan sukses"]
```

---

## 5. Rincian Teknis Setiap Tahap Pemrosesan

### 5.1. Algoritma Pemecahan Nama Pasangan Ganda (*Doubles Name Splitter*)
Di Challonge, panitia biasanya menuliskan satu pasangan ganda dalam satu baris nama peserta dengan beragam variasi pemisah. Fungsi helper `challonge_split_pair_name(string $rawName, bool $isDoubles)` akan menanganinya dengan aturan:
1. **Pembersihan Informasi Tambahan:**
   - Mengekstrak nama klub/PB jika ditulis di dalam tanda kurung di akhir nama, misal `"Budi Santoso / Andi Wijaya (PB Kuda Terbang)"` $\rightarrow$ nama pasangan `"Budi Santoso / Andi Wijaya"`, catatan klub `"PB Kuda Terbang"`.
   - Menghapus nomor urut di awal string jika ada (mis. `"1. Budi / Andi"` $\rightarrow$ `"Budi / Andi"`).
2. **Pemisahan Pemisah Ganda (*Delimiter Splitting*):**
   - Jika kategori adalah nomor ganda (`Ganda Putra`, `Ganda Putri`, `Ganda Putra Junior`, `Ganda Veteran`), pecah string berdasarkan urutan prioritas delimiter:
     1. Garis miring: `'/'` (contoh: `"Budi / Andi"`)
     2. Simbol ampersand atau tambah: `'&'`, `'+'` (contoh: `"Budi & Andi"`)
     3. Tanda hubung dengan spasi: `' - '`, `' – '` (contoh: `"Budi - Andi"`)
     4. Kata penghubung: `' dan '`, `' with '` (case-insensitive)
3. **Pencocokan ke Tabel `players` (*Player Resolution*):**
   - **Prioritas 1 (Exact Match):** `LOWER(TRIM(players.full_name)) === LOWER(TRIM($parsedName))` dengan filter gender yang sesuai kategori (`Male` untuk `Ganda Putra`, `Female` untuk `Ganda Putri`).
   - **Prioritas 2 (Similarity / Substring Match):** Jika nama di Challonge berupa nama panggilan/singkat (mis. `"Budi S."` vs `"Budi Santoso"`), sistem memberikan *suggestion* kandidat terdekat di dropdown pratinjau.
   - **Prioritas 3 (Auto-Create New Player):** Jika pemain benar-benar baru dan Admin mencentang opsi *"Buat pemain baru otomatis jika belum terdaftar"*, sistem akan membuat baris baru di `players` dengan:
     - `gender`: Otomatis `'Male'` untuk `Ganda Putra` / `Ganda Putra Junior`, atau `'Female'` untuk `Ganda Putri`.
     - `birth_date`: Default tanggal lahir dewasa (atau junior jika kategori `Ganda Putra Junior`) yang dapat diedit kemudian.
     - `grade`: Default `'C'` (`PLAYER_GRADE_DEFAULT`) atau sesuai pilihan Admin di layar pratinjau.

### 5.2. Algoritma Konversi Pohon Pertandingan (`bracket_matches`)
Saat menyimpan partai dari Challonge ke `bracket_matches`:
1. **Filter & Urutkan Partai:**
   - Ambil seluruh partai dengan `round >= 1` (*Winners Bracket* / *Single Elimination*).
   - Urutkan berdasarkan `round ASC`, lalu `suggested_play_order ASC` (atau `id ASC`).
   - Hitung `$maxRound = max(array_column($matches, 'round'))` dan jumlah partai per babak `$countByRound[$r]`.
2. **Penentuan `round_name` Otomatis:**
   ```php
   function challonge_resolve_round_name(int $round, int $maxRound, int $matchesInRound): string {
       if ($round === $maxRound && $matchesInRound === 1) return 'Final';
       if ($round === $maxRound - 1 && $matchesInRound <= 2) return 'Semifinal';
       if ($round === $maxRound - 2 && $matchesInRound <= 4) return 'Perempat Final';
       if ($matchesInRound === 8)  return 'Babak 16 Besar';
       if ($matchesInRound === 16) return 'Babak 32 Besar';
       return 'Babak ' . $round;
   }
   ```
3. **Resolusi Slot 1 & Slot 2 (`participant_id` vs `source_match_id`):**
   Karena partai diinsert berurutan dari `round = 1` naik hingga `$maxRound`, setiap partai prasyarat di babak sebelumnya **pasti sudah diinsert lebih dulu** dan ID lokalnya sudah tercatat di `$matchIdMap[$challongeMatchId]`:
   - **Untuk Slot 1:**
     - Jika `!empty($cm['player1_prereq_match_id'])` dan `!($cm['player1_is_prereq_match_loser'] ?? false)` serta terdaftar di `$matchIdMap`:
       - `$slot1SourceMatchId = $matchIdMap[$cm['player1_prereq_match_id']]`
       - `$slot1ParticipantId = null`
     - Sebaliknya, jika `!empty($cm['player1_id'])` dan terdaftar di `$participantIdMap`:
       - `$slot1ParticipantId = $participantIdMap[$cm['player1_id']]`
       - `$slot1SourceMatchId = null`
     - Jika keduanya kosong:
       - Keduanya `null` (otomatis terdeteksi sebagai `BYE` oleh `resolve_bracket_entry()`).
   - **Untuk Slot 2:** Menggunakan logika yang sama persis untuk `player2_prereq_match_id` dan `player2_id`.
4. **Penentuan Status, Skor, dan `winner_slot`:**
   - Jika `$cm['state'] === 'complete'` dan `!empty($cm['winner_id'])`:
     - Jika `$cm['winner_id'] == $cm['player1_id']` $\rightarrow$ `$winnerSlot = 1`.
     - Jika `$cm['winner_id'] == $cm['player2_id']` $\rightarrow$ `$winnerSlot = 2`.
     - Skor diformat dari `$cm['scores_csv']` (misal `"21-15,21-18"` $\rightarrow$ `"21-15, 21-18"`).
     - Jika skor mengandung `'0-0'` atau kosong pada partai selesai, status dapat ditandai sebagai `'walkover'`, selain itu `'completed'`.
   - Jika `$cm['state'] !== 'complete'`:
     - `$status = 'scheduled'`, `$winnerSlot = null`, `$score = null`.

### 5.3. Integrasi dengan Mesin ELO & Prestasi (`sync_bracket_category_results`)
Begitu seluruh baris `event_participants` dan `bracket_matches` selesai ditulis di dalam transaksi database, pemanggilan satu baris fungsi yang sudah ada di `WEBSITE/includes/elo.php`:
```php
$syncNotes = sync_bracket_category_results($conn, $eventId, $category);
```
akan langsung menangani seluruh pekerjaan hilir tanpa duplikasi logika:
- Memvalidasi setiap partai yang selesai menggunakan `resolve_bracket_entry()` dan `validate_match_players()`.
- Menyimpan catatan pertandingan ke `matches` (dengan penanda `bracket_match_id`) dan 4 baris pemain ke `match_players`.
- Menentukan pasangan peraih `Juara 1`, `Juara 2`, dan `Semifinalis` dari babak Final dan Semifinal, memperbarui kolom `event_participants.achievement`, serta memberikan poin bonus (+150, +100, +50) ke `player_bonus_points`.
- Menjalankan *replay* kronologis ELO Rating (`recalculate_category_ratings()`) untuk kategori tersebut.

---

## 6. Penanganan Kasus Khusus (*Edge Cases*) & Mitigasi Risiko

| No | Kasus Khusus (*Edge Case*) | Dampak Potensial | Solusi & Mitigasi pada Rancangan |
| :--- | :--- | :--- | :--- |
| 1 | **Re-import / Update Turnamen yang Sedang Berjalan** | Jika admin mengimpor ulang turnamen Challonge yang sama ketika ada skor babak baru yang selesai, peserta dan partai bisa terduplikasi. | Sediakan opsi **"Ganti / Sinkronkan Ulang Bagan Kategori Ini"**: sebelum menginsert `bracket_matches` baru untuk `(event_id, category)`, hapus `bracket_matches` lama pada kategori tersebut (yang otomatis membersihkan `matches` terkait via `ON DELETE CASCADE`), sementara `event_participants` di-upsert menggunakan `ON DUPLICATE KEY UPDATE`. |
| 2 | **Urutan Tanggal Pertandingan (`match_date`) untuk Replay ELO** | Di Challonge, seluruh partai mungkin diselesaikan pada hari yang sama atau hanya memiliki timestamp `completed_at` / `updated_at`. | Ambil tanggal dari `completed_at` / `started_at` pada JSON Challonge; jika kosong, gunakan `events.start_date`. Karena `recalculate_category_ratings()` mengurutkan berdasarkan `ORDER BY match_date ASC, id ASC`, dan partai diinsert urut dari Babak 1 hingga Final (`id` meningkat sesuai babak), urutan kronologis *replay* ELO dijamin **selalu urut dari Babak 1 ke Final**. |
| 3 | **Turnamen *Double Elimination* / *Round Robin* / *Third Place Match*** | Challonge memiliki `round < 0` untuk *Losers Bracket* atau partai perebutan Juara 3 tambahan di babak terakhir. | 1) Berikan peringatan pada tahap Preview jika tipe turnamen bukan *Single Elimination*.<br>2) Abaikan `round < 0` untuk visualisasi pohon gugur tunggal, atau impor sebagai partai langsung (`slot*_participant_id`).<br>3) Jika ada partai perebutan tempat ke-3 di babak yang sama dengan Final (`count($finalMatches) > 1`), pisahkan atau tempatkan partai perebutan Juara 3 agar babak puncak Final tetap berisi 1 partai utama sehingga `sync_event_achievements()` dapat mendeteksi `Juara 1` dan `Juara 2` dengan tepat. |
| 4 | **Validasi Gender & Pemain Ganda Tidak Lengkap** | Jika di Challonge tertulis hanya 1 nama pada nomor Ganda Putra, `validate_match_players()` akan menolak sinkronisasi ke `matches`. | Pada Langkah 2 (Preview), berikan indikator validasi warna kuning/merah apabila suatu entri di kategori ganda belum memiliki tepat 2 pemain (`Player 1` & `Partner`) atau jika gendernya bertentangan dengan kategori, sehingga Admin dapat memperbaikinya sebelum menekan tombol *Confirm Import*. |
| 5 | **Keamanan SSRF (*Server-Side Request Forgery*) & Kredensial** | Input URL bebas yang di-fetch oleh server berisiko disalahgunakan untuk mengakses jaringan internal. | Wajib memvalidasi URL input menggunakan fungsi `challonge_parse_url()` yang sudah ada (hanya mengizinkan host `*.challonge.com` dan membangun ulang URL resmi `https://api.challonge.com/...` dari `id` yang sudah lolos regex `/^[A-Za-z0-9_]{1,60}$/`). |

---

## 7. Daftar File yang Akan Dibuat / Dimodifikasi Saat Implementasi Nanti

Apabila rencana ini disetujui untuk tahap pengkodean berikutnya, cakupan perubahan file sangat modular dan tidak merusak fitur yang sudah berjalan:

1. **`WEBSITE/includes/challonge_import.php` *(File Baru)*:**
   - Fungsi komunikasi API / parser JSON Challonge (`challonge_fetch_tournament_data()`).
   - Fungsi pemecah nama pasangan ganda (`challonge_split_pair_name()`) & pencocokan otomatis ke tabel `players` (`challonge_match_players()`).
   - Fungsi eksekutor transaksi impor ke `event_participants` dan `bracket_matches`.
2. **`WEBSITE/admin/events/challonge_import.php` *(File Baru)*:**
   - Halaman antarmuka 3-langkah (*Form Input URL/JSON $\rightarrow$ Tabel Preview Pemetaan Pasangan & Babak $\rightarrow$ Eksekusi Transaksi & Sinkronisasi ELO*).
3. **`WEBSITE/admin/events/view.php` *(Penambahan Tombol Navigasi)*:**
   - Menambahkan tombol **"Import Bagan & Skor dari Challonge"** pada kartu `#challonge` di halaman detail event admin, berdampingan dengan fitur *embed link* yang sudah ada.
4. **`WEBSITE/config/config.php` atau `WEBSITE/admin/settings/index.php` *(Opsional)*:**
   - Tempat konfigurasi `CHALLONGE_API_KEY` (dengan nilai default kosong dan disembunyikan dari publik).
