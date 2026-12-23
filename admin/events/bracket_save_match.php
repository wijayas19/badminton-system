<?php
/**
 * admin/events/bracket_save_match.php
 * Creates or updates one bracket_matches row (add/edit match form on bracket.php).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$eventId = (int)($_POST['event_id'] ?? 0);
$category = clean_input($_POST['category'] ?? '');
$redirectBack = 'bracket.php?event_id=' . $eventId . '&category=' . urlencode($category);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Invalid request.');
    header('Location: ' . $redirectBack);
    exit;
}

if ($eventId <= 0 || $category === '') {
    set_flash('error', 'Invalid event or category.');
    header('Location: index.php');
    exit;
}

$matchId = (int)($_POST['match_id'] ?? 0);
$roundNumber = max(1, (int)($_POST['round_number'] ?? 1));
$roundName = clean_input($_POST['round_name'] ?? '');
$matchOrder = max(1, (int)($_POST['match_order'] ?? 1));

$slot1ParticipantId = ($_POST['slot1_participant_id'] ?? '') !== '' ? (int)$_POST['slot1_participant_id'] : null;
$slot1SourceMatchId = ($_POST['slot1_source_match_id'] ?? '') !== '' ? (int)$_POST['slot1_source_match_id'] : null;
$slot2ParticipantId = ($_POST['slot2_participant_id'] ?? '') !== '' ? (int)$_POST['slot2_participant_id'] : null;
$slot2SourceMatchId = ($_POST['slot2_source_match_id'] ?? '') !== '' ? (int)$_POST['slot2_source_match_id'] : null;

$matchDate = ($_POST['match_date'] ?? '') !== '' ? clean_input($_POST['match_date']) : null;
$matchTime = ($_POST['match_time'] ?? '') !== '' ? clean_input($_POST['match_time']) : null;
$court = clean_input($_POST['court'] ?? '');
$court = $court !== '' ? $court : null;
$status = clean_input($_POST['status'] ?? 'scheduled');
$score = clean_input($_POST['score'] ?? '');
$score = $score !== '' ? $score : null;
$winnerSlot = in_array($_POST['winner_slot'] ?? '', ['1', '2'], true) ? (int)$_POST['winner_slot'] : null;
$notes = clean_input($_POST['notes'] ?? '');
$notes = $notes !== '' ? $notes : null;

$errors = [];

if ($roundName === '') $errors[] = 'Nama babak wajib diisi.';
if (!array_key_exists($status, BRACKET_MATCH_STATUS)) $errors[] = 'Status tidak valid.';
if ($slot1ParticipantId && $slot1SourceMatchId) $errors[] = 'Slot 1: pilih peserta langsung ATAU pemenang match lain, jangan dua-duanya.';
if ($slot2ParticipantId && $slot2SourceMatchId) $errors[] = 'Slot 2: pilih peserta langsung ATAU pemenang match lain, jangan dua-duanya.';
if (in_array($status, ['completed', 'walkover'], true) && $winnerSlot === null) {
    $errors[] = 'Pilih pemenang (Slot 1 / Slot 2) untuk match yang sudah selesai atau walkover.';
}
if ($matchDate !== null && !DateTime::createFromFormat('Y-m-d', $matchDate)) {
    $errors[] = 'Tanggal tidak valid.';
}

// Prevent a match from referencing itself as a "winner of" source.
if ($matchId > 0 && (($slot1SourceMatchId === $matchId) || ($slot2SourceMatchId === $matchId))) {
    $errors[] = 'Match tidak boleh mereferensikan dirinya sendiri sebagai sumber pemenang.';
}

// Verify any referenced source matches actually belong to this event+category.
foreach ([$slot1SourceMatchId, $slot2SourceMatchId] as $sourceId) {
    if ($sourceId !== null) {
        $stmt = $conn->prepare("SELECT id FROM bracket_matches WHERE id = ? AND event_id = ? AND category = ?");
        $stmt->bind_param('iis', $sourceId, $eventId, $category);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$exists) {
            $errors[] = 'Match sumber pemenang tidak valid.';
        }
    }
}

if (!empty($errors)) {
    set_flash('error', implode(' ', $errors));
    header('Location: ' . $redirectBack);
    exit;
}

if ($matchId > 0) {
    $stmt = $conn->prepare("UPDATE bracket_matches SET
            round_number=?, round_name=?, match_order=?,
            slot1_participant_id=?, slot1_source_match_id=?,
            slot2_participant_id=?, slot2_source_match_id=?,
            match_date=?, match_time=?, court=?, status=?, score=?, winner_slot=?, notes=?
        WHERE id=? AND event_id=? AND category=?");
    $stmt->bind_param(
        'isiiiiisssssisiis',
        $roundNumber, $roundName, $matchOrder,
        $slot1ParticipantId, $slot1SourceMatchId,
        $slot2ParticipantId, $slot2SourceMatchId,
        $matchDate, $matchTime, $court, $status, $score, $winnerSlot, $notes,
        $matchId, $eventId, $category
    );
    $ok = $stmt->execute();
    $stmt->close();
    $message = $ok ? 'Match berhasil diperbarui.' : 'Gagal memperbarui match.';
} else {
    $stmt = $conn->prepare("INSERT INTO bracket_matches
            (event_id, category, round_number, round_name, match_order,
             slot1_participant_id, slot1_source_match_id, slot2_participant_id, slot2_source_match_id,
             match_date, match_time, court, status, score, winner_slot, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param(
        'isisiiiiisssssis',
        $eventId, $category, $roundNumber, $roundName, $matchOrder,
        $slot1ParticipantId, $slot1SourceMatchId, $slot2ParticipantId, $slot2SourceMatchId,
        $matchDate, $matchTime, $court, $status, $score, $winnerSlot, $notes
    );
    $ok = $stmt->execute();
    $stmt->close();
    $message = $ok ? 'Match berhasil ditambahkan.' : 'Gagal menambahkan match.';
}

if ($ok) {
    // Keeps three things in lockstep with the bracket's current state:
    // the rated Match Record (matches/match_players), achievement
    // labels, and ELO bonus points/ratings. Safe to call on every save
    // — see sync_bracket_category_results() in includes/elo.php.
    $syncNotes = sync_bracket_category_results($conn, $eventId, $category);
    if (!empty($syncNotes)) {
        $message .= ' ' . implode(' ', $syncNotes);
    }
}

set_flash($ok ? 'success' : 'error', $message);
header('Location: ' . $redirectBack);
exit;
