<?php
/**
 * includes/elo.php
 * ---------------------------------------------------------
 * Core ELO rating engine for the badminton match/rating system.
 *
 * Design notes (matches real "tarkam" / casual-tournament conditions):
 *  - Doubles partners are NOT tracked as fixed pairs; every match's
 *    "team rating" is simply the average of the two players' current
 *    individual ratings in that category. This lets a Grade A player
 *    play with a Grade B player (common for balance) without needing
 *    a separate "pair rating".
 *  - Rating change is split EQUALLY between the two teammates.
 *  - Ratings are tracked separately PER CATEGORY (singles, mens_doubles,
 *    womens_doubles, mixed_doubles) since doubles/singles skill differs.
 *  - Whenever a match is added/edited/deleted, the affected category is
 *    fully "replayed" from match_date order to recompute every player's
 *    rating from scratch. This guarantees the numbers are always
 *    internally consistent, even after correcting historical data.
 *  - Grade (A/B/C/D) is a SEPARATE, MANUAL field, set/changed only by the
 *    admin. The ELO replay engine never assigns a grade — but it DOES use
 *    each player's own grade to know where their rating STARTS (see
 *    GRADE_STARTING_RATING in config.php and get_grade_starting_rating()
 *    below); after that starting point, match results move the number.
 * ---------------------------------------------------------
 */

/**
 * Human-readable label for a category key.
 */
function get_category_label(string $category): string
{
    return ELO_CATEGORIES[$category] ?? ucfirst(str_replace('_', ' ', $category));
}

/**
 * "Player Men's Doubles, Grade A" style combined label — category alone
 * when no grade filter is active, category + grade when one is.
 */
function get_category_grade_label(string $category, ?string $grade = null): string
{
    $label = get_category_label($category);
    return $grade ? "{$label}, Grade {$grade}" : $label;
}

/**
 * Validate a grade letter, falling back to the configured default.
 */
function sanitize_grade(?string $grade): string
{
    return in_array($grade, PLAYER_GRADES, true) ? $grade : PLAYER_GRADE_DEFAULT;
}

/**
 * Starting ELO rating for a given grade letter (see GRADE_STARTING_RATING
 * in config.php). Falls back to ELO_DEFAULT_RATING if the grade isn't
 * configured for some reason.
 */
function get_grade_starting_rating(string $grade): int
{
    $grade = sanitize_grade($grade);
    return GRADE_STARTING_RATING[$grade] ?? ELO_DEFAULT_RATING;
}

/**
 * Whether a category is even playable for a given gender. Singles and
 * Mixed Doubles are open to everyone; Men's/Women's Doubles are
 * gender-specific (matches the same rule already enforced for actual
 * match recording in validate_match_players()).
 */
function is_category_applicable(string $gender, string $category): bool
{
    // str_starts_with (not ===) so this also covers the Junior variants
    // (mens_doubles_junior / womens_doubles_junior) without needing a
    // separate rule added here every time a new variant category exists.
    if (str_starts_with($category, 'mens_doubles')) return $gender === 'Male';
    if (str_starts_with($category, 'womens_doubles')) return $gender === 'Female';
    return true; // singles, mixed_doubles (and any future variant of them) — open to both
}

// Age boundary between the Junior categories and their adult
// (senior/"dewasa") counterparts. 20+ = adult category only;
// 19 and under = Junior category only.
define('JUNIOR_MAX_AGE', 19);

// Base categories that are split into an adult version and a "_junior"
// version (mens_doubles / mens_doubles_junior, womens_doubles /
// womens_doubles_junior). Singles and Mixed Doubles aren't split, so
// they're left out here and always pass the age check below.
define('AGE_SPLIT_BASE_CATEGORIES', ['mens_doubles', 'womens_doubles']);

/**
 * Whether a category fits a player's AGE (separate from the gender check
 * above). For a category that has both an adult and a "_junior" version
 * (see AGE_SPLIT_BASE_CATEGORIES): the Junior version only fits players
 * JUNIOR_MAX_AGE or younger, the adult version only fits players older
 * than that. Any other category (singles, mixed_doubles) always returns
 * true here — age doesn't gate them.
 */
function is_category_age_applicable(int $age, string $category): bool
{
    $isJunior = str_ends_with($category, '_junior');
    $baseCategory = $isJunior ? substr($category, 0, -strlen('_junior')) : $category;

    if (!in_array($baseCategory, AGE_SPLIT_BASE_CATEGORIES, true)) {
        return true; // not an age-split category — no restriction
    }

    return $isJunior ? $age <= JUNIOR_MAX_AGE : $age > JUNIOR_MAX_AGE;
}

/**
 * The subset of ELO_CATEGORIES a player of this gender can actually play.
 */
function get_applicable_categories(string $gender): array
{
    return array_values(array_filter(
        array_keys(ELO_CATEGORIES),
        fn($cat) => is_category_applicable($gender, $cat)
    ));
}

/**
 * Force a player's rating rows to match gender-based category rules and
 * fix any stale "not-yet-played" defaults:
 *  - A category the player can never actually play for their gender
 *    (e.g. Women's Doubles for a male player) is forced to rating 0 —
 *    always, since no real match can legitimately exist there.
 *  - A category they CAN play but have 0 matches recorded gets reset to
 *    their own grade's starting rating (fixes rows created before
 *    GRADE_STARTING_RATING existed, which were stuck at a flat number).
 *  - A category with real match history (matches_played > 0) is never
 *    touched here.
 * Call this after saving a player (create/edit) and as part of the bulk
 * "Recalculate All Ratings" admin action.
 */
function sync_player_category_ratings(mysqli $conn, int $playerId, string $gender): void
{
    foreach (array_keys(ELO_CATEGORIES) as $category) {
        $stmt = $conn->prepare("SELECT rating, grade, matches_played FROM player_ratings WHERE player_id = ? AND category = ?");
        $stmt->bind_param('is', $playerId, $category);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $grade = sanitize_grade($row['grade'] ?? null);
        $matchesPlayed = (int)($row['matches_played'] ?? 0);
        $applicable = is_category_applicable($gender, $category);

        if (!$applicable) {
            $targetRating = 0;
        } elseif ($matchesPlayed === 0) {
            $targetRating = get_grade_starting_rating($grade);
        } else {
            continue; // real match history — never overwrite
        }

        $stmt = $conn->prepare("INSERT INTO player_ratings (player_id, category, rating, grade, matches_played, wins, losses)
                                 VALUES (?, ?, ?, ?, 0, 0, 0)
                                 ON DUPLICATE KEY UPDATE rating = VALUES(rating)");
        $stmt->bind_param('isis', $playerId, $category, $targetRating, $grade);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Manually set a player's grade for a category. This is the ONLY place
 * grade is ever written — never touched by match recording or the
 * recalculate/replay engine. Creates the rating row (starting rating
 * based on THIS grade, 0 matches) if the player has never played this
 * category yet; on an existing row, only the grade letter is updated —
 * the rating number is left exactly as-is (use "Recalculate All Ratings"
 * in admin if you want an existing player's rating reset to match a
 * newly-changed grade).
 */
function set_player_grade(mysqli $conn, int $playerId, string $category, string $grade): void
{
    $grade = sanitize_grade($grade);
    $default = get_grade_starting_rating($grade);
    $stmt = $conn->prepare("INSERT INTO player_ratings (player_id, category, rating, grade, matches_played, wins, losses)
                             VALUES (?, ?, ?, ?, 0, 0, 0)
                             ON DUPLICATE KEY UPDATE grade = VALUES(grade)");
    $stmt->bind_param('isis', $playerId, $category, $default, $grade);
    $stmt->execute();
    $stmt->close();
}

/**
 * Set grades for every ELO category at once — used right after a new
 * player is registered so grade is filled in from day one.
 * $gradesByCategory = ['singles' => 'B', 'mens_doubles' => 'A', ...]
 */
function initialize_player_grades(mysqli $conn, int $playerId, array $gradesByCategory): void
{
    foreach (array_keys(ELO_CATEGORIES) as $category) {
        $grade = $gradesByCategory[$category] ?? PLAYER_GRADE_DEFAULT;
        set_player_grade($conn, $playerId, $category, $grade);
    }
}

/**
 * Bootstrap badge class for a grade letter (used across admin + public).
 */
function get_grade_badge_class(string $grade): string
{
    return match ($grade) {
        'A' => 'bg-success',
        'B' => 'bg-primary',
        'C' => 'bg-warning text-dark',
        default => 'bg-secondary',
    };
}

/**
 * K-factor scales down as a player accumulates more matches in a
 * category, so new players' ratings converge quickly while veteran
 * ratings stay stable.
 */
function get_k_factor(int $matchesPlayed): int
{
    if ($matchesPlayed < 10) return 40;
    if ($matchesPlayed < 30) return 24;
    return 16;
}

/**
 * Fetch a player's current rating row for a category, creating a
 * default (1500, 0 matches) row on first use.
 */
function get_or_create_rating_row(mysqli $conn, int $playerId, string $category): array
{
    $stmt = $conn->prepare("SELECT * FROM player_ratings WHERE player_id = ? AND category = ?");
    $stmt->bind_param('is', $playerId, $category);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        return $row;
    }

    $defaultGrade = PLAYER_GRADE_DEFAULT;
    $default = get_grade_starting_rating($defaultGrade);
    $stmt = $conn->prepare("INSERT INTO player_ratings (player_id, category, rating, grade, matches_played, wins, losses)
                             VALUES (?, ?, ?, ?, 0, 0, 0)");
    $stmt->bind_param('isis', $playerId, $category, $default, $defaultGrade);
    $stmt->execute();
    $stmt->close();

    return [
        'player_id' => $playerId, 'category' => $category,
        'rating' => $default, 'grade' => $defaultGrade, 'matches_played' => 0, 'wins' => 0, 'losses' => 0,
    ];
}

/**
 * Get a player's rating for a category WITHOUT creating a row
 * (used for read-only display, e.g. public profile) — returns
 * the default values if the player has never played that category.
 */
function get_player_rating_readonly(mysqli $conn, int $playerId, string $category): array
{
    $stmt = $conn->prepare("SELECT * FROM player_ratings WHERE player_id = ? AND category = ?");
    $stmt->bind_param('is', $playerId, $category);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: [
        'player_id' => $playerId, 'category' => $category,
        'rating' => get_grade_starting_rating(PLAYER_GRADE_DEFAULT), 'grade' => PLAYER_GRADE_DEFAULT,
        'matches_played' => 0, 'wins' => 0, 'losses' => 0,
    ];
}

/**
 * Apply the computed rating change for a single player in a single
 * match: updates match_players (audit trail) and player_ratings
 * (current standing).
 */
function apply_rating_update(mysqli $conn, int $matchPlayerId, int $playerId, string $category, int $ratingBefore, int $change, bool $won): void
{
    $ratingAfter = $ratingBefore + $change;

    $stmt = $conn->prepare("UPDATE match_players SET rating_before = ?, rating_after = ?, rating_change = ? WHERE id = ?");
    $stmt->bind_param('iiii', $ratingBefore, $ratingAfter, $change, $matchPlayerId);
    $stmt->execute();
    $stmt->close();

    $winInc = $won ? 1 : 0;
    $lossInc = $won ? 0 : 1;
    $stmt = $conn->prepare("UPDATE player_ratings SET rating = ?, matches_played = matches_played + 1,
                             wins = wins + ?, losses = losses + ? WHERE player_id = ? AND category = ?");
    $stmt->bind_param('iiiis', $ratingAfter, $winInc, $lossInc, $playerId, $category);
    $stmt->execute();
    $stmt->close();
}

/**
 * Fully recompute every player's rating for a category by replaying
 * all matches in that category in chronological order. Call this
 * after ANY create/edit/delete affecting a category's matches.
 */
function recalculate_category_ratings(mysqli $conn, string $category): void
{
    // 1. Find every player who has ever played in this category...
    $stmt = $conn->prepare("SELECT DISTINCT mp.player_id FROM match_players mp
                             JOIN matches m ON mp.match_id = m.id WHERE m.category = ?");
    $stmt->bind_param('s', $category);
    $stmt->execute();
    $playerIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'player_id'));
    $stmt->close();

    // ...plus anyone who only has achievement bonus points in this
    // category (e.g. entered via an event bracket but never had a
    // regular match recorded) — they still need a rating row + reset.
    $stmt = $conn->prepare("SELECT DISTINCT player_id FROM player_bonus_points WHERE category = ?");
    $stmt->bind_param('s', $category);
    $stmt->execute();
    $bonusOnlyIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'player_id'));
    $stmt->close();

    $playerIds = array_values(array_unique(array_merge($playerIds, $bonusOnlyIds)));

    if (empty($playerIds)) {
        return;
    }

    // 2. Reset their rating rows for this category back to EACH PLAYER'S
    //    OWN grade's starting point (see GRADE_STARTING_RATING).
    //    IMPORTANT: `grade` is intentionally NEVER changed here — it's a
    //    manually-set field and must survive every replay untouched. We
    //    read it first (if a row already exists) purely to know which
    //    starting number to reset TO; it's only defaulted for a brand-new
    //    row (edge case: bonus/match data exists for a player whose grade
    //    was never explicitly set).
    foreach ($playerIds as $pid) {
        $stmt = $conn->prepare("SELECT grade FROM player_ratings WHERE player_id = ? AND category = ?");
        $stmt->bind_param('is', $pid, $category);
        $stmt->execute();
        $existingGrade = $stmt->get_result()->fetch_assoc()['grade'] ?? null;
        $stmt->close();

        $grade = sanitize_grade($existingGrade);
        $startingRating = get_grade_starting_rating($grade);

        $stmt = $conn->prepare("INSERT INTO player_ratings (player_id, category, rating, grade, matches_played, wins, losses)
                                 VALUES (?, ?, ?, ?, 0, 0, 0)
                                 ON DUPLICATE KEY UPDATE rating = VALUES(rating), matches_played = 0, wins = 0, losses = 0");
        $stmt->bind_param('isis', $pid, $category, $startingRating, $grade);
        $stmt->execute();
        $stmt->close();
    }

    // 3. Replay every match in this category, oldest first
    $stmt = $conn->prepare("SELECT id, winner_team FROM matches WHERE category = ? ORDER BY match_date ASC, id ASC");
    $stmt->bind_param('s', $category);
    $stmt->execute();
    $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($matches as $match) {
        $matchId = (int)$match['id'];
        $winnerTeam = (int)$match['winner_team'];

        $stmt = $conn->prepare("SELECT id, player_id, team FROM match_players WHERE match_id = ? ORDER BY team ASC, id ASC");
        $stmt->bind_param('i', $matchId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $team1 = array_values(array_filter($rows, fn($r) => (int)$r['team'] === 1));
        $team2 = array_values(array_filter($rows, fn($r) => (int)$r['team'] === 2));
        if (empty($team1) || empty($team2)) {
            continue; // malformed match row, skip defensively
        }

        // Fetch current (post-replay-so-far) ratings for everyone in this match
        $ratingsById = [];
        $matchesPlayedById = [];
        foreach (array_merge($team1, $team2) as $p) {
            $r = get_or_create_rating_row($conn, (int)$p['player_id'], $category);
            $ratingsById[$p['player_id']] = (int)$r['rating'];
            $matchesPlayedById[$p['player_id']] = (int)$r['matches_played'];
        }

        $team1Rating = array_sum(array_map(fn($p) => $ratingsById[$p['player_id']], $team1)) / count($team1);
        $team2Rating = array_sum(array_map(fn($p) => $ratingsById[$p['player_id']], $team2)) / count($team2);

        $expected1 = 1 / (1 + pow(10, ($team2Rating - $team1Rating) / 400));
        $expected2 = 1 - $expected1;

        $actual1 = $winnerTeam === 1 ? 1 : 0;
        $actual2 = 1 - $actual1;

        $avgMatchesTeam1 = array_sum(array_map(fn($p) => $matchesPlayedById[$p['player_id']], $team1)) / count($team1);
        $avgMatchesTeam2 = array_sum(array_map(fn($p) => $matchesPlayedById[$p['player_id']], $team2)) / count($team2);

        $k1 = get_k_factor((int)round($avgMatchesTeam1));
        $k2 = get_k_factor((int)round($avgMatchesTeam2));

        // Same change value applied to BOTH teammates (equal split, per club policy)
        $change1 = (int)round($k1 * ($actual1 - $expected1));
        $change2 = (int)round($k2 * ($actual2 - $expected2));

        foreach ($team1 as $p) {
            apply_rating_update($conn, (int)$p['id'], (int)$p['player_id'], $category, $ratingsById[$p['player_id']], $change1, $actual1 === 1);
        }
        foreach ($team2 as $p) {
            apply_rating_update($conn, (int)$p['id'], (int)$p['player_id'], $category, $ratingsById[$p['player_id']], $change2, $actual2 === 1);
        }
    }

    // 4. Apply achievement bonus points on top (see sync_event_achievements
    //    below). Stored separately in player_bonus_points so this step
    //    can just re-sum and re-apply them fresh every time — safe to run
    //    as many times as this function is called.
    $stmt = $conn->prepare("SELECT player_id, SUM(points) AS total FROM player_bonus_points
                             WHERE category = ? GROUP BY player_id");
    $stmt->bind_param('s', $category);
    $stmt->execute();
    $bonuses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($bonuses as $b) {
        $bonusTotal = (int)$b['total'];
        $bpid = (int)$b['player_id'];
        $stmt = $conn->prepare("UPDATE player_ratings SET rating = rating + ? WHERE player_id = ? AND category = ?");
        $stmt->bind_param('iis', $bonusTotal, $bpid, $category);
        $stmt->execute();
        $stmt->close();
    }
}

/**
 * Recalculate ELO ratings across all configured ELO categories.
 */
function recalculate_all_ratings(mysqli $conn): void
{
    foreach (array_keys(ELO_CATEGORIES) as $catKey) {
        recalculate_category_ratings($conn, $catKey);
    }
}

/**
 * Best-effort mapping from a free-text event category (whatever the
 * admin typed on the event participant form) to the fixed ELO category
 * key an achievement bonus should be credited to. Returns null if there
 * is no known mapping (see EVENT_CATEGORY_TO_ELO_CATEGORY in config.php).
 */
function map_event_category_to_elo_category(string $eventCategory): ?string
{
    $key = mb_strtolower(trim($eventCategory));
    if (isset(EVENT_CATEGORY_TO_ELO_CATEGORY[$key])) {
        return EVENT_CATEGORY_TO_ELO_CATEGORY[$key];
    }
    if (str_starts_with($key, 'ganda putra junior') || str_starts_with($key, 'junior')) {
        return 'mens_doubles_junior';
    }
    if (str_starts_with($key, 'ganda putri junior')) {
        return 'womens_doubles_junior';
    }
    if (str_starts_with($key, 'ganda putra') || str_starts_with($key, 'putra ')) {
        return 'mens_doubles';
    }
    if (str_starts_with($key, 'ganda putri') || str_starts_with($key, 'putri ')) {
        return 'womens_doubles';
    }
    if (str_starts_with($key, 'ganda campuran')) {
        return 'mixed_doubles';
    }
    if (str_starts_with($key, 'tunggal putra') || str_starts_with($key, 'tunggal putri')) {
        return 'singles';
    }
    return null;
}

/**
 * Build the `reason` label stored in `player_bonus_points`.
 * Standard base categories keep the plain achievement label ("Juara 1", etc.)
 * for backward compatibility; sub-class categories (e.g. "Ganda Putra A")
 * append the category name so multiple pools in one event do not overwrite
 * or wipe each other's bonus points.
 */
function get_bonus_point_reason(string $achievement, string $eventCategory): string
{
    $baseCategories = [
        'ganda putra', 'ganda putri', 'ganda putra junior', 'ganda putri junior',
        'ganda campuran', 'tunggal putra', 'tunggal putri',
    ];
    $cleanCat = trim($eventCategory);
    if (in_array(mb_strtolower($cleanCat), $baseCategories, true)) {
        return $achievement;
    }
    return mb_substr("{$achievement} ({$cleanCat})", 0, 150);
}

/**
 * Auto-fill event_participants.achievement ("Juara 1" / "Juara 2" /
 * "Semifinalis") and award ELO bonus points, based on the CURRENT state
 * of an event's bracket. Safe to call every time a bracket match is
 * saved — it only actually does anything once the final round has
 * exactly one match with a winner decided; before that, it's a no-op.
 *
 * Assumes a normal single-elimination shape (the round right before the
 * final = semifinals). Manually-built/irregular brackets may not match
 * that assumption exactly — always feel free to fix the `achievement`
 * field by hand afterwards if a bracket is unusual.
 *
 * Bonus points are recorded in `player_bonus_points` with a unique key
 * per (player, category, event, achievement), so re-running this for the
 * same event never double-awards — it just re-confirms the same amount.
 *
 * @return string[] Human-readable notes worth surfacing to the admin
 *                   (e.g. "bonus points skipped, category not mapped").
 *                   Empty array if nothing notable happened.
 */
function sync_event_achievements(mysqli $conn, int $eventId, string $category, bool $recalculate = true): array
{
    $notes = [];
    $rounds = get_bracket_matches($conn, $eventId, $category);
    if (empty($rounds)) {
        return $notes;
    }

    $finalRoundNumber = max(array_keys($rounds));
    $finalMatches = $rounds[$finalRoundNumber];
    if (count($finalMatches) !== 1) {
        return $notes; // no single final match yet — nothing to decide
    }

    $final = $finalMatches[0];
    $winnerSlot = (int)($final['winner_slot'] ?? 0);
    if ($winnerSlot === 0) {
        return $notes; // final not decided yet
    }

    $champion = $winnerSlot === 1 ? $final['slot1'] : $final['slot2'];
    $runnerUp = $winnerSlot === 1 ? $final['slot2'] : $final['slot1'];

    $placements = []; // participant_id => achievement label
    if (!empty($champion['participant_id'])) {
        $placements[(int)$champion['participant_id']] = 'Juara 1';
    }
    if (!empty($runnerUp['participant_id'])) {
        $placements[(int)$runnerUp['participant_id']] = 'Juara 2';
    }

    // Semifinalists: losers of the round right before the final (if any).
    $semiRoundNumber = $finalRoundNumber - 1;
    if (isset($rounds[$semiRoundNumber])) {
        foreach ($rounds[$semiRoundNumber] as $semi) {
            $semiWinnerSlot = (int)($semi['winner_slot'] ?? 0);
            if ($semiWinnerSlot === 0) continue;
            $loser = $semiWinnerSlot === 1 ? $semi['slot2'] : $semi['slot1'];
            if (!empty($loser['participant_id']) && !isset($placements[(int)$loser['participant_id']])) {
                $placements[(int)$loser['participant_id']] = 'Semifinalis';
            }
        }
    }

    if (empty($placements)) {
        return $notes;
    }

    $eloCategory = map_event_category_to_elo_category($category);
    if ($eloCategory === null) {
        $notes[] = "Achievement diisi otomatis, tapi kategori event \"{$category}\" belum dipetakan ke kategori ELO — bonus poin TIDAK diterapkan otomatis untuk kategori ini.";
    }

    $affectedElo = false;
    foreach ($placements as $participantId => $achievement) {
        $stmt = $conn->prepare("UPDATE event_participants SET achievement = ? WHERE id = ?");
        $stmt->bind_param('si', $achievement, $participantId);
        $stmt->execute();
        $stmt->close();

        if ($eloCategory === null || !isset(ACHIEVEMENT_BONUS_POINTS[$achievement])) {
            continue;
        }
        $points = ACHIEVEMENT_BONUS_POINTS[$achievement];
        $reasonLabel = get_bonus_point_reason($achievement, $category);

        $stmt = $conn->prepare("SELECT player_id, partner_id FROM event_participants WHERE id = ?");
        $stmt->bind_param('i', $participantId);
        $stmt->execute();
        $pair = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$pair) continue;

        $memberIds = [(int)$pair['player_id']];
        if (!empty($pair['partner_id'])) {
            $memberIds[] = (int)$pair['partner_id'];
        }

        foreach ($memberIds as $pid) {
            $stmt = $conn->prepare("INSERT INTO player_bonus_points (player_id, category, event_id, points, reason)
                                     VALUES (?, ?, ?, ?, ?)
                                     ON DUPLICATE KEY UPDATE points = VALUES(points)");
            $stmt->bind_param('isiis', $pid, $eloCategory, $eventId, $points, $reasonLabel);
            $stmt->execute();
            $stmt->close();
        }
        $affectedElo = true;
    }

    if ($recalculate && $affectedElo && $eloCategory !== null) {
        recalculate_category_ratings($conn, $eloCategory);
    }

    return $notes;
}

/**
 * THE central sync point between an event's bracket and the rated Match
 * Record (Admin -> Matches & Ratings). Call this after ANY change that
 * could affect a bracket category's results: saving a bracket match
 * (create/edit/status change), deleting a bracket match, or removing a
 * participant.
 *
 * For every bracket match in this event+category that is now
 * 'completed'/'walkover', has a decided winner, AND both slots resolve
 * to a real (non-bye, non-pending) participant, this creates or updates
 * a linked row in `matches` (+ `match_players`) — tagged via
 * `matches.bracket_match_id` so a match is never duplicated and is
 * always kept in lockstep with the bracket, not just created once.
 *
 * Any bracket match that no longer qualifies (result undone, wrong name
 * fixed and the slot is now empty/pending, the source match it depended
 * on was deleted, etc.) has its linked `matches` row removed again —
 * this is what makes a bad result actually "undo" instead of leaving
 * ratings changed forever.
 *
 * Achievement labels (event_participants.achievement) and ELO bonus
 * points (player_bonus_points) are also fully re-derived from scratch
 * every call (old ones for this event+category cleared first, then
 * recomputed via sync_event_achievements()) so a correction never
 * leaves stale bonus points behind either.
 *
 * Finally, ratings for the mapped ELO category are recalculated from
 * the full, now-correct history — this is what actually returns a
 * player's points to where they should be after a bad result is fixed
 * or removed. Safe to call as often as needed; every step here is a
 * clear-and-rebuild, so calling it twice in a row changes nothing.
 *
 * @return string[] Human-readable notes worth surfacing to the admin
 *                   (e.g. a match that couldn't be synced because the
 *                   event category isn't mapped to an ELO category).
 */
function sync_bracket_category_results(mysqli $conn, int $eventId, string $category): array
{
    $notes = [];
    $eloCategory = map_event_category_to_elo_category($category);

    $rounds = get_bracket_matches($conn, $eventId, $category);
    $allMatches = [];
    foreach ($rounds as $roundMatches) {
        foreach ($roundMatches as $m) {
            $allMatches[] = $m;
        }
    }

    if ($eloCategory === null) {
        if (!empty($allMatches)) {
            $notes[] = "Kategori event \"{$category}\" belum dipetakan ke kategori ELO — hasil match TIDAK disinkronkan ke Match Record secara otomatis untuk kategori ini.";
        }
    } else {
        $eventStartDate = null;

        foreach ($allMatches as $bm) {
            $bracketMatchId = (int)$bm['id'];

            $stmt = $conn->prepare("SELECT id FROM matches WHERE bracket_match_id = ?");
            $stmt->bind_param('i', $bracketMatchId);
            $stmt->execute();
            $existingMatchId = $stmt->get_result()->fetch_assoc()['id'] ?? null;
            $stmt->close();

            $slot1 = $bm['slot1'];
            $slot2 = $bm['slot2'];
            $winnerSlot = (int)($bm['winner_slot'] ?? 0);
            $eligible = in_array($bm['status'], ['completed', 'walkover'], true)
                && in_array($winnerSlot, [1, 2], true)
                && !$slot1['is_bye'] && !$slot1['pending'] && $slot1['participant_id']
                && !$slot2['is_bye'] && !$slot2['pending'] && $slot2['participant_id'];

            $team1Ids = $team2Ids = [];
            if ($eligible) {
                $stmt = $conn->prepare("SELECT player_id, partner_id FROM event_participants WHERE id = ?");
                $stmt->bind_param('i', $slot1['participant_id']);
                $stmt->execute();
                $p1 = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $stmt = $conn->prepare("SELECT player_id, partner_id FROM event_participants WHERE id = ?");
                $stmt->bind_param('i', $slot2['participant_id']);
                $stmt->execute();
                $p2 = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $team1Ids = $p1 ? array_values(array_filter([(int)$p1['player_id'], $p1['partner_id'] ? (int)$p1['partner_id'] : null])) : [];
                $team2Ids = $p2 ? array_values(array_filter([(int)$p2['player_id'], $p2['partner_id'] ? (int)$p2['partner_id'] : null])) : [];

                $playerErrors = ($team1Ids && $team2Ids)
                    ? validate_match_players($conn, $eloCategory, $team1Ids, $team2Ids)
                    : ['Data peserta tidak lengkap.'];

                if (!empty($playerErrors)) {
                    $notes[] = "{$bm['round_name']} #{$bm['match_order']}: belum bisa disinkronkan ke Match Record (" . implode(' ', $playerErrors) . ')';
                    $eligible = false;
                }
            }

            if ($eligible) {
                if ($eventStartDate === null) {
                    $es = $conn->prepare("SELECT start_date FROM events WHERE id = ?");
                    $es->bind_param('i', $eventId);
                    $es->execute();
                    $eventStartDate = $es->get_result()->fetch_assoc()['start_date'] ?? date('Y-m-d');
                    $es->close();
                }
                $matchDate = $bm['match_date'] ?: $eventStartDate;

                $notesText = "Sinkron otomatis dari bracket ({$bm['round_name']} #{$bm['match_order']})";
                if (!empty($bm['score'])) $notesText .= " — Skor: {$bm['score']}";
                if (!empty($bm['notes'])) $notesText .= " — {$bm['notes']}";
                $notesText = mb_substr($notesText, 0, 255);

                if ($existingMatchId) {
                    $matchId = (int)$existingMatchId;
                    $stmt = $conn->prepare("UPDATE matches SET event_id=?, category=?, match_date=?, winner_team=?, notes=? WHERE id=?");
                    $stmt->bind_param('issisi', $eventId, $eloCategory, $matchDate, $winnerSlot, $notesText, $matchId);
                    $stmt->execute();
                    $stmt->close();

                    $del = $conn->prepare("DELETE FROM match_players WHERE match_id = ?");
                    $del->bind_param('i', $matchId);
                    $del->execute();
                    $del->close();
                } else {
                    $stmt = $conn->prepare("INSERT INTO matches (event_id, bracket_match_id, category, match_date, winner_team, notes)
                                             VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param('iissis', $eventId, $bracketMatchId, $eloCategory, $matchDate, $winnerSlot, $notesText);
                    $stmt->execute();
                    $matchId = $conn->insert_id;
                    $stmt->close();
                }

                $ins = $conn->prepare("INSERT INTO match_players (match_id, player_id, team) VALUES (?, ?, ?)");
                foreach ($team1Ids as $pid) {
                    $team = 1;
                    $ins->bind_param('iii', $matchId, $pid, $team);
                    $ins->execute();
                }
                foreach ($team2Ids as $pid) {
                    $team = 2;
                    $ins->bind_param('iii', $matchId, $pid, $team);
                    $ins->execute();
                }
                $ins->close();
            } elseif ($existingMatchId) {
                // No longer a valid completed result (undone, name fixed to
                // an empty/pending slot, source match removed, etc.) — drop
                // the Match Record row so its rating impact disappears too
                // once we recalculate below.
                $del = $conn->prepare("DELETE FROM matches WHERE id = ?");
                $del->bind_param('i', $existingMatchId);
                $del->execute();
                $del->close();
            }
        }

        // Clear this event+category's ELO bonus points before re-deriving
        // them below — otherwise a corrected/removed championship result
        // would leave its old bonus points in place forever. Scoped to
        // the specific reason labels of $category so multi-pool events
        // (e.g. Ganda Putra A / B / C) never wipe each other's bonuses.
        $reasonJ1 = get_bonus_point_reason('Juara 1', $category);
        $reasonJ2 = get_bonus_point_reason('Juara 2', $category);
        $reasonSF = get_bonus_point_reason('Semifinalis', $category);
        $clr = $conn->prepare("DELETE FROM player_bonus_points WHERE event_id = ? AND category = ? AND reason IN (?, ?, ?)");
        $clr->bind_param('issss', $eventId, $eloCategory, $reasonJ1, $reasonJ2, $reasonSF);
        $clr->execute();
        $clr->close();
    }

    // Same idea for the achievement labels themselves (Juara 1/2,
    // Semifinalis) — clear then re-derive from the bracket's current
    // state, so a deleted/corrected final or semifinal is reflected
    // instead of leaving a stale label on the wrong participant.
    $clrAch = $conn->prepare("UPDATE event_participants SET achievement = NULL WHERE event_id = ? AND category = ?");
    $clrAch->bind_param('is', $eventId, $category);
    $clrAch->execute();
    $clrAch->close();

    $achievementNotes = sync_event_achievements($conn, $eventId, $category, false);
    $notes = array_merge($notes, $achievementNotes);

    if ($eloCategory !== null) {
        // Full replay from the now-correct match_players + player_bonus_points
        // history — this is what actually moves everyone's points back to
        // where they should be.
        recalculate_category_ratings($conn, $eloCategory);
    }

    return $notes;
}

/**
 * Validate that the selected players fit the category's rules:
 * singles = 1v1 (any gender), mens/womens doubles = 2v2 same gender,
 * mixed doubles = 2v2 with exactly one Male + one Female per team.
 * Returns an array of error strings (empty = valid).
 */
function validate_match_players(mysqli $conn, string $category, array $team1Ids, array $team2Ids): array
{
    $errors = [];

    $expectedSize = $category === 'singles' ? 1 : 2;
    if (count($team1Ids) !== $expectedSize || count($team2Ids) !== $expectedSize) {
        $errors[] = get_category_label($category) . ' requires ' . $expectedSize . ' player(s) per team.';
        return $errors; // no point checking further
    }

    $allIds = array_merge($team1Ids, $team2Ids);
    if (count($allIds) !== count(array_unique($allIds))) {
        $errors[] = 'A player cannot appear more than once in the same match.';
        return $errors;
    }

    if ($category === 'singles') {
        return $errors; // no gender constraint for singles
    }

    // Fetch genders for validation
    $placeholders = implode(',', array_fill(0, count($allIds), '?'));
    $types = str_repeat('i', count($allIds));
    $stmt = $conn->prepare("SELECT id, gender FROM players WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$allIds);
    $stmt->execute();
    $genderById = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $genderById[(int)$row['id']] = $row['gender'];
    }
    $stmt->close();

    foreach ([1 => $team1Ids, 2 => $team2Ids] as $teamNum => $ids) {
        $genders = array_map(fn($id) => $genderById[$id] ?? null, $ids);
        $categoryLabel = get_category_label($category);

        // str_starts_with so mens_doubles_junior / womens_doubles_junior
        // get the same gender requirement as their senior counterpart.
        if (str_starts_with($category, 'mens_doubles') && $genders !== ['Male', 'Male']) {
            $errors[] = "Team {$teamNum}: {$categoryLabel} requires two male players.";
        }
        if (str_starts_with($category, 'womens_doubles') && $genders !== ['Female', 'Female']) {
            $errors[] = "Team {$teamNum}: {$categoryLabel} requires two female players.";
        }
        if ($category === 'mixed_doubles') {
            $sorted = $genders;
            sort($sorted);
            if ($sorted !== ['Female', 'Male']) {
                $errors[] = "Team {$teamNum}: Mixed Doubles requires exactly one male and one female player.";
            }
        }
    }

    return $errors;
}

/**
 * =========================================================
 * Query helpers for match history / partner history / head-to-head
 * (used by the public player profile page)
 * =========================================================
 */

/**
 * All players in a given match, with team number and name — used to
 * derive "partner" and "opponents" for a specific player's match row.
 */
function get_match_lineup(mysqli $conn, int $matchId): array
{
    $stmt = $conn->prepare("SELECT mp.player_id, mp.team, p.full_name, p.slug
                             FROM match_players mp JOIN players p ON mp.player_id = p.id
                             WHERE mp.match_id = ? ORDER BY mp.team ASC, mp.id ASC");
    $stmt->bind_param('i', $matchId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Paginated match history for a player (most recent first), each row
 * enriched with partner/opponent names via get_match_lineup().
 */
function get_player_match_history(mysqli $conn, int $playerId, int $limit = 10, int $offset = 0): array
{
    $stmt = $conn->prepare("SELECT m.id, m.category, m.match_date, m.score_team1, m.score_team2, m.winner_team,
                                    mp.team, mp.rating_before, mp.rating_after, mp.rating_change
                             FROM match_players mp JOIN matches m ON mp.match_id = m.id
                             WHERE mp.player_id = ?
                             ORDER BY m.match_date DESC, m.id DESC LIMIT ? OFFSET ?");
    $stmt->bind_param('iii', $playerId, $limit, $offset);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as &$row) {
        $lineup = get_match_lineup($conn, (int)$row['id']);
        $row['partner'] = null;
        $row['opponents'] = [];
        foreach ($lineup as $p) {
            if ((int)$p['player_id'] === $playerId) continue;
            if ((int)$p['team'] === (int)$row['team']) {
                $row['partner'] = $p;
            } else {
                $row['opponents'][] = $p;
            }
        }
        $row['won'] = (int)$row['team'] === (int)$row['winner_team'];
    }
    unset($row);

    return $rows;
}

/**
 * Total number of matches a player has ever played (across all categories).
 */
function count_player_matches(mysqli $conn, int $playerId): int
{
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM match_players WHERE player_id = ?");
    $stmt->bind_param('i', $playerId);
    $stmt->execute();
    $total = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    return $total;
}

/**
 * Most frequent doubles partners for a player, with together win count.
 */
function get_partner_history(mysqli $conn, int $playerId, int $limit = 5): array
{
    $sql = "SELECT p2.id, p2.full_name, p2.slug, p2.photo,
                   COUNT(*) AS times_played,
                   SUM(CASE WHEN mp1.team = m.winner_team THEN 1 ELSE 0 END) AS wins_together
            FROM match_players mp1
            JOIN match_players mp2 ON mp1.match_id = mp2.match_id AND mp1.team = mp2.team AND mp1.player_id != mp2.player_id
            JOIN players p2 ON mp2.player_id = p2.id
            JOIN matches m ON mp1.match_id = m.id
            WHERE mp1.player_id = ?
            GROUP BY p2.id, p2.full_name, p2.slug, p2.photo
            ORDER BY times_played DESC, wins_together DESC
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $playerId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * =========================================================
 * Event history (Event Management module)
 * =========================================================
 */

/**
 * All events a player has ever entered, most recent event first, with
 * the category they entered, their partner (if any), and how far they
 * got (achievement). A player can appear multiple times for the same
 * event if they entered more than one category.
 */
function get_player_event_history(mysqli $conn, int $playerId): array
{
    // A doubles entry is ONE event_participants row shared by both
    // players (player_id = the one who registered the entry, partner_id
    // = their teammate) — same model the bracket and Match Record sync
    // use. So a player can show up on either side of the row, and we
    // have to match both, not just player_id, or the partner-side player
    // never sees the event on their own profile even though they played.
    $sql = "SELECT ep.id, ep.category, ep.achievement, ep.notes,
                   e.id AS event_id, e.event_name, e.slug AS event_slug,
                   e.location, e.start_date, e.end_date,
                   CASE WHEN ep.player_id = ? THEN pt.id   ELSE pl.id   END AS partner_id,
                   CASE WHEN ep.player_id = ? THEN pt.full_name ELSE pl.full_name END AS partner_name,
                   CASE WHEN ep.player_id = ? THEN pt.slug ELSE pl.slug END AS partner_slug
            FROM event_participants ep
            JOIN events e ON ep.event_id = e.id
            JOIN players pl ON ep.player_id = pl.id
            LEFT JOIN players pt ON ep.partner_id = pt.id
            WHERE ep.player_id = ?
               OR (ep.partner_id = ? AND NOT EXISTS (
                     SELECT 1 FROM event_participants ep2
                     WHERE ep2.event_id = ep.event_id AND ep2.category = ep.category AND ep2.player_id = ?
                   ))
            ORDER BY e.start_date DESC, e.id DESC, ep.category ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iiiiii', $playerId, $playerId, $playerId, $playerId, $playerId, $playerId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Most frequently faced opponents for a player, with head-to-head win count.
 */
function get_head_to_head(mysqli $conn, int $playerId, int $limit = 5): array
{
    $sql = "SELECT p2.id, p2.full_name, p2.slug, p2.photo,
                   COUNT(*) AS times_played,
                   SUM(CASE WHEN mp1.team = m.winner_team THEN 1 ELSE 0 END) AS wins_against
            FROM match_players mp1
            JOIN match_players mp2 ON mp1.match_id = mp2.match_id AND mp1.team != mp2.team
            JOIN players p2 ON mp2.player_id = p2.id
            JOIN matches m ON mp1.match_id = m.id
            WHERE mp1.player_id = ?
            GROUP BY p2.id, p2.full_name, p2.slug, p2.photo
            ORDER BY times_played DESC, wins_against DESC
            LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $playerId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}
