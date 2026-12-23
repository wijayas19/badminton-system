<?php
/**
 * admin/events/edit_participant.php
 * Edit an existing participant entry (category, partner, achievement, notes).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit Participant';
$activeMenu = 'events';

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT ep.*, p.full_name FROM event_participants ep
                         JOIN players p ON ep.player_id = p.id WHERE ep.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$participant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$participant) {
    set_flash('error', 'Participant entry not found.');
    header('Location: index.php');
    exit;
}

$eventId = (int)$participant['event_id'];

$stmt = $conn->prepare("SELECT event_name FROM events WHERE id = ?");
$stmt->bind_param('i', $eventId);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

$playerList = $conn->query("SELECT id, full_name FROM players WHERE id != {$participant['player_id']} ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

$errors = [];
$category = $participant['category'];
$partnerId = $participant['partner_id'];
$seedNumber = $participant['seed_number'];
$achievement = $participant['achievement'];
$notes = $participant['notes'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $category = clean_input($_POST['category'] ?? '');
        $partnerId = ($_POST['partner_id'] ?? '') !== '' ? (int)$_POST['partner_id'] : null;
        $seedNumber = ($_POST['seed_number'] ?? '') !== '' ? (int)$_POST['seed_number'] : null;
        $achievement = clean_input($_POST['achievement'] ?? '');
        $notes = clean_input($_POST['notes'] ?? '');

        if ($category === '') $errors[] = 'Category is required.';
        if ($partnerId !== null && $partnerId === (int)$participant['player_id']) {
            $errors[] = 'Partner cannot be the same player.';
        }

        if (empty($errors)) {
            $achievementValue = $achievement !== '' ? $achievement : null;
            $notesValue = $notes !== '' ? $notes : null;

            $stmt = $conn->prepare("UPDATE event_participants SET category=?, partner_id=?, seed_number=?, achievement=?, notes=? WHERE id=?");
            $stmt->bind_param('siissi', $category, $partnerId, $seedNumber, $achievementValue, $notesValue, $id);
            if ($stmt->execute()) {
                set_flash('success', 'Participant entry updated successfully.');
                header('Location: view.php?id=' . $eventId);
                exit;
            } else {
                $errors[] = 'Failed to update. Please try again.';
            }
            $stmt->close();
        }
    }
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit Participant</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <p class="text-muted mb-3">
                Event: <strong><?= e($event['event_name'] ?? '-') ?></strong> &middot;
                Player: <strong><?= e($participant['full_name']) ?></strong>
            </p>
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="mb-3">
                    <label class="form-label">Category <span class="text-danger">*</span></label>
                    <select name="category" class="form-select" required>
                        <option value="" disabled <?= $category === '' ? 'selected' : '' ?>>Pilih kategori...</option>
                        <?php foreach (EVENT_CATEGORY_GROUPS as $groupLabel => $options): ?>
                            <optgroup label="<?= e($groupLabel) ?>">
                                <?php foreach ($options as $c): ?>
                                    <option value="<?= e($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                        <?php if ($category !== '' && !in_array($category, EVENT_CATEGORY_SUGGESTIONS, true)): ?>
                            <optgroup label="Nilai lama (tidak baku)">
                                <option value="<?= e($category) ?>" selected><?= e($category) ?> — perbaiki ke kategori baku di atas</option>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <div class="invalid-feedback">Category is required.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Partner <span class="text-muted small">(if doubles)</span></label>
                    <select name="partner_id" class="form-select">
                        <option value="">-- None --</option>
                        <?php foreach ($playerList as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= (string)$partnerId === (string)$p['id'] ? 'selected' : '' ?>>
                                <?= e($p['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Seed / Draw Number <span class="text-muted small">(urutan di "daftar pasangan")</span></label>
                    <input type="number" name="seed_number" class="form-control" min="1" value="<?= e($seedNumber ?? '') ?>">
                </div>

                <div class="mb-3">
                    <label class="form-label">Achievement <span class="text-muted small">(how far they got)</span></label>
                    <input type="text" name="achievement" class="form-control" list="achievementSuggestions"
                           maxlength="100" value="<?= e($achievement) ?>">
                    <datalist id="achievementSuggestions">
                        <?php foreach (EVENT_ACHIEVEMENT_SUGGESTIONS as $a): ?>
                            <option value="<?= e($a) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="mb-3">
                    <label class="form-label">Notes <span class="text-muted small">(optional)</span></label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($notes) ?>">
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="view.php?id=<?= (int)$eventId ?>" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
