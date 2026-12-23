<?php
/**
 * admin/users/delete.php
 * Deletes a user account. Two safety rules are enforced:
 *   1. You cannot delete your own account.
 *   2. The last remaining "admin" account cannot be deleted (the
 *      system must always keep at least one full admin able to log in).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: index.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

if ($id > 0) {
    if ($id === (int)$_SESSION['admin_id']) {
        set_flash('error', 'You cannot delete your own account.');
        header('Location: index.php');
        exit;
    }

    $stmt = $conn->prepare("SELECT role FROM admins WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $target = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$target) {
        set_flash('error', 'User not found.');
        header('Location: index.php');
        exit;
    }

    if ($target['role'] === 'admin') {
        $adminCountResult = $conn->query("SELECT COUNT(*) AS total FROM admins WHERE role = 'admin'");
        $adminCount = (int)$adminCountResult->fetch_assoc()['total'];
        if ($adminCount <= 1) {
            set_flash('error', 'Cannot delete the last remaining Administrator account.');
            header('Location: index.php');
            exit;
        }
    }

    $stmt = $conn->prepare("DELETE FROM admins WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        set_flash('success', 'User deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete user.');
    }
    $stmt->close();
}

header('Location: index.php');
exit;
