<?php
/**
 * admin/clubs/edit.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit Club';
$activeMenu = 'clubs';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid club.');
    header('Location: index.php');
    exit;
}

// ----- Fetch existing club -----
$stmt = $conn->prepare("SELECT * FROM clubs WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$club = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$club) {
    set_flash('error', 'Club not found.');
    header('Location: index.php');
    exit;
}

$errors = [];
$clubName = $club['club_name'];
$city = $club['city'];
$description = $club['description'];
$primaryColor = $club['primary_color'] ?: '#1d5fd6';
$secondaryColor = $club['secondary_color'] ?: '#0b2c6b';
$removeLogo = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $clubName = clean_input($_POST['club_name'] ?? '');
        $city = clean_input($_POST['city'] ?? '');
        $description = clean_input($_POST['description'] ?? '');
        $primaryColor = clean_input($_POST['primary_color'] ?? '#1d5fd6');
        $secondaryColor = clean_input($_POST['secondary_color'] ?? '#0b2c6b');
        $removeLogo = isset($_POST['remove_logo']);

        if ($clubName === '') $errors[] = 'Club name is required.';
        if ($city === '') $errors[] = 'City is required.';
        if (!is_valid_hex_color($primaryColor)) $errors[] = 'Primary color must be a valid hex color.';
        if (!is_valid_hex_color($secondaryColor)) $errors[] = 'Secondary color must be a valid hex color.';

        $logoFilename = $club['logo'];
        $uploadError = null;
        if (!empty($_FILES['logo']['name'])) {
            $newLogo = handle_image_upload($_FILES['logo'], CLUB_UPLOAD_DIR, 'club', $uploadError);
            if ($newLogo === false) {
                $errors[] = $uploadError;
            } elseif ($newLogo !== null) {
                delete_upload_file(CLUB_UPLOAD_DIR, $club['logo']);
                $logoFilename = $newLogo;
            }
        } elseif ($removeLogo && $logoFilename) {
            delete_upload_file(CLUB_UPLOAD_DIR, $logoFilename);
            $logoFilename = null;
        }

        if (empty($errors)) {
            // Regenerate slug only if the club name actually changed
            $slug = ($clubName !== $club['club_name'])
                ? get_unique_slug($conn, 'clubs', $clubName, $id)
                : $club['slug'];

            $stmt = $conn->prepare("UPDATE clubs SET club_name = ?, slug = ?, city = ?, description = ?, logo = ?, primary_color = ?, secondary_color = ? WHERE id = ?");
            $stmt->bind_param('sssssssi', $clubName, $slug, $city, $description, $logoFilename, $primaryColor, $secondaryColor, $id);
            if ($stmt->execute()) {
                set_flash('success', 'Club updated successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to update club. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit Club</h3>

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
                            <label class="form-label">Club Name <span class="text-danger">*</span></label>
                            <input type="text" name="club_name" class="form-control" required maxlength="150"
                                   value="<?= e($clubName) ?>">
                            <div class="invalid-feedback">Club name is required.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">City <span class="text-danger">*</span></label>
                            <input type="text" name="city" class="form-control" required maxlength="100"
                                   value="<?= e($city) ?>">
                            <div class="invalid-feedback">City is required.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Description <span class="text-muted small">(shown on the public club page)</span></label>
                            <textarea name="description" class="form-control" rows="4" maxlength="1000"><?= e($description) ?></textarea>
                        </div>

                        <div class="row">
                            <div class="col-sm-6 mb-3">
                                <label class="form-label">Primary Color</label>
                                <div class="input-group">
                                    <input type="color" name="primary_color" class="form-control form-control-color" value="<?= e($primaryColor) ?>" title="Primary color">
                                    <input type="text" class="form-control" value="<?= e($primaryColor) ?>" disabled>
                                </div>
                                <div class="form-text">Used for this club's card accent and player photo borders.</div>
                            </div>
                            <div class="col-sm-6 mb-3">
                                <label class="form-label">Secondary Color</label>
                                <div class="input-group">
                                    <input type="color" name="secondary_color" class="form-control form-control-color" value="<?= e($secondaryColor) ?>" title="Secondary color">
                                    <input type="text" class="form-control" value="<?= e($secondaryColor) ?>" disabled>
                                </div>
                                <div class="form-text">Accent/ring color paired with the primary color.</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Club Logo <span class="text-muted small">(optional)</span></label><br>
                            <img id="photoPreview" src="<?= $club['logo'] ? e(CLUB_UPLOAD_URL . $club['logo']) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                                 class="photo-preview mb-2" style="width:140px;height:140px;object-fit:contain;background:#f8f9fa;border:1px solid #eef0f4;border-radius:.75rem;padding:.5rem;" alt="Preview">
                            <label class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-image me-1"></i>Change Logo
                                <input type="file" id="photoInput" name="logo" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                            <?php if ($club['logo']): ?>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="remove_logo" id="removeLogo" value="1">
                                    <label class="form-check-label small" for="removeLogo">Remove current logo</label>
                                </div>
                            <?php endif; ?>
                            <div class="form-text">JPG/PNG, max 2MB</div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-light border small mb-3">
                    Public page: <a href="<?= BASE_URL ?>/club/<?= e($club['slug']) ?>" target="_blank"><?= e(site_base_url() . '/club/' . $club['slug']) ?></a>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<script>
document.querySelectorAll('input[type=color]').forEach(function (colorInput) {
    var textInput = colorInput.closest('.input-group').querySelector('input[type=text]');
    colorInput.addEventListener('input', function () { textInput.value = colorInput.value; });
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
