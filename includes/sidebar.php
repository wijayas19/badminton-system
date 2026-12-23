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
            <a href="<?= BASE_URL ?>/admin/articles/index.php"
               class="nav-link sidebar-link <?= $activeMenu === 'articles' ? 'active' : '' ?>">
                <i class="bi bi-newspaper me-2"></i> Articles
            </a>
            <a href="<?= BASE_URL ?>/admin/matches/index.php"
               class="nav-link sidebar-link <?= $activeMenu === 'matches' ? 'active' : '' ?>">
                <i class="bi bi-trophy me-2"></i> Matches &amp; Ratings
            </a>
            <a href="<?= BASE_URL ?>/admin/events/index.php"
               class="nav-link sidebar-link <?= $activeMenu === 'events' ? 'active' : '' ?>">
                <i class="bi bi-calendar-event me-2"></i> Events
            </a>
            <a href="<?= BASE_URL ?>/admin/users/index.php"
               class="nav-link sidebar-link <?= $activeMenu === 'users' ? 'active' : '' ?>">
                <i class="bi bi-person-badge-fill me-2"></i> Users
            </a>
            <a href="<?= BASE_URL ?>/admin/settings/index.php"
               class="nav-link sidebar-link <?= $activeMenu === 'settings' ? 'active' : '' ?>">
                <i class="bi bi-gear-fill me-2"></i> Settings
            </a>

            <hr class="text-secondary">
            <a href="<?= BASE_URL ?>/index.php" target="_blank" class="nav-link sidebar-link">
                <i class="bi bi-globe2 me-2"></i> View Website
            </a>
            <a href="<?= BASE_URL ?>/logout.php" class="nav-link sidebar-link text-danger">
                <i class="bi bi-box-arrow-right me-2"></i> Logout
            </a>
    </nav>
</aside>
