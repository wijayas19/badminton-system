<?php
/**
 * admin/clubs/index.php
 * List, search, and paginate clubs.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Clubs';
$activeMenu = 'clubs';

// ----- Search -----
$search = clean_input($_GET['search'] ?? '');

// ----- Pagination -----
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// ----- Count total (for pagination) -----
if ($search !== '') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM clubs WHERE club_name LIKE ? OR city LIKE ?");
    $likeSearch = "%{$search}%";
    $countStmt->bind_param('ss', $likeSearch, $likeSearch);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM clubs");
}
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

// ----- Fetch clubs (with player count) -----
if ($search !== '') {
    $sql = "SELECT c.*, (SELECT COUNT(*) FROM players p WHERE p.club_id = c.id) AS player_count
            FROM clubs c WHERE c.club_name LIKE ? OR c.city LIKE ?
            ORDER BY c.created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $likeSearch, $likeSearch, $limit, $offset);
} else {
    $sql = "SELECT c.*, (SELECT COUNT(*) FROM players p WHERE p.club_id = c.id) AS player_count
            FROM clubs c ORDER BY c.created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$clubs = $stmt->get_result();
$stmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-shield-shaded me-2"></i>Clubs</h3>
        <a href="create.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Club</a>
    </div>

    <?php display_flash(); ?>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3">
                <div class="col-sm-8 col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search club name or city..."
                           value="<?= e($search) ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i> Search</button>
                    <?php if ($search !== ''): ?>
                        <a href="index.php" class="btn btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-modern align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Logo</th>
                            <th>Club Name</th>
                            <th>City</th>
                            <th>Players</th>
                            <th>Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($clubs->num_rows === 0): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No clubs found.</td></tr>
                        <?php else: $no = $offset + 1; ?>
                            <?php while ($club = $clubs->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td>
                                        <div style="width:36px;height:36px;border-radius:.5rem;border:2px solid <?= e($club['primary_color'] ?: '#1d5fd6') ?>;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;">
                                            <img src="<?= $club['logo'] ? e(CLUB_UPLOAD_URL . $club['logo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                                                 alt="" style="max-width:100%;max-height:100%;object-fit:contain;">
                                        </div>
                                    </td>
                                    <td class="fw-medium"><?= e($club['club_name']) ?></td>
                                    <td><?= e($club['city']) ?></td>
                                    <td><span class="badge bg-secondary"><?= (int)$club['player_count'] ?></span></td>
                                    <td><?= date('d M Y', strtotime($club['created_at'])) ?></td>
                                    <td class="text-end">
                                        <a href="edit.php?id=<?= (int)$club['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                           data-form-id="deleteForm<?= (int)$club['id'] ?>"
                                           data-name="<?= e($club['club_name']) ?>">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <form id="deleteForm<?= (int)$club['id'] ?>" action="delete.php" method="POST" class="d-none">
                                            <input type="hidden" name="id" value="<?= (int)$club['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e(generate_csrf_token()) ?>">
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php
            $baseUrl = 'index.php?' . ($search !== '' ? 'search=' . urlencode($search) . '&' : '');
            render_pagination($page, $totalPages, $baseUrl);
            ?>
        </div>
    </div>
</main>

<!-- ===== Delete Confirmation Modal ===== -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="deleteItemName"></strong>?
                This action cannot be undone.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
