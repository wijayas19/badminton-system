<?php
/**
 * admin/events/index.php
 * List, search, and paginate events.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Events';
$activeMenu = 'events';

// ----- Search -----
$search = clean_input($_GET['search'] ?? '');

// ----- Pagination -----
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// ----- Count total (for pagination) -----
if ($search !== '') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM events WHERE event_name LIKE ? OR location LIKE ?");
    $likeSearch = "%{$search}%";
    $countStmt->bind_param('ss', $likeSearch, $likeSearch);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM events");
}
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

// ----- Fetch events (with participant count) -----
if ($search !== '') {
    $sql = "SELECT ev.*, (SELECT COUNT(*) FROM event_participants ep WHERE ep.event_id = ev.id) AS participant_count
            FROM events ev WHERE ev.event_name LIKE ? OR ev.location LIKE ?
            ORDER BY ev.start_date DESC, ev.id DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $likeSearch, $likeSearch, $limit, $offset);
} else {
    $sql = "SELECT ev.*, (SELECT COUNT(*) FROM event_participants ep WHERE ep.event_id = ev.id) AS participant_count
            FROM events ev ORDER BY ev.start_date DESC, ev.id DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$events = $stmt->get_result();
$stmt->close();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-calendar-event me-2"></i>Events</h3>
        <div class="d-flex gap-2">
            <a href="challonge_import.php" class="btn btn-outline-primary">
                <i class="bi bi-cloud-arrow-down-fill me-1"></i>Import Batch Challonge
            </a>
            <a href="create.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Event</a>
        </div>
    </div>

    <?php display_flash(); ?>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3">
                <div class="col-sm-8 col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search event name or location..."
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
                            <th>Banner</th>
                            <th>Event Name</th>
                            <th>Location</th>
                            <th>Dates</th>
                            <th>Participants</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($events->num_rows === 0): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No events found.</td></tr>
                        <?php else: $no = $offset + 1; ?>
                            <?php while ($ev = $events->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td>
                                        <img src="<?= !empty($ev['banner']) ? e(EVENT_UPLOAD_URL . $ev['banner']) : BASE_URL . '/assets/img/event-placeholder.svg' ?>"
                                             alt="" width="56" height="36" style="object-fit:cover;border-radius:.4rem;">
                                    </td>
                                    <td class="fw-medium"><?= e($ev['event_name']) ?></td>
                                    <td><?= e($ev['location'] ?: '-') ?></td>
                                    <td class="small">
                                        <?= date('d M Y', strtotime($ev['start_date'])) ?>
                                        <?php if (!empty($ev['end_date']) && $ev['end_date'] !== $ev['start_date']): ?>
                                            &ndash; <?= date('d M Y', strtotime($ev['end_date'])) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-secondary"><?= (int)$ev['participant_count'] ?></span></td>
                                    <td class="text-end">
                                        <a href="view.php?id=<?= (int)$ev['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="edit.php?id=<?= (int)$ev['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                           data-form-id="deleteForm<?= (int)$ev['id'] ?>"
                                           data-name="<?= e($ev['event_name']) ?>">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <form id="deleteForm<?= (int)$ev['id'] ?>" action="delete.php" method="POST" class="d-none">
                                            <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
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
                All participant entries for this event will also be deleted, and any matches
                linked to it will simply become "no event" (their results are kept).
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
