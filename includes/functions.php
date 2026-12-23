<?php
/**
 * includes/functions.php
 * ---------------------------------------------------------
 * Reusable helper functions used across the whole app.
 * ---------------------------------------------------------
 */

/**
 * Generate (or reuse) a CSRF token for the current session.
 */
function generate_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify a submitted CSRF token against the session token.
 */
function verify_csrf_token(?string $token): bool
{
    return isset($_SESSION['csrf_token']) && $token !== null
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Sanitize a plain text input (trim + strip tags + escape).
 */
function clean_input($data): string
{
    $data = trim($data ?? '');
    $data = strip_tags($data);
    return $data;
}

/**
 * Escape output for safe HTML rendering (prevents XSS).
 */
function e($string): string
{
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Set a one-time flash message shown on the next page load.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Render (and clear) the flash message, if any.
 */
function display_flash(): void
{
    if (!empty($_SESSION['flash'])) {
        $type = $_SESSION['flash']['type'] === 'error' ? 'danger' : $_SESSION['flash']['type'];
        $message = e($_SESSION['flash']['message']);
        echo "<div class='alert alert-{$type} alert-dismissible fade show shadow-sm' role='alert'>
                {$message}
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
              </div>";
        unset($_SESSION['flash']);
    }
}

/**
 * Handle a player photo upload safely.
 * Returns the generated filename on success, or false on failure.
 * Populates $error by reference with a message on failure.
 */
function handle_photo_upload(array $file, ?string &$error = null)
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // no file uploaded -> not an error, just optional
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed with error code ' . $file['error'];
        return false;
    }

    if ($file['size'] > MAX_UPLOAD_SIZE) {
        $error = 'Image size must not exceed 2MB.';
        return false;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        $error = 'Only JPG, JPEG, and PNG files are allowed.';
        return false;
    }

    // Verify actual MIME type (not just extension) to block disguised files
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ALLOWED_MIME_TYPES, true)) {
        $error = 'Invalid image file.';
        return false;
    }

    // Double-check it's a real image (blocks disguised executables)
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        $error = 'The uploaded file is not a valid image.';
        return false;
    }

    // Generate a unique, safe filename
    $newFilename = uniqid('player_', true) . '.' . $ext;
    $destination = UPLOAD_DIR . $newFilename;

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = 'Failed to save the uploaded file.';
        return false;
    }

    // Make sure the uploaded file can never be executed as a script
    @chmod($destination, 0644);

    return $newFilename;
}

/**
 * Delete a player's photo file from disk (if it exists).
 */
function delete_photo_file(?string $filename): void
{
    if (!empty($filename)) {
        $path = UPLOAD_DIR . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * Delete a previously uploaded file (club logo, event banner, ...) from
 * any upload directory, if it exists. Generic counterpart of
 * delete_photo_file() for use with handle_image_upload().
 */
function delete_upload_file(string $targetDir, ?string $filename): void
{
    if (!empty($filename)) {
        $path = rtrim($targetDir, '/') . '/' . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * Build an inline CSS "style" attribute value that puts a colored ring
 * around a player's photo, personalized to their club's chosen colors.
 * Returns an empty string when no club color is available, so the
 * attribute can always be echoed safely (style="<?= ... ?>").
 */
function player_photo_border_style(?string $primaryColor, ?string $secondaryColor = null): string
{
    $primaryColor = is_valid_hex_color($primaryColor) ? $primaryColor : null;
    if ($primaryColor === null) {
        return '';
    }
    $secondaryColor = is_valid_hex_color($secondaryColor) ? $secondaryColor : $primaryColor;

    return "border:3px solid {$primaryColor}; box-shadow:0 0 0 3px {$secondaryColor}22;";
}

/**
 * Validate that a string is a safe #rrggbb (or #rgb) hex color before it
 * is ever echoed into an inline style attribute.
 */
function is_valid_hex_color(?string $color): bool
{
    return $color !== null && (bool)preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $color);
}

/**
 * Build a simple Bootstrap pagination widget.
 * $baseUrl should already include any existing query string params
 * except "page", and end with either "?" or "&".
 */
function render_pagination(int $currentPage, int $totalPages, string $baseUrl, string $prevLabel = 'Previous', string $nextLabel = 'Next'): void
{
    if ($totalPages <= 1) {
        return;
    }
    echo "<nav aria-label='Page navigation'><ul class='pagination justify-content-center'>";

    $prevDisabled = $currentPage <= 1 ? 'disabled' : '';
    echo "<li class='page-item {$prevDisabled}'><a class='page-link' href='{$baseUrl}page=" . max(1, $currentPage - 1) . "'>{$prevLabel}</a></li>";

    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $currentPage ? 'active' : '';
        echo "<li class='page-item {$active}'><a class='page-link' href='{$baseUrl}page={$i}'>{$i}</a></li>";
    }

    $nextDisabled = $currentPage >= $totalPages ? 'disabled' : '';
    echo "<li class='page-item {$nextDisabled}'><a class='page-link' href='{$baseUrl}page=" . min($totalPages, $currentPage + 1) . "'>{$nextLabel}</a></li>";

    echo "</ul></nav>";
}

/**
 * Calculate age from a birth date (Y-m-d).
 */
function calculate_age(string $birthDate): int
{
    $birth = new DateTime($birthDate);
    $today = new DateTime('today');
    return $birth->diff($today)->y;
}

/**
 * Bootstrap badge class for an event achievement string.
 * Matched loosely by keyword so admins can type free text
 * ("Juara I", "Juara 1", "Champion", etc.) and still get a sensible
 * gold/silver/bronze/neutral badge on the player card.
 */
function get_achievement_badge_class(?string $achievement): string
{
    $text = strtolower(trim($achievement ?? ''));
    if ($text === '') {
        return 'bg-light text-dark border';
    }

    $isChampion = (bool)preg_match('/juara\s*(i|1)\b|champion|winner|juara\s*pertama/', $text);
    $isRunnerUp = (bool)preg_match('/juara\s*(ii|2)\b|runner[\s-]?up/', $text);
    $isThird    = (bool)preg_match('/juara\s*(iii|3)\b|third place|3rd place/', $text);
    $isFinal    = (bool)preg_match('/\bfinal\b/', $text) && !$isChampion && !$isRunnerUp;
    $isSemi     = str_contains($text, 'semifinal') || str_contains($text, 'semi final');

    if ($isChampion) return 'badge-gold';
    if ($isRunnerUp) return 'badge-silver';
    if ($isThird)    return 'badge-bronze';
    if ($isFinal)    return 'bg-primary';
    if ($isSemi)     return 'bg-info text-dark';

    return 'bg-secondary';
}

/**
 * =========================================================
 * SEO / Public website helpers
 * =========================================================
 */

/**
 * Turn any string into a URL-safe slug, e.g. "Muhammad Fikri" -> "muhammad-fikri".
 */
function generate_slug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'item';
}

/**
 * Generate a slug guaranteed to be unique within a table's `slug` column.
 * If the base slug is taken, appends -2, -3, etc.
 *
 * @param mysqli $conn
 * @param string $table       Table name (must be a trusted, hard-coded value - never user input)
 * @param string $text        Source text to slugify (e.g. player name, article title)
 * @param int|null $excludeId Row id to ignore (used when editing an existing record)
 */
function get_unique_slug(mysqli $conn, string $table, string $text, ?int $excludeId = null): string
{
    $base = generate_slug($text);
    $slug = $base;
    $i = 2;

    while (true) {
        if ($excludeId !== null) {
            $stmt = $conn->prepare("SELECT id FROM `{$table}` WHERE slug = ? AND id != ? LIMIT 1");
            $stmt->bind_param('si', $slug, $excludeId);
        } else {
            $stmt = $conn->prepare("SELECT id FROM `{$table}` WHERE slug = ? LIMIT 1");
            $stmt->bind_param('s', $slug);
        }
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$exists) {
            return $slug;
        }
        $slug = $base . '-' . $i;
        $i++;
    }
}

/**
 * Generic, safe image upload handler (used for player photos and article thumbnails).
 * Returns the generated filename on success, null if no file was submitted,
 * or false on failure (with $error populated).
 */
function handle_image_upload(array $file, string $targetDir, string $prefix, ?string &$error = null)
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed with error code ' . $file['error'];
        return false;
    }

    if ($file['size'] > MAX_UPLOAD_SIZE) {
        $error = 'Image size must not exceed 2MB.';
        return false;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        $error = 'Only JPG, JPEG, and PNG files are allowed.';
        return false;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ALLOWED_MIME_TYPES, true)) {
        $error = 'Invalid image file.';
        return false;
    }

    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        $error = 'The uploaded file is not a valid image.';
        return false;
    }

    $newFilename = uniqid($prefix . '_', true) . '.' . $ext;
    $destination = rtrim($targetDir, '/') . '/' . $newFilename;

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = 'Failed to save the uploaded file.';
        return false;
    }

    @chmod($destination, 0644);

    return $newFilename;
}

/**
 * Delete an uploaded image file from a given directory (if it exists).
 */
function delete_image_file(?string $filename, string $dir): void
{
    if (!empty($filename)) {
        $path = rtrim($dir, '/') . '/' . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * Shorten plain text to a max length, breaking on a word boundary,
 * used for article excerpts / meta descriptions.
 */
function truncate_text(string $text, int $length = 160): string
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    $truncated = mb_substr($text, 0, $length);
    $truncated = mb_substr($truncated, 0, mb_strrpos($truncated, ' ') ?: $length);
    return $truncated . '...';
}

/**
 * Return the full absolute base URL of the site (scheme + host + BASE_URL),
 * used for canonical links and Open Graph tags.
 */
function site_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . BASE_URL;
}

/**
 * Render <title>, meta description, canonical, and Open Graph tags.
 * Call this inside the public <head>, passing page-specific values.
 */
function render_seo_meta(string $title, string $description = '', string $image = '', string $urlPath = ''): void
{
    $fullTitle = $title !== '' ? $title . ' | ' . APP_NAME : APP_NAME;
    $description = $description !== '' ? $description : 'Badminton club and player database - browse clubs, players, and articles.';
    $canonical = site_base_url() . '/' . ltrim($urlPath, '/');
    $ogImage = $image !== '' ? $image : site_base_url() . '/assets/img/og-default.php';
    ?>
    <title><?= e($fullTitle) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <link rel="canonical" href="<?= e($canonical) ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($fullTitle) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:url" content="<?= e($canonical) ?>">
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <?php
}

/**
 * ---------------------------------------------------------
 * Site Settings (Admin > Settings)
 * ---------------------------------------------------------
 * Single-row config table (`site_settings`, id = 1) storing the
 * front-page hero title/tagline, About page copy, contact info, social
 * links, and the default visitor language. Falls back to hardcoded
 * defaults if the migration hasn't been run yet, so the site never
 * breaks because of a missing table.
 */
function get_site_settings(mysqli $conn): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $defaults = [
        'site_name'              => APP_NAME,
        'default_language'       => 'id',
        'hero_eyebrow'           => 'Badminton Community Platform',
        'hero_title'             => 'Find Players, Clubs & Stories from the Badminton World',
        'hero_description'       => 'A living directory of badminton clubs and players in our community — browse profiles, discover local clubs, and catch up on the latest articles.',
        'about_title'            => 'About Us',
        'about_subtitle'         => "Why we built this platform, and who it's for.",
        'about_mission_eyebrow'  => 'Our Mission',
        'about_mission_title'    => 'Connecting the Badminton Community',
        'about_paragraph_1'      => APP_NAME . ' was built to give local badminton clubs and players a simple, centralized place to be discovered.',
        'about_paragraph_2'      => 'Whether you are a club administrator, a player, or simply a fan, this platform is built for you.',
        'contact_address'        => '',
        'contact_email'          => '',
        'contact_phone'          => '',
        'social_facebook'        => '#',
        'social_instagram'       => '#',
        'social_youtube'         => '#',
        'social_twitter'         => '#',
    ];

    // Guarded: table may not exist yet if migration_site_settings.sql
    // hasn't been imported — degrade gracefully to defaults instead of
    // a fatal error.
    $result = @$conn->query("SELECT * FROM site_settings WHERE id = 1 LIMIT 1");
    if ($result && $row = $result->fetch_assoc()) {
        $cached = array_merge($defaults, array_filter($row, fn($v) => $v !== null && $v !== ''));
        // Automatically retire the original project name on upgraded installs.
        if (($cached['site_name'] ?? '') === 'Badminton Player Database System') {
            $cached['site_name'] = APP_NAME;
        }
    } else {
        $cached = $defaults;
    }

    return $cached;
}

/**
 * Update (or create) the single site_settings row. Returns true on success.
 */
function save_site_settings(mysqli $conn, array $data): bool
{
    $fields = [
        'site_name', 'default_language', 'hero_eyebrow', 'hero_title', 'hero_description',
        'about_title', 'about_subtitle', 'about_mission_eyebrow', 'about_mission_title',
        'about_paragraph_1', 'about_paragraph_2',
        'contact_address', 'contact_email', 'contact_phone',
        'social_facebook', 'social_instagram', 'social_youtube', 'social_twitter',
    ];

    $setSql = implode(', ', array_map(fn($f) => "`$f` = ?", $fields));
    $sql = "INSERT INTO site_settings (id, " . implode(', ', array_map(fn($f) => "`$f`", $fields)) . ")
            VALUES (1, " . implode(', ', array_fill(0, count($fields), '?')) . ")
            ON DUPLICATE KEY UPDATE $setSql";

    $values = array_map(fn($f) => (string)($data[$f] ?? ''), $fields);
    // values are needed twice: once for INSERT, once for ON DUPLICATE UPDATE
    $allValues = array_merge($values, $values);
    $types = str_repeat('s', count($allValues));

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param($types, ...$allValues);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

/**
 * ---------------------------------------------------------
 * Visitor language (ID / EN)
 * ---------------------------------------------------------
 * Visitor's choice is remembered in a cookie (`site_lang`) for a year.
 * Call resolve_site_language() once, early, in config.php (before any
 * output) so ?lang=xx switches are picked up and the cookie is set.
 */
function resolve_site_language(): ?string
{
    $supported = ['id', 'en'];

    if (isset($_GET['lang']) && in_array($_GET['lang'], $supported, true)) {
        $_SESSION['site_lang'] = $_GET['lang'];
        if (!headers_sent()) {
            setcookie('site_lang', $_GET['lang'], time() + 60 * 60 * 24 * 365, '/');
        }
        return $_GET['lang'];
    }

    if (isset($_SESSION['site_lang']) && in_array($_SESSION['site_lang'], $supported, true)) {
        return $_SESSION['site_lang'];
    }

    if (isset($_COOKIE['site_lang']) && in_array($_COOKIE['site_lang'], $supported, true)) {
        $_SESSION['site_lang'] = $_COOKIE['site_lang'];
        return $_COOKIE['site_lang'];
    }

    return null; // caller decides the fallback (site's default_language setting)
}

/**
 * Translate a UI string key to the current visitor language.
 * Falls back to the ID string, then to the raw key, if not found.
 */
function t(string $key): string
{
    global $SITE_LANG, $SITE_TRANSLATIONS;
    $lang = $SITE_LANG ?? 'id';
    return $SITE_TRANSLATIONS[$lang][$key]
        ?? $SITE_TRANSLATIONS['id'][$key]
        ?? $key;
}

/**
 * PUBLIC-SITE-ONLY category label translator.
 * ELO_CATEGORIES (config.php) stores the category names used by the admin
 * panel and never changes; this wrapper is what the public pages call so
 * a visitor's language selection also translates category names like
 * "Men's Doubles" / "Ganda Putra" instead of leaking the admin's raw
 * ELO_CATEGORIES string. Falls back to get_category_label() for any key
 * that isn't in the translation dictionary.
 */
function t_category(string $category): string
{
    $key = 'cat_' . $category;
    global $SITE_TRANSLATIONS;
    $lang = $GLOBALS['SITE_LANG'] ?? 'id';
    if (isset($SITE_TRANSLATIONS[$lang][$key])) {
        return $SITE_TRANSLATIONS[$lang][$key];
    }
    return get_category_label($category);
}

/**
 * PUBLIC-SITE-ONLY "category, Grade X" combined label — translated
 * version of get_category_grade_label().
 */
function t_category_grade(string $category, ?string $grade = null): string
{
    $label = t_category($category);
    return $grade ? $label . ', ' . t('grade_prefix') . ' ' . $grade : $label;
}

/**
 * PUBLIC-SITE-ONLY gender label translator ('Male'/'Female' stored in DB
 * stay in English internally; this only affects what's displayed).
 */
function t_gender(?string $gender): string
{
    if ($gender === 'Male') return t('gender_male');
    if ($gender === 'Female') return t('gender_female');
    return (string)$gender;
}

/**
 * PUBLIC-SITE-ONLY bracket match status label translator — mirrors
 * BRACKET_MATCH_STATUS (config.php, used by the admin panel) but pulls
 * the label from the visitor's selected language.
 */
function t_bracket_status(string $status): string
{
    $key = 'status_' . $status;
    global $SITE_TRANSLATIONS;
    $lang = $GLOBALS['SITE_LANG'] ?? 'id';
    if (isset($SITE_TRANSLATIONS[$lang][$key])) {
        return $SITE_TRANSLATIONS[$lang][$key];
    }
    return defined('BRACKET_MATCH_STATUS') && isset(BRACKET_MATCH_STATUS[$status])
        ? BRACKET_MATCH_STATUS[$status]
        : ucfirst($status);
}

/**
 * Build a link that switches language while preserving the current
 * page's other query parameters.
 */
function lang_switch_url(string $lang): string
{
    $params = $_GET;
    $params['lang'] = $lang;
    return '?' . http_build_query($params);
}
