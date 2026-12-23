<?php
/**
 * config/config.php
 * ---------------------------------------------------------
 * Global application configuration.
 * Must be included BEFORE any output / includes/auth.php.
 * ---------------------------------------------------------
 */

// ----- Session -----
if (session_status() === PHP_SESSION_NONE) {
    // Session timeout: 30 minutes of inactivity
    ini_set('session.gc_maxlifetime', 1800);
    session_set_cookie_params(1800);
    session_start();
}

// ----- App constants -----
define('APP_NAME', 'Tarkam');
define('BASE_URL', ''); // change if your folder name differs

// ----- Upload constants -----
define('UPLOAD_DIR', __DIR__ . '/../uploads/players/');
define('UPLOAD_URL', BASE_URL . '/uploads/players/');
define('ARTICLE_UPLOAD_DIR', __DIR__ . '/../uploads/articles/');
define('ARTICLE_UPLOAD_URL', BASE_URL . '/uploads/articles/');
define('CLUB_UPLOAD_DIR', __DIR__ . '/../uploads/clubs/');
define('CLUB_UPLOAD_URL', BASE_URL . '/uploads/clubs/');
define('EVENT_UPLOAD_DIR', __DIR__ . '/../uploads/events/');
define('EVENT_UPLOAD_URL', BASE_URL . '/uploads/events/');
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png']);
define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png']);

// ----- Pagination -----
define('ITEMS_PER_PAGE', 10);

// ----- ELO Rating System -----
define('ELO_DEFAULT_RATING', 1500);
define('ELO_CATEGORIES', [
    'singles'                => 'Singles',
    'mens_doubles'           => "Men's Doubles",
    'womens_doubles'         => "Women's Doubles",
    'mixed_doubles'          => 'Mixed Doubles',
    'mens_doubles_junior'    => "Men's Doubles Junior",
    'womens_doubles_junior'  => "Women's Doubles Junior",
]);
// Categories turned OFF across the site (no tarkam Singles / Mixed Doubles /
// Women's Doubles Junior events so far). Kept out of every public + admin
// "pick a category" control below, but left in ELO_CATEGORIES above and
// untouched in the database — so any match/rating history that already
// exists in these categories is never deleted, only hidden from view.
// Flip a key back out of this list any time to re-enable it everywhere.
define('ELO_CATEGORIES_DISABLED', ['singles', 'mixed_doubles', 'womens_doubles_junior']);
// The 3 categories actually shown/selectable site-wide: Men's Doubles,
// Women's Doubles, Men's Doubles Junior.
define('ELO_CATEGORIES_ACTIVE', array_diff_key(ELO_CATEGORIES, array_flip(ELO_CATEGORIES_DISABLED)));
// Player Grade (A/B/C/D) is set MANUALLY by admin at registration and
// changed manually afterwards — the ELO engine never auto-changes it.
define('PLAYER_GRADES', ['A', 'B', 'C', 'D']);
define('PLAYER_GRADE_DEFAULT', 'C');

// Starting ELO rating for a player the FIRST time they get a rating row,
// based on their Grade. After that, normal match results (and any
// achievement bonus points) move the number as usual — this only sets
// where it starts from. Re-running "Recalculate All Ratings" resets every
// player back to their OWN grade's number here before replaying their
// match history, so it also works as a one-time migration when these
// numbers are changed.
define('GRADE_STARTING_RATING', [
    'A' => 1000,
    'B' => 800,
    'C' => 500,
    'D' => 0,
]);

// ----- Achievement bonus points -----
// Extra points automatically added to a player's ELO rating once an
// event's bracket final is decided, based on how far they placed. Stored
// permanently in `player_bonus_points` (see includes/elo.php) so they
// survive every "Recalculate All Ratings" run instead of being wiped.
define('ACHIEVEMENT_BONUS_POINTS', [
    'Juara 1'     => 150,
    'Juara 2'     => 100,
    'Semifinalis' => 50,
]);

// Mapping from the event category (now a FIXED dropdown value — see
// EVENT_CATEGORY_GROUPS below, no more free text) to the ELO category
// its results/bonus points should be credited to. Every category that
// should ever sync to Match Record + ratings MUST have an entry here;
// anything left out (e.g. the Veteran categories) still gets the
// achievement LABEL filled in on the participant, just without ELO
// sync — there's no rating category to credit it to. Keys are matched
// case-insensitively.
define('EVENT_CATEGORY_TO_ELO_CATEGORY', [
    'tunggal putra'        => 'singles',
    'tunggal putri'        => 'singles',
    'ganda putra'          => 'mens_doubles',
    'ganda putra a'        => 'mens_doubles',
    'ganda putra b'        => 'mens_doubles',
    'ganda putra c'        => 'mens_doubles',
    'putra a'              => 'mens_doubles',
    'putra b'              => 'mens_doubles',
    'putra c'              => 'mens_doubles',
    'ganda putri'          => 'womens_doubles',
    'ganda putri d'        => 'womens_doubles',
    'putri d'              => 'womens_doubles',
    'ganda campuran'       => 'mixed_doubles',
    'ganda putra junior'   => 'mens_doubles_junior',
    'ganda putra junior e' => 'mens_doubles_junior',
    'junior e'             => 'mens_doubles_junior',
    'ganda putri junior'   => 'womens_doubles_junior',
]);

// ----- Event Management -----
// Category is a FIXED dropdown on the event participant form (previously
// free text with a datalist "suggestion" — that let a typo or spelling
// variant silently fall out of EVENT_CATEGORY_TO_ELO_CATEGORY and never
// sync). Grouped into blocks for the dropdown's <optgroup> — group label
// => list of selectable category values (must stay in sync with the
// lowercase keys above wherever a group's results should count toward
// ELO ratings).
// Tunggal Putra/Putri (Singles), Ganda Campuran (Mixed Doubles), and Ganda
// Putri Junior (Women's Doubles Junior) are deactivated — no tarkam events
// for them so far — so they're left out of this selectable list. A player
// already registered under one of them (old data) still shows fine via the
// "Nilai lama" fallback option on the edit-participant form.
define('EVENT_CATEGORY_GROUPS', [
    'Kategori Umum' => [
        'Ganda Putra', 'Ganda Putra A', 'Ganda Putra B', 'Ganda Putra C',
        'Ganda Putri', 'Ganda Putri D',
    ],
    'Kategori Junior' => [
        'Ganda Putra Junior', 'Ganda Putra Junior E',
    ],
    'Kategori Veteran' => [
        'Tunggal Veteran', 'Ganda Veteran',
    ],
]);
// Flat list kept for any code that just needs "all valid category
// values" (e.g. server-side validation) without the group structure.
define('EVENT_CATEGORY_SUGGESTIONS', array_merge(...array_values(EVENT_CATEGORY_GROUPS)));
define('EVENT_ACHIEVEMENT_SUGGESTIONS', [
    'Babak 32 Besar', 'Babak 16 Besar', 'Perempat Final', 'Semifinal',
    'Runner Up', 'Juara I', 'Juara II', 'Juara III',
]);


// ----- Bracket / Draw / Schedule (Event Organizer) -----
// Round name is free text (datalist suggestion only) since a draw might
// not be a clean power of two (byes, uneven entries).
define('BRACKET_ROUND_NAME_SUGGESTIONS', [
    'Babak 1', 'Babak 2', 'Babak 3', 'Perempat Final', 'Semifinal', 'Final',
]);
define('BRACKET_MATCH_STATUS', [
    'scheduled' => 'Terjadwal',
    'ongoing'   => 'Sedang Berlangsung',
    'completed' => 'Selesai',
    'walkover'  => 'Walkover (WO)',
]);

// ----- Session timeout enforcement -----
// If the user has an active login, but has been idle too long, force logout.
if (isset($_SESSION['admin_id'])) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > 1800) {
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . '/login.php?timeout=1');
        exit;
    }
    $_SESSION['last_activity'] = time();
}

// ----- Database connection -----
require_once __DIR__ . '/database.php';

// ----- Shared helper functions -----
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/elo.php';
require_once __DIR__ . '/../includes/bracket.php';
require_once __DIR__ . '/../includes/challonge_import.php';
require_once __DIR__ . '/../includes/player_merge.php';
require_once __DIR__ . '/../includes/lang.php';

// ----- Visitor language (ID/EN) -----
// Explicit visitor choice (?lang=xx, session, or cookie) wins; otherwise
// fall back to the site's configured default language (Admin > Settings).
$SITE_LANG = resolve_site_language();
if ($SITE_LANG === null) {
    $SITE_LANG = get_site_settings($conn)['default_language'] ?? 'id';
}
