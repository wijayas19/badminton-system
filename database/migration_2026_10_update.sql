-- =====================================================================
-- Tarkam update migration (Oktober 2026)
-- 1) Tambah tabel link Challonge untuk bagan event
-- 2) (OPSIONAL) Hapus semua tabel Manajemen Shuttlecock
--
-- BACKUP DATABASE DULU sebelum menjalankan bagian 2 — penghapusan tabel
-- tidak bisa dibatalkan (data nota, saldo/bon, stok shuttlecock ikut hilang).
-- =====================================================================

-- ---------- 1) Challonge ----------
CREATE TABLE IF NOT EXISTS `event_challonge_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL,
  `category` varchar(100) DEFAULT NULL COMMENT 'NULL/kosong = berlaku untuk seluruh event',
  `title` varchar(150) NOT NULL DEFAULT '',
  `challonge_url` varchar(255) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_event` (`event_id`),
  CONSTRAINT `fk_challonge_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 2) Hapus Shuttlecock (OPSIONAL, jalankan setelah backup) ----------
-- Dikomentari agar tidak terhapus tanpa sengaja. Hapus tanda "-- " untuk menjalankan.
-- SET FOREIGN_KEY_CHECKS = 0;
-- DROP TABLE IF EXISTS
--   `shuttlecock_receipt_game_players`, `shuttlecock_receipt_games`, `shuttlecock_receipts`,
--   `shuttlecock_usage_players`, `shuttlecock_usage`, `shuttlecock_stock_transactions`,
--   `shuttlecock_player_payments`, `shuttlecock_products`,
--   `player_financial_transactions`, `player_wallets`;
-- SET FOREIGN_KEY_CHECKS = 1;

-- Akun lama role 'kasir' (mis. 'adminkok') sudah tidak bisa login. Hapus bila tidak dipakai:
-- DELETE FROM `admins` WHERE `role` = 'kasir';
