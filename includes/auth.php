<?php
/**
 * includes/auth.php
 * ---------------------------------------------------------
 * Include this at the very top of any protected page to
 * block direct/unauthenticated access.
 * config/config.php must already be loaded (session started).
 * ---------------------------------------------------------
 */

if (!isset($_SESSION['admin_id'])) {
    set_flash('error', 'Please log in to continue.');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

/**
 * Legacy "kasir" accounts (the old Shuttlecock-only role) no longer have
 * any page to use since the Shuttlecock module was removed. If such a
 * session still exists, end it.
 */
if (($_SESSION['admin_role'] ?? 'admin') === 'kasir') {
    session_unset();
    session_destroy();
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}
