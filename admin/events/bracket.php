<?php
/**
 * admin/events/bracket.php
 * Manage the draw list, single-elimination bracket, schedule, and
 * live status for one event + category.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

@set_time_limit(60);

$pageTitle = 'Bracket Manager';
$activeMenu = 'events';

$eventId = (int)($_GET['event_id'] ?? 0);
$category = clean_input($_GET['category'] ?? '');

$stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
$stmt->bind_param('i', $eventId);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event || $category === '') {
    set_flash('error', 'Invalid event or category.');
    header('Location: index.php');
    exit;
}

$participants = get_event_participants_by_category($conn, $eventId, $category);
if (empty($participants)) {
    set_flash('error', 'No participants found in this category yet. Add participants first.');
    header('Location: view.php?id=' . $eventId);
    exit;
}

$rounds = get_bracket_matches($conn, $eventId, $category);
$matchOptions = get_bracket_match_options($conn, $eventId, $category);

// ----- Editing an existing match? Preload its data into the form. -----
$editMatch = null;
$editMatchId = (int)($_GET['edit_match'] ?? 0);
if ($editMatchId > 0) {
    $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE id = ? AND event_id = ? AND category = ?");
    $stmt->bind_param('iis', $editMatchId, $eventId, $category);
    $stmt->execute();
    $editMatch = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-diagram-3 me-2"></i><?= e($category) ?></h3>
            <p class="text-muted mb-0">Event: <a href="view.php?id=<?= (int)$event['id'] ?>"><?= e($event['event_name']) ?></a></p>
        </div>
        <div class="d-flex gap-2">
            <a href="challonge_import.php?event_id=<?= (int)$event['id'] ?>&category=<?= urlencode($category) ?>" class="btn btn-outline-success">
                <i class="bi bi-cloud-arrow-down-fill me-1"></i>Import Batch Challonge
            </a>
            <a href="view.php?id=<?= (int)$event['id'] ?>" class="btn btn-outline-secondary">Back to Event</a>
        </div>
    </div>

    <?php display_flash(); ?>

    <div class="row g-4">
        <!-- ===== Draw / Pairing List ===== -->
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="fw-bold mb-3"><i class="bi bi-list-ol me-2"></i>Daftar Pasangan (Undian)</h5>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr><th>Seed</th><th>Peserta</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($participants as $p): ?>
                                    <tr>
                                        <td class="fw-bold"><?= $p['seed_number'] !== null ? (int)$p['seed_number'] : '-' ?></td>
                                        <td>
                                            <?= e($p['player_name']) ?><?= $p['partner_name'] ? ' / ' . e($p['partner_name']) : '' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted small mt-2 mb-0">
                        Urutan seed diatur dari halaman <a href="view.php?id=<?= (int)$event['id'] ?>">Event &raquo; Edit Participant</a>.
                    </p>
                </div>
            </div>
        </div>

        <!-- ===== Add / Edit Match Form ===== -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">
                        <i class="bi bi-<?= $editMatch ? 'pencil-square' : 'plus-circle' ?> me-2"></i>
                        <?= $editMatch ? 'Edit Match' : 'Tambah Match' ?>
                    </h5>
                    <form method="POST" action="bracket_save_match.php">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="event_id" value="<?= (int)$eventId ?>">
                        <input type="hidden" name="category" value="<?= e($category) ?>">
                        <?php if ($editMatch): ?>
                            <input type="hidden" name="match_id" value="<?= (int)$editMatch['id'] ?>">
                        <?php endif; ?>

                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small">Round # <span class="text-danger">*</span></label>
                                <input type="number" name="round_number" class="form-control" min="1" required
                                       value="<?= e($editMatch['round_number'] ?? (empty($rounds) ? 1 : max(array_keys($rounds)))) ?>">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small">Nama Babak <span class="text-danger">*</span></label>
                                <input type="text" name="round_name" class="form-control" list="roundNameSuggestions" required
                                       maxlength="100" value="<?= e($editMatch['round_name'] ?? '') ?>" placeholder="e.g. Babak 1">
                                <datalist id="roundNameSuggestions">
                                    <?php foreach (BRACKET_ROUND_NAME_SUGGESTIONS as $rn): ?>
                                        <option value="<?= e($rn) ?>">
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Urutan di Babak Ini <span class="text-danger">*</span></label>
                                <input type="number" name="match_order" class="form-control" min="1" required
                                       value="<?= e($editMatch['match_order'] ?? 1) ?>">
                            </div>
                        </div>

                        <?php
                        $slotDefs = [
                            1 => ['participant' => $editMatch['slot1_participant_id'] ?? null, 'source' => $editMatch['slot1_source_match_id'] ?? null],
                            2 => ['participant' => $editMatch['slot2_participant_id'] ?? null, 'source' => $editMatch['slot2_source_match_id'] ?? null],
                        ];
                        ?>
                        <div class="row g-3 mb-3">
                            <?php foreach ($slotDefs as $slotNum => $slot): ?>
                                <div class="col-md-6">
                                    <div class="border rounded-3 p-3 h-100">
                                        <h6 class="fw-bold mb-2">Slot <?= $slotNum ?></h6>
                                        <div class="mb-2">
                                            <select name="slot<?= $slotNum ?>_participant_id" class="form-select form-select-sm mb-1">
                                                <option value="">-- Peserta langsung: pilih --</option>
                                                <?php foreach ($participants as $p): ?>
                                                    <option value="<?= (int)$p['id'] ?>" <?= (string)$slot['participant'] === (string)$p['id'] ? 'selected' : '' ?>>
                                                        <?= e($p['player_name']) ?><?= $p['partner_name'] ? ' / ' . e($p['partner_name']) : '' ?>
                                                        <?= $p['seed_number'] !== null ? ' (seed ' . (int)$p['seed_number'] . ')' : '' ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="text-center text-muted small my-1">-- atau --</div>
                                            <select name="slot<?= $slotNum ?>_source_match_id" class="form-select form-select-sm">
                                                <option value="">-- Pemenang dari match lain: pilih --</option>
                                                <?php foreach ($matchOptions as $mo): ?>
                                                    <?php if ($editMatch && (int)$mo['id'] === (int)$editMatch['id']) continue; ?>
                                                    <option value="<?= (int)$mo['id'] ?>" <?= (string)$slot['source'] === (string)$mo['id'] ? 'selected' : '' ?>>
                                                        Pemenang <?= e($mo['round_name']) ?> #<?= (int)$mo['match_order'] ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <p class="text-muted small mb-0">Isi salah satu saja. Kosongkan keduanya untuk BYE.</p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small">Tanggal</label>
                                <input type="date" name="match_date" class="form-control" value="<?= e($editMatch['match_date'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Jam</label>
                                <input type="time" name="match_time" class="form-control" value="<?= e($editMatch['match_time'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Lapangan / Court</label>
                                <input type="text" name="court" class="form-control" maxlength="50" value="<?= e($editMatch['court'] ?? '') ?>" placeholder="e.g. Lapangan 2">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Status</label>
                                <select name="status" class="form-select">
                                    <?php foreach (BRACKET_MATCH_STATUS as $key => $label): ?>
                                        <option value="<?= e($key) ?>" <?= ($editMatch['status'] ?? 'scheduled') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small">Skor <span class="text-muted">(opsional)</span></label>
                                <input type="text" name="score" class="form-control" maxlength="50" value="<?= e($editMatch['score'] ?? '') ?>" placeholder="e.g. 21-15, 21-18">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Pemenang</label>
                                <select name="winner_slot" class="form-select">
                                    <option value="">-- Belum ditentukan --</option>
                                    <option value="1" <?= (string)($editMatch['winner_slot'] ?? '') === '1' ? 'selected' : '' ?>>Slot 1</option>
                                    <option value="2" <?= (string)($editMatch['winner_slot'] ?? '') === '2' ? 'selected' : '' ?>>Slot 2</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">Catatan <span class="text-muted">(opsional)</span></label>
                            <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($editMatch['notes'] ?? '') ?>">
                        </div>

                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i><?= $editMatch ? 'Update Match' : 'Simpan Match' ?></button>
                        <?php if ($editMatch): ?>
                            <a href="bracket.php?event_id=<?= (int)$eventId ?>&category=<?= urlencode($category) ?>" class="btn btn-outline-secondary">Batal</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== Match List (per round, with quick actions) ===== -->
    <?php if (!empty($rounds)): ?>
    <div class="card mt-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-list-check me-2"></i>Daftar Match</h5>
            <?php foreach ($rounds as $roundNumber => $matches): ?>
                <h6 class="fw-bold text-muted mt-3"><?= e($matches[0]['round_name']) ?></h6>
                <div class="table-responsive mb-2">
                    <table class="table table-modern align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Slot 1</th>
                                <th>Slot 2</th>
                                <th>Jadwal</th>
                                <th>Status</th>
                                <th>Skor</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matches as $m): ?>
                                <?php $winner = (int)($m['winner_slot'] ?? 0); ?>
                                <tr>
                                    <td><?= (int)$m['match_order'] ?></td>
                                    <td class="<?= $winner === 1 ? 'fw-bold text-success' : '' ?>"><?= e($m['slot1']['label']) ?></td>
                                    <td class="<?= $winner === 2 ? 'fw-bold text-success' : '' ?>"><?= e($m['slot2']['label']) ?></td>
                                    <td class="small">
                                        <?php if (!empty($m['match_date'])): ?>
                                            <?= date('d M Y', strtotime($m['match_date'])) ?>
                                            <?= !empty($m['match_time']) ? ', ' . date('H:i', strtotime($m['match_time'])) : '' ?>
                                            <?= !empty($m['court']) ? '<div class="text-muted">' . e($m['court']) . '</div>' : '' ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= get_bracket_status_badge_class($m['status']) ?>"><?= e(BRACKET_MATCH_STATUS[$m['status']]) ?></span></td>
                                    <td class="small"><?= e($m['score'] ?: '-') ?></td>
                                    <td class="text-end">
                                        <?php if ($m['status'] === 'scheduled'): ?>
                                            <form action="bracket_set_status.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="match_id" value="<?= (int)$m['id'] ?>">
                                                <input type="hidden" name="event_id" value="<?= (int)$eventId ?>">
                                                <input type="hidden" name="category" value="<?= e($category) ?>">
                                                <input type="hidden" name="status" value="ongoing">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Mulai (tandai sedang berlangsung)">
                                                    <i class="bi bi-play-fill"></i>
                                                </button>
                                            </form>
                                        <?php elseif ($m['status'] === 'ongoing'): ?>
                                            <form action="bracket_set_status.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="match_id" value="<?= (int)$m['id'] ?>">
                                                <input type="hidden" name="event_id" value="<?= (int)$eventId ?>">
                                                <input type="hidden" name="category" value="<?= e($category) ?>">
                                                <input type="hidden" name="status" value="scheduled">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Batalkan status live">
                                                    <i class="bi bi-pause-fill"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <a href="bracket.php?event_id=<?= (int)$eventId ?>&category=<?= urlencode($category) ?>&edit_match=<?= (int)$m['id'] ?>#top"
                                           class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil-square"></i></a>
                                        <a href="#" class="btn btn-sm btn-outline-danger btn-delete"
                                           data-form-id="deleteMatchForm<?= (int)$m['id'] ?>"
                                           data-name="match ini (<?= e($m['slot1']['label']) ?> vs <?= e($m['slot2']['label']) ?>)">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                        <form id="deleteMatchForm<?= (int)$m['id'] ?>" action="bracket_delete_match.php" method="POST" class="d-none">
                                            <input type="hidden" name="match_id" value="<?= (int)$m['id'] ?>">
                                            <input type="hidden" name="event_id" value="<?= (int)$eventId ?>">
                                            <input type="hidden" name="category" value="<?= e($category) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ===== Visual Bracket ===== -->
    <div class="card mt-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-diagram-3 me-2"></i>Bagan Visual</h5>
            <?php render_bracket_html($rounds); ?>
        </div>
    </div>
</main>

<script src="<?= BASE_URL ?>/assets/js/bracket.js"></script>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="deleteItemName"></strong>?
                Any later match built on "winner of this match" will show as pending again.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
