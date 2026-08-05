<?php
/**
 * logout.php
 */
require_once __DIR__ . '/config/config.php';

session_unset();
session_destroy();

// Start a fresh session just to hold the flash message
session_start();
set_flash('success', 'You have been logged out successfully.');

header('Location: ' . BASE_URL . '/login.php');
exit;
