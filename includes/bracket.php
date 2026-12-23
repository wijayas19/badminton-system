<?php
/**
 * includes/bracket.php
 * ---------------------------------------------------------
 * Single-elimination bracket, schedule, and live-status helpers for
 * the Event Organizer module (Admin -> Events -> Manage Bracket, and
 * the public event page).
 *
 * Design note: each bracket match has two "slots". A slot is filled
 * EITHER by a direct entry from event_participants (used for Round 1)
 * OR by "the winner of an earlier bracket match" (self-referencing
 * slot*_source_match_id). Because of this, the bracket advances itself
 * automatically at DISPLAY time — resolve_bracket_entry() walks the
 * chain and always shows the right name once winners are set. There is
 * no separate "advance winner" write step to keep in sync.
 * ---------------------------------------------------------
 */

/**
 * Resolve one bracket match "slot" down to a human-readable label.
 * Recursively follows "winner of match X" chains.
 *
 * Cached per-request: on a full bracket, the same match gets resolved
 * from several different call sites (the bracket view, the schedule,
 * the match history) and each resolution can itself walk back through
 * several earlier rounds. Without caching this becomes a combinatorial
 * amount of repeated queries as the bracket fills up — slow enough to
 * hit PHP's max_execution_time and cut the page off mid-render. The
 * cache below means each match/participant is only ever resolved once
 * per request, no matter how many times or from where it's requested.
 *
 * @return array{label:string, participant_id:?int, player_name:?string,
 *               player_slug:?string, partner_name:?string, partner_slug:?string,
 *               pending:bool, is_bye:bool}
 */
function resolve_bracket_entry(
    mysqli $conn,
    ?int $participantId,
    ?int $sourceMatchId,
    int $depth = 0,
    ?array $matchesById = null,
    ?array $participantsById = null
): array {
    static $cache = [];

    $cacheKey = $participantId ? "p:{$participantId}" : ($sourceMatchId ? "m:{$sourceMatchId}" : 'empty');
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    if ($participantId) {
        // Preloaded map (no DB round trip) when the caller already fetched
        // every participant for this event/category up front. Falls back
        // to a single-row query when no map was supplied (e.g. call sites
        // that only ever resolve a handful of entries).
        if ($participantsById !== null) {
            $row = $participantsById[$participantId] ?? null;
        } else {
            $stmt = $conn->prepare("SELECT ep.id, p.full_name AS player_name, p.slug AS player_slug,
                                            partner.full_name AS partner_name, partner.slug AS partner_slug
                                     FROM event_participants ep
                                     JOIN players p ON ep.player_id = p.id
                                     LEFT JOIN players partner ON ep.partner_id = partner.id
                                     WHERE ep.id = ?");
            $stmt->bind_param('i', $participantId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }

        if (!$row) {
            return $cache[$cacheKey] = ['label' => '-', 'participant_id' => null, 'player_name' => null, 'player_slug' => null,
                    'partner_name' => null, 'partner_slug' => null, 'pending' => false, 'is_bye' => true];
        }

        $label = $row['player_name'] . ($row['partner_name'] ? ' / ' . $row['partner_name'] : '');
        return $cache[$cacheKey] = [
            'label' => $label,
            'participant_id' => $participantId,
            'player_name' => $row['player_name'],
            'player_slug' => $row['player_slug'],
            'partner_name' => $row['partner_name'],
            'partner_slug' => $row['partner_slug'],
            'pending' => false,
            'is_bye' => false,
        ];
    }

    if ($sourceMatchId && $depth < 15) {
        // Same idea: walk the preloaded matches map in memory instead of
        // issuing a fresh "SELECT * FROM bracket_matches WHERE id = ?" for
        // every single step of the winner chain. On a full bracket this
        // used to mean dozens of extra DB round trips per page load —
        // fine locally, but slow shared hosting (like InfinityFree) can
        // exceed its own execution/CPU limit before the page finishes,
        // which is why the page renders the header and then goes blank.
        if ($matchesById !== null) {
            $match = $matchesById[$sourceMatchId] ?? null;
        } else {
            $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE id = ?");
            $stmt->bind_param('i', $sourceMatchId);
            $stmt->execute();
            $match = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }

        if (!$match) {
            return $cache[$cacheKey] = ['label' => '-', 'participant_id' => null, 'player_name' => null, 'player_slug' => null,
                    'partner_name' => null, 'partner_slug' => null, 'pending' => false, 'is_bye' => true];
        }

        $winnerSlot = (int)($match['winner_slot'] ?? 0);
        if ($winnerSlot === 1) {
            return $cache[$cacheKey] = resolve_bracket_entry(
                $conn,
                $match['slot1_participant_id'] ? (int)$match['slot1_participant_id'] : null,
                $match['slot1_source_match_id'] ? (int)$match['slot1_source_match_id'] : null,
                $depth + 1,
                $matchesById,
                $participantsById
            );
        }
        if ($winnerSlot === 2) {
            return $cache[$cacheKey] = resolve_bracket_entry(
                $conn,
                $match['slot2_participant_id'] ? (int)$match['slot2_participant_id'] : null,
                $match['slot2_source_match_id'] ? (int)$match['slot2_source_match_id'] : null,
                $depth + 1,
                $matchesById,
                $participantsById
            );
        }

        return $cache[$cacheKey] = [
            'label' => 'Pemenang ' . $match['round_name'] . ' #' . $match['match_order'],
            'participant_id' => null, 'player_name' => null, 'player_slug' => null,
            'partner_name' => null, 'partner_slug' => null,
            'pending' => true, 'is_bye' => false,
        ];
    }

    return $cache[$cacheKey] = ['label' => 'BYE', 'participant_id' => null, 'player_name' => null, 'player_slug' => null,
            'partner_name' => null, 'partner_slug' => null, 'pending' => false, 'is_bye' => true];
}

/**
 * Load every bracket match for one event+category into a single array
 * indexed by id, in one query — used to resolve the whole winner-chain
 * in memory instead of one query per step (see resolve_bracket_entry).
 */
function bracket_preload_matches(mysqli $conn, int $eventId, string $category): array
{
    $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE event_id = ? AND category = ?");
    $stmt->bind_param('is', $eventId, $category);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $byId = [];
    foreach ($rows as $row) {
        $byId[(int)$row['id']] = $row;
    }
    return $byId;
}

/**
 * Load every participant for one event+category into a single array
 * indexed by participant id, in one query.
 */
function bracket_preload_participants(mysqli $conn, int $eventId, string $category): array
{
    $stmt = $conn->prepare("SELECT ep.id, p.full_name AS player_name, p.slug AS player_slug,
                                    partner.full_name AS partner_name, partner.slug AS partner_slug
                             FROM event_participants ep
                             JOIN players p ON ep.player_id = p.id
                             LEFT JOIN players partner ON ep.partner_id = partner.id
                             WHERE ep.event_id = ? AND ep.category = ?");
    $stmt->bind_param('is', $eventId, $category);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $byId = [];
    foreach ($rows as $row) {
        $byId[(int)$row['id']] = $row;
    }
    return $byId;
}

/** Attach resolved slot1/slot2 to a bracket_matches row (in place, returned). */
function attach_resolved_slots(mysqli $conn, array $match, ?array $matchesById = null, ?array $participantsById = null): array
{
    $match['slot1'] = resolve_bracket_entry(
        $conn,
        $match['slot1_participant_id'] ? (int)$match['slot1_participant_id'] : null,
        $match['slot1_source_match_id'] ? (int)$match['slot1_source_match_id'] : null,
        0,
        $matchesById,
        $participantsById
    );
    $match['slot2'] = resolve_bracket_entry(
        $conn,
        $match['slot2_participant_id'] ? (int)$match['slot2_participant_id'] : null,
        $match['slot2_source_match_id'] ? (int)$match['slot2_source_match_id'] : null,
        0,
        $matchesById,
        $participantsById
    );
    return $match;
}

/** Distinct categories entered for an event, with participant counts. */
function get_event_categories(mysqli $conn, int $eventId): array
{
    $stmt = $conn->prepare("SELECT category, COUNT(*) AS total FROM event_participants
                             WHERE event_id = ? GROUP BY category ORDER BY category ASC");
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** The "daftar pasangan" / draw list for one event+category, ordered by seed. */
function get_event_participants_by_category(mysqli $conn, int $eventId, string $category): array
{
    $stmt = $conn->prepare("SELECT ep.*, p.full_name AS player_name, p.slug AS player_slug,
                                    partner.full_name AS partner_name, partner.slug AS partner_slug
                             FROM event_participants ep
                             JOIN players p ON ep.player_id = p.id
                             LEFT JOIN players partner ON ep.partner_id = partner.id
                             WHERE ep.event_id = ? AND ep.category = ?
                             ORDER BY (ep.seed_number IS NULL) ASC, ep.seed_number ASC, p.full_name ASC");
    $stmt->bind_param('is', $eventId, $category);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** All bracket matches for one event+category, grouped by round_number (resolved slots included). */
function get_bracket_matches(mysqli $conn, int $eventId, string $category): array
{
    $matchesById = bracket_preload_matches($conn, $eventId, $category);
    $participantsById = bracket_preload_participants($conn, $eventId, $category);

    $rows = $matchesById;
    usort($rows, function ($a, $b) {
        return [(int)$a['round_number'], (int)$a['match_order']] <=> [(int)$b['round_number'], (int)$b['match_order']];
    });

    $rounds = [];
    foreach ($rows as $m) {
        $rounds[(int)$m['round_number']][] = attach_resolved_slots($conn, $m, $matchesById, $participantsById);
    }
    ksort($rounds);
    return $rounds;
}

/** Full match list for one bracket match dropdown (used to build "winner of match X" slots in the admin form). */
function get_bracket_match_options(mysqli $conn, int $eventId, string $category): array
{
    $stmt = $conn->prepare("SELECT id, round_number, round_name, match_order FROM bracket_matches
                             WHERE event_id = ? AND category = ? ORDER BY round_number ASC, match_order ASC");
    $stmt->bind_param('is', $eventId, $category);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Schedule (jadwal) for an event, optionally filtered to one category, soonest first. */
function get_event_schedule(mysqli $conn, int $eventId, ?string $category = null): array
{
    // Category-scoped calls (the common case, used by the public event
    // page) preload matches+participants once and resolve entirely in
    // memory. The site-wide (no category) case falls back to per-slot
    // queries since it isn't scoped narrowly enough to preload cheaply.
    $matchesById = $category !== null ? bracket_preload_matches($conn, $eventId, $category) : null;
    $participantsById = $category !== null ? bracket_preload_participants($conn, $eventId, $category) : null;

    if ($category !== null) {
        $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE event_id = ? AND category = ?
                                 ORDER BY (match_date IS NULL) ASC, match_date ASC,
                                          (match_time IS NULL) ASC, match_time ASC,
                                          round_number ASC, match_order ASC");
        $stmt->bind_param('is', $eventId, $category);
    } else {
        $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE event_id = ?
                                 ORDER BY (match_date IS NULL) ASC, match_date ASC,
                                          (match_time IS NULL) ASC, match_time ASC,
                                          round_number ASC, match_order ASC");
        $stmt->bind_param('i', $eventId);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $i => $m) {
        $rows[$i] = attach_resolved_slots($conn, $m, $matchesById, $participantsById);
    }
    return $rows;
}

/** Completed (or walkover) matches for an event, optionally filtered to one category — the match history. */
function get_event_match_history(mysqli $conn, int $eventId, ?string $category = null): array
{
    $matchesById = $category !== null ? bracket_preload_matches($conn, $eventId, $category) : null;
    $participantsById = $category !== null ? bracket_preload_participants($conn, $eventId, $category) : null;

    if ($category !== null) {
        $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE event_id = ? AND category = ?
                                 AND status IN ('completed','walkover')
                                 ORDER BY (match_date IS NULL) ASC, match_date DESC, round_number DESC, match_order ASC");
        $stmt->bind_param('is', $eventId, $category);
    } else {
        $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE event_id = ?
                                 AND status IN ('completed','walkover')
                                 ORDER BY (match_date IS NULL) ASC, match_date DESC, round_number DESC, match_order ASC");
        $stmt->bind_param('i', $eventId);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $i => $m) {
        $rows[$i] = attach_resolved_slots($conn, $m, $matchesById, $participantsById);
    }
    return $rows;
}

/** Matches currently marked "ongoing" — optionally for one event, otherwise site-wide (for a public "Live Now" widget). */
function get_ongoing_matches(mysqli $conn, ?int $eventId = null): array
{
    if ($eventId !== null) {
        $stmt = $conn->prepare("SELECT bm.*, ev.event_name, ev.slug AS event_slug FROM bracket_matches bm
                                 JOIN events ev ON bm.event_id = ev.id
                                 WHERE bm.status = 'ongoing' AND bm.event_id = ?
                                 ORDER BY (bm.match_time IS NULL) ASC, bm.match_time ASC");
        $stmt->bind_param('i', $eventId);
    } else {
        $stmt = $conn->prepare("SELECT bm.*, ev.event_name, ev.slug AS event_slug FROM bracket_matches bm
                                 JOIN events ev ON bm.event_id = ev.id
                                 WHERE bm.status = 'ongoing'
                                 ORDER BY (bm.match_time IS NULL) ASC, bm.match_time ASC");
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $i => $m) {
        $rows[$i] = attach_resolved_slots($conn, $m);
    }
    return $rows;
}

/** Bootstrap badge class for a bracket match status. */
function get_bracket_status_badge_class(string $status): string
{
    switch ($status) {
        case 'ongoing':   return 'bg-danger';
        case 'completed': return 'bg-success';
        case 'walkover':  return 'bg-warning text-dark';
        default:          return 'bg-secondary'; // scheduled
    }
}

/**
 * Render the visual bracket (columns of rounds, connected by lines) as HTML.
 * Shared by the admin bracket manager and the public event page so they
 * always look and behave the same way. The actual connector LINES are
 * drawn client-side by assets/js/bracket.js, which reads the data-links
 * attribute this function outputs on each match (the real "winner of
 * match X" relationships from the database) — so the lines are always
 * geometrically accurate, including for byes and uneven draws, not just
 * a generic power-of-two layout guess.
 *
 * @param array $rounds Output of get_bracket_matches() — [round_number => [match, ...]]
 */
function render_bracket_html(array $rounds, ?array $labels = null): void
{
    $emptyMsg = $labels['empty'] ?? 'Bagan pertandingan belum dibuat untuk kategori ini.';
    $roundPrefix = $labels['round_prefix'] ?? 'Babak';
    $statusOverride = $labels['status'] ?? null;

    if (empty($rounds)) {
        echo '<p class="text-muted mb-0">' . $emptyMsg . '</p>';
        return;
    }

    $statusLabels = $statusOverride ?? (defined('BRACKET_MATCH_STATUS') ? BRACKET_MATCH_STATUS : []);

    echo '<div class="bracket-wrapper"><div class="bracket-columns">';
    echo '<svg class="bracket-lines-svg" aria-hidden="true"></svg>';

    foreach ($rounds as $roundNumber => $matches) {
        $roundName = $matches[0]['round_name'] ?? ($roundPrefix . ' ' . $roundNumber);
        echo '<div class="bracket-column">';
        echo '<div class="bracket-round-title">' . e($roundName) . '</div>';

        foreach ($matches as $m) {
            $winner = (int)($m['winner_slot'] ?? 0);
            $statusClass = get_bracket_status_badge_class($m['status']);
            $statusLabel = $statusLabels[$m['status']] ?? ucfirst($m['status']);

            $links = [];
            if (!empty($m['slot1_source_match_id'])) $links[] = (int)$m['slot1_source_match_id'];
            if (!empty($m['slot2_source_match_id'])) $links[] = (int)$m['slot2_source_match_id'];

            echo '<div class="bracket-match' . ($m['status'] === 'ongoing' ? ' bracket-match-live' : '') . '"'
                . ' data-match-id="' . (int)$m['id'] . '"'
                . ' data-links="' . e(implode(',', $links)) . '">';
            echo '<div class="bracket-match-meta">';
            if (!empty($m['match_date'])) {
                $dateLabel = date('d M', strtotime($m['match_date']));
                if (!empty($m['match_time'])) {
                    $dateLabel .= ' &middot; ' . date('H:i', strtotime($m['match_time']));
                }
                echo '<span class="bracket-match-date">' . $dateLabel . '</span>';
            }
            if (!empty($m['court'])) {
                echo '<span class="bracket-match-court">' . e($m['court']) . '</span>';
            }
            echo '<span class="badge ' . $statusClass . ' bracket-status-badge">' . e($statusLabel) . '</span>';
            echo '</div>';

            echo '<div class="bracket-slot' . ($winner === 1 ? ' bracket-slot-winner' : '') . ($m['slot1']['is_bye'] ? ' bracket-slot-bye' : '') . ($m['slot1']['pending'] ? ' bracket-slot-pending' : '') . '">' . e($m['slot1']['label']) . '</div>';
            echo '<div class="bracket-slot' . ($winner === 2 ? ' bracket-slot-winner' : '') . ($m['slot2']['is_bye'] ? ' bracket-slot-bye' : '') . ($m['slot2']['pending'] ? ' bracket-slot-pending' : '') . '">' . e($m['slot2']['label']) . '</div>';

            if (!empty($m['score'])) {
                echo '<div class="bracket-score">' . e($m['score']) . '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</div></div>';
}


// =====================================================================
// Challonge embed (link-only integration)
// ---------------------------------------------------------------------
// Admins paste the public/share link of a Challonge tournament. We never
// call the Challonge API (that would need the owner's API key); instead
// the public event page embeds Challonge's own bracket module iframe
// (https://challonge.com/{id}/module). Only works for tournaments that
// are public/unlisted-viewable.
// =====================================================================

/**
 * Parse a pasted Challonge link into its parts, or null if it is not a
 * valid Challonge tournament link. Accepts e.g.
 *   https://challonge.com/abc123
 *   https://challonge.com/id/abc123/standings
 *   https://myclub.challonge.com/abc123
 *   challonge.com/abc123
 *
 * @return array{subdomain:string,id:string,view_url:string,embed_url:string}|null
 */
function challonge_parse_url(string $input): ?array
{
    $input = trim($input);
    if ($input === '') return null;
    if (!preg_match('#^https?://#i', $input)) $input = 'https://' . $input;

    $parts = parse_url($input);
    if (!$parts || empty($parts['host'])) return null;
    $host = strtolower($parts['host']);
    if (!preg_match('/^(?:([a-z0-9][a-z0-9_-]*)\.)?challonge\.com$/', $host, $m)) return null;
    $sub = $m[1] ?? '';
    if ($sub === 'www') $sub = '';

    $segments = array_values(array_filter(explode('/', $parts['path'] ?? ''), 'strlen'));
    // Optional locale prefix: /id/abc123, /pt_BR/abc123
    if (count($segments) >= 2 && preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $segments[0])) {
        array_shift($segments);
    }
    $id = $segments[0] ?? '';
    $id = preg_replace('/\.(svg|json|csv|html)$/i', '', $id);
    if (!preg_match('/^[A-Za-z0-9_]{1,60}$/', $id)) return null;

    $base = 'https://' . ($sub !== '' ? $sub . '.' : '') . 'challonge.com/' . $id;
    return [
        'subdomain' => $sub,
        'id' => $id,
        'view_url' => $base,
        'embed_url' => $base . '/module',
    ];
}

/** All Challonge links of an event, optionally for one category (+ event-wide ones). */
function get_event_challonge_links(mysqli $conn, int $eventId): array
{
    $stmt = $conn->prepare("SELECT * FROM event_challonge_links WHERE event_id = ? ORDER BY sort_order ASC, id ASC");
    if (!$stmt) return []; // table not migrated yet — fail soft on the public site
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Render one Challonge embed card (iframe + "open on Challonge" link). */
function render_challonge_embed(array $link, string $openLabel = 'Buka di Challonge'): void
{
    $parsed = challonge_parse_url($link['challonge_url']);
    if (!$parsed) return;
    $title = $link['title'] !== '' ? $link['title'] : 'Challonge';
    ?>
    <div class="pub-card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h5 class="fw-bold mb-0"><i class="bi bi-diagram-3 me-2"></i><?= e($title) ?></h5>
            <a href="<?= e($parsed['view_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-box-arrow-up-right me-1"></i><?= e($openLabel) ?>
            </a>
        </div>
        <div style="width:100%;overflow:auto;">
            <iframe src="<?= e($parsed['embed_url']) ?>" width="100%" height="560" frameborder="0" scrolling="auto"
                    loading="lazy" allowtransparency="true" referrerpolicy="no-referrer-when-downgrade"
                    title="<?= e($title) ?>"></iframe>
        </div>
    </div>
    <?php
}
