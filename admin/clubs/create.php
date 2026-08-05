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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $clubName = clean_input($_POST['club_name'] ?? '');
        $city = clean_input($_POST['city'] ?? '');

        if ($clubName === '') $errors[] = 'Club name is required.';
        if ($city === '') $errors[] = 'City is required.';
        if (mb_strlen($clubName) > 150) $errors[] = 'Club name is too long.';

        if (empty($errors)) {
            $stmt = $conn->prepare("INSERT INTO clubs (club_name, city) VALUES (?, ?)");
            $stmt->bind_param('ss', $clubName, $city);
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
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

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

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
