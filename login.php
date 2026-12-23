<?php
/**
 * login.php
 * Secure admin login page.
 */
require_once __DIR__ . '/config/config.php';

// Already logged in? Go straight to the right landing page.
if (isset($_SESSION['admin_id'])) {
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $username = clean_input($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $errors[] = 'Username and password are required.';
        } else {
            $stmt = $conn->prepare("SELECT id, username, password, fullname, role FROM admins WHERE username = ? LIMIT 1");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $admin = $result->fetch_assoc();
            $stmt->close();

            // Legacy "kasir" (Shuttlecock-only) accounts have nothing left to access.
            if ($admin && ($admin['role'] ?? 'admin') === 'kasir') {
                $errors[] = 'This account type is no longer active. Please contact an administrator.';
            } elseif ($admin && password_verify($password, $admin['password'])) {
                // Prevent session fixation
                session_regenerate_id(true);

                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_fullname'] = $admin['fullname'];
                $_SESSION['admin_role'] = $admin['role'] ?? 'admin';
                $_SESSION['last_activity'] = time();

                header('Location: ' . BASE_URL . '/pages/dashboard.php');
                exit;
            } else {
                $errors[] = 'Invalid username or password.';
            }
        }
    }
}

$csrfToken = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card shadow-lg">
        <div class="text-center mb-4">
            <i class="bi bi-trophy-fill text-primary" style="font-size:2.5rem;"></i>
            <h4 class="fw-bold mt-2 mb-0"><?= e(APP_NAME) ?></h4>
            <p class="text-muted small">Sign in to manage clubs & players</p>
        </div>

        <?php if (isset($_GET['timeout'])): ?>
            <div class="alert alert-warning">Your session has expired. Please log in again.</div>
        <?php endif; ?>

        <?php foreach ($errors as $error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endforeach; ?>

        <form method="POST" class="needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" name="username" class="form-control" required autofocus
                       value="<?= e($_POST['username'] ?? '') ?>">
                <div class="invalid-feedback">Username is required.</div>
            </div>

            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required>
                <div class="invalid-feedback">Password is required.</div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">
                <i class="bi bi-box-arrow-in-right me-1"></i> Login
            </button>
        </form>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
</body>
</html>
