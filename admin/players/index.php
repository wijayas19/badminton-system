<?php
/**
 * admin/players/index.php
 * List, search, sort, and paginate players.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Players';
$activeMenu = 'players';

// ----- Search & sort -----
$search = clean_input($_GET['search'] ?? '');
$sort = in_array($_GET['sort'] ?? '', ['full_name', 'birth_date', 'created_at'], true) ? $_GET['sort'] : 'created_at';
$dir = ($_GET['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

// ----- Pagination -----
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// ----- Count -----
if ($search !== '') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM players WHERE full_name LIKE ? OR phone LIKE ?");
    $likeSearch = "%{$search}%";
    $countStmt->bind_param('ss', $likeSearch, $likeSearch);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM players");
}
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

// ----- Fetch -----
$orderClause = "p.{$sort} {$dir}"; // $sort is whitelisted above, safe to interpolate
if ($search !== '') {
    $sql = "SELECT p.*, c.club_name FROM players p LEFT JOIN clubs c ON p.club_id = c.id
            WHERE p.full_name LIKE ? OR p.phone LIKE ?
            ORDER BY {$orderClause} LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $likeSearch, $likeSearch, $limit, $offset);
} else {
    $sql = "SELECT p.*, c.club_name FROM players p LEFT JOIN clubs c ON p.club_id = c.id
            ORDER BY {$orderClause} LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$players = $stmt->get_result();
$stmt->close();

function sort_link(string $column, string $label, string $currentSort, string $currentDir, string $search): string
{
    $newDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';
    $icon = '';
    if ($currentSort === $column) {
        $icon = $currentDir === 'ASC' ? ' <i class="bi bi-arrow-up"></i>' : ' <i class="bi bi-arrow-down"></i>';
    }
    $qs = http_build_query(['search' => $search, 'sort' => $column, 'dir' => $newDir]);
    return "<a href='index.php?{$qs}' class='text-white text-decoration-none'>{$label}{$icon}</a>";
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-people-fill me-2"></i>Players</h3>
        <div class="d-flex flex-wrap gap-2">
            <a href="merge.php" class="btn btn-outline-warning text-dark">
                <i class="bi bi-intersect me-1"></i>Merge Pemain Duplikat
            </a>
            <a href="import.php" class="btn btn-outline-primary"><i class="bi bi-file-earmark-arrow-up me-1"></i>Import CSV</a>
            <a href="create.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Player</a>
        </div>
    </div>

    <?php display_flash(); ?>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3">
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input type="hidden" name="dir" value="<?= e($dir) ?>">
                <div class="col-sm-8 col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search name or phone..."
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
                            <th>Photo</th>
                            <th><?= sort_link('full_name', 'Full Name', $sort, $dir, $search) ?></th>
                            <th>Gender</th>
                            <th><?= sort_link('birth_date', 'Birth Date', $sort, $dir, $search) ?></th>
                            <th>Phone</th>
                            <th>Club</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($players->num_rows === 0): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No players found.</td></tr>
                        <?php else: ?>
                            <?php while ($p = $players->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <img src="<?= $p['photo'] ? e(UPLOAD_URL . $p['photo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                                             class="player-avatar" alt="<?= e($p['full_name']) ?>">
                                    </td>
                                    <td class="fw-medium"><?= e($p['full_name']) ?></td>
                                    <td><span class="badge bg-<?= $p['gender'] === 'Male' ? 'primary' : 'danger' ?>"><?= e($p['gender']) ?></span></td>
                                    <td><?= date('d M Y', strtotime($p['birth_date'])) ?> <span class="text-muted">(<?= calculate_age($p['birth_date']) ?>y)</span></td>
                                    <td><?= e($p['phone'] ?: '-') ?></td>
                                    <td><?= e($p['club_name'] ?? '-') ?></td>
                                    <td class="text-end">
                                        <a href="view.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Detail">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="merge.php?target_id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-warning text-dark" title="Merge Pemain Duplikat">
                                            <i class="bi bi-intersect"></i>
                                        </a>
                                        <a href="edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                           data-form-id="deleteForm<?= (int)$p['id'] ?>"
                                           data-name="<?= e($p['full_name']) ?>">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <form id="deleteForm<?= (int)$p['id'] ?>" action="delete.php" method="POST" class="d-none">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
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
            $baseUrl = 'index.php?' . http_build_query(['search' => $search, 'sort' => $sort, 'dir' => $dir]) . '&';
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
