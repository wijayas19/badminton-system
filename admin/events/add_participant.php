<?php
/**
 * admin/events/add_participant.php
 * Enters a player into a category of an event, optionally with a
 * doubles partner and their achievement (how far they got).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$eventId = (int)($_POST['event_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: view.php?id=' . $eventId);
    exit;
}

if ($eventId <= 0) {
    set_flash('error', 'Invalid event.');
    header('Location: index.php');
    exit;
}

$playerId = (int)($_POST['player_id'] ?? 0);
$category = clean_input($_POST['category'] ?? '');
$partnerId = ($_POST['partner_id'] ?? '') !== '' ? (int)$_POST['partner_id'] : null;
$seedNumber = ($_POST['seed_number'] ?? '') !== '' ? (int)$_POST['seed_number'] : null;
$achievement = clean_input($_POST['achievement'] ?? '');
$notes = clean_input($_POST['notes'] ?? '');

$errors = [];
if ($playerId <= 0) $errors[] = 'Please select a player.';
if ($category === '') $errors[] = 'Category is required.';
if ($partnerId !== null && $partnerId === $playerId) $errors[] = 'Partner cannot be the same player.';

if (empty($errors)) {
    $achievementValue = $achievement !== '' ? $achievement : null;
    $notesValue = $notes !== '' ? $notes : null;

    $stmt = $conn->prepare("INSERT INTO event_participants (event_id, player_id, category, partner_id, seed_number, achievement, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE partner_id = VALUES(partner_id), seed_number = VALUES(seed_number), achievement = VALUES(achievement), notes = VALUES(notes)");
    $stmt->bind_param('iisiiss', $eventId, $playerId, $category, $partnerId, $seedNumber, $achievementValue, $notesValue);
    if ($stmt->execute()) {
        set_flash('success', 'Participant added successfully.');
    } else {
        set_flash('error', 'Failed to add participant. Please try again.');
    }
    $stmt->close();
} else {
    set_flash('error', implode(' ', $errors));
}

header('Location: view.php?id=' . $eventId);
exit;
