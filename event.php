<?php
/**
 * event.php
 * Public event detail. /event/{slug} or event.php?slug=...
 * Shows, per category: draw/pairing list, schedule with live status,
 * visual bracket, and match history.
 */
require_once __DIR__ . '/config/config.php';

// A very large draw (many rounds) means many chained slot resolutions;
// give it a bit more headroom than the default 30s just in case.
@set_time_limit(60);

$slug = clean_input($_GET['slug'] ?? '');

if ($slug === '') {
    header('Location: ' . BASE_URL . '/events.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM events WHERE slug = ? LIMIT 1");
$stmt->bind_param('s', $slug);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    http_response_code(404);
    $metaTitle = t('event_not_found_title');
    $activePublicMenu = 'events';
    require_once __DIR__ . '/includes/public/header.php';
    echo '<div class="section"><div class="container empty-state"><i class="bi bi-emoji-frown d-block mb-2"></i><h4>' . e(t('event_not_found_heading')) . '</h4><p>' . e(t('event_not_found_desc')) . '</p><a href="' . BASE_URL . '/events.php" class="btn btn-pub-primary mt-2">' . e(t('back_to_events')) . '</a></div></div>';
    require_once __DIR__ . '/includes/public/footer.php';
    exit;
}

$eventId = (int)$event['id'];
$categories = get_event_categories($conn, $eventId);
$ongoingMatches = get_ongoing_matches($conn, $eventId);
$challongeLinks = get_event_challonge_links($conn, $eventId);
$challongeGeneral = array_filter($challongeLinks, fn($l) => empty($l['category']));

$metaTitle = $event['event_name'];
$metaDescription = truncate_text($event['description'] ?: ($event['event_name'] . ' - ' . ($event['location'] ?: t('meta_events_desc'))), 160);
$metaUrlPath = 'event/' . $event['slug'];
$activePublicMenu = 'events';

require_once __DIR__ . '/includes/public/header.php';
?>

<section class="profile-header">
    <div class="container">
        <nav class="pub-breadcrumb mb-3">
            <a href="<?= BASE_URL ?>/index.php"><?= e(t('breadcrumb_home')) ?></a><span class="divider">/</span>
            <a href="<?= BASE_URL ?>/events.php"><?= e(t('breadcrumb_events')) ?></a><span class="divider">/</span>
            <span class="text-white"><?= e($event['event_name']) ?></span>
        </nav>
    </div>
</section>

<div class="container">
    <div class="profile-card p-4 p-md-5 fade-up">
        <div class="row align-items-center g-4">
            <div class="col-md-auto">
                <?php if (!empty($event['banner'])): ?>
                    <img src="<?= e(EVENT_UPLOAD_URL . $event['banner']) ?>" alt="<?= e($event['event_name']) ?>"
                         style="width:160px;height:100px;object-fit:cover;border-radius:1rem;box-shadow:0 4px 14px rgba(16,24,40,.15);">
                <?php else: ?>
                    <div class="club-icon" style="width:100px;height:100px;font-size:2.5rem;">
                        <i class="bi bi-calendar-event"></i>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-md">
                <h1 class="fw-bold mb-2"><?= e($event['event_name']) ?></h1>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge bg-light text-dark px-3 py-2">
                        <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($event['start_date'])) ?>
                        <?php if (!empty($event['end_date']) && $event['end_date'] !== $event['start_date']): ?>
                            &ndash; <?= date('d M Y', strtotime($event['end_date'])) ?>
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($event['location'])): ?>
                        <span class="badge bg-light text-dark px-3 py-2"><i class="bi bi-geo-alt me-1"></i><?= e($event['location']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($ongoingMatches)): ?>
                        <span class="live-pill"><span class="live-dot"></span><?= e(t('live_now')) ?></span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($event['description'])): ?>
                    <p class="text-muted mb-0"><?= nl2br(e($event['description'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($ongoingMatches)): ?>
<section class="section pt-4 pb-0">
    <div class="container">
        <div class="pub-card p-4 fade-up" style="border:1px solid rgba(230,73,128,.25);">
            <h5 class="fw-bold mb-3"><span class="live-pill me-2"><span class="live-dot"></span>LIVE</span><?= e(t('ongoing_matches_title')) ?></h5>
            <div class="row g-3">
                <?php foreach ($ongoingMatches as $m): ?>
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3">
                            <div class="small text-muted mb-1">
                                <?= e($m['category']) ?> &middot; <?= e($m['round_name']) ?>
                                <?= !empty($m['court']) ? '&middot; ' . e($m['court']) : '' ?>
                            </div>
                            <div class="fw-medium"><?= e($m['slot1']['label']) ?></div>
                            <div class="text-muted small">vs</div>
                            <div class="fw-medium"><?= e($m['slot2']['label']) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section">
    <div class="container">
        <?php foreach ($challongeGeneral as $cl): ?>
            <?php render_challonge_embed($cl, t('challonge_open')); ?>
        <?php endforeach; ?>

        <?php if (empty($categories)): ?>
            <div class="empty-state"><i class="bi bi-people d-block mb-2"></i><?= e(t('no_categories_registered')) ?></div>
        <?php else: ?>
            <ul class="nav nav-pills mb-4 fade-up flex-wrap gap-2" id="categoryTabs" role="tablist">
                <?php foreach ($categories as $i => $cat): ?>
                    <?php $tabId = 'cat-' . md5($cat['category']); ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $i === 0 ? 'active' : '' ?>" id="<?= $tabId ?>-tab"
                                data-bs-toggle="pill" data-bs-target="#<?= $tabId ?>" type="button" role="tab">
                            <?= e($cat['category']) ?> <span class="badge bg-light text-dark ms-1"><?= (int)$cat['total'] ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="tab-content">
                <?php foreach ($categories as $i => $cat): ?>
                    <?php
                    $tabId = 'cat-' . md5($cat['category']);
                    $participants = get_event_participants_by_category($conn, $eventId, $cat['category']);
                    $rounds = get_bracket_matches($conn, $eventId, $cat['category']);
                    $schedule = get_event_schedule($conn, $eventId, $cat['category']);
                    $history = get_event_match_history($conn, $eventId, $cat['category']);
                    ?>
                    <div class="tab-pane fade <?= $i === 0 ? 'show active' : '' ?>" id="<?= $tabId ?>" role="tabpanel">

                        <!-- Draw / Pairing List -->
                        <div class="pub-card p-4 mb-4">
                            <h5 class="fw-bold mb-3"><i class="bi bi-list-ol me-2"></i><?= e(t('pairing_list_title')) ?></h5>
                            <?php if (empty($participants)): ?>
                                <p class="text-muted mb-0"><?= e(t('no_participants_yet')) ?></p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead>
                                            <tr class="text-muted small text-uppercase">
                                                <th style="width:80px;"><?= e(t('th_seed')) ?></th>
                                                <th><?= e(t('th_participant')) ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($participants as $p): ?>
                                                <tr>
                                                    <td class="fw-bold"><?= $p['seed_number'] !== null ? (int)$p['seed_number'] : '-' ?></td>
                                                    <td>
                                                        <a href="<?= BASE_URL ?>/player/<?= e($p['player_slug']) ?>" class="text-dark text-decoration-none fw-medium"><?= e($p['player_name']) ?></a>
                                                        <?php if (!empty($p['partner_name'])): ?>
                                                            / <a href="<?= BASE_URL ?>/player/<?= e($p['partner_slug']) ?>" class="text-dark text-decoration-none fw-medium"><?= e($p['partner_name']) ?></a>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Schedule / Jadwal & Live Status -->
                        <div class="pub-card p-4 mb-4">
                            <h5 class="fw-bold mb-3"><i class="bi bi-clock-history me-2"></i><?= e(t('schedule_title')) ?></h5>
                            <?php if (empty($schedule)): ?>
                                <p class="text-muted mb-0"><?= e(t('no_schedule_set')) ?></p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead>
                                            <tr class="text-muted small text-uppercase">
                                                <th><?= e(t('th_round')) ?></th>
                                                <th><?= e(t('th_match')) ?></th>
                                                <th><?= e(t('th_schedule')) ?></th>
                                                <th><?= e(t('th_status')) ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($schedule as $m): ?>
                                                <?php $winner = (int)($m['winner_slot'] ?? 0); ?>
                                                <tr class="<?= $m['status'] === 'ongoing' ? 'table-danger' : '' ?>">
                                                    <td class="small"><?= e($m['round_name']) ?></td>
                                                    <td class="small">
                                                        <span class="<?= $winner === 1 ? 'fw-bold text-success' : '' ?>"><?= e($m['slot1']['label']) ?></span>
                                                        <div class="text-muted">vs</div>
                                                        <span class="<?= $winner === 2 ? 'fw-bold text-success' : '' ?>"><?= e($m['slot2']['label']) ?></span>
                                                    </td>
                                                    <td class="small">
                                                        <?php if (!empty($m['match_date'])): ?>
                                                            <?= date('d M Y', strtotime($m['match_date'])) ?>
                                                            <?= !empty($m['match_time']) ? '<br>' . date('H:i', strtotime($m['match_time'])) : '' ?>
                                                            <?= !empty($m['court']) ? '<div class="text-muted">' . e($m['court']) . '</div>' : '' ?>
                                                        <?php else: ?>
                                                            <span class="text-muted"><?= e(t('not_scheduled_yet')) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($m['status'] === 'ongoing'): ?>
                                                            <span class="live-pill"><span class="live-dot"></span>LIVE</span>
                                                        <?php else: ?>
                                                            <span class="badge <?= get_bracket_status_badge_class($m['status']) ?>"><?= e(t_bracket_status($m['status'])) ?></span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($m['score'])): ?>
                                                            <div class="small text-muted mt-1"><?= e($m['score']) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Challonge bracket(s) for this category -->
                        <?php foreach ($challongeLinks as $cl): ?>
                            <?php if (($cl['category'] ?? '') === $cat['category']) render_challonge_embed($cl, t('challonge_open')); ?>
                        <?php endforeach; ?>

                        <!-- Bracket -->
                        <div class="pub-card p-4 mb-4">
                            <h5 class="fw-bold mb-3"><i class="bi bi-diagram-3 me-2"></i><?= e(t('bracket_title')) ?></h5>
                            <?php render_bracket_html($rounds, [
                                'empty' => e(t('bracket_empty_msg')),
                                'round_prefix' => t('th_round'),
                                'status' => [
                                    'scheduled' => t('status_scheduled'),
                                    'ongoing'   => t('status_ongoing'),
                                    'completed' => t('status_completed'),
                                    'walkover'  => t('status_walkover'),
                                ],
                            ]); ?>
                        </div>

                        <!-- Match History -->
                        <div class="pub-card p-4 mb-4">
                            <h5 class="fw-bold mb-3"><i class="bi bi-trophy me-2"></i><?= e(t('match_history_title')) ?></h5>
                            <?php if (empty($history)): ?>
                                <p class="text-muted mb-0"><?= e(t('no_completed_matches')) ?></p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead>
                                            <tr class="text-muted small text-uppercase">
                                                <th><?= e(t('th_round')) ?></th>
                                                <th><?= e(t('th_result')) ?></th>
                                                <th><?= e(t('th_score')) ?></th>
                                                <th><?= e(t('th_date')) ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($history as $m): ?>
                                                <?php $winner = (int)($m['winner_slot'] ?? 0); ?>
                                                <tr>
                                                    <td class="small"><?= e($m['round_name']) ?></td>
                                                    <td class="small">
                                                        <span class="<?= $winner === 1 ? 'fw-bold text-success' : '' ?>"><?= e($m['slot1']['label']) ?></span>
                                                        <div class="text-muted">vs</div>
                                                        <span class="<?= $winner === 2 ? 'fw-bold text-success' : '' ?>"><?= e($m['slot2']['label']) ?></span>
                                                        <?php if ($m['status'] === 'walkover'): ?>
                                                            <span class="badge bg-warning text-dark ms-1">WO</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="small"><?= e($m['score'] ?: '-') ?></td>
                                                    <td class="small text-muted"><?= !empty($m['match_date']) ? date('d M Y', strtotime($m['match_date'])) : '-' ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script src="<?= BASE_URL ?>/assets/js/bracket.js"></script>

<?php require_once __DIR__ . '/includes/public/footer.php'; ?>
