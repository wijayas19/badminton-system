<?php
/**
 * admin/clubs/delete.php
 * Deletes a club (players referencing it will have club_id set to NULL,
 * per the ON DELETE SET NULL foreign key defined in database.sql).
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
    $stmt = $conn->prepare("DELETE FROM clubs WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        set_flash('success', 'Club deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete club.');
    }
    $stmt->close();
}

header('Location: index.php');
exit;
