<?php
/**
 * includes/header.php
 * Expects $pageTitle to be set by the including page (optional).
 */
$pageTitle = $pageTitle ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <!-- Custom styles -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<div class="app-wrapper">

    <!-- ===== Top Navbar ===== -->
    <nav class="navbar navbar-expand app-navbar shadow-sm">
        <div class="container-fluid">
            <button class="btn btn-link text-dark d-lg-none" id="sidebarToggle" type="button">
                <i class="bi bi-list fs-3"></i>
            </button>
            <span class="navbar-brand fw-bold text-primary ms-2 ms-lg-0">
                <i class="bi bi-trophy-fill me-1"></i> <?= e(APP_NAME) ?>
            </span>

            <div class="ms-auto dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                    <i class="bi bi-person-circle fs-4 text-secondary me-2"></i>
                    <span class="text-dark fw-medium d-none d-sm-inline">
                        <?= e($_SESSION['admin_fullname'] ?? 'Admin') ?>
                    </span>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/logout.php">
                        <i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="app-body">
