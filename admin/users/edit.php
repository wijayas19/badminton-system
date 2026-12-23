<?php
/**
 * admin/users/edit.php
 * Edit an existing user's name/username/role, and optionally reset
 * their password. Two safety rules are enforced server-side:
 *   1. An admin cannot change their OWN role (avoids accidentally
 *      locking themselves out of user management).
 *   2. The last remaining "admin" account cannot be demoted to
 *      "kasir" (the system must always keep at least one full admin).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit User';
$activeMenu = 'users';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid user.');
    header('Location: index.php');
    exit;
}

// ----- Fetch existing user -----
$stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$editUser = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$editUser) {
    set_flash('error', 'User not found.');
    header('Location: index.php');
    exit;
}

$isSelf = ((int)$editUser['id'] === (int)$_SESSION['admin_id']);

// ----- Count how many admin-role accounts exist (for the "last admin" guard) -----
$adminCountResult = $conn->query("SELECT COUNT(*) AS total FROM admins WHERE role = 'admin'");
$adminCount = (int)$adminCountResult->fetch_assoc()['total'];

$errors = [];
$username = $editUser['username'];
$fullname = $editUser['fullname'];
$role = $editUser['role'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $username = clean_input($_POST['username'] ?? '');
        $fullname = clean_input($_POST['fullname'] ?? '');
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';
        $submittedRole = ($_POST['role'] ?? $editUser['role']) === 'admin' ? 'admin' : $editUser['role'];
        // An admin can never change their own role from this form.
        $role = $isSelf ? $editUser['role'] : $submittedRole;

        if ($username === '') $errors[] = 'Username is required.';
        if (!preg_match('/^[a-zA-Z0-9_.]+$/', $username)) $errors[] = 'Username may only contain letters, numbers, underscores, and dots.';
        if ($fullname === '') $errors[] = 'Full name is required.';
        if ($password !== '' && strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
        if ($password !== '' && $password !== $passwordConfirm) $errors[] = 'Password confirmation does not match.';

        if (empty($errors)) {
            $checkStmt = $conn->prepare("SELECT id FROM admins WHERE username = ? AND id != ? LIMIT 1");
            $checkStmt->bind_param('si', $username, $id);
            $checkStmt->execute();
            if ($checkStmt->get_result()->fetch_assoc()) {
                $errors[] = 'That username is already taken.';
            }
            $checkStmt->close();
        }

        // Guard: don't allow demoting the last remaining admin.
        if (empty($errors) && $editUser['role'] === 'admin' && $role === 'kasir' && $adminCount <= 1) {
            $errors[] = 'Cannot change role: at least one Administrator account must remain.';
        }

        if (empty($errors)) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE admins SET username = ?, fullname = ?, role = ?, password = ? WHERE id = ?");
                $stmt->bind_param('ssssi', $username, $fullname, $role, $hash, $id);
            } else {
                $stmt = $conn->prepare("UPDATE admins SET username = ?, fullname = ?, role = ? WHERE id = ?");
                $stmt->bind_param('sssi', $username, $fullname, $role, $id);
            }

            if ($stmt->execute()) {
                // Keep the session in sync if the admin just edited themselves.
                if ($isSelf) {
                    $_SESSION['admin_username'] = $username;
                    $_SESSION['admin_fullname'] = $fullname;
                }
                set_flash('success', 'User updated successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to update user. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit User</h3>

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
                    <div class="invalid-feedback">Username is required.</div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="password" class="form-control" minlength="6" autocomplete="new-password">
                        <div class="form-text">Leave blank to keep the current password.</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="password_confirm" class="form-control" minlength="6" autocomplete="new-password">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label d-block">Role <span class="text-danger">*</span></label>

                    <?php if ($isSelf): ?>
                        <div class="alert alert-light border small mb-2">
                            <i class="bi bi-info-circle me-1"></i>You can't change your own role.
                        </div>
                    <?php endif; ?>

                    <div class="form-check border rounded p-3 mb-2 <?= $role === 'admin' ? 'border-primary' : '' ?>">
                        <input class="form-check-input" type="radio" name="role" id="roleAdmin" value="admin"
                               <?= $role === 'admin' ? 'checked' : '' ?> <?= $isSelf ? 'disabled' : '' ?>>
                        <label class="form-check-label w-100" for="roleAdmin">
                            <span class="fw-medium"><i class="bi bi-shield-lock-fill me-1 text-primary"></i>Administrator</span>
                            <br><span class="text-muted small">Full access to the entire admin panel.</span>
                        </label>
                    </div>

                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
