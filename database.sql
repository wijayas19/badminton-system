-- ============================================================
-- Tarkam — Badminton Community System
-- Database: tarkam_db
-- SANITIZED COPY: structure only + DUMMY data below.
-- No real player, club, or admin data from the live site
-- is included. The default admin (admin / admin123) is
-- auto-seeded by config/database.php on first run.
-- GitHub Pages cannot run this PHP/MySQL app; run it on
-- XAMPP or any PHP 8 + MySQL host. See README.md.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `tarkam_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `tarkam_db`;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `tarkam_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `role` enum('admin','kasir') NOT NULL DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `articles`
--

CREATE TABLE `articles` (
  `id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `thumbnail` varchar(255) DEFAULT NULL,
  `excerpt` varchar(300) DEFAULT NULL,
  `content` mediumtext NOT NULL,
  `author` varchar(100) NOT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bracket_matches`
--

CREATE TABLE `bracket_matches` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `category` varchar(100) NOT NULL,
  `round_number` int(11) NOT NULL DEFAULT 1,
  `round_name` varchar(100) NOT NULL,
  `match_order` int(11) NOT NULL DEFAULT 1,
  `slot1_participant_id` int(11) DEFAULT NULL,
  `slot1_source_match_id` int(11) DEFAULT NULL,
  `slot2_participant_id` int(11) DEFAULT NULL,
  `slot2_source_match_id` int(11) DEFAULT NULL,
  `match_date` date DEFAULT NULL,
  `match_time` time DEFAULT NULL,
  `court` varchar(50) DEFAULT NULL,
  `status` enum('scheduled','ongoing','completed','walkover') NOT NULL DEFAULT 'scheduled',
  `score` varchar(50) DEFAULT NULL,
  `winner_slot` tinyint(4) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clubs`
--

CREATE TABLE `clubs` (
  `id` int(11) NOT NULL,
  `club_name` varchar(150) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `city` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `primary_color` varchar(7) NOT NULL DEFAULT '#1d5fd6',
  `secondary_color` varchar(7) NOT NULL DEFAULT '#0b2c6b',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `id` int(11) NOT NULL,
  `event_name` varchar(191) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `location` varchar(191) DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `banner` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `event_challonge_links`
--

CREATE TABLE `event_challonge_links` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `category` varchar(100) DEFAULT NULL COMMENT 'NULL/kosong = berlaku untuk seluruh event',
  `title` varchar(150) NOT NULL DEFAULT '',
  `challonge_url` varchar(255) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `event_participants`
--

CREATE TABLE `event_participants` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `category` varchar(100) NOT NULL,
  `partner_id` int(11) DEFAULT NULL,
  `seed_number` int(11) DEFAULT NULL,
  `achievement` varchar(100) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `matches`
--

CREATE TABLE `matches` (
  `id` int(11) NOT NULL,
  `event_id` int(11) DEFAULT NULL,
  `bracket_match_id` int(11) DEFAULT NULL,
  `category` enum('singles','mens_doubles','womens_doubles','mixed_doubles','mens_doubles_junior','womens_doubles_junior') NOT NULL,
  `match_date` date NOT NULL,
  `score_team1` varchar(50) DEFAULT NULL,
  `score_team2` varchar(50) DEFAULT NULL,
  `winner_team` tinyint(4) NOT NULL COMMENT '1 or 2',
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `match_players`
--

CREATE TABLE `match_players` (
  `id` int(11) NOT NULL,
  `match_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `team` tinyint(4) NOT NULL COMMENT '1 or 2',
  `rating_before` int(11) NOT NULL DEFAULT 1500,
  `rating_after` int(11) NOT NULL DEFAULT 1500,
  `rating_change` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `players`
--

CREATE TABLE `players` (
  `id` int(11) NOT NULL,
  `club_id` int(11) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `gender` enum('Male','Female') NOT NULL,
  `birth_date` date NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_bonus_points`
--

CREATE TABLE `player_bonus_points` (
  `id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `category` enum('singles','mens_doubles','womens_doubles','mixed_doubles','mens_doubles_junior','womens_doubles_junior') NOT NULL,
  `event_id` int(11) DEFAULT NULL COMMENT 'Event that earned this bonus, if any',
  `points` int(11) NOT NULL,
  `reason` varchar(150) NOT NULL COMMENT 'e.g. "Juara 1", "Semifinalis"',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_financial_transactions`
--

CREATE TABLE `player_financial_transactions` (
  `id` int(11) NOT NULL,
  `player_id` int(11) DEFAULT NULL,
  `player_name_snapshot` varchar(150) NOT NULL,
  `transaction_date` date NOT NULL,
  `type` enum('GAME_CHARGE','PAYMENT','SALDO_DEPOSIT','SALDO_USAGE','DEBT_PAYMENT','ADJUSTMENT','REFUND') NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `saldo_delta` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bon_delta` decimal(12,2) NOT NULL DEFAULT 0.00,
  `saldo_after` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bon_after` decimal(12,2) NOT NULL DEFAULT 0.00,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_ratings`
--

CREATE TABLE `player_ratings` (
  `id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `category` enum('singles','mens_doubles','womens_doubles','mixed_doubles','mens_doubles_junior','womens_doubles_junior') NOT NULL,
  `rating` int(11) NOT NULL DEFAULT 1500,
  `grade` enum('A','B','C','D') NOT NULL DEFAULT 'C' COMMENT 'Set manually by admin at registration; NEVER auto-changed by the ELO engine',
  `matches_played` int(11) NOT NULL DEFAULT 0,
  `wins` int(11) NOT NULL DEFAULT 0,
  `losses` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_wallets`
--

CREATE TABLE `player_wallets` (
  `id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `saldo` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bon` decimal(12,2) NOT NULL DEFAULT 0.00,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_player_payments`
--

CREATE TABLE `shuttlecock_player_payments` (
  `id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `method` enum('cash','transfer','other') NOT NULL DEFAULT 'cash',
  `description` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_products`
--

CREATE TABLE `shuttlecock_products` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `price_per_cock` decimal(12,2) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_receipts`
--

CREATE TABLE `shuttlecock_receipts` (
  `id` int(11) NOT NULL,
  `receipt_date` date NOT NULL,
  `price_per_kok` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_kok` int(11) NOT NULL DEFAULT 0,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_receipt_games`
--

CREATE TABLE `shuttlecock_receipt_games` (
  `id` int(11) NOT NULL,
  `receipt_id` int(11) NOT NULL,
  `game_no` int(11) NOT NULL DEFAULT 1,
  `kok_count` int(11) NOT NULL DEFAULT 0,
  `amount_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_per_player` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_receipt_game_players`
--

CREATE TABLE `shuttlecock_receipt_game_players` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `player_name` varchar(150) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_stock_transactions`
--

CREATE TABLE `shuttlecock_stock_transactions` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `transaction_date` date NOT NULL,
  `type` enum('IN','USED','DAMAGED','FACTORY_DEFECT','STORAGE_DAMAGE','ADJUSTMENT') NOT NULL,
  `quantity` int(11) NOT NULL,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `supplier` varchar(150) DEFAULT NULL,
  `purchase_price` decimal(12,2) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_usage`
--

CREATE TABLE `shuttlecock_usage` (
  `id` int(11) NOT NULL,
  `usage_date` date NOT NULL,
  `mode` enum('single','double') NOT NULL,
  `games_played` int(11) NOT NULL DEFAULT 1,
  `shuttlecock_quantity` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `price_per_cock` decimal(12,2) NOT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `player_count` int(11) NOT NULL,
  `share_per_player` decimal(12,2) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `status` enum('active','reversed') NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shuttlecock_usage_players`
--

CREATE TABLE `shuttlecock_usage_players` (
  `id` int(11) NOT NULL,
  `usage_id` int(11) NOT NULL,
  `player_id` int(11) DEFAULT NULL,
  `player_type` enum('registered','manual') NOT NULL,
  `player_name_snapshot` varchar(150) NOT NULL,
  `share_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_from_saldo` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_due` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('LUNAS','SEBAGIAN','BON','DIBAYAR_SALDO','SALDO_PEMBAYARAN') NOT NULL DEFAULT 'BON',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `id` int(11) NOT NULL,
  `site_name` varchar(150) NOT NULL DEFAULT 'Badminton Player Database System',
  `default_language` enum('id','en') NOT NULL DEFAULT 'id',
  `hero_eyebrow` varchar(150) NOT NULL DEFAULT 'Badminton Community Platform',
  `hero_title` varchar(255) NOT NULL DEFAULT 'Find Players, Clubs & Stories from the Badminton World',
  `hero_description` text DEFAULT NULL,
  `about_title` varchar(150) NOT NULL DEFAULT 'About Us',
  `about_subtitle` varchar(255) DEFAULT NULL,
  `about_mission_eyebrow` varchar(150) NOT NULL DEFAULT 'Our Mission',
  `about_mission_title` varchar(255) NOT NULL DEFAULT 'Connecting the Badminton Community',
  `about_paragraph_1` text DEFAULT NULL,
  `about_paragraph_2` text DEFAULT NULL,
  `contact_address` varchar(255) DEFAULT NULL,
  `contact_email` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(50) DEFAULT NULL,
  `social_facebook` varchar(255) DEFAULT NULL,
  `social_instagram` varchar(255) DEFAULT NULL,
  `social_youtube` varchar(255) DEFAULT NULL,
  `social_twitter` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `articles`
--
ALTER TABLE `articles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `bracket_matches`
--
ALTER TABLE `bracket_matches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_bm_event` (`event_id`),
  ADD KEY `fk_bm_slot1_participant` (`slot1_participant_id`),
  ADD KEY `fk_bm_slot2_participant` (`slot2_participant_id`),
  ADD KEY `fk_bm_slot1_source` (`slot1_source_match_id`),
  ADD KEY `fk_bm_slot2_source` (`slot2_source_match_id`);

--
-- Indexes for table `clubs`
--
ALTER TABLE `clubs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `event_challonge_links`
--
ALTER TABLE `event_challonge_links`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event` (`event_id`);

--
-- Indexes for table `event_participants`
--
ALTER TABLE `event_participants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `event_player_category` (`event_id`,`player_id`,`category`),
  ADD KEY `fk_ep_player` (`player_id`),
  ADD KEY `fk_ep_partner` (`partner_id`);

--
-- Indexes for table `matches`
--
ALTER TABLE `matches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `bracket_match_id` (`bracket_match_id`),
  ADD KEY `fk_matches_event` (`event_id`);

--
-- Indexes for table `match_players`
--
ALTER TABLE `match_players`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_mp_match` (`match_id`),
  ADD KEY `fk_mp_player` (`player_id`);

--
-- Indexes for table `players`
--
ALTER TABLE `players`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`),
  ADD KEY `fk_players_club` (`club_id`);

--
-- Indexes for table `player_bonus_points`
--
ALTER TABLE `player_bonus_points`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_bonus` (`player_id`,`category`,`event_id`,`reason`),
  ADD KEY `fk_bonus_event` (`event_id`);

--
-- Indexes for table `player_financial_transactions`
--
ALTER TABLE `player_financial_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_pft_player` (`player_id`),
  ADD KEY `fk_pft_admin` (`created_by`);

--
-- Indexes for table `player_ratings`
--
ALTER TABLE `player_ratings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `player_category` (`player_id`,`category`);

--
-- Indexes for table `player_wallets`
--
ALTER TABLE `player_wallets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `player_id` (`player_id`);

--
-- Indexes for table `shuttlecock_player_payments`
--
ALTER TABLE `shuttlecock_player_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_spp_player` (`player_id`),
  ADD KEY `fk_spp_admin` (`created_by`);

--
-- Indexes for table `shuttlecock_products`
--
ALTER TABLE `shuttlecock_products`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `shuttlecock_receipts`
--
ALTER TABLE `shuttlecock_receipts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_receipt_date` (`receipt_date`),
  ADD KEY `fk_sr_admin` (`created_by`);

--
-- Indexes for table `shuttlecock_receipt_games`
--
ALTER TABLE `shuttlecock_receipt_games`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_srg_receipt` (`receipt_id`);

--
-- Indexes for table `shuttlecock_receipt_game_players`
--
ALTER TABLE `shuttlecock_receipt_game_players`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_srgp_game` (`game_id`);

--
-- Indexes for table `shuttlecock_stock_transactions`
--
ALTER TABLE `shuttlecock_stock_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sst_product` (`product_id`),
  ADD KEY `fk_sst_admin` (`created_by`);

--
-- Indexes for table `shuttlecock_usage`
--
ALTER TABLE `shuttlecock_usage`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_su_product` (`product_id`),
  ADD KEY `fk_su_admin` (`created_by`);

--
-- Indexes for table `shuttlecock_usage_players`
--
ALTER TABLE `shuttlecock_usage_players`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sup_usage` (`usage_id`),
  ADD KEY `fk_sup_player` (`player_id`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `articles`
--
ALTER TABLE `articles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bracket_matches`
--
ALTER TABLE `bracket_matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clubs`
--
ALTER TABLE `clubs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `event_challonge_links`
--
ALTER TABLE `event_challonge_links`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `event_participants`
--
ALTER TABLE `event_participants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `matches`
--
ALTER TABLE `matches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `match_players`
--
ALTER TABLE `match_players`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `players`
--
ALTER TABLE `players`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `player_bonus_points`
--
ALTER TABLE `player_bonus_points`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `player_financial_transactions`
--
ALTER TABLE `player_financial_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `player_ratings`
--
ALTER TABLE `player_ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `player_wallets`
--
ALTER TABLE `player_wallets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_player_payments`
--
ALTER TABLE `shuttlecock_player_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_products`
--
ALTER TABLE `shuttlecock_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_receipts`
--
ALTER TABLE `shuttlecock_receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_receipt_games`
--
ALTER TABLE `shuttlecock_receipt_games`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_receipt_game_players`
--
ALTER TABLE `shuttlecock_receipt_game_players`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_stock_transactions`
--
ALTER TABLE `shuttlecock_stock_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_usage`
--
ALTER TABLE `shuttlecock_usage`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shuttlecock_usage_players`
--
ALTER TABLE `shuttlecock_usage_players`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bracket_matches`
--
ALTER TABLE `bracket_matches`
  ADD CONSTRAINT `fk_bm_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bm_slot1_participant` FOREIGN KEY (`slot1_participant_id`) REFERENCES `event_participants` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_bm_slot1_source` FOREIGN KEY (`slot1_source_match_id`) REFERENCES `bracket_matches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_bm_slot2_participant` FOREIGN KEY (`slot2_participant_id`) REFERENCES `event_participants` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_bm_slot2_source` FOREIGN KEY (`slot2_source_match_id`) REFERENCES `bracket_matches` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `event_challonge_links`
--
ALTER TABLE `event_challonge_links`
  ADD CONSTRAINT `fk_challonge_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `event_participants`
--
ALTER TABLE `event_participants`
  ADD CONSTRAINT `fk_ep_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ep_partner` FOREIGN KEY (`partner_id`) REFERENCES `players` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_ep_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `matches`
--
ALTER TABLE `matches`
  ADD CONSTRAINT `fk_matches_bracket_match` FOREIGN KEY (`bracket_match_id`) REFERENCES `bracket_matches` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_matches_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `match_players`
--
ALTER TABLE `match_players`
  ADD CONSTRAINT `fk_mp_match` FOREIGN KEY (`match_id`) REFERENCES `matches` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_mp_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `players`
--
ALTER TABLE `players`
  ADD CONSTRAINT `fk_players_club` FOREIGN KEY (`club_id`) REFERENCES `clubs` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `player_bonus_points`
--
ALTER TABLE `player_bonus_points`
  ADD CONSTRAINT `fk_bonus_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_bonus_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `player_financial_transactions`
--
ALTER TABLE `player_financial_transactions`
  ADD CONSTRAINT `fk_pft_admin` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pft_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `player_ratings`
--
ALTER TABLE `player_ratings`
  ADD CONSTRAINT `fk_ratings_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `player_wallets`
--
ALTER TABLE `player_wallets`
  ADD CONSTRAINT `fk_pw_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `shuttlecock_player_payments`
--
ALTER TABLE `shuttlecock_player_payments`
  ADD CONSTRAINT `fk_spp_admin` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_spp_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `shuttlecock_receipts`
--
ALTER TABLE `shuttlecock_receipts`
  ADD CONSTRAINT `fk_sr_admin` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `shuttlecock_receipt_games`
--
ALTER TABLE `shuttlecock_receipt_games`
  ADD CONSTRAINT `fk_srg_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `shuttlecock_receipts` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `shuttlecock_receipt_game_players`
--
ALTER TABLE `shuttlecock_receipt_game_players`
  ADD CONSTRAINT `fk_srgp_game` FOREIGN KEY (`game_id`) REFERENCES `shuttlecock_receipt_games` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `shuttlecock_stock_transactions`
--
ALTER TABLE `shuttlecock_stock_transactions`
  ADD CONSTRAINT `fk_sst_admin` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sst_product` FOREIGN KEY (`product_id`) REFERENCES `shuttlecock_products` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `shuttlecock_usage`
--
ALTER TABLE `shuttlecock_usage`
  ADD CONSTRAINT `fk_su_admin` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_su_product` FOREIGN KEY (`product_id`) REFERENCES `shuttlecock_products` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `shuttlecock_usage_players`
--
ALTER TABLE `shuttlecock_usage_players`
  ADD CONSTRAINT `fk_sup_player` FOREIGN KEY (`player_id`) REFERENCES `players` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sup_usage` FOREIGN KEY (`usage_id`) REFERENCES `shuttlecock_usage` (`id`) ON DELETE CASCADE;
-- ============================================================
-- DUMMY DATA ONLY (clearly fake names, no real people)
-- ============================================================

INSERT INTO `clubs` (`club_name`, `slug`, `city`, `description`) VALUES
('PB Contoh Jaya', 'pb-contoh-jaya', 'Jakarta', 'Dummy club for local testing only.'),
('PB Dummy Mutiara', 'pb-dummy-mutiara', 'Bandung', 'Dummy club for local testing only.'),
('PB Latihan Cendana', 'pb-latihan-cendana', 'Surabaya', 'Dummy club for local testing only.');

INSERT INTO `players` (`club_id`, `full_name`, `slug`, `gender`, `birth_date`, `phone`, `address`) VALUES
(1, 'Andi Contoh', 'andi-contoh', 'Male', '2000-01-01', NULL, NULL),
(1, 'Budi Dummy', 'budi-dummy', 'Male', '1999-05-12', NULL, NULL),
(2, 'Citra Contoh', 'citra-contoh', 'Female', '2001-03-08', NULL, NULL),
(3, 'Dewi Dummy', 'dewi-dummy', 'Female', '2002-07-20', NULL, NULL);

INSERT INTO `articles` (`title`, `slug`, `excerpt`, `content`, `author`, `status`) VALUES
('Artikel Contoh — Selamat Datang di Tarkam', 'artikel-contoh-selamat-datang', 'Dummy article for local testing only.', 'This is a dummy article. Replace it with your own content.', 'Admin', 'published');

INSERT INTO `site_settings` (`site_name`, `default_language`, `hero_title`) VALUES
('Tarkam', 'id', 'Find Players, Clubs & Stories from the Badminton World');


COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
