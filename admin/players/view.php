<?php
/**
 * admin/players/view.php
 * Read-only detail view of a player.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Player Detail';
$activeMenu = 'players';

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT p.*, c.club_name, c.city FROM players p
                         LEFT JOIN clubs c ON p.club_id = c.id WHERE p.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$player = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$player) {
    set_flash('error', 'Player not found.');
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0"><i class="bi bi-person-lines-fill me-2"></i>Player Detail</h3>
        <div>
            <a href="edit.php?id=<?= (int)$player['id'] ?>" class="btn btn-primary">
                <i class="bi bi-pencil-square me-1"></i>Edit
            </a>
            <a href="index.php" class="btn btn-outline-secondary">Back</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 text-center mb-3">
                    <img src="<?= $player['photo'] ? e(UPLOAD_URL . $player['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                         class="photo-preview" style="width:160px;height:160px;" alt="<?= e($player['full_name']) ?>">
                </div>
                <div class="col-md-9">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <th style="width:180px;">Full Name</th>
                            <td><?= e($player['full_name']) ?></td>
                        </tr>
                        <tr>
                            <th>Gender</th>
                            <td><span class="badge bg-<?= $player['gender'] === 'Male' ? 'primary' : 'danger' ?>"><?= e($player['gender']) ?></span></td>
                        </tr>
                        <tr>
                            <th>Birth Date</th>
                            <td><?= date('d M Y', strtotime($player['birth_date'])) ?> (<?= calculate_age($player['birth_date']) ?> years old)</td>
                        </tr>
                        <tr>
                            <th>Phone</th>
                            <td><?= e($player['phone'] ?: '-') ?></td>
                        </tr>
                        <tr>
                            <th>Club</th>
                            <td><?= e($player['club_name'] ?? '-') ?><?= $player['club_name'] ? ' (' . e($player['city']) . ')' : '' ?></td>
                        </tr>
                        <tr>
                            <th>Address</th>
                            <td><?= nl2br(e($player['address'] ?: '-')) ?></td>
                        </tr>
                        <tr>
                            <th>Registered</th>
                            <td><?= date('d M Y H:i', strtotime($player['created_at'])) ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
