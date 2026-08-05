<?php
/**
 * index.php
 * Entry point - redirects to dashboard (if logged in) or login page.
 */
require_once __DIR__ . '/config/config.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
} else {
    header('Location: ' . BASE_URL . '/login.php');
}
exit;
