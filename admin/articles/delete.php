<?php
/**
 * admin/articles/delete.php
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
    $stmt = $conn->prepare("SELECT thumbnail FROM articles WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $article = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM articles WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        if ($article) {
            delete_image_file($article['thumbnail'], ARTICLE_UPLOAD_DIR);
        }
        set_flash('success', 'Article deleted successfully.');
    } else {
        set_flash('error', 'Failed to delete article.');
    }
    $stmt->close();
}

header('Location: index.php');
exit;
