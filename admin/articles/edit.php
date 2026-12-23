<?php
/**
 * admin/articles/edit.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Edit Article';
$activeMenu = 'articles';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM articles WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$article = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$article) {
    set_flash('error', 'Article not found.');
    header('Location: index.php');
    exit;
}

$errors = [];
$title = $article['title'];
$excerpt = $article['excerpt'];
$content = $article['content'];
$author = $article['author'];
$status = $article['status'];
$currentThumbnail = $article['thumbnail'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $title = clean_input($_POST['title'] ?? '');
        $excerpt = clean_input($_POST['excerpt'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $author = clean_input($_POST['author'] ?? '');
        $status = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft';
        $removeThumb = isset($_POST['remove_thumbnail']);

        if ($title === '') $errors[] = 'Title is required.';
        if ($content === '') $errors[] = 'Content is required.';
        if ($author === '') $errors[] = 'Author is required.';

        if ($excerpt === '' && $content !== '') {
            $excerpt = truncate_text($content, 200);
        }

        $newThumbnail = $currentThumbnail;
        $uploadError = null;
        if (!empty($_FILES['thumbnail']['name'])) {
            $uploaded = handle_image_upload($_FILES['thumbnail'], ARTICLE_UPLOAD_DIR, 'article', $uploadError);
            if ($uploaded === false) {
                $errors[] = $uploadError;
            } elseif ($uploaded !== null) {
                delete_image_file($currentThumbnail, ARTICLE_UPLOAD_DIR);
                $newThumbnail = $uploaded;
            }
        } elseif ($removeThumb) {
            delete_image_file($currentThumbnail, ARTICLE_UPLOAD_DIR);
            $newThumbnail = null;
        }

        if (empty($errors)) {
            $slug = ($title !== $article['title'])
                ? get_unique_slug($conn, 'articles', $title, $id)
                : $article['slug'];

            $stmt = $conn->prepare("UPDATE articles SET title=?, slug=?, thumbnail=?, excerpt=?, content=?, author=?, status=? WHERE id=?");
            $stmt->bind_param('sssssssi', $title, $slug, $newThumbnail, $excerpt, $content, $author, $status, $id);
            if ($stmt->execute()) {
                set_flash('success', 'Article updated successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to update article. Please try again.';
            }
            $stmt->close();
        }
    }
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <h3 class="fw-bold mb-4"><i class="bi bi-pencil-square me-2"></i>Edit Article</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" required maxlength="200"
                                   value="<?= e($title) ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Excerpt</label>
                            <textarea name="excerpt" class="form-control" rows="2" maxlength="300"><?= e($excerpt) ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Content <span class="text-danger">*</span></label>
                            <textarea name="content" class="form-control" rows="12" required><?= e($content) ?></textarea>
                            <div class="form-text">Plain text. Separate paragraphs with a blank line.</div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Thumbnail</label><br>
                            <img id="photoPreview"
                                 src="<?= $currentThumbnail ? e(ARTICLE_UPLOAD_URL . $currentThumbnail) : BASE_URL . '/assets/img/article-placeholder.svg' ?>"
                                 class="photo-preview mb-2" style="width:100%;height:160px;" alt="Preview">
                            <label class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-image me-1"></i>Change Thumbnail
                                <input type="file" id="photoInput" name="thumbnail" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
                            <?php if ($currentThumbnail): ?>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="remove_thumbnail" id="removeThumb">
                                    <label class="form-check-label small" for="removeThumb">Remove current thumbnail</label>
                                </div>
                            <?php endif; ?>
                            <div class="form-text">JPG/PNG, max 2MB</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Author <span class="text-danger">*</span></label>
                            <input type="text" name="author" class="form-control" required maxlength="100"
                                   value="<?= e($author) ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Draft</option>
                                <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Published</option>
                            </select>
                        </div>

                        <div class="alert alert-light border small">
                            Public page: <a href="<?= BASE_URL ?>/article/<?= e($article['slug']) ?>" target="_blank"><?= e(site_base_url() . '/article/' . $article['slug']) ?></a>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
