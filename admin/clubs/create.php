<?php
/**
 * admin/clubs/create.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Add Club';
$activeMenu = 'clubs';

$errors = [];
$clubName = '';
$city = '';
$description = '';
$primaryColor = '#1d5fd6';
$secondaryColor = '#0b2c6b';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $clubName = clean_input($_POST['club_name'] ?? '');
        $city = clean_input($_POST['city'] ?? '');
        $description = clean_input($_POST['description'] ?? '');
        $primaryColor = clean_input($_POST['primary_color'] ?? '#1d5fd6');
        $secondaryColor = clean_input($_POST['secondary_color'] ?? '#0b2c6b');

        if ($clubName === '') $errors[] = 'Club name is required.';
        if ($city === '') $errors[] = 'City is required.';
        if (mb_strlen($clubName) > 150) $errors[] = 'Club name is too long.';
        if (!is_valid_hex_color($primaryColor)) $errors[] = 'Primary color must be a valid hex color.';
        if (!is_valid_hex_color($secondaryColor)) $errors[] = 'Secondary color must be a valid hex color.';

        $logoFilename = null;
        $uploadError = null;
        if (!empty($_FILES['logo']['name'])) {
            $logoFilename = handle_image_upload($_FILES['logo'], CLUB_UPLOAD_DIR, 'club', $uploadError);
            if ($logoFilename === false) {
                $errors[] = $uploadError;
            }
        }

        if (empty($errors)) {
            $slug = get_unique_slug($conn, 'clubs', $clubName);
            $stmt = $conn->prepare("INSERT INTO clubs (club_name, slug, city, description, logo, primary_color, secondary_color) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssss', $clubName, $slug, $city, $description, $logoFilename, $primaryColor, $secondaryColor);
            if ($stmt->execute()) {
                set_flash('success', 'Club added successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to save club. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-plus-circle me-2"></i>Add Club</h3>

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
                            <img id="photoPreview" src="<?= BASE_URL ?>/assets/img/default-avatar.svg"
                                 class="photo-preview mb-2" style="width:140px;height:140px;object-fit:contain;background:#f8f9fa;border:1px solid #eef0f4;border-radius:.75rem;padding:.5rem;" alt="Preview">
                            <label class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-image me-1"></i>Choose Logo
                                <input type="file" id="photoInput" name="logo" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                            <div class="form-text">JPG/PNG, max 2MB</div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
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
