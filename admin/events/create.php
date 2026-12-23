<?php
/**
 * admin/events/create.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Add Event';
$activeMenu = 'events';

$errors = [];
$eventName = '';
$location = '';
$startDate = '';
$endDate = '';
$description = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $eventName = clean_input($_POST['event_name'] ?? '');
        $location = clean_input($_POST['location'] ?? '');
        $startDate = clean_input($_POST['start_date'] ?? '');
        $endDate = clean_input($_POST['end_date'] ?? '');
        $description = clean_input($_POST['description'] ?? '');

        if ($eventName === '') $errors[] = 'Event name is required.';
        if (mb_strlen($eventName) > 191) $errors[] = 'Event name is too long.';
        if ($startDate === '' || !DateTime::createFromFormat('Y-m-d', $startDate)) {
            $errors[] = 'A valid start date is required.';
        }
        if ($endDate !== '') {
            if (!DateTime::createFromFormat('Y-m-d', $endDate)) {
                $errors[] = 'End date is invalid.';
            } elseif ($startDate !== '' && $endDate < $startDate) {
                $errors[] = 'End date cannot be before the start date.';
            }
        }

        $bannerFilename = null;
        $uploadError = null;
        if (!empty($_FILES['banner']['name'])) {
            $bannerFilename = handle_image_upload($_FILES['banner'], EVENT_UPLOAD_DIR, 'event', $uploadError);
            if ($bannerFilename === false) {
                $errors[] = $uploadError;
            }
        }

        if (empty($errors)) {
            $slug = get_unique_slug($conn, 'events', $eventName);
            $endDateValue = $endDate !== '' ? $endDate : null;
            $stmt = $conn->prepare("INSERT INTO events (event_name, slug, location, start_date, end_date, description, banner)
                                     VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssss', $eventName, $slug, $location, $startDate, $endDateValue, $description, $bannerFilename);
            if ($stmt->execute()) {
                $newEventId = $stmt->insert_id;
                set_flash('success', 'Event added successfully. You can now add participants.');
                header('Location: view.php?id=' . $newEventId);
                exit;
            } else {
                $errors[] = 'Failed to save event. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-calendar-plus me-2"></i>Add Event</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label class="form-label">Event Name <span class="text-danger">*</span></label>
                            <input type="text" name="event_name" class="form-control" required maxlength="191"
                                   placeholder="e.g. Tarkam Championship Series A" value="<?= e($eventName) ?>">
                            <div class="invalid-feedback">Event name is required.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Location</label>
                            <input type="text" name="location" class="form-control" maxlength="191"
                                   placeholder="e.g. GOR Bulutangkis Jaya, Jakarta" value="<?= e($location) ?>">
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Start Date <span class="text-danger">*</span></label>
                                <input type="date" name="start_date" class="form-control" required value="<?= e($startDate) ?>">
                                <div class="invalid-feedback">Start date is required.</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">End Date <span class="text-muted small">(optional)</span></label>
                                <input type="date" name="end_date" class="form-control" value="<?= e($endDate) ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Description <span class="text-muted small">(optional)</span></label>
                            <textarea name="description" class="form-control" rows="4" maxlength="2000"><?= e($description) ?></textarea>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Event Banner <span class="text-muted small">(shown on the event card, like an article thumbnail)</span></label><br>
                            <img id="photoPreview" src="<?= BASE_URL ?>/assets/img/article-placeholder.svg"
                                 class="photo-preview mb-2" style="width:100%;height:160px;object-fit:cover;border-radius:.5rem;" alt="Preview">
                            <label class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-image me-1"></i>Choose Banner
                                <input type="file" id="photoInput" name="banner" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                            <div class="form-text">JPG/PNG, max 2MB. Recommended 16:9.</div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
