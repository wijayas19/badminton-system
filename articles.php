<?php
/**
 * articles.php
 * Public article listing (published only).
 */
require_once __DIR__ . '/config/config.php';

$search = clean_input($_GET['search'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 9;
$offset = ($page - 1) * $limit;

if ($search !== '') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM articles WHERE status='published' AND (title LIKE ? OR content LIKE ?)");
    $likeSearch = "%{$search}%";
    $countStmt->bind_param('ss', $likeSearch, $likeSearch);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM articles WHERE status='published'");
}
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

if ($search !== '') {
    $sql = "SELECT * FROM articles WHERE status='published' AND (title LIKE ? OR content LIKE ?)
            ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $likeSearch, $likeSearch, $limit, $offset);
} else {
    $sql = "SELECT * FROM articles WHERE status='published' ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$articles = $stmt->get_result();
$stmt->close();

$metaTitle = t('meta_articles_title');
$metaDescription = t('meta_articles_desc');
$metaUrlPath = 'articles.php';
$activePublicMenu = 'articles';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><?= e(t('articles_page_title')) ?></h1>
        <p class="mb-0 opacity-75"><?= e(t('articles_page_subtitle')) ?></p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        <form method="GET" class="row g-2 mb-4 pub-card p-3 fade-up">
            <div class="col-md-10">
                <input type="text" name="search" class="form-control" placeholder="<?= e(t('article_search_placeholder')) ?>" value="<?= e($search) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-pub-primary w-100"><i class="bi bi-search me-1"></i><?= e(t('search_generic_btn')) ?></button>
            </div>
        </form>

        <?php if ($articles->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-newspaper d-block mb-2"></i><?= e(t('no_articles_found')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($a = $articles->fetch_assoc()): ?>
                    <div class="col-md-6 col-lg-4 fade-up">
                        <a href="<?= BASE_URL ?>/article/<?= e($a['slug']) ?>" class="pub-card article-card d-block h-100 text-decoration-none">
                            <div class="article-thumb">
                                <img src="<?= $a['thumbnail'] ? e(ARTICLE_UPLOAD_URL . $a['thumbnail']) : BASE_URL . '/assets/img/article-placeholder.svg' ?>" alt="<?= e($a['title']) ?>">
                            </div>
                            <div class="card-body">
                                <div class="article-meta mb-2"><?= date('d M Y', strtotime($a['created_at'])) ?> &middot; <?= e($a['author']) ?></div>
                                <h5 class="fw-bold text-dark mb-2"><?= e($a['title']) ?></h5>
                                <p class="text-muted small mb-0"><?= e(truncate_text($a['excerpt'] ?: $a['title'], 100)) ?></p>
                            </div>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>

            <div class="mt-5">
                <?php
                $baseUrl = 'articles.php?' . ($search !== '' ? 'search=' . urlencode($search) . '&' : '');
                render_pagination($page, $totalPages, $baseUrl, t('pagination_prev'), t('pagination_next'));
                ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
