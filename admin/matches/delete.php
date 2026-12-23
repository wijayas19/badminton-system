<?php
/**
 * admin/matches/delete.php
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
    $stmt = $conn->prepare("SELECT category, bracket_match_id FROM matches WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $match = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($match && !empty($match['bracket_match_id'])) {
        set_flash('error', 'Match ini disinkronkan otomatis dari event bracket — hapus/ubah hasilnya di halaman Bracket, bukan di sini.');
        header('Location: index.php');
        exit;
    }

    if ($match) {
        $stmt = $conn->prepare("DELETE FROM matches WHERE id = ?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            // match_players rows are removed automatically via ON DELETE CASCADE
            recalculate_category_ratings($conn, $match['category']);
            set_flash('success', 'Match deleted and ratings recalculated successfully.');
        } else {
            set_flash('error', 'Failed to delete match.');
        }
        $stmt->close();
    } else {
        set_flash('error', 'Match not found.');
    }
}

header('Location: index.php');
exit;
