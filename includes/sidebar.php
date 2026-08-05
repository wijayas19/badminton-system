<?php
/**
 * includes/sidebar.php
 * Expects $activeMenu to be set by the including page: 'dashboard' | 'clubs' | 'players'
 */
$activeMenu = $activeMenu ?? '';
?>
<aside class="app-sidebar" id="appSidebar">
    <nav class="nav flex-column p-3">
        <a href="<?= BASE_URL ?>/pages/dashboard.php"
           class="nav-link sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2 me-2"></i> Dashboard
        </a>
        <a href="<?= BASE_URL ?>/admin/clubs/index.php"
           class="nav-link sidebar-link <?= $activeMenu === 'clubs' ? 'active' : '' ?>">
            <i class="bi bi-shield-shaded me-2"></i> Clubs
        </a>
        <a href="<?= BASE_URL ?>/admin/players/index.php"
           class="nav-link sidebar-link <?= $activeMenu === 'players' ? 'active' : '' ?>">
            <i class="bi bi-people-fill me-2"></i> Players
        </a>

        <hr class="text-secondary">
        <a href="<?= BASE_URL ?>/logout.php" class="nav-link sidebar-link text-danger">
            <i class="bi bi-box-arrow-right me-2"></i> Logout
        </a>
    </nav>
</aside>
