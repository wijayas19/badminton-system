<?php
/**
 * admin/articles/index.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Articles';
$activeMenu = 'articles';

$search = clean_input($_GET['search'] ?? '');
$status = in_array($_GET['status'] ?? '', ['draft', 'published'], true) ? $_GET['status'] : '';

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// ----- Build WHERE clause dynamically but safely (prepared statement) -----
$conditions = [];
$params = [];
$types = '';

if ($search !== '') {
    $conditions[] = '(title LIKE ? OR author LIKE ?)';
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $types .= 'ss';
}
if ($status !== '') {
    $conditions[] = 'status = ?';
    $params[] = $status;
    $types .= 's';
}
$whereSql = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

// ----- Count -----
$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM articles {$whereSql}");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

// ----- Fetch -----
$sql = "SELECT * FROM articles {$whereSql} ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = $params;
$allParams[] = $limit;
$allParams[] = $offset;
$stmt->bind_param($types . 'ii', ...$allParams);
$stmt->execute();
$articles = $stmt->get_result();
$stmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-newspaper me-2"></i>Articles</h3>
        <a href="create.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Article</a>
    </div>

    <?php display_flash(); ?>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3">
                <div class="col-sm-6 col-md-4">
                    <input type="text" name="search" class="form-control" placeholder="Search title or author..."
                           value="<?= e($search) ?>">
                </div>
                <div class="col-sm-4 col-md-3">
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Published</option>
                        <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Draft</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i> Filter</button>
                    <?php if ($search !== '' || $status !== ''): ?>
                        <a href="index.php" class="btn btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-modern align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Thumbnail</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($articles->num_rows === 0): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No articles found.</td></tr>
                        <?php else: ?>
                            <?php while ($a = $articles->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <img src="<?= $a['thumbnail'] ? e(ARTICLE_UPLOAD_URL . $a['thumbnail']) : BASE_URL . '/assets/img/article-placeholder.svg' ?>"
                                             style="width:60px;height:44px;object-fit:cover;border-radius:.4rem;" alt="">
                                    </td>
                                    <td class="fw-medium"><?= e($a['title']) ?></td>
                                    <td><?= e($a['author']) ?></td>
                                    <td>
                                        <span class="badge bg-<?= $a['status'] === 'published' ? 'success' : 'secondary' ?>">
                                            <?= e(ucfirst($a['status'])) ?>
                                        </span>
                                    </td>
                                    <td><?= date('d M Y', strtotime($a['created_at'])) ?></td>
                                    <td class="text-end">
                                        <a href="<?= BASE_URL ?>/article/<?= e($a['slug']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                        <a href="edit.php?id=<?= (int)$a['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                           data-form-id="deleteForm<?= (int)$a['id'] ?>"
                                           data-name="<?= e($a['title']) ?>">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <form id="deleteForm<?= (int)$a['id'] ?>" action="delete.php" method="POST" class="d-none">
                                            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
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
            $baseUrl = 'index.php?' . http_build_query(['search' => $search, 'status' => $status]) . '&';
            render_pagination($page, $totalPages, $baseUrl);
            ?>
        </div>
    </div>
</main>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="deleteItemName"></strong>? This action cannot be undone.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
