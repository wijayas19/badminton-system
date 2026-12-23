<?php
/**
 * admin/events/challonge_save.php
 * Attach a Challonge share link to an event (optionally to one category).
 * No Challonge account/API key needed — only the public link is stored.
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

$stmt = $conn->prepare("SELECT id FROM events WHERE id = ?");
$stmt->bind_param('i', $eventId);
$stmt->execute();
$exists = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$exists) {
    set_flash('error', 'Event not found.');
    header('Location: index.php');
    exit;
}

$parsed = challonge_parse_url((string)($_POST['challonge_url'] ?? ''));
if (!$parsed) {
    set_flash('error', 'Link Challonge tidak valid. Contoh: https://challonge.com/namaturnamen');
    header('Location: ' . $back);
    exit;
}

$category = clean_input($_POST['category'] ?? '');
$title = mb_substr(clean_input($_POST['title'] ?? ''), 0, 150);
$url = $parsed['view_url']; // normalized, stored without /module etc.

$stmt = $conn->prepare("INSERT INTO event_challonge_links (event_id, category, title, challonge_url, sort_order)
                        VALUES (?, NULLIF(?, ''), ?, ?, 0)");
$stmt->bind_param('isss', $eventId, $category, $title, $url);
if ($stmt->execute()) {
    set_flash('success', 'Link Challonge ditambahkan.');
} else {
    set_flash('error', 'Gagal menyimpan link Challonge. Pastikan migrasi database sudah dijalankan.');
}
$stmt->close();
header('Location: ' . $back);
exit;
