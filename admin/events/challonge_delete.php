<?php
/**
 * admin/events/challonge_delete.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$eventId = (int)($_POST['event_id'] ?? 0);
$back = 'view.php?id=' . $eventId . '#challonge';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: ' . $back);
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$stmt = $conn->prepare("DELETE FROM event_challonge_links WHERE id = ? AND event_id = ?");
$stmt->bind_param('ii', $id, $eventId);
$stmt->execute();
$stmt->close();
set_flash('success', 'Link Challonge dihapus.');
header('Location: ' . $back);
exit;
