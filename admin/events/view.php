<?php
/**
 * admin/events/view.php
 * Event detail: info + manage participants (players entered per category,
 * their optional doubles partner, and their achievement/how far they got).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Event Detail';
$activeMenu = 'events';

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    set_flash('error', 'Event not found.');
    header('Location: index.php');
    exit;
}

// ----- Participants -----
$stmt = $conn->prepare("SELECT ep.*, p.full_name, p.slug, partner.full_name AS partner_name
                         FROM event_participants ep
                         JOIN players p ON ep.player_id = p.id
                         LEFT JOIN players partner ON ep.partner_id = partner.id
                         WHERE ep.event_id = ?
                         ORDER BY ep.category ASC, p.full_name ASC");
$stmt->bind_param('i', $id);
$stmt->execute();
$participants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ----- Player list (for the "add participant" form) -----
$playerList = $conn->query("SELECT id, full_name FROM players ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

// ----- Categories entered for this event (for the bracket/schedule links) -----
$categories = get_event_categories($conn, $id);

// ----- Matches linked to this event -----
$stmt = $conn->prepare("SELECT m.*,
        GROUP_CONCAT(CASE WHEN mp.team = 1 THEN p.full_name END SEPARATOR ' & ') AS team1_names,
        GROUP_CONCAT(CASE WHEN mp.team = 2 THEN p.full_name END SEPARATOR ' & ') AS team2_names
        FROM matches m
        JOIN match_players mp ON mp.match_id = m.id
        JOIN players p ON mp.player_id = p.id
        WHERE m.event_id = ?
        GROUP BY m.id
        ORDER BY m.match_date DESC, m.id DESC");
$stmt->bind_param('i', $id);
$stmt->execute();
$eventMatches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$challongeLinks = get_event_challonge_links($conn, $id);
$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-calendar-event me-2"></i><?= e($event['event_name']) ?></h3>
        <div class="d-flex flex-wrap gap-2">
            <a href="challonge_import.php?event_id=<?= (int)$event['id'] ?>" class="btn btn-success">
                <i class="bi bi-cloud-arrow-down-fill me-1"></i>Import Batch Challonge
            </a>
            <a href="edit.php?id=<?= (int)$event['id'] ?>" class="btn btn-primary">
                <i class="bi bi-pencil-square me-1"></i>Edit Event
            </a>
            <a href="index.php" class="btn btn-outline-secondary">Back</a>
        </div>
    </div>

    <?php display_flash(); ?>

    <div class="card mb-4">
        <div class="card-body">
            <table class="table table-borderless mb-0">
                <tr>
                    <th style="width:160px;">Dates</th>
                    <td>
                        <?= date('d M Y', strtotime($event['start_date'])) ?>
                        <?php if (!empty($event['end_date']) && $event['end_date'] !== $event['start_date']): ?>
                            &ndash; <?= date('d M Y', strtotime($event['end_date'])) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr><th>Location</th><td><?= e($event['location'] ?: '-') ?></td></tr>
                <?php if (!empty($event['description'])): ?>
                    <tr><th>Description</th><td><?= nl2br(e($event['description'])) ?></td></tr>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-person-plus me-2"></i>Add Participant</h5>
            <form method="POST" action="add_participant.php" class="row g-2 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">

                <div class="col-md-3">
                    <label class="form-label small">Player <span class="text-danger">*</span></label>
                    <select name="player_id" class="form-select" required>
                        <option value="">Select player...</option>
                        <?php foreach ($playerList as $p): ?>
                            <option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Category <span class="text-danger">*</span></label>
                    <select name="category" class="form-select" required>
                        <option value="" disabled selected>Pilih kategori...</option>
                        <?php foreach (EVENT_CATEGORY_GROUPS as $groupLabel => $options): ?>
                            <optgroup label="<?= e($groupLabel) ?>">
                                <?php foreach ($options as $c): ?>
                                    <option value="<?= e($c) ?>"><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Partner <span class="text-muted">(if doubles)</span></label>
                    <select name="partner_id" class="form-select">
                        <option value="">-- None --</option>
                        <?php foreach ($playerList as $p): ?>
                            <option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small">Seed <span class="text-muted">#</span></label>
                    <input type="number" name="seed_number" class="form-control" min="1" placeholder="-">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Achievement</label>
                    <input type="text" name="achievement" class="form-control" list="achievementSuggestions"
                           maxlength="100" placeholder="e.g. Semifinal">
                    <datalist id="achievementSuggestions">
                        <?php foreach (EVENT_ACHIEVEMENT_SUGGESTIONS as $a): ?>
                            <option value="<?= e($a) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-plus-lg"></i> Add</button>
                </div>
            </form>
            <p class="text-muted small mt-2 mb-0">
                Seed number sets the order in the public "daftar pasangan" list — it's the result of your manual draw, not auto-generated.
            </p>
        </div>
    </div>

    <div class="card mb-4" id="challonge">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                <div>
                    <h5 class="fw-bold mb-1"><i class="bi bi-link-45deg me-2"></i>Bagan Challonge</h5>
                    <p class="text-muted small mb-0">
                        Tempel link share turnamen Challonge untuk embed tampilan publik, atau gunakan <strong>Import Batch Challonge</strong> untuk mengimpor peserta, bagan pertandingan, skor, dan perhitungan ELO ke sistem Tarkam.
                    </p>
                </div>
                <a href="challonge_import.php?event_id=<?= (int)$event['id'] ?>" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-cloud-arrow-down-fill me-1"></i>Import Data Turnamen Challonge
                </a>
            </div>

            <form method="POST" action="challonge_save.php" class="row g-2 mb-3">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
                <div class="col-md-4">
                    <input type="url" name="challonge_url" class="form-control" required maxlength="255"
                           placeholder="https://challonge.com/namaturnamen">
                </div>
                <div class="col-md-3">
                    <input type="text" name="title" class="form-control" maxlength="150" placeholder="Judul (opsional)">
                </div>
                <div class="col-md-3">
                    <select name="category" class="form-select">
                        <option value="">Seluruh event</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat['category']) ?>"><?= e($cat['category']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Tambah</button>
                </div>
            </form>

            <?php if (empty($challongeLinks)): ?>
                <p class="text-muted small mb-0">Belum ada link Challonge.</p>
            <?php else: ?>
                <ul class="list-group">
                    <?php foreach ($challongeLinks as $cl): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <strong><?= e($cl['title'] !== '' ? $cl['title'] : 'Challonge') ?></strong>
                                <span class="badge bg-light text-dark border ms-1"><?= e($cl['category'] ?: 'Seluruh event') ?></span><br>
                                <a href="<?= e($cl['challonge_url']) ?>" target="_blank" rel="noopener noreferrer" class="small"><?= e($cl['challonge_url']) ?></a>
                            </div>
                            <form method="POST" action="challonge_delete.php" onsubmit="return confirm('Hapus link Challonge ini?');">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
                                <input type="hidden" name="id" value="<?= (int)$cl['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($categories)): ?>
    <div class="card mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-diagram-3 me-2"></i>Categories &amp; Bracket</h5>
            <div class="row g-3">
                <?php foreach ($categories as $cat): ?>
                    <div class="col-md-4 col-lg-3">
                        <div class="border rounded-3 p-3 h-100 d-flex flex-column justify-content-between">
                            <div>
                                <h6 class="fw-bold mb-1"><?= e($cat['category']) ?></h6>
                                <p class="text-muted small mb-3"><?= (int)$cat['total'] ?> peserta terdaftar</p>
                            </div>
                            <a href="bracket.php?event_id=<?= (int)$event['id'] ?>&category=<?= urlencode($cat['category']) ?>"
                               class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-diagram-3 me-1"></i>Kelola Bagan &amp; Jadwal
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-people-fill me-2"></i>Participants (<?= count($participants) ?>)</h5>
            <div class="table-responsive">
                <table class="table table-modern align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Seed</th>
                            <th>Player</th>
                            <th>Category</th>
                            <th>Partner</th>
                            <th>Achievement</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($participants)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No participants added yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($participants as $p): ?>
                                <tr>
                                    <td><?= $p['seed_number'] !== null ? (int)$p['seed_number'] : '<span class="text-muted">-</span>' ?></td>
                                    <td class="fw-medium"><?= e($p['full_name']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= e($p['category']) ?></span></td>
                                    <td><?= $p['partner_name'] ? e($p['partner_name']) : '<span class="text-muted">-</span>' ?></td>
                                    <td>
                                        <?php if (!empty($p['achievement'])): ?>
                                            <span class="badge <?= get_achievement_badge_class($p['achievement']) ?>"><?= e($p['achievement']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="edit_participant.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                           data-form-id="deleteParticipantForm<?= (int)$p['id'] ?>"
                                           data-name="<?= e($p['full_name']) ?> (<?= e($p['category']) ?>)">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <form id="deleteParticipantForm<?= (int)$p['id'] ?>" action="delete_participant.php" method="POST" class="d-none">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if (!empty($eventMatches)): ?>
    <div class="card">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-trophy me-2"></i>Matches Linked to This Event (<?= count($eventMatches) ?>)</h5>
            <div class="table-responsive">
                <table class="table table-modern align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Team 1</th>
                            <th>Team 2</th>
                            <th>Score</th>
                            <th>Winner</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($eventMatches as $m): ?>
                            <tr>
                                <td><?= date('d M Y', strtotime($m['match_date'])) ?></td>
                                <td><span class="badge bg-secondary"><?= e(get_category_label($m['category'])) ?></span></td>
                                <td class="<?= (int)$m['winner_team'] === 1 ? 'fw-bold text-success' : '' ?>"><?= e($m['team1_names']) ?></td>
                                <td class="<?= (int)$m['winner_team'] === 2 ? 'fw-bold text-success' : '' ?>"><?= e($m['team2_names']) ?></td>
                                <td class="small text-muted"><?= e($m['score_team1'] ?: '-') ?> / <?= e($m['score_team2'] ?: '-') ?></td>
                                <td><span class="badge bg-success">Team <?= (int)$m['winner_team'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</main>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to remove <strong id="deleteItemName"></strong>?
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
