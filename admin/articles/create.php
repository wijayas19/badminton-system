<?php
/**
 * admin/articles/create.php
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Add Article';
$activeMenu = 'articles';

$errors = [];
$title = '';
$excerpt = '';
$content = '';
$author = $_SESSION['admin_fullname'] ?? 'Admin';
$status = 'draft';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $title = clean_input($_POST['title'] ?? '');
        $excerpt = clean_input($_POST['excerpt'] ?? '');
        $content = trim($_POST['content'] ?? ''); // stored as plain text, escaped + nl2br on output
        $author = clean_input($_POST['author'] ?? '');
        $status = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft';

        if ($title === '') $errors[] = 'Title is required.';
        if ($content === '') $errors[] = 'Content is required.';
        if ($author === '') $errors[] = 'Author is required.';
        if (mb_strlen($title) > 200) $errors[] = 'Title is too long.';

        // Auto-generate excerpt from content if left blank
        if ($excerpt === '' && $content !== '') {
            $excerpt = truncate_text($content, 200);
        }

        $thumbnailFilename = null;
        $uploadError = null;
        if (!empty($_FILES['thumbnail']['name'])) {
            $thumbnailFilename = handle_image_upload($_FILES['thumbnail'], ARTICLE_UPLOAD_DIR, 'article', $uploadError);
            if ($thumbnailFilename === false) {
                $errors[] = $uploadError;
            }
        }

        if (empty($errors)) {
            $slug = get_unique_slug($conn, 'articles', $title);
            $stmt = $conn->prepare("INSERT INTO articles (title, slug, thumbnail, excerpt, content, author, status)
                                     VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssss', $title, $slug, $thumbnailFilename, $excerpt, $content, $author, $status);
            if ($stmt->execute()) {
                set_flash('success', 'Article created successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to save article. Please try again.';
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
    <h3 class="fw-bold mb-4"><i class="bi bi-file-earmark-plus me-2"></i>Add Article</h3>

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
                            <div class="invalid-feedback">Title is required.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Excerpt <span class="text-muted small">(optional — auto-generated from content if left blank)</span></label>
                            <textarea name="excerpt" class="form-control" rows="2" maxlength="300"><?= e($excerpt) ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Content <span class="text-danger">*</span></label>
                            <textarea name="content" class="form-control" rows="12" required><?= e($content) ?></textarea>
                            <div class="form-text">Plain text. Separate paragraphs with a blank line.</div>
                            <div class="invalid-feedback">Content is required.</div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Thumbnail</label><br>
                            <img id="photoPreview" src="<?= BASE_URL ?>/assets/img/article-placeholder.svg"
                                 class="photo-preview mb-2" style="width:100%;height:160px;" alt="Preview">
                            <label class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-image me-1"></i>Choose Thumbnail
                                <input type="file" id="photoInput" name="thumbnail" accept=".jpg,.jpeg,.png" class="d-none">
                            </label>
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
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button>
                <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
