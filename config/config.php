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
define('APP_NAME', 'Badminton Player Database System');
define('BASE_URL', '/badminton-system'); // change if your folder name differs

// ----- Upload constants -----
define('UPLOAD_DIR', __DIR__ . '/../uploads/players/');
define('UPLOAD_URL', BASE_URL . '/uploads/players/');
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png']);
define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png']);

// ----- Pagination -----
define('ITEMS_PER_PAGE', 10);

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
