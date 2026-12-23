<?php
/**
 * admin/events/edit.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit Event';
$activeMenu = 'events';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid event.');
    header('Location: index.php');
    exit;
}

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

$errors = [];
$eventName = $event['event_name'];
$location = $event['location'];
$startDate = $event['start_date'];
$endDate = $event['end_date'];
$description = $event['description'];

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

        $removeBanner = isset($_POST['remove_banner']);
        $bannerFilename = $event['banner'];
        $uploadError = null;
        if (!empty($_FILES['banner']['name'])) {
            $newBanner = handle_image_upload($_FILES['banner'], EVENT_UPLOAD_DIR, 'event', $uploadError);
            if ($newBanner === false) {
                $errors[] = $uploadError;
            } elseif ($newBanner !== null) {
                delete_upload_file(EVENT_UPLOAD_DIR, $event['banner']);
                $bannerFilename = $newBanner;
            }
        } elseif ($removeBanner && $bannerFilename) {
            delete_upload_file(EVENT_UPLOAD_DIR, $bannerFilename);
            $bannerFilename = null;
        }

        if (empty($errors)) {
            $slug = ($eventName !== $event['event_name'])
                ? get_unique_slug($conn, 'events', $eventName, $id)
                : $event['slug'];
            $endDateValue = $endDate !== '' ? $endDate : null;

            $stmt = $conn->prepare("UPDATE events SET event_name=?, slug=?, location=?, start_date=?, end_date=?, description=?, banner=? WHERE id=?");
            $stmt->bind_param('sssssssi', $eventName, $slug, $location, $startDate, $endDateValue, $description, $bannerFilename, $id);
            if ($stmt->execute()) {
                set_flash('success', 'Event updated successfully.');
                header('Location: view.php?id=' . $id);
                exit;
            } else {
                $errors[] = 'Failed to update event. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit Event</h3>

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
                                   value="<?= e($eventName) ?>">
                            <div class="invalid-feedback">Event name is required.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Location</label>
                            <input type="text" name="location" class="form-control" maxlength="191" value="<?= e($location) ?>">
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
                            <img id="photoPreview" src="<?= $event['banner'] ? e(EVENT_UPLOAD_URL . $event['banner']) : BASE_URL . '/assets/img/article-placeholder.svg' ?>"
                                 class="photo-preview mb-2" style="width:100%;height:160px;object-fit:cover;border-radius:.5rem;" alt="Preview">
                            <label class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-image me-1"></i>Change Banner
                                <input type="file" id="photoInput" name="banner" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                            <?php if ($event['banner']): ?>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="remove_banner" id="removeBanner" value="1">
                                    <label class="form-check-label small" for="removeBanner">Remove current banner</label>
                                </div>
                            <?php endif; ?>
                            <div class="form-text">JPG/PNG, max 2MB. Recommended 16:9.</div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="view.php?id=<?= (int)$id ?>" class="btn btn-outline-secondary">Cancel</a>
                <a href="<?= BASE_URL ?>/event/<?= e($event['slug']) ?>" target="_blank" class="btn btn-outline-secondary">
                    <i class="bi bi-box-arrow-up-right me-1"></i>View Public Page
                </a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
