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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $clubName = clean_input($_POST['club_name'] ?? '');
        $city = clean_input($_POST['city'] ?? '');

        if ($clubName === '') $errors[] = 'Club name is required.';
        if ($city === '') $errors[] = 'City is required.';

        if (empty($errors)) {
            $stmt = $conn->prepare("UPDATE clubs SET club_name = ?, city = ? WHERE id = ?");
            $stmt->bind_param('ssi', $clubName, $city, $id);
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

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
