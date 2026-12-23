# EVENT & MATCH FLOW — Alur Sistem Event, Bagan Pertandingan, Pencatatan Skor, dan ELO Rating

Dokumen ini menjelaskan secara menyeluruh bagaimana sistem mengelola siklus hidup turnamen (**Event**), struktur pohon bagan gugur (**Bracket**), dua mekanisme pencatatan skor/hasil pertandingan, serta alur sinkronisasi otomatis ke perhitungan **ELO Rating** dan **Bonus Poin Prestasi**.

---

## 1. Pemetaan Kategori Event ke Kategori ELO

Sistem memisahkan antara **Nama Kategori Event** (yang dipilih saat mendaftarkan peserta ke turnamen pada `event_participants.category`) dan **Kunci Kategori ELO** (`player_ratings.category` & `matches.category`). Pemetaan ini diatur oleh konstanta `EVENT_CATEGORY_TO_ELO_CATEGORY` di `WEBSITE/config/config.php` dan fungsi `map_event_category_to_elo_category()` di `WEBSITE/includes/elo.php`:

| Kelompok Dropdown | Kategori Event (`EVENT_CATEGORY_GROUPS`) | Pemetaan `ELO_CATEGORIES` | Perilaku Saat Bagan Disimpan (`sync_bracket_category_results`) |
| :--- | :--- | :--- | :--- |
| **Kategori Umum** | `Ganda Putra` | `mens_doubles` | **Sinkron Penuh:** Masuk ke `matches`, `match_players`, isi `achievement`, tambah `player_bonus_points`, dan hitung ulang ELO Rating. |
| **Kategori Umum** | `Ganda Putri` | `womens_doubles` | **Sinkron Penuh:** Masuk ke `matches`, `match_players`, isi `achievement`, tambah `player_bonus_points`, dan hitung ulang ELO Rating. |
| **Kategori Junior** | `Ganda Putra Junior` | `mens_doubles_junior` | **Sinkron Penuh:** Masuk ke `matches`, `match_players`, isi `achievement`, tambah `player_bonus_points`, dan hitung ulang ELO Rating. |
| **Kategori Veteran** | `Tunggal Veteran`, `Ganda Veteran` | `null` *(Tidak dipetakan)* | **Hanya Label Prestasi:** Label `achievement` (`Juara 1`, `Juara 2`, `Semifinalis`) tetap diisi otomatis pada peserta saat Final selesai, tetapi **tidak** masuk ke `matches` dan **tidak** mengubah ELO Rating. |
| **Kategori Nonaktif (Legacy)** | `Tunggal Putra`, `Tunggal Putri`, `Ganda Campuran`, `Ganda Putri Junior` | `singles`, `mixed_doubles`, `womens_doubles_junior` | Disembunyikan dari *dropdown* pendaftaran baru (`ELO_CATEGORIES_DISABLED`), namun tetap memiliki pemetaan ELO untuk menjaga kompatibilitas data historis. |

---

## 2. Siklus Hidup Event & Bagan Pertandingan (*Bracket Lifecycle*)

```mermaid
flowchart TD
    A["1. Buat Event Baru (admin/events/create.php)"] --> B["2. Daftarkan Peserta / Pasangan Ganda per Kategori (add_participant.php)"]
    B --> C["3. Tetapkan Nomor Seed / Undian (opsional)"]
    C --> D["4. Buka Bracket Manager Kategori (admin/events/bracket.php)"]
    D --> E["5. Buat Partai per Babak (Round 1, QF, SF, Final)"]
    E --> F{"Sumber Pengisian Slot 1 & Slot 2?"}
    F -- "Peserta Langsung (Babak 1 / Seeded Bye)" --> G["Pilih dari event_participants (slot*_participant_id)"]
    F -- "Pemenang Partai Sebelumnya (Babak >= 2)" --> H["Pilih dari bracket_matches (slot*_source_match_id)"]
    F -- "Kosongkan Keduanya" --> I["Otomatis ditandai sebagai BYE"]
    G --> J["6. Pelaksanaan Pertandingan di Lapangan"]
    H --> J
    I --> J
    J --> K["Klik Tombol Play -> Status 'ongoing' (LIVE Badge) via bracket_set_status.php"]
    K --> L["Input Skor, Ubah Status ke 'completed'/'walkover', & Pilih Pemenang via bracket_save_match.php"]
    L --> M["7. Trigger Otomatis: sync_bracket_category_results()"]
    M --> N["Update matches & match_players + Update achievement & player_bonus_points + recalculate_category_ratings()"]
```

### 2.1. Pendaftaran Peserta & Pasangan Ganda (`event_participants`)
1. Pada halaman `admin/events/view.php`, Admin menambahkan peserta ke dalam salah satu kategori (`EVENT_CATEGORY_GROUPS`).
2. Untuk nomor ganda, Admin memilih **Player** (pemain ke-1) dan **Partner** (pemain ke-2) dalam **satu baris input yang sama**.
3. Kolom `seed_number` digunakan untuk mengatur urutan tampil pada tabel *"Daftar Pasangan (Undian)"* di halaman admin maupun publik (`ORDER BY (ep.seed_number IS NULL) ASC, ep.seed_number ASC`).
4. Begitu minimal 1 peserta terdaftar pada suatu kategori, sistem otomatis menampilkan kartu kategori di `admin/events/view.php` dengan tombol **"Kelola Bagan & Jadwal"** (`bracket.php?event_id=...&category=...`) serta tab kategori di halaman publik `event.php`.

### 2.2. Arsitektur Resolusi Slot Bagan Dinamis (*Display-Time Winner Chain Resolution*)
Keunggulan utama arsitektur bagan di `WEBSITE/includes/bracket.php` adalah **tidak adanya langkah duplikasi ID pemenang ke babak berikutnya saat penyimpanan skor**. Sebagai gantinya, bagan menggunakan relasi *self-referencing* yang diresolusi secara dinamis saat pembacaan data oleh fungsi `resolve_bracket_entry()`:

1. **Tiga Mode Pengisian Slot (`Slot 1` & `Slot 2` pada `bracket_matches`):**
   - **Mode Peserta Langsung (`slot*_participant_id`):** Menunjuk langsung ke `event_participants.id`. Umumnya dipakai pada Babak 1, atau pada Babak 2 untuk pasangan unggulan (*seeded*) yang mendapatkan *BYE* di Babak 1.
   - **Mode Pemenang Partai Sebelumnya (`slot*_source_match_id`):** Menunjuk ke `bracket_matches.id` pada babak sebelumnya.
     - Apabila partai sumber **belum selesai** (`winner_slot` masih `NULL`/`0`), maka `resolve_bracket_entry()` mengembalikan label `"Pemenang [round_name] #[match_order]"` dengan flag `pending = true` dan `participant_id = null`.
     - Apabila partai sumber **sudah memiliki pemenang** (`winner_slot = 1` atau `2`), fungsi `resolve_bracket_entry()` menelusuri rantai pemenang secara rekursif (batas aman `depth < 15`) hingga menemukan baris `event_participants` pemenang aslinya dan mengembalikan nama pasangan serta `participant_id` tersebut!
   - **Mode Kosong (`slot*_participant_id IS NULL` dan `slot*_source_match_id IS NULL`):** Otomatis dikembalikan sebagai `'BYE'` dengan flag `is_bye = true`.

2. **Optimasi Performa (*In-Memory Preload & Request-Level Cache*):**
   - Agar penelusuran rekursif pada bagan 16/32/64 besar tidak menimbulkan puluhan kueri SQL berulang (*N+1 query problem* yang dapat menyebabkan *timeout* di shared hosting), fungsi `get_bracket_matches()`, `get_event_schedule()`, dan `get_event_match_history()` memuat seluruh baris `bracket_matches` dan `event_participants` untuk kategori tersebut **hanya dalam 2 kueri awal** (`bracket_preload_matches()` & `bracket_preload_participants()`), lalu menyimpannya di dalam `static $cache` di memori PHP.

3. **Penggambaran Garis Konektor Bagan (`WEBSITE/assets/js/bracket.js`):**
   - Fungsi `render_bracket_html()` mencetak elemen `<div class="bracket-match" data-match-id="..." data-links="id1,id2">` di dalam kontainer `.bracket-columns` beserta elemen `<svg class="bracket-lines-svg">`.
   - Di sisi browser, `bracket.js` membaca atribut `data-links` (yang berisi `slot1_source_match_id` dan `slot2_source_match_id`), menghitung titik tengah koordinat kanan kotak sumber dan titik tengah kiri kotak tujuan, lalu menggambar kurva siku `<path d="M ... H ... V ... H ...">` pada SVG. Garis otomatis digambar ulang saat ukuran layar berubah (`window.resize`) atau saat pengunjung berpindah tab Bootstrap (`shown.bs.tab`).

---

## 3. Mekanisme Pencatatan Skor dan Hasil Pertandingan

Sistem menyediakan **dua mekanisme** pencatatan pertandingan yang saling terintegrasi namun memiliki batasan wewenang yang jelas:

### 3.1. Mekanisme 1: Pencatatan Melalui Bagan Turnamen (`admin/events/bracket.php`)
Digunakan untuk seluruh pertandingan yang berlangsung di dalam bagan turnamen:

1. **Aktivasi Status LIVE (`admin/events/bracket_set_status.php`):**
   - Pada tabel *Daftar Match* di `bracket.php`, setiap partai berstatus `scheduled` memiliki tombol **Play** (` status = 'ongoing'`), dan partai berstatus `ongoing` memiliki tombol **Pause** (`status = 'scheduled'`).
   - Saat status menjadi `ongoing`, halaman publik (`index.php` dan `event.php`) langsung menampilkan lencana merah berkedip **`LIVE`** beserta kartu informasi partai dan lapangan tempat pertandingan berlangsung (`get_ongoing_matches()`).

2. **Penyimpanan Skor & Penentuan Pemenang (`admin/events/bracket_save_match.php`):**
   - Admin memasukkan skor pertandingan pada satu kolom teks bebas `score` (contoh: `21-15, 21-18` atau `21-19, 18-21, 21-16`), memilih `status` (`completed` atau `walkover`), dan memilih `winner_slot` (`1` untuk Slot 1, atau `2` untuk Slot 2).
   - **Aturan Validasi di `bracket_save_match.php`:**
     - `round_name` wajib diisi dan `status` harus terdaftar di `BRACKET_MATCH_STATUS`.
     - Satu slot tidak boleh mengisi `slot*_participant_id` dan `slot*_source_match_id` secara bersamaan.
     - Jika `status` adalah `completed` atau `walkover`, maka `winner_slot` (`1` atau `2`) **wajib** dipilih.
     - Suatu partai tidak boleh menunjuk dirinya sendiri sebagai `source_match_id`, dan `source_match_id` yang dipilih harus berasal dari `event_id` dan `category` yang sama.

3. **Sinkronisasi Otomatis Tiga Arah (`sync_bracket_category_results()`):**
   Setiap kali perubahan disimpan di `bracket_save_match.php`, `bracket_delete_match.php`, maupun `delete_participant.php`, fungsi `sync_bracket_category_results($conn, $eventId, $category)` di `includes/elo.php` dieksekusi untuk menyinkronkan:

   - **A. Sinkronisasi ke Tabel `matches` & `match_players` (*Match Record*):**
     - Untuk setiap partai di `bracket_matches`, sistem memeriksa syarat kelayakan (`$eligible`):
       1. `status` bernilai `'completed'` atau `'walkover'`.
       2. `winner_slot` bernilai `1` atau `2`.
       3. `slot1` dan `slot2` keduanya berhasil teresolusi ke peserta nyata (`!is_bye`, `!pending`, dan memiliki `participant_id`).
       4. Keempat pemain (untuk ganda) lolos validasi `validate_match_players()` (jumlah pemain per tim tepat 2 orang, tidak ada 1 pemain yang muncul ganda di partai yang sama, dan jenis kelamin seluruh pemain sesuai dengan kategori ELO).
     - Jika **memenuhi syarat (`$eligible === true`)**:
       - Bila belum ada baris di `matches` dengan `bracket_match_id = bracket_matches.id`, sistem melakukan `INSERT INTO matches` dan `INSERT INTO match_players` (4 baris pemain).
       - Bila sudah ada (`$existingMatchId`), sistem melakukan `UPDATE matches` dan memperbarui baris `match_players`.
       - Tanggal pertandingan diambil dari `bracket_matches.match_date`, atau jika kosong, menggunakan `events.start_date`.
       - Skor dari bagan dicatat ke dalam `matches.notes` dengan format: `"Sinkron otomatis dari bracket ([round_name] #[match_order]) — Skor: [score]"`.
     - Jika **tidak lagi memenuhi syarat (`$eligible === false`)** tetapi sebelumnya sudah memiliki baris di `matches` (`$existingMatchId` ada):
       - Sistem menghapus baris `matches` tersebut (`DELETE FROM matches WHERE id = ?`), yang secara otomatis menghapus baris `match_players` terkait (`ON DELETE CASCADE`). Dengan demikian, pembatalan/koreksi hasil di bagan otomatis membatalkan perubahan ELO dari partai tersebut!

   - **B. Deteksi Otomatis Juara & Poin Bonus (`sync_event_achievements()`):**
     - Sistem terlebih dahulu membersihkan `player_bonus_points` dan mengosongkan `event_participants.achievement` khusus untuk `event_id` + `category` tersebut agar tidak ada label/bonus usang jika hasil final dikoreksi.
     - Sistem mengambil babak tertinggi (`$finalRoundNumber = max(array_keys($rounds))`).
     - Apabila babak tertinggi tersebut memiliki **tepat 1 partai** (Final) dan `winner_slot` sudah terisi (`1` atau `2`):
       - Pasangan pemenang Final diberi `achievement = 'Juara 1'` dan masing-masing pemain di pasangan tersebut mendapat bonus **+150 poin ELO** di tabel `player_bonus_points`.
       - Pasangan yang kalah di Final diberi `achievement = 'Juara 2'` dan masing-masing pemain mendapat bonus **+100 poin ELO**.
       - Pada babak tepat satu tingkat di bawah Final (`$finalRoundNumber - 1` / Semifinal), setiap pasangan yang kalah diberi `achievement = 'Semifinalis'` dan masing-masing pemain mendapat bonus **+50 poin ELO**.

   - **C. Rekalkulasi Penuh ELO Rating (`recalculate_category_ratings()`):**
     - Menjalankan *replay* kronologis seluruh pertandingan pada kategori ELO tersebut beserta penjumlahan ulang `player_bonus_points`.

---

### 3.2. Mekanisme 2: Pencatatan Pertandingan Mandiri (`admin/matches/create.php`)
Digunakan untuk mencatat pertandingan di luar bagan turnamen (seperti *sparring* rutin klub, pertandingan persahabatan, atau turnamen eksternal yang tidak dibuatkan bagan):

1. Admin memilih **Category** (`mens_doubles`, `womens_doubles`, atau `mens_doubles_junior`), **Match Date** (maksimal hari ini), dan **Event** (opsional).
2. Admin memilih 2 pemain untuk **Team 1** dan 2 pemain untuk **Team 2**, mengisi skor pada dua kolom terpisah (`score_team1` dan `score_team2`, misal `21-15` dan `15-21`), serta memilih **Winning Team** (`Team 1` atau `Team 2`).
3. Sistem memvalidasi susunan pemain melalui `validate_match_players()`.
4. Dalam satu transaksi database (`$conn->begin_transaction()`), sistem menyimpan baris ke `matches` (dengan `bracket_match_id = NULL`), menyimpan baris ke `match_players`, dan memanggil `recalculate_category_ratings($conn, $category)`.
5. **Penguncian Baris Sinkronisasi Bagan:**
   - Pada halaman `admin/matches/index.php`, pertandingan yang memiliki `bracket_match_id IS NOT NULL` ditandai sebagai hasil sinkronisasi bagan.
   - Jika admin mencoba membuka `admin/matches/edit.php` atau `admin/matches/delete.php` untuk pertandingan yang memiliki `bracket_match_id`, sistem **menolak operasi tersebut** dan mengarahkan admin untuk mengedit/menghapusnya melalui menu **Events → Kelola Bagan & Jadwal** agar data antara bagan dan *Match Record* tidak pernah timpang.

---

## 4. Rumus dan Algoritma Mesin ELO Rating (`WEBSITE/includes/elo.php`)

Setiap kali `recalculate_category_ratings($conn, $category)` dipanggil, sistem melakukan perhitungan ulang dari nol (*Full Chronological Replay*) dengan tahapan matematis berikut:

### Tahap 1 — Pengumpulan Pemain & Reset ke Rating Awal Grade
1. Mengambil seluruh `player_id` unik yang pernah bermain di `matches` pada kategori tersebut **ditambah** seluruh `player_id` yang memiliki catatan di `player_bonus_points` pada kategori tersebut.
2. Untuk setiap pemain, sistem membaca `grade` manual mereka saat ini di `player_ratings` (`A`, `B`, `C`, atau `D`), lalu me-reset nilai `rating` ke konstanta `GRADE_STARTING_RATING`:
   - Grade `A` $\rightarrow 1000$
   - Grade `B` $\rightarrow 800$
   - Grade `C` $\rightarrow 500$
   - Grade `D` $\rightarrow 0$
   serta mengatur `matches_played = 0`, `wins = 0`, dan `losses = 0`.

### Tahap 2 — Replay Kronologis Pertandingan (`ORDER BY match_date ASC, id ASC`)
Untuk setiap pertandingan secara berurutan dari yang paling lama hingga terbaru:
1. **Rata-rata Rating Tim:**
   $$R_{\text{team1}} = \frac{\sum_{p \in \text{team1}} R_p}{|\text{team1}|}, \quad R_{\text{team2}} = \frac{\sum_{p \in \text{team2}} R_p}{|\text{team2}|}$$
2. **Peluang Menang Ekspektasi (*Expected Score*):**
   $$E_1 = \frac{1}{1 + 10^{(R_{\text{team2}} - R_{\text{team1}}) / 400}}, \quad E_2 = 1 - E_1$$
3. **Skor Aktual ($S$):**
   - Jika `winner_team === 1`, maka $S_1 = 1$ dan $S_2 = 0$.
   - Jika `winner_team === 2`, maka $S_1 = 0$ dan $S_2 = 1$.
4. **Faktor Bobot Dinamis ($K$-Factor):**
   Dihitung dari rata-rata jumlah pertandingan yang telah dimainkan oleh anggota tim sebelum partai ini ($\bar{M}_{\text{team}} = \text{round}(\text{avg}(M_p))$):
   $$K(\bar{M}) = \begin{cases} 40 & \text{jika } \bar{M} < 10 \\ 24 & \text{jika } 10 \le \bar{M} < 30 \\ 16 & \text{jika } \bar{M} \ge 30 \end{cases}$$
5. **Delta Perubahan Rating ($\Delta$) & Pembaruan Audit Trail:**
   $$\Delta_1 = \text{round}\big(K_1 \times (S_1 - E_1)\big), \quad \Delta_2 = \text{round}\big(K_2 \times (S_2 - E_2)\big)$$
   - Setiap pemain di Tim 1 menerima perubahan sebesar $\Delta_1$, dan setiap pemain di Tim 2 menerima perubahan sebesar $\Delta_2$.
   - Функция `apply_rating_update()` mencatat `rating_before`, `rating_after = rating_before + change`, dan `rating_change` ke baris `match_players`, serta menambah `matches_played + 1` dan `wins`/`losses` di `player_ratings`.

### Tahap 3 — Penambahan Poin Bonus Prestasi Turnamen
Setelah seluruh pertandingan selesai dihitung, sistem menjumlahkan `SUM(points)` dari tabel `player_bonus_points` per pemain untuk kategori tersebut dan menambahkannya langsung ke `player_ratings.rating`:
$$R_{\text{final}}(p) = R_{\text{after\_matches}}(p) + \sum_{b \in \text{bonus}(p, \text{cat})} \text{points}_b$$
