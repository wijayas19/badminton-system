<?php
/**
 * events.php
 * Public event directory — search, filter (upcoming/past), pagination.
 */
require_once __DIR__ . '/config/config.php';

$search = clean_input($_GET['search'] ?? '');
$filter = in_array($_GET['filter'] ?? '', ['upcoming', 'past'], true) ? $_GET['filter'] : '';

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 9;
$offset = ($page - 1) * $limit;

$conditions = [];
$params = [];
$types = '';

if ($search !== '') {
    $conditions[] = '(ev.event_name LIKE ? OR ev.location LIKE ?)';
    $likeSearch = "%{$search}%";
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $types .= 'ss';
}
if ($filter === 'upcoming') {
    $conditions[] = 'ev.start_date >= CURDATE()';
} elseif ($filter === 'past') {
    $conditions[] = 'ev.start_date < CURDATE()';
}
$whereSql = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM events ev {$whereSql}");
if ($types) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalRows / $limit);
$countStmt->close();

$sql = "SELECT ev.*, (SELECT COUNT(*) FROM event_participants ep WHERE ep.event_id = ev.id) AS participant_count,
               (SELECT COUNT(*) FROM bracket_matches bm WHERE bm.event_id = ev.id AND bm.status = 'ongoing') AS live_count
        FROM events ev {$whereSql}
        ORDER BY ev.start_date DESC, ev.id DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = $params;
$allParams[] = $limit;
$allParams[] = $offset;
$stmt->bind_param($types . 'ii', ...$allParams);
$stmt->execute();
$events = $stmt->get_result();
$stmt->close();

$metaTitle = t('meta_events_title');
$metaDescription = t('meta_events_desc');
$metaUrlPath = 'events.php';
$activePublicMenu = 'events';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header py-5">
    <div class="container">
        <h1 class="fw-bold mb-1"><?= t('events_page_title') ?></h1>
        <p class="mb-0 opacity-75"><?= e(t('events_page_subtitle')) ?></p>
    </div>
</section>

<section class="section pt-4">
    <div class="container">
        <form method="GET" class="row g-2 mb-4 pub-card p-3 fade-up">
            <div class="col-md-7">
                <input type="text" name="search" class="form-control" placeholder="<?= e(t('event_search_placeholder')) ?>" value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="filter" class="form-select">
                    <option value=""><?= e(t('all_events_option')) ?></option>
                    <option value="upcoming" <?= $filter === 'upcoming' ? 'selected' : '' ?>><?= e(t('upcoming_option')) ?></option>
                    <option value="past" <?= $filter === 'past' ? 'selected' : '' ?>><?= e(t('past_option')) ?></option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-pub-primary w-100"><i class="bi bi-search me-1"></i><?= e(t('search_generic_btn')) ?></button>
            </div>
        </form>

        <?php if ($events->num_rows === 0): ?>
            <div class="empty-state"><i class="bi bi-calendar-event d-block mb-2"></i><?= e(t('no_events_found')) ?></div>
        <?php else: ?>
            <div class="row g-4">
                <?php while ($ev = $events->fetch_assoc()): ?>
                    <?php $isPast = strtotime($ev['start_date']) < strtotime('today'); ?>
                    <div class="col-md-6 col-lg-4 fade-up">
                        <a href="<?= BASE_URL ?>/event/<?= e($ev['slug']) ?>" class="pub-card event-card d-block h-100 text-decoration-none">
                            <div class="event-banner">
                                <img src="<?= !empty($ev['banner']) ? e(EVENT_UPLOAD_URL . $ev['banner']) : BASE_URL . '/assets/img/event-placeholder.svg' ?>" alt="<?= e($ev['event_name']) ?>">
                                <?php if ((int)$ev['live_count'] > 0): ?>
                                    <span class="live-pill event-banner-live"><span class="live-dot"></span>LIVE</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body p-4">
                                <h5 class="fw-bold text-dark mb-1"><?= e($ev['event_name']) ?></h5>
                                <p class="text-muted small mb-2">
                                    <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($ev['start_date'])) ?>
                                    <?php if (!empty($ev['end_date']) && $ev['end_date'] !== $ev['start_date']): ?>
                                        &ndash; <?= date('d M Y', strtotime($ev['end_date'])) ?>
                                    <?php endif; ?>
                                </p>
                                <?php if (!empty($ev['location'])): ?>
                                    <p class="text-muted small mb-3"><i class="bi bi-geo-alt me-1"></i><?= e($ev['location']) ?></p>
                                <?php endif; ?>
                                <span class="badge badge-soft-blue"><?= (int)$ev['participant_count'] ?> <?= e(t('participants_suffix')) ?></span>
                                <?php if ($isPast): ?>
                                    <span class="badge bg-light text-dark border ms-1"><?= e(t('done_badge')) ?></span>
                                <?php endif; ?>
                            </div>
                        </a>
                    </div>
                <?php endwhile; ?>
            </div>

            <div class="mt-5">
                <?php
                $baseUrl = 'events.php?' . http_build_query(['search' => $search, 'filter' => $filter]) . '&';
                render_pagination($page, $totalPages, $baseUrl, t('pagination_prev'), t('pagination_next'));
                ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
