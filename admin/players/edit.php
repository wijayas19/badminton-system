<?php
/**
 * admin/players/edit.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit Player';
$activeMenu = 'players';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid player.');
    header('Location: index.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM players WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$player = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$player) {
    set_flash('error', 'Player not found.');
    header('Location: index.php');
    exit;
}

$clubs = $conn->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC");

$errors = [];
$fullName = $player['full_name'];
$gender = $player['gender'];
$birthDate = $player['birth_date'];
$phone = $player['phone'];
$address = $player['address'];
$clubId = $player['club_id'];
$currentPhoto = $player['photo'];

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
        $removePhoto = isset($_POST['remove_photo']);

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

        // ----- Photo handling -----
        $newPhoto = $currentPhoto;
        $uploadError = null;
        if (!empty($_FILES['photo']['name'])) {
            $uploaded = handle_photo_upload($_FILES['photo'], $uploadError);
            if ($uploaded === false) {
                $errors[] = $uploadError;
            } elseif ($uploaded !== null) {
                delete_photo_file($currentPhoto);
                $newPhoto = $uploaded;
            }
        } elseif ($removePhoto) {
            delete_photo_file($currentPhoto);
            $newPhoto = null;
        }

        if (empty($errors)) {
            $stmt = $conn->prepare("UPDATE players SET club_id=?, photo=?, full_name=?, gender=?, birth_date=?, phone=?, address=? WHERE id=?");
            $stmt->bind_param('issssssi', $clubId, $newPhoto, $fullName, $gender, $birthDate, $phone, $address, $id);
            if ($stmt->execute()) {
                set_flash('success', 'Player updated successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to update player. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit Player</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="row">
                    <div class="col-md-3 text-center mb-3">
                        <img id="photoPreview"
                             src="<?= $currentPhoto ? e(UPLOAD_URL . $currentPhoto) : BASE_URL . '/assets/img/default-avatar.svg' ?>"
                             class="photo-preview mb-2" alt="Preview">
                        <div>
                            <label class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-camera me-1"></i>Change Photo
                                <input type="file" id="photoInput" name="photo" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                        </div>
                        <?php if ($currentPhoto): ?>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" name="remove_photo" id="removePhoto">
                                <label class="form-check-label small" for="removePhoto">Remove current photo</label>
                            </div>
                        <?php endif; ?>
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
                                    <option value="Male" <?= $gender === 'Male' ? 'selected' : '' ?>>Male</option>
                                    <option value="Female" <?= $gender === 'Female' ? 'selected' : '' ?>>Female</option>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Birth Date <span class="text-danger">*</span></label>
                                <input type="date" name="birth_date" class="form-control" required
                                       max="<?= date('Y-m-d') ?>" value="<?= e($birthDate) ?>">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" maxlength="20"
                                       value="<?= e($phone) ?>">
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

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
