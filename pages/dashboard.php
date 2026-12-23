<?php
/**
 * pages/dashboard.php
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';

// ----- Stats -----
$totalClubs = $conn->query("SELECT COUNT(*) AS total FROM clubs")->fetch_assoc()['total'];
$totalPlayers = $conn->query("SELECT COUNT(*) AS total FROM players")->fetch_assoc()['total'];
$totalMale = $conn->query("SELECT COUNT(*) AS total FROM players WHERE gender = 'Male'")->fetch_assoc()['total'];
$totalFemale = $conn->query("SELECT COUNT(*) AS total FROM players WHERE gender = 'Female'")->fetch_assoc()['total'];
$totalArticles = $conn->query("SELECT COUNT(*) AS total FROM articles")->fetch_assoc()['total'];
$publishedArticles = $conn->query("SELECT COUNT(*) AS total FROM articles WHERE status = 'published'")->fetch_assoc()['total'];
$totalMatches = $conn->query("SELECT COUNT(*) AS total FROM matches")->fetch_assoc()['total'];

// ----- Recent players -----
$recentPlayers = $conn->query("
    SELECT p.id, p.full_name, p.photo, p.gender, p.created_at, c.club_name
    FROM players p
    LEFT JOIN clubs c ON p.club_id = c.id
    ORDER BY p.created_at DESC
    LIMIT 5
");

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Dashboard</h3>
            <p class="text-muted mb-0">Welcome back, <?= e($_SESSION['admin_fullname']) ?> 👋</p>
        </div>
    </div>

    <?php display_flash(); ?>

    <!-- ===== Stat Cards ===== -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card bg-blue">
                <i class="bi bi-shield-shaded stat-icon"></i>
                <div class="stat-value"><?= (int)$totalClubs ?></div>
                <div>Total Clubs</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card bg-dark">
                <i class="bi bi-people-fill stat-icon"></i>
                <div class="stat-value"><?= (int)$totalPlayers ?></div>
                <div>Total Players</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card bg-accent">
                <i class="bi bi-gender-male stat-icon"></i>
                <div class="stat-value"><?= (int)$totalMale ?></div>
                <div>Male Players</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#e64980,#ad3268);">
                <i class="bi bi-gender-female stat-icon"></i>
                <div class="stat-value"><?= (int)$totalFemale ?></div>
                <div>Female Players</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#f59f00,#c77c02);">
                <i class="bi bi-newspaper stat-icon"></i>
                <div class="stat-value"><?= (int)$totalArticles ?></div>
                <div>Total Articles</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#12b886,#0b8f68);">
                <i class="bi bi-check2-circle stat-icon"></i>
                <div class="stat-value"><?= (int)$publishedArticles ?></div>
                <div>Published Articles</div>
            </div>
        </div>
        <div class="col-sm-12 col-lg-6">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="fw-bold mb-1"><i class="bi bi-globe2 me-2"></i>Public Website</h6>
                        <p class="text-muted small mb-0">See how your data looks to visitors.</p>
                    </div>
                    <a href="<?= BASE_URL ?>/index.php" target="_blank" class="btn btn-outline-primary">
                        Visit Site <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#7048e8,#4c2c9e);">
                <i class="bi bi-trophy stat-icon"></i>
                <div class="stat-value"><?= (int)$totalMatches ?></div>
                <div>Matches Recorded</div>
            </div>
        </div>
        <div class="col-sm-12 col-lg-9">
            <div class="card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="fw-bold mb-1"><i class="bi bi-trophy me-2"></i>Matches &amp; ELO Ratings</h6>
                        <p class="text-muted small mb-0">Record match results and manage player ratings across categories.</p>
                    </div>
                    <a href="<?= BASE_URL ?>/admin/matches/index.php" class="btn btn-outline-primary">
                        Manage Matches <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== Recent Players ===== -->
    <div class="card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-clock-history me-2"></i>Recent Players</h5>
                <a href="<?= BASE_URL ?>/admin/players/index.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-modern align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Full Name</th>
                            <th>Gender</th>
                            <th>Club</th>
                            <th>Joined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentPlayers->num_rows === 0): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No players yet.</td></tr>
                        <?php else: ?>
                            <?php while ($p = $recentPlayers->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                                             class="player-avatar" alt="<?= e($p['full_name']) ?>">
                                    </td>
                                    <td class="fw-medium"><?= e($p['full_name']) ?></td>
                                    <td><span class="badge bg-<?= $p['gender'] === 'Male' ? 'primary' : 'danger' ?>"><?= e($p['gender']) ?></span></td>
                                    <td><?= e($p['club_name'] ?? '-') ?></td>
                                    <td><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
