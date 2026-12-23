<?php
/**
 * includes/player_merge.php
 * ---------------------------------------------------------
 * Safe, atomic Player Deduplication & Merge Engine for Tarkam.
 *
 * Merges a duplicate player ($sourceId) into a primary player ($targetId):
 *  1. Validates that both players exist, share compatible gender, and never
 *     appeared against/with each other in the exact same match or pair.
 *  2. Transfers/merges `event_participants` while re-pointing `bracket_matches`
 *     (`slot1_participant_id`, `slot2_participant_id`) BEFORE removing any
 *     redundant participant rows so no bracket slot is ever nulled out.
 *  3. Transfers all `match_players` history to $targetId.
 *  4. Consolidates `player_bonus_points` without violating `uniq_bonus`.
 *  5. Consolidates optional wallet & shuttlecock records (`player_wallets`,
 *     `player_financial_transactions`, `shuttlecock_player_payments`,
 *     `shuttlecock_usage_players`) if those tables exist.
 *  6. Updates $targetId profile fields & category grades as chosen by Admin,
 *     deletes $sourceId, and runs `sync_bracket_category_results()` +
 *     `recalculate_all_ratings()` inside a single InnoDB transaction.
 * ---------------------------------------------------------
 */

/**
 * Check whether a table exists in the active database.
 */
function player_merge_table_exists(mysqli $conn, string $table): bool
{
    $safe = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
    return $res && $res->num_rows > 0;
}

/**
 * Scan the `players` table to auto-detect suspected duplicate player pairs
 * based on name similarity, club suffix tokens, and gender.
 *
 * @return array<int, array{
 *   player_a: array,
 *   player_b: array,
 *   similarity: int,
 *   recommended_target_id: int,
 *   recommended_source_id: int,
 *   reason: string
 * }>
 */
function find_duplicate_player_candidates(mysqli $conn, int $limit = 40): array
{
    $sql = "SELECT p.id, p.full_name, p.gender, p.birth_date, p.phone, p.club_id, c.club_name,
                   (SELECT COUNT(*) FROM match_players mp WHERE mp.player_id = p.id) AS match_count,
                   (SELECT COUNT(*) FROM event_participants ep WHERE ep.player_id = p.id OR ep.partner_id = p.id) AS event_count,
                   (SELECT MAX(pr.rating) FROM player_ratings pr WHERE pr.player_id = p.id) AS max_rating
            FROM players p
            LEFT JOIN clubs c ON p.club_id = c.id
            ORDER BY p.full_name ASC";
    $res = $conn->query($sql);
    if (!$res) return [];
    $players = $res->fetch_all(MYSQLI_ASSOC);

    // Pre-fetch existing matches where two players appear together (cannot be the same person)
    $coMatchPairs = [];
    $coRes = $conn->query("SELECT mp1.player_id AS p1, mp2.player_id AS p2
                           FROM match_players mp1
                           JOIN match_players mp2 ON mp1.match_id = mp2.match_id AND mp1.player_id < mp2.player_id");
    if ($coRes) {
        while ($r = $coRes->fetch_assoc()) {
            $coMatchPairs[(int)$r['p1'] . ':' . (int)$r['p2']] = true;
        }
    }

    // Pre-fetch doubles partners in event_participants (cannot be the same person)
    $coEventPairs = [];
    $epRes = $conn->query("SELECT player_id, partner_id FROM event_participants WHERE partner_id IS NOT NULL");
    if ($epRes) {
        while ($r = $epRes->fetch_assoc()) {
            $a = min((int)$r['player_id'], (int)$r['partner_id']);
            $b = max((int)$r['player_id'], (int)$r['partner_id']);
            $coEventPairs[$a . ':' . $b] = true;
        }
    }

    $candidates = [];
    $n = count($players);

    for ($i = 0; $i < $n; $i++) {
        $pA = $players[$i];
        $idA = (int)$pA['id'];
        for ($j = $i + 1; $j < $n; $j++) {
            $pB = $players[$j];
            $idB = (int)$pB['id'];

            if ($pA['gender'] !== $pB['gender']) continue;

            $pairKey = min($idA, $idB) . ':' . max($idA, $idB);
            if (isset($coMatchPairs[$pairKey]) || isset($coEventPairs[$pairKey])) {
                continue;
            }

            $score = challonge_score_player_similarity($pA['full_name'], $pB['full_name']);
            if ($score < 76) continue;

            // Decide which one should be recommended as Target (keep the one with more activity or lower ID)
            $actA = (int)$pA['match_count'] * 3 + (int)$pA['event_count'] * 2 + ($pA['club_id'] ? 1 : 0);
            $actB = (int)$pB['match_count'] * 3 + (int)$pB['event_count'] * 2 + ($pB['club_id'] ? 1 : 0);

            if ($actB > $actA || ($actB === $actA && $idB < $idA)) {
                $targetId = $idB;
                $sourceId = $idA;
            } else {
                $targetId = $idA;
                $sourceId = $idB;
            }

            $reason = $score >= 95
                ? 'Nama sangat identik (variasi titik/spasi/huruf)'
                : ($score >= 85 ? 'Kemiripan nama & kode klub tinggi' : 'Kemiripan nama perlu verifikasi');

            $candidates[] = [
                'player_a'              => $pA,
                'player_b'              => $pB,
                'similarity'            => $score,
                'recommended_target_id' => $targetId,
                'recommended_source_id' => $sourceId,
                'reason'                => $reason,
            ];
        }
    }

    usort($candidates, function (array $x, array $y): int {
        if ($y['similarity'] !== $x['similarity']) {
            return $y['similarity'] <=> $x['similarity'];
        }
        $actX = (int)$x['player_a']['match_count'] + (int)$x['player_b']['match_count'];
        $actY = (int)$y['player_a']['match_count'] + (int)$y['player_b']['match_count'];
        return $actY <=> $actX;
    });

    return array_slice($candidates, 0, $limit);
}

/**
 * Load rich summary of a single player for the Merge comparison view.
 */
function get_player_merge_summary_card(mysqli $conn, int $playerId): ?array
{
    $stmt = $conn->prepare("SELECT p.*, c.club_name
                            FROM players p
                            LEFT JOIN clubs c ON p.club_id = c.id
                            WHERE p.id = ?");
    $stmt->bind_param('i', $playerId);
    $stmt->execute();
    $player = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$player) return null;

    // Ratings & Grades
    $ratings = [];
    foreach (array_keys(ELO_CATEGORIES) as $catKey) {
        $r = get_player_rating_readonly($conn, $playerId, $catKey);
        $r['category_key'] = $catKey;
        $r['category_label'] = ELO_CATEGORIES[$catKey];
        $r['applicable'] = is_category_applicable($player['gender'], $catKey);
        $ratings[$catKey] = $r;
    }

    // Event participations (as player_id or partner_id)
    $stmt = $conn->prepare("SELECT ep.*, e.event_name, e.start_date,
                                   p1.full_name AS primary_name,
                                   p2.full_name AS partner_name
                            FROM event_participants ep
                            JOIN events e ON ep.event_id = e.id
                            JOIN players p1 ON ep.player_id = p1.id
                            LEFT JOIN players p2 ON ep.partner_id = p2.id
                            WHERE ep.player_id = ? OR ep.partner_id = ?
                            ORDER BY e.start_date DESC, ep.id DESC");
    $stmt->bind_param('ii', $playerId, $playerId);
    $stmt->execute();
    $events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Matches played
    $stmt = $conn->prepare("SELECT m.id, m.match_date, m.category, m.score_team1, m.score_team2, m.winner_team, m.event_id,
                                   e.event_name, mp.team, mp.rating_before, mp.rating_after, mp.rating_change,
                                   (SELECT GROUP_CONCAT(p.full_name SEPARATOR ' / ')
                                    FROM match_players mpx JOIN players p ON mpx.player_id = p.id
                                    WHERE mpx.match_id = m.id AND mpx.team = 1) AS team1_names,
                                   (SELECT GROUP_CONCAT(p.full_name SEPARATOR ' / ')
                                    FROM match_players mpx JOIN players p ON mpx.player_id = p.id
                                    WHERE mpx.match_id = m.id AND mpx.team = 2) AS team2_names
                            FROM match_players mp
                            JOIN matches m ON mp.match_id = m.id
                            LEFT JOIN events e ON m.event_id = e.id
                            WHERE mp.player_id = ?
                            ORDER BY m.match_date DESC, m.id DESC");
    $stmt->bind_param('i', $playerId);
    $stmt->execute();
    $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Bonus points
    $stmt = $conn->prepare("SELECT bp.*, e.event_name
                            FROM player_bonus_points bp
                            LEFT JOIN events e ON bp.event_id = e.id
                            WHERE bp.player_id = ?
                            ORDER BY bp.id DESC");
    $stmt->bind_param('i', $playerId);
    $stmt->execute();
    $bonuses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Wallet if exists
    $wallet = null;
    if (player_merge_table_exists($conn, 'player_wallets')) {
        $stmt = $conn->prepare("SELECT saldo, bon FROM player_wallets WHERE player_id = ?");
        $stmt->bind_param('i', $playerId);
        $stmt->execute();
        $wallet = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    return [
        'player'  => $player,
        'ratings' => $ratings,
        'events'  => $events,
        'matches' => $matches,
        'bonuses' => $bonuses,
        'wallet'  => $wallet,
    ];
}

/**
 * Compare $targetId (Primary Player to KEEP) and $sourceId (Duplicate Player to MERGE & REMOVE)
 * and detect any conflicts or overlapping records before execution.
 */
function get_player_merge_preview(mysqli $conn, int $targetId, int $sourceId): array
{
    $errors = [];
    $warnings = [];

    if ($targetId <= 0 || $sourceId <= 0) {
        return ['ok' => false, 'errors' => ['Pilih kedua pemain (Pemain Utama & Pemain Duplikat) terlebih dahulu.']];
    }
    if ($targetId === $sourceId) {
        return ['ok' => false, 'errors' => ['Pemain Utama dan Pemain Duplikat tidak boleh pemain yang sama (ID #' . $targetId . ').']];
    }

    $target = get_player_merge_summary_card($conn, $targetId);
    $source = get_player_merge_summary_card($conn, $sourceId);

    if (!$target) $errors[] = "Pemain Utama (ID #{$targetId}) tidak ditemukan di database.";
    if (!$source) $errors[] = "Pemain Duplikat (ID #{$sourceId}) tidak ditemukan di database.";
    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $pT = $target['player'];
    $pS = $source['player'];

    // 1. Check gender compatibility
    if ($pT['gender'] !== $pS['gender']) {
        $errors[] = "Konflik Gender: Pemain Utama \"{$pT['full_name']}\" ({$pT['gender']}) berbeda gender dengan Pemain Duplikat \"{$pS['full_name']}\" ({$pS['gender']}).";
    }

    // 2. Check if they ever appeared in the exact same match
    $stmt = $conn->prepare("SELECT m.id, m.match_date, m.category
                            FROM matches m
                            JOIN match_players mp1 ON mp1.match_id = m.id AND mp1.player_id = ?
                            JOIN match_players mp2 ON mp2.match_id = m.id AND mp2.player_id = ?");
    $stmt->bind_param('ii', $targetId, $sourceId);
    $stmt->execute();
    $sameMatches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!empty($sameMatches)) {
        foreach ($sameMatches as $sm) {
            $errors[] = "Konflik Pertandingan: Kedua pemain tercatat bermain bersama/berhadapan dalam partai yang sama (Match ID #{$sm['id']} tanggal {$sm['match_date']}). Seorang pemain tidak dapat berpasangan atau melawan dirinya sendiri.";
        }
    }

    // 3. Check if they were ever registered as doubles partners with each other in event_participants
    $stmt = $conn->prepare("SELECT ep.id, ep.category, e.event_name
                            FROM event_participants ep
                            JOIN events e ON ep.event_id = e.id
                            WHERE (ep.player_id = ? AND ep.partner_id = ?)
                               OR (ep.player_id = ? AND ep.partner_id = ?)");
    $stmt->bind_param('iiii', $targetId, $sourceId, $sourceId, $targetId);
    $stmt->execute();
    $samePairRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!empty($samePairRows)) {
        foreach ($samePairRows as $sp) {
            $errors[] = "Konflik Pasangan Event: Kedua pemain tercatat berpasangan satu sama lain pada event \"{$sp['event_name']}\" ({$sp['category']}).";
        }
    }

    // 4. Check overlapping event+category participations (will be merged cleanly, inform admin)
    $targetEventKeys = [];
    foreach ($target['events'] as $ev) {
        $targetEventKeys[$ev['event_id'] . ':' . $ev['category']] = $ev;
    }
    foreach ($source['events'] as $ev) {
        $k = $ev['event_id'] . ':' . $ev['category'];
        if (isset($targetEventKeys[$k])) {
            $warnings[] = "Kedua akun pemain terdaftar pada event \"{$ev['event_name']}\" kategori {$ev['category']}. Entri peserta dan slot bagan (`bracket_matches`) akan disatukan otomatis ke akun utama tanpa memutus relasi bagan.";
        }
    }

    // 5. Recommend best grade per category (higher grade between the two if source has matches or higher grade)
    $gradeRank = ['A' => 4, 'B' => 3, 'C' => 2, 'D' => 1];
    $recommendedGrades = [];
    foreach (array_keys(ELO_CATEGORIES) as $catKey) {
        $gT = $target['ratings'][$catKey]['grade'] ?? PLAYER_GRADE_DEFAULT;
        $gS = $source['ratings'][$catKey]['grade'] ?? PLAYER_GRADE_DEFAULT;
        $mT = (int)($target['ratings'][$catKey]['matches_played'] ?? 0);
        $mS = (int)($source['ratings'][$catKey]['matches_played'] ?? 0);

        if ($mT === 0 && $mS > 0) {
            $recommendedGrades[$catKey] = $gS;
        } elseif (($gradeRank[$gS] ?? 0) > ($gradeRank[$gT] ?? 0) && $gT === PLAYER_GRADE_DEFAULT) {
            $recommendedGrades[$catKey] = $gS;
        } else {
            $recommendedGrades[$catKey] = $gT;
        }
    }

    $similarity = challonge_score_player_similarity($pT['full_name'], $pS['full_name']);

    return [
        'ok'                 => empty($errors),
        'errors'             => $errors,
        'warnings'           => $warnings,
        'similarity'         => $similarity,
        'target'             => $target,
        'source'             => $source,
        'recommended_grades' => $recommendedGrades,
    ];
}

/**
 * Execute the atomic Player Merge inside a single InnoDB transaction,
 * preserving all event/bracket/match/bonus/financial records and immediately
 * re-synchronizing achievements and ELO ratings.
 */
function execute_player_merge(mysqli $conn, int $targetId, int $sourceId, array $post = []): array
{
    $preview = get_player_merge_preview($conn, $targetId, $sourceId);
    if (!$preview['ok']) {
        return [
            'ok'      => false,
            'errors'  => $preview['errors'],
            'summary' => [],
        ];
    }

    $pT = $preview['target']['player'];
    $pS = $preview['source']['player'];

    // Determine merged profile fields based on admin choices (or fallback to non-empty values)
    $finalName = clean_input($post['merge_full_name'] ?? $pT['full_name']);
    if ($finalName === '') $finalName = $pT['full_name'];

    $finalBirth = clean_input($post['merge_birth_date'] ?? $pT['birth_date']);
    if (!DateTime::createFromFormat('!Y-m-d', $finalBirth)) {
        $finalBirth = $pT['birth_date'];
    }

    $finalClubId = ($post['merge_club_id'] ?? '') !== ''
        ? (int)$post['merge_club_id']
        : ($pT['club_id'] !== null ? (int)$pT['club_id'] : ($pS['club_id'] !== null ? (int)$pS['club_id'] : null));
    if ($finalClubId !== null && $finalClubId <= 0) {
        $finalClubId = null;
    }

    $finalPhone = clean_input($post['merge_phone'] ?? ($pT['phone'] ?: $pS['phone']));
    $finalAddress = clean_input($post['merge_address'] ?? ($pT['address'] ?: $pS['address']));

    $useSourcePhoto = ($post['merge_photo_choice'] ?? 'target') === 'source' && !empty($pS['photo']);
    $finalPhoto = $useSourcePhoto ? $pS['photo'] : ($pT['photo'] ?: $pS['photo']);

    // Grades per category
    $finalGrades = [];
    foreach (array_keys(ELO_CATEGORIES) as $catKey) {
        $finalGrades[$catKey] = sanitize_grade($post['merge_grade'][$catKey] ?? ($preview['recommended_grades'][$catKey] ?? PLAYER_GRADE_DEFAULT));
    }

    $summary = [
        'target_id'                 => $targetId,
        'target_name'               => $finalName,
        'source_id'                 => $sourceId,
        'source_name'               => $pS['full_name'],
        'matches_transferred'       => 0,
        'participants_transferred'  => 0,
        'participants_consolidated' => 0,
        'bracket_slots_repointed'   => 0,
        'bonuses_transferred'       => 0,
        'affected_events'           => [],
        'updated_ratings'           => [],
    ];

    $conn->begin_transaction();
    try {
        // 1. Update Target Player profile
        $stmt = $conn->prepare("UPDATE players SET club_id = ?, photo = ?, full_name = ?, birth_date = ?, phone = ?, address = ? WHERE id = ?");
        $stmt->bind_param('isssssi', $finalClubId, $finalPhoto, $finalName, $finalBirth, $finalPhone, $finalAddress, $targetId);
        if (!$stmt->execute()) {
            throw new RuntimeException('Gagal memperbarui profil Pemain Utama.');
        }
        $stmt->close();

        // 2. Collect all affected (event_id, category) pairs where $sourceId or $targetId participated
        $affectedEventCategories = [];
        $stmt = $conn->prepare("SELECT DISTINCT event_id, category FROM event_participants WHERE player_id IN (?, ?) OR partner_id IN (?, ?)");
        $stmt->bind_param('iiii', $targetId, $sourceId, $targetId, $sourceId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $ec) {
            $affectedEventCategories[(int)$ec['event_id'] . ':' . $ec['category']] = [
                'event_id' => (int)$ec['event_id'],
                'category' => $ec['category'],
            ];
        }
        $stmt->close();

        // 3. Reconcile `event_participants` and `bracket_matches`
        $stmt = $conn->prepare("SELECT * FROM event_participants WHERE player_id = ? OR partner_id = ? ORDER BY id ASC");
        $stmt->bind_param('ii', $sourceId, $sourceId);
        $stmt->execute();
        $sourceEpRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($sourceEpRows as $epS) {
            $epSId = (int)$epS['id'];
            $evId  = (int)$epS['event_id'];
            $cat   = $epS['category'];

            // Check if $targetId already has a participant row in this same (event_id, category)
            $stmt = $conn->prepare("SELECT * FROM event_participants
                                    WHERE event_id = ? AND category = ? AND (player_id = ? OR partner_id = ?) AND id != ?
                                    LIMIT 1");
            $stmt->bind_param('isiii', $evId, $cat, $targetId, $targetId, $epSId);
            $stmt->execute();
            $epT = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($epT) {
                $epTId = (int)$epT['id'];
                // Re-point any bracket_matches from $epSId -> $epTId BEFORE deleting $epSId!
                $upBm1 = $conn->prepare("UPDATE bracket_matches SET slot1_participant_id = ? WHERE slot1_participant_id = ?");
                $upBm1->bind_param('ii', $epTId, $epSId);
                $upBm1->execute();
                $summary['bracket_slots_repointed'] += max(0, (int)$upBm1->affected_rows);
                $upBm1->close();

                $upBm2 = $conn->prepare("UPDATE bracket_matches SET slot2_participant_id = ? WHERE slot2_participant_id = ?");
                $upBm2->bind_param('ii', $epTId, $epSId);
                $upBm2->execute();
                $summary['bracket_slots_repointed'] += max(0, (int)$upBm2->affected_rows);
                $upBm2->close();

                // Preserve any non-empty partner_id, seed_number, or achievement onto $epT
                $mergedPartnerId = $epT['partner_id'] !== null
                    ? (int)$epT['partner_id']
                    : (((int)$epS['player_id'] === $sourceId && $epS['partner_id'] !== null && (int)$epS['partner_id'] !== $targetId)
                        ? (int)$epS['partner_id']
                        : (((int)$epS['partner_id'] === $sourceId && (int)$epS['player_id'] !== $targetId) ? (int)$epS['player_id'] : null));
                $mergedSeed = $epT['seed_number'] !== null ? (int)$epT['seed_number'] : ($epS['seed_number'] !== null ? (int)$epS['seed_number'] : null);
                $mergedAch  = !empty($epT['achievement']) ? $epT['achievement'] : $epS['achievement'];

                $upEpT = $conn->prepare("UPDATE event_participants SET partner_id = ?, seed_number = ?, achievement = ? WHERE id = ?");
                $upEpT->bind_param('iisi', $mergedPartnerId, $mergedSeed, $mergedAch, $epTId);
                $upEpT->execute();
                $upEpT->close();

                $delEpS = $conn->prepare("DELETE FROM event_participants WHERE id = ?");
                $delEpS->bind_param('i', $epSId);
                $delEpS->execute();
                $delEpS->close();

                $summary['participants_consolidated']++;
            } else {
                // $targetId does NOT have a row in this (event_id, category) yet — update in place so $epSId stays intact!
                if ((int)$epS['player_id'] === $sourceId) {
                    $up = $conn->prepare("UPDATE event_participants SET player_id = ? WHERE id = ?");
                    $up->bind_param('ii', $targetId, $epSId);
                    if (!$up->execute()) {
                        throw new RuntimeException("Gagal memindahkan peserta event #{$evId} ({$cat}).");
                    }
                    $up->close();
                    $summary['participants_transferred']++;
                } elseif ((int)$epS['partner_id'] === $sourceId) {
                    $up = $conn->prepare("UPDATE event_participants SET partner_id = ? WHERE id = ?");
                    $up->bind_param('ii', $targetId, $epSId);
                    if (!$up->execute()) {
                        throw new RuntimeException("Gagal memindahkan partner peserta event #{$evId} ({$cat}).");
                    }
                    $up->close();
                    $summary['participants_transferred']++;
                }
            }
        }

        // 4. Transfer all `match_players` rows from $sourceId to $targetId
        $stmt = $conn->prepare("UPDATE match_players SET player_id = ? WHERE player_id = ?");
        $stmt->bind_param('ii', $targetId, $sourceId);
        if (!$stmt->execute()) {
            throw new RuntimeException('Gagal memindahkan riwayat pertandingan (match_players).');
        }
        $summary['matches_transferred'] = max(0, (int)$stmt->affected_rows);
        $stmt->close();

        // Also include any events linked to transferred matches in $affectedEventCategories
        $stmt = $conn->prepare("SELECT DISTINCT m.event_id, ep.category
                                FROM matches m
                                JOIN match_players mp ON mp.match_id = m.id
                                LEFT JOIN event_participants ep ON ep.event_id = m.event_id AND (ep.player_id = ? OR ep.partner_id = ?)
                                WHERE mp.player_id = ? AND m.event_id IS NOT NULL");
        $stmt->bind_param('iii', $targetId, $targetId, $targetId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            if (!empty($row['event_id']) && !empty($row['category'])) {
                $affectedEventCategories[(int)$row['event_id'] . ':' . $row['category']] = [
                    'event_id' => (int)$row['event_id'],
                    'category' => $row['category'],
                ];
            }
        }
        $stmt->close();

        // 5. Consolidate `player_bonus_points` (avoiding unique key collision on player_id, category, event_id, reason)
        $stmt = $conn->prepare("SELECT * FROM player_bonus_points WHERE player_id = ?");
        $stmt->bind_param('i', $sourceId);
        $stmt->execute();
        $sourceBonuses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($sourceBonuses as $sb) {
            $sbId = (int)$sb['id'];
            $cat  = $sb['category'];
            $evId = $sb['event_id'] !== null ? (int)$sb['event_id'] : null;
            $rsn  = $sb['reason'];

            if ($evId !== null) {
                $chk = $conn->prepare("SELECT id FROM player_bonus_points WHERE player_id = ? AND category = ? AND event_id = ? AND reason = ? LIMIT 1");
                $chk->bind_param('isis', $targetId, $cat, $evId, $rsn);
            } else {
                $chk = $conn->prepare("SELECT id FROM player_bonus_points WHERE player_id = ? AND category = ? AND event_id IS NULL AND reason = ? LIMIT 1");
                $chk->bind_param('iss', $targetId, $cat, $rsn);
            }
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($exists) {
                $del = $conn->prepare("DELETE FROM player_bonus_points WHERE id = ?");
                $del->bind_param('i', $sbId);
                $del->execute();
                $del->close();
            } else {
                $up = $conn->prepare("UPDATE player_bonus_points SET player_id = ? WHERE id = ?");
                $up->bind_param('ii', $targetId, $sbId);
                $up->execute();
                $up->close();
                $summary['bonuses_transferred']++;
            }
        }

        // 6. Consolidate optional wallet & shuttlecock tables if present
        if (player_merge_table_exists($conn, 'player_wallets')) {
            $stmt = $conn->prepare("SELECT * FROM player_wallets WHERE player_id = ?");
            $stmt->bind_param('i', $sourceId);
            $stmt->execute();
            $wS = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($wS) {
                $stmt = $conn->prepare("SELECT * FROM player_wallets WHERE player_id = ?");
                $stmt->bind_param('i', $targetId);
                $stmt->execute();
                $wT = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($wT) {
                    $newSaldo = (float)$wT['saldo'] + (float)$wS['saldo'];
                    $newBon   = (float)$wT['bon'] + (float)$wS['bon'];
                    $upW = $conn->prepare("UPDATE player_wallets SET saldo = ?, bon = ? WHERE player_id = ?");
                    $upW->bind_param('ddi', $newSaldo, $newBon, $targetId);
                    $upW->execute();
                    $upW->close();

                    $delW = $conn->prepare("DELETE FROM player_wallets WHERE player_id = ?");
                    $delW->bind_param('i', $sourceId);
                    $delW->execute();
                    $delW->close();
                } else {
                    $upW = $conn->prepare("UPDATE player_wallets SET player_id = ? WHERE player_id = ?");
                    $upW->bind_param('ii', $targetId, $sourceId);
                    $upW->execute();
                    $upW->close();
                }
            }
        }

        foreach (['player_financial_transactions', 'shuttlecock_player_payments', 'shuttlecock_usage_players'] as $optTable) {
            if (player_merge_table_exists($conn, $optTable)) {
                $upOpt = $conn->prepare("UPDATE {$optTable} SET player_id = ? WHERE player_id = ?");
                $upOpt->bind_param('ii', $targetId, $sourceId);
                $upOpt->execute();
                $upOpt->close();
            }
        }

        // 7. Delete the duplicate player ($sourceId) from `players`
        $delPlayer = $conn->prepare("DELETE FROM players WHERE id = ?");
        $delPlayer->bind_param('i', $sourceId);
        if (!$delPlayer->execute()) {
            throw new RuntimeException('Gagal menghapus akun Pemain Duplikat setelah penggabungan.');
        }
        $delPlayer->close();

        // 8. Apply chosen grades on Target Player
        initialize_player_grades($conn, $targetId, $finalGrades);
        sync_player_category_ratings($conn, $targetId, $pT['gender']);

        // 9. Re-sync bracket results & achievements for any affected (event_id, category) that has bracket_matches
        foreach ($affectedEventCategories as $ec) {
            $evId = $ec['event_id'];
            $cat  = $ec['category'];
            $chkBm = $conn->prepare("SELECT COUNT(*) AS cnt FROM bracket_matches WHERE event_id = ? AND category = ?");
            $chkBm->bind_param('is', $evId, $cat);
            $chkBm->execute();
            $bmCnt = (int)$chkBm->get_result()->fetch_assoc()['cnt'];
            $chkBm->close();

            if ($bmCnt > 0) {
                sync_bracket_category_results($conn, $evId, $cat);
                $summary['affected_events'][] = "Event #{$evId} ({$cat})";
            } else {
                sync_event_achievements($conn, $evId, $cat, false);
            }
        }

        // 10. Full chronological ELO rating replay across all categories so every match & bonus point is 100% synchronized!
        foreach (array_keys(ELO_CATEGORIES) as $eloCatKey) {
            recalculate_category_ratings($conn, $eloCatKey);
        }

        // Fetch updated ratings for Target Player to display in result summary
        foreach (get_applicable_categories($pT['gender']) as $catKey) {
            $r = get_player_rating_readonly($conn, $targetId, $catKey);
            $r['category_label'] = ELO_CATEGORIES[$catKey];
            $summary['updated_ratings'][$catKey] = $r;
        }

        $conn->commit();

        // Remove unused photo file on disk only AFTER transaction commit succeeds
        if (!empty($pS['photo']) && $pS['photo'] !== $finalPhoto) {
            delete_photo_file($pS['photo']);
        }

        return [
            'ok'      => true,
            'errors'  => [],
            'summary' => $summary,
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        return [
            'ok'      => false,
            'errors'  => ['Transaksi Merge Pemain dibatalkan otomatis (Rollback — tidak ada data yang rusak): ' . $e->getMessage()],
            'summary' => [],
        ];
    }
}
