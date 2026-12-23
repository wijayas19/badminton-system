<?php
/**
 * article.php
 * Public article detail page. /article/{slug} or article.php?slug=...
 */
require_once __DIR__ . '/config/config.php';

$slug = clean_input($_GET['slug'] ?? '');

if ($slug === '') {
    header('Location: ' . BASE_URL . '/articles.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM articles WHERE slug = ? AND status = 'published' LIMIT 1");
$stmt->bind_param('s', $slug);
$stmt->execute();
$article = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$article) {
    http_response_code(404);
    $metaTitle = t('article_not_found_title');
    $activePublicMenu = 'articles';
    require_once __DIR__ . '/includes/public/header.php';
    echo '<div class="section"><div class="container empty-state"><i class="bi bi-emoji-frown d-block mb-2"></i><h4>' . e(t('article_not_found_heading')) . '</h4><p>' . e(t('article_not_found_desc')) . '</p><a href="' . BASE_URL . '/articles.php" class="btn btn-pub-primary mt-2">' . e(t('back_to_articles')) . '</a></div></div>';
    require_once __DIR__ . '/includes/public/footer.php';
    exit;
}

// Other recent articles (related)
$stmt = $conn->prepare("SELECT id, title, slug, thumbnail, created_at FROM articles
                         WHERE status='published' AND id != ? ORDER BY created_at DESC LIMIT 3");
$stmt->bind_param('i', $article['id']);
$stmt->execute();
$related = $stmt->get_result();
$stmt->close();

$thumbUrl = $article['thumbnail'] ? ARTICLE_UPLOAD_URL . $article['thumbnail'] : '';
$metaTitle = $article['title'];
$metaDescription = truncate_text($article['excerpt'] ?: $article['content'], 160);
$metaImage = $thumbUrl ? site_base_url() . '/uploads/articles/' . $article['thumbnail'] : '';
$metaUrlPath = 'article/' . $article['slug'];
$activePublicMenu = 'articles';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header pb-3">
    <div class="container">
        <nav class="pub-breadcrumb mb-3">
            <a href="<?= BASE_URL ?>/index.php"><?= e(t('breadcrumb_home')) ?></a><span class="divider">/</span>
            <a href="<?= BASE_URL ?>/articles.php"><?= e(t('breadcrumb_articles')) ?></a><span class="divider">/</span>
            <span class="text-white"><?= e(t('breadcrumb_article')) ?></span>
        </nav>
        <h1 class="fw-bold mb-2" style="max-width:800px;"><?= e($article['title']) ?></h1>
        <p class="opacity-75 mb-0">
            <i class="bi bi-person-circle me-1"></i><?= e($article['author']) ?>
            <span class="mx-2">&middot;</span>
            <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($article['created_at'])) ?>
        </p>
    </div>
</section>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <?php if ($thumbUrl): ?>
                <img src="<?= e($thumbUrl) ?>" class="article-hero-img mb-4 fade-up" alt="<?= e($article['title']) ?>">
            <?php endif; ?>

            <div class="article-body fade-up">
                <?php
                // Content is stored as plain text; escape then convert double line-breaks to paragraphs.
                $paragraphs = preg_split('/\n\s*\n/', trim($article['content']));
                foreach ($paragraphs as $para) {
                    echo '<p>' . nl2br(e(trim($para))) . '</p>';
                }
                ?>
            </div>

            <div class="d-flex gap-2 mt-4 fade-up">
                <span class="text-muted small"><?= e(t('share_label')) ?></span>
                <a href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode(site_base_url() . '/article/' . $article['slug']) ?>" target="_blank" class="footer-social" style="background:#eef1f6;color:#344054;width:32px;height:32px;"><i class="bi bi-facebook small"></i></a>
                <a href="https://twitter.com/intent/tweet?url=<?= urlencode(site_base_url() . '/article/' . $article['slug']) ?>&text=<?= urlencode($article['title']) ?>" target="_blank" class="footer-social" style="background:#eef1f6;color:#344054;width:32px;height:32px;"><i class="bi bi-twitter-x small"></i></a>
                <a href="https://wa.me/?text=<?= urlencode($article['title'] . ' - ' . site_base_url() . '/article/' . $article['slug']) ?>" target="_blank" class="footer-social" style="background:#eef1f6;color:#344054;width:32px;height:32px;"><i class="bi bi-whatsapp small"></i></a>
            </div>
        </div>
    </div>

    <?php if ($related->num_rows > 0): ?>
        <div class="section">
            <h5 class="fw-bold mb-4 fade-up"><?= e(t('more_articles_title')) ?></h5>
            <div class="row g-4">
                <?php while ($r = $related->fetch_assoc()): ?>
                    <div class="col-md-4 fade-up">
                        <a href="<?= BASE_URL ?>/article/<?= e($r['slug']) ?>" class="pub-card article-card d-block h-100 text-decoration-none">
                            <div class="article-thumb">
                                <img src="<?= $r['thumbnail'] ? e(ARTICLE_UPLOAD_URL . $r['thumbnail']) : BASE_URL . '/assets/img/article-placeholder.svg' ?>" alt="<?= e($r['title']) ?>">
                            </div>
                            <div class="card-body">
                                <div class="article-meta mb-2"><?= date('d M Y', strtotime($r['created_at'])) ?></div>
                                <h6 class="fw-bold text-dark mb-0"><?= e($r['title']) ?></h6>
                            </div>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
