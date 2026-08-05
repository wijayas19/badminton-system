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
