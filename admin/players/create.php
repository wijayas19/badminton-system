<?php
/**
 * admin/players/create.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Add Player';
$activeMenu = 'players';

$clubs = $conn->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC");

$errors = [];
$fullName = '';
$gender = '';
$birthDate = '';
$phone = '';
$address = '';
$clubId = '';
$grades = []; // category => grade letter, filled from POST or defaults

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $fullName = clean_input($_POST['full_name'] ?? '');
        $gender = in_array($_POST['gender'] ?? '', ['Male', 'Female'], true) ? $_POST['gender'] : '';
        $birthDate = clean_input($_POST['birth_date'] ?? '');
        $phone = clean_input($_POST['phone'] ?? '');
        $address = clean_input($_POST['address'] ?? '');
        $clubId = ($_POST['club_id'] ?? '') !== '' ? (int)$_POST['club_id'] : null;

        // ----- Grade per category (manual, set at registration) -----
        // Only the active categories get a form field (see ELO_CATEGORIES_ACTIVE
        // in config.php); the disabled ones (Singles, Mixed Doubles, Women's
        // Doubles Junior) just fall back to the default grade via
        // initialize_player_grades() below.
        foreach (array_keys(ELO_CATEGORIES_ACTIVE) as $catKey) {
            $grades[$catKey] = sanitize_grade($_POST['grade'][$catKey] ?? null);
        }

        // ----- Server-side validation -----
        if ($fullName === '') $errors[] = 'Full name is required.';
        if ($gender === '') $errors[] = 'Gender is required.';
        if ($birthDate === '') {
            $errors[] = 'Birth date is required.';
        } elseif (!DateTime::createFromFormat('Y-m-d', $birthDate)) {
            $errors[] = 'Birth date is invalid.';
        } elseif (strtotime($birthDate) > time()) {
            $errors[] = 'Birth date cannot be in the future.';
        }
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $phone)) {
            $errors[] = 'Phone number format is invalid.';
        }

        // ----- Photo upload -----
        $photoFilename = null;
        $uploadError = null;
        if (!empty($_FILES['photo']['name'])) {
            $photoFilename = handle_photo_upload($_FILES['photo'], $uploadError);
            if ($photoFilename === false) {
                $errors[] = $uploadError;
            }
        }

        if (empty($errors)) {
            $slug = get_unique_slug($conn, 'players', $fullName);
            $stmt = $conn->prepare("INSERT INTO players (club_id, photo, full_name, slug, gender, birth_date, phone, address)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('isssssss', $clubId, $photoFilename, $fullName, $slug, $gender, $birthDate, $phone, $address);
            if ($stmt->execute()) {
                $newPlayerId = $stmt->insert_id;
                initialize_player_grades($conn, $newPlayerId, $grades);
                sync_player_category_ratings($conn, $newPlayerId, $gender);
                set_flash('success', 'Player added successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to save player. Please try again.';
            }
            $stmt->close();
        }
    }
}

if (empty($grades)) {
    foreach (array_keys(ELO_CATEGORIES) as $catKey) {
        $grades[$catKey] = PLAYER_GRADE_DEFAULT;
    }
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <h3 class="fw-bold mb-4"><i class="bi bi-person-plus me-2"></i>Add Player</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="row">
                    <div class="col-md-3 text-center mb-3">
                        <img id="photoPreview" src="<?= BASE_URL ?>/assets/img/default-avatar.svg"
                             class="photo-preview mb-2" alt="Preview">
                        <div>
                            <label class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-camera me-1"></i>Choose Photo
                                <input type="file" id="photoInput" name="photo" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                        </div>
                        <div class="form-text">JPG/PNG, max 2MB</div>
                    </div>

                    <div class="col-md-9">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="full_name" class="form-control" required maxlength="150"
                                       value="<?= e($fullName) ?>">
                                <div class="invalid-feedback">Full name is required.</div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Gender <span class="text-danger">*</span></label>
                                <select name="gender" class="form-select" required>
                                    <option value="" disabled <?= $gender === '' ? 'selected' : '' ?>>Select gender</option>
                                    <option value="Male" <?= $gender === 'Male' ? 'selected' : '' ?>>Male</option>
                                    <option value="Female" <?= $gender === 'Female' ? 'selected' : '' ?>>Female</option>
                                </select>
                                <div class="invalid-feedback">Please select a gender.</div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Birth Date <span class="text-danger">*</span></label>
                                <input type="date" name="birth_date" class="form-control" required
                                       max="<?= date('Y-m-d') ?>" value="<?= e($birthDate) ?>">
                                <div class="invalid-feedback">Birth date is required.</div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" maxlength="20"
                                       placeholder="e.g. 0812xxxxxxx" value="<?= e($phone) ?>">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Club</label>
                                <select name="club_id" class="form-select">
                                    <option value="">-- No Club --</option>
                                    <?php while ($c = $clubs->fetch_assoc()): ?>
                                        <option value="<?= (int)$c['id'] ?>" <?= (string)$clubId === (string)$c['id'] ? 'selected' : '' ?>>
                                            <?= e($c['club_name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <div class="col-12 mb-3">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="3"><?= e($address) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <hr class="my-4">
                <h6 class="fw-bold mb-1"><i class="bi bi-award me-2"></i>Grade per Category</h6>
                <p class="text-muted small mb-3">
                    Grade is set manually here and only changes when an admin edits it later —
                    it is independent from the ELO rating number, which moves automatically from match results.
                </p>
                <div class="row">
                    <?php foreach (ELO_CATEGORIES_ACTIVE as $catKey => $catLabel):
                        $restrictedTo = $catKey === 'mens_doubles' ? 'Male' : ($catKey === 'womens_doubles' ? 'Female' : null);
                    ?>
                        <div class="col-md-3 col-6 mb-3 grade-field"<?= $restrictedTo ? ' data-requires-gender="' . e($restrictedTo) . '"' : '' ?>>
                            <label class="form-label"><?= e($catLabel) ?></label>
                            <select name="grade[<?= e($catKey) ?>]" class="form-select">
                                <?php foreach (PLAYER_GRADES as $g): ?>
                                    <option value="<?= e($g) ?>" <?= $grades[$catKey] === $g ? 'selected' : '' ?>>
                                        Grade <?= e($g) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($restrictedTo): ?>
                                <div class="form-text">Hanya untuk pemain <?= $restrictedTo === 'Male' ? 'putra' : 'putri' ?>.</div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <script>
                (function () {
                    var genderSelect = document.querySelector('select[name="gender"]');
                    var restrictedFields = document.querySelectorAll('.grade-field[data-requires-gender]');
                    function applyGenderRestriction() {
                        var gender = genderSelect.value;
                        restrictedFields.forEach(function (field) {
                            var requires = field.getAttribute('data-requires-gender');
                            var select = field.querySelector('select');
                            var applicable = gender === '' || gender === requires;
                            select.disabled = !applicable;
                            field.style.opacity = applicable ? '1' : '0.45';
                        });
                    }
                    genderSelect.addEventListener('change', applyGenderRestriction);
                    applyGenderRestriction();
                })();
                </script>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
