<?php
/**
 * admin/users/index.php
 * List, search, and paginate admin user accounts.
 * Only full "admin" accounts can reach this page — legacy kasir accounts
 * are logged out by includes/auth.php before this
 * file even runs.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Users';
$activeMenu = 'users';

// ----- Search -----
$search = clean_input($_GET['search'] ?? '');

// ----- Pagination -----
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// ----- Count total (for pagination) -----
if ($search !== '') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM admins WHERE username LIKE ? OR fullname LIKE ?");
    $likeSearch = "%{$search}%";
    $countStmt->bind_param('ss', $likeSearch, $likeSearch);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM admins");
}
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

// ----- Fetch users -----
if ($search !== '') {
    $sql = "SELECT id, username, fullname, role, created_at FROM admins
            WHERE username LIKE ? OR fullname LIKE ?
            ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $likeSearch, $likeSearch, $limit, $offset);
} else {
    $sql = "SELECT id, username, fullname, role, created_at FROM admins
            ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$users = $stmt->get_result();
$stmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-person-badge-fill me-2"></i>Users</h3>
        <a href="create.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add User</a>
    </div>

    <?php display_flash(); ?>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3">
                <div class="col-sm-8 col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search username or full name..."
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
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Role</th>
                            <th>Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($users->num_rows === 0): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No users found.</td></tr>
                        <?php else: $no = $offset + 1; ?>
                            <?php while ($user = $users->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td class="fw-medium"><?= e($user['username']) ?></td>
                                    <td><?= e($user['fullname']) ?></td>
                                    <td>
                                        <?php if ($user['role'] === 'admin'): ?>
                                            <span class="badge bg-primary"><i class="bi bi-shield-lock-fill me-1"></i>Administrator</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary"><i class="bi bi-slash-circle me-1"></i>Legacy (inactive)</span>
                                        <?php endif; ?>
                                        <?php if ((int)$user['id'] === (int)$_SESSION['admin_id']): ?>
                                            <span class="badge bg-light text-dark border">You</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('d M Y', strtotime($user['created_at'])) ?></td>
                                    <td class="text-end">
                                        <a href="edit.php?id=<?= (int)$user['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <?php if ((int)$user['id'] !== (int)$_SESSION['admin_id']): ?>
                                            <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                               data-form-id="deleteForm<?= (int)$user['id'] ?>"
                                               data-name="<?= e($user['username']) ?>">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                            <form id="deleteForm<?= (int)$user['id'] ?>" action="delete.php" method="POST" class="d-none">
                                                <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
                                                <input type="hidden" name="csrf_token" value="<?= e(generate_csrf_token()) ?>">
                                            </form>
                                        <?php endif; ?>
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
                Are you sure you want to delete user <strong id="deleteItemName"></strong>?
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
