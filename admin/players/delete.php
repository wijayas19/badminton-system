<?php
/**
 * admin/players/delete.php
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
    // Fetch photo filename first so we can remove the file from disk
    $stmt = $conn->prepare("SELECT photo FROM players WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $player = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM players WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        if ($player) {
            delete_photo_file($player['photo']);
        }
        set_flash('success', 'Player deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete player.');
    }
    $stmt->close();
}

header('Location: index.php');
exit;
