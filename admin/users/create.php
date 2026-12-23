<?php
/**
 * admin/users/create.php
 * Create a new administrator (full access) user account.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Add User';
$activeMenu = 'users';

$errors = [];
$username = '';
$fullname = '';
$role = 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $username = clean_input($_POST['username'] ?? '');
        $fullname = clean_input($_POST['fullname'] ?? '');
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';
        $role = 'admin';

        if ($username === '') $errors[] = 'Username is required.';
        if (!preg_match('/^[a-zA-Z0-9_.]+$/', $username)) $errors[] = 'Username may only contain letters, numbers, underscores, and dots.';
        if (mb_strlen($username) > 50) $errors[] = 'Username is too long.';
        if ($fullname === '') $errors[] = 'Full name is required.';
        if (mb_strlen($fullname) > 100) $errors[] = 'Full name is too long.';
        if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
        if ($password !== $passwordConfirm) $errors[] = 'Password confirmation does not match.';

        if (empty($errors)) {
            // Ensure username is unique
            $checkStmt = $conn->prepare("SELECT id FROM admins WHERE username = ? LIMIT 1");
            $checkStmt->bind_param('s', $username);
            $checkStmt->execute();
            if ($checkStmt->get_result()->fetch_assoc()) {
                $errors[] = 'That username is already taken.';
            }
            $checkStmt->close();
        }

        if (empty($errors)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO admins (username, password, fullname, role) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('ssss', $username, $hash, $fullname, $role);
            if ($stmt->execute()) {
                set_flash('success', 'User added successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to save user. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-person-plus-fill me-2"></i>Add User</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="mb-3">
                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="fullname" class="form-control" required maxlength="100"
                           value="<?= e($fullname) ?>">
                    <div class="invalid-feedback">Full name is required.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Username <span class="text-danger">*</span></label>
                    <input type="text" name="username" class="form-control" required maxlength="50"
                           pattern="[a-zA-Z0-9_.]+" autocomplete="off"
                           value="<?= e($username) ?>">
                    <div class="form-text">Letters, numbers, underscores, and dots only.</div>
                    <div class="invalid-feedback">Username is required.</div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Password <span class="text-danger">*</span></label>
                        <input type="password" name="password" class="form-control" required minlength="6" autocomplete="new-password">
                        <div class="form-text">Minimum 6 characters.</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                        <input type="password" name="password_confirm" class="form-control" required minlength="6" autocomplete="new-password">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label d-block">Role <span class="text-danger">*</span></label>

                    <div class="form-check border rounded p-3 mb-2 <?= $role === 'admin' ? 'border-primary' : '' ?>">
                        <input class="form-check-input" type="radio" name="role" id="roleAdmin" value="admin"
                               <?= $role === 'admin' ? 'checked' : '' ?>>
                        <label class="form-check-label w-100" for="roleAdmin">
                            <span class="fw-medium"><i class="bi bi-shield-lock-fill me-1 text-primary"></i>Administrator</span>
                            <br><span class="text-muted small">Full access to the entire admin panel.</span>
                        </label>
                    </div>

                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
