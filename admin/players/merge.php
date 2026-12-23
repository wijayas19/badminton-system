<?php
/**
 * admin/players/merge.php
 * Deduplicate and merge two player records safely inside an atomic transaction,
 * preserving all event participations, bracket slots, match history, bonus points,
 * and immediately re-synchronizing ELO ratings.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

@set_time_limit(120);

$pageTitle = 'Merge Pemain Duplikat';
$activeMenu = 'players';

$targetId = (int)($_POST['target_id'] ?? $_GET['target_id'] ?? 0);
$sourceId = (int)($_POST['source_id'] ?? $_GET['source_id'] ?? 0);

$mergeErrors = [];
$mergeSuccessSummary = null;

// ----- Handle POST Merge Confirmation -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_merge') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $mergeErrors[] = 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $res = execute_player_merge($conn, $targetId, $sourceId, $_POST);
        if ($res['ok']) {
            $mergeSuccessSummary = $res['summary'];
            // Reset sourceId after successful merge since source player no longer exists
            $sourceId = 0;
        } else {
            $mergeErrors = $res['errors'];
        }
    }
}

// ----- Load all players with activity counts for selectors -----
$allPlayers = $conn->query("SELECT p.id, p.full_name, p.gender, p.birth_date, p.club_id, c.club_name,
                                   (SELECT COUNT(*) FROM match_players mp WHERE mp.player_id = p.id) AS match_count,
                                   (SELECT COUNT(*) FROM event_participants ep WHERE ep.player_id = p.id OR ep.partner_id = p.id) AS event_count
                            FROM players p
                            LEFT JOIN clubs c ON p.club_id = c.id
                            ORDER BY p.full_name ASC")->fetch_all(MYSQLI_ASSOC);

$clubs = $conn->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC")->fetch_all(MYSQLI_ASSOC);

// ----- Load comparison preview if both targetId and sourceId are chosen -----
$preview = null;
if ($targetId > 0 && $sourceId > 0) {
    $preview = get_player_merge_preview($conn, $targetId, $sourceId);
    if (!$preview['ok'] && empty($mergeErrors)) {
        $mergeErrors = $preview['errors'];
    }
}

// ----- Auto-detect duplicate candidates -----
$duplicateCandidates = find_duplicate_player_candidates($conn, 35);

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-intersect text-primary me-2"></i>Merge &amp; Sinkronisasi Pemain Duplikat
            </h3>
            <p class="text-muted mb-0">
                Gabungkan dua data pemain yang sebenarnya orang yang sama tanpa merusak histori pertandingan, bagan turnamen, prestasi, maupun poin ELO.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Pemain
            </a>
        </div>
    </div>

    <?php display_flash(); ?>

    <?php if (!empty($mergeErrors)): ?>
        <div class="alert alert-danger shadow-sm">
            <h6 class="fw-bold mb-2"><i class="bi bi-exclamation-octagon-fill me-2"></i>Penggabungan Tidak Dapat Dilanjutkan</h6>
            <ul class="mb-0 ps-3">
                <?php foreach ($mergeErrors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($mergeSuccessSummary): ?>
        <!-- ===== MERGE RESULT SUMMARY ===== -->
        <div class="card border-success mb-4 shadow-sm">
            <div class="card-header bg-success text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-check-circle-fill me-2"></i>Penggabungan Pemain &amp; Sinkronisasi ELO Berhasil!
                </h5>
                <span class="badge bg-white text-success fw-bold">ID Utama #<?= (int)$mergeSuccessSummary['target_id'] ?></span>
            </div>
            <div class="card-body">
                <p class="mb-3">
                    Data duplikat <strong><?= e($mergeSuccessSummary['source_name']) ?></strong> (ID #<?= (int)$mergeSuccessSummary['source_id'] ?>)
                    telah berhasil digabungkan ke <strong><?= e($mergeSuccessSummary['target_name']) ?></strong> (ID #<?= (int)$mergeSuccessSummary['target_id'] ?>)
                    dan seluruh rating ELO telah dihitung ulang secara kronologis.
                </p>

                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-primary"><?= (int)$mergeSuccessSummary['matches_transferred'] ?></div>
                            <div class="small text-muted">Riwayat Pertandingan Dipindahkan</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-success">
                                <?= (int)$mergeSuccessSummary['participants_transferred'] + (int)$mergeSuccessSummary['participants_consolidated'] ?>
                            </div>
                            <div class="small text-muted">
                                Entri Event Disatukan (<?= (int)$mergeSuccessSummary['bracket_slots_repointed'] ?> slot bagan disesuaikan)
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-warning text-dark"><?= (int)$mergeSuccessSummary['bonuses_transferred'] ?></div>
                            <div class="small text-muted">Poin Bonus Turnamen Dipindahkan</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-5 fw-bold text-dark">
                                <?php foreach ($mergeSuccessSummary['updated_ratings'] as $ur): ?>
                                    <?php if ((int)$ur['matches_played'] > 0 || (int)$ur['rating'] > 0): ?>
                                        <div><?= e($ur['category_label']) ?>: <span class="text-primary"><?= (int)$ur['rating'] ?></span> (<?= (int)$ur['wins'] ?>W-<?= (int)$ur['losses'] ?>L)</div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="small text-muted mt-1">Rating &amp; Rekor Tersinkronisasi</div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="view.php?id=<?= (int)$mergeSuccessSummary['target_id'] ?>" class="btn btn-primary">
                        <i class="bi bi-person-lines-fill me-1"></i>Lihat Profil &amp; Rekor <?= e($mergeSuccessSummary['target_name']) ?>
                    </a>
                    <a href="merge.php" class="btn btn-outline-secondary">
                        <i class="bi bi-intersect me-1"></i>Merge Pemain Lainnya
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== STEP 1: SELECT TWO PLAYERS TO COMPARE & MERGE ===== -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0"><i class="bi bi-person-check-fill text-primary me-2"></i>1. Pilih Dua Akun Pemain yang Akan Digabungkan</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="merge.php" id="selectMergePlayersForm" class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <label class="form-label fw-semibold text-success">
                        <i class="bi bi-shield-check me-1"></i>Pemain Utama (Dipertahankan / Target) <span class="text-danger">*</span>
                    </label>
                    <select name="target_id" id="selectTargetId" class="form-select" required>
                        <option value="">-- Pilih Pemain Utama (Tetap Aktif) --</option>
                        <?php foreach ($allPlayers as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= $targetId === (int)$p['id'] ? 'selected' : '' ?>>
                                #<?= (int)$p['id'] ?> — <?= e($p['full_name']) ?>
                                <?= !empty($p['club_name']) ? ' [' . e($p['club_name']) . ']' : '' ?>
                                (<?= e($p['gender']) ?> &bull; <?= (int)$p['match_count'] ?> match, <?= (int)$p['event_count'] ?> event)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text small">Akun ini akan tetap dipertahankan dan menerima seluruh gabungan riwayat pertandingan &amp; poin.</div>
                </div>

                <div class="col-lg-2 text-center">
                    <button type="button" class="btn btn-outline-secondary w-100" onclick="swapSelectedPlayers()" title="Tukar Posisi Pemain Utama & Duplikat">
                        <i class="bi bi-arrow-left-right me-1"></i>Tukar Posisi
                    </button>
                </div>

                <div class="col-lg-5">
                    <label class="form-label fw-semibold text-danger">
                        <i class="bi bi-person-dash me-1"></i>Pemain Duplikat (Akan Digabung &amp; Dihapus / Sumber) <span class="text-danger">*</span>
                    </label>
                    <select name="source_id" id="selectSourceId" class="form-select" required>
                        <option value="">-- Pilih Pemain Duplikat (Akan Digabung) --</option>
                        <?php foreach ($allPlayers as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= $sourceId === (int)$p['id'] ? 'selected' : '' ?>>
                                #<?= (int)$p['id'] ?> — <?= e($p['full_name']) ?>
                                <?= !empty($p['club_name']) ? ' [' . e($p['club_name']) . ']' : '' ?>
                                (<?= e($p['gender']) ?> &bull; <?= (int)$p['match_count'] ?> match, <?= (int)$p['event_count'] ?> event)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text small">Seluruh record akun ini akan dipindahkan ke Pemain Utama, lalu akun duplikat ini dihapus.</div>
                </div>

                <div class="col-12 d-flex justify-content-end pt-2">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-search me-1"></i>Bandingkan &amp; Tampilkan Preview Merge
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($preview && !empty($preview['target']) && !empty($preview['source'])): ?>
        <?php
        $tCard = $preview['target'];
        $sCard = $preview['source'];
        $pT = $tCard['player'];
        $pS = $sCard['player'];
        $recGrades = $preview['recommended_grades'] ?? [];
        ?>

        <!-- ===== STEP 2: SIDE-BY-SIDE COMPARISON & MERGE CONFIRMATION ===== -->
        <form method="POST" action="merge.php" id="confirmMergeForm">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action" value="confirm_merge">
            <input type="hidden" name="target_id" value="<?= (int)$pT['id'] ?>">
            <input type="hidden" name="source_id" value="<?= (int)$pS['id'] ?>">

            <div class="card mb-4 border-primary shadow-sm">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-0">
                            <i class="bi bi-sliders2-vertical me-2"></i>2. Preview Perbandingan Data &amp; Konfirmasi Penggabungan
                        </h5>
                        <small class="opacity-75">
                            Tingkat Kemiripan Nama: <strong><?= (int)$preview['similarity'] ?>%</strong>
                        </small>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="merge.php?target_id=<?= (int)$pS['id'] ?>&source_id=<?= (int)$pT['id'] ?>"
                           class="btn btn-sm btn-light fw-semibold">
                            <i class="bi bi-arrow-left-right me-1"></i>Balik Arah Merge
                        </a>
                        <?php if ($preview['ok']): ?>
                            <button type="submit" class="btn btn-sm btn-warning fw-bold text-dark"
                                    onclick="return confirm('Gabungkan seluruh riwayat #<?= (int)$pS['id'] ?> (<?= e(addslashes($pS['full_name'])) ?>) ke #<?= (int)$pT['id'] ?> (<?= e(addslashes($pT['full_name'])) ?>) dan sinkronkan ulang poin ELO?');">
                                <i class="bi bi-intersect me-1"></i>Konfirmasi &amp; Gabungkan Sekarang
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (!empty($preview['warnings'])): ?>
                        <div class="alert alert-warning mb-3">
                            <h6 class="fw-bold mb-1"><i class="bi bi-info-circle-fill me-1"></i>Catatan Rekonsiliasi Otomatis:</h6>
                            <ul class="mb-0 small ps-3">
                                <?php foreach ($preview['warnings'] as $w): ?>
                                    <li><?= e($w) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <!-- Side-by-Side Comparison Cards -->
                    <div class="row g-3 mb-4">
                        <!-- Target Player Column -->
                        <div class="col-md-6">
                            <div class="border border-success border-2 rounded-3 p-3 h-100 bg-success bg-opacity-10">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>PEMAIN UTAMA (DIPERTAHANKAN)</span>
                                    <span class="fw-bold text-muted">ID #<?= (int)$pT['id'] ?></span>
                                </div>
                                <h5 class="fw-bold mb-1"><?= e($pT['full_name']) ?></h5>
                                <div class="small text-muted mb-3">
                                    Klub: <strong><?= e($pT['club_name'] ?? 'Tanpa Klub') ?></strong> &bull;
                                    Gender: <strong><?= e($pT['gender']) ?></strong> &bull;
                                    Lahir: <strong><?= date('d M Y', strtotime($pT['birth_date'])) ?></strong>
                                </div>

                                <div class="row g-2 mb-3 text-center">
                                    <div class="col-4">
                                        <div class="bg-white border rounded p-2">
                                            <div class="fw-bold fs-5 text-primary"><?= count($tCard['matches']) ?></div>
                                            <div class="small text-muted">Pertandingan</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white border rounded p-2">
                                            <div class="fw-bold fs-5 text-success"><?= count($tCard['events']) ?></div>
                                            <div class="small text-muted">Partisipasi Event</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white border rounded p-2">
                                            <div class="fw-bold fs-5 text-warning text-dark"><?= count($tCard['bonuses']) ?></div>
                                            <div class="small text-muted">Bonus Poin</div>
                                        </div>
                                    </div>
                                </div>

                                <h6 class="fw-bold small text-uppercase text-muted mb-2">Rating &amp; Grade Saat Ini</h6>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <?php foreach ($tCard['ratings'] as $catKey => $r): ?>
                                        <?php if (!$r['applicable']) continue; ?>
                                        <span class="badge bg-white text-dark border p-2">
                                            <?= e($r['category_label']) ?>: <strong><?= (int)$r['rating'] ?></strong>
                                            (Grade <?= e($r['grade']) ?> &bull; <?= (int)$r['wins'] ?>W-<?= (int)$r['losses'] ?>L)
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <h6 class="fw-bold small text-uppercase text-muted mb-1">Riwayat Event (<?= count($tCard['events']) ?>)</h6>
                                <?php if (empty($tCard['events'])): ?>
                                    <p class="small text-muted mb-2">Belum ada riwayat event.</p>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush small mb-2 rounded border">
                                        <?php foreach (array_slice($tCard['events'], 0, 5) as $ev): ?>
                                            <li class="list-group-item py-1 px-2">
                                                <strong><?= e($ev['event_name']) ?></strong> — <span class="badge bg-light text-dark border"><?= e($ev['category']) ?></span>
                                                <div class="text-muted">Pasangan: <?= e($ev['primary_name']) ?><?= $ev['partner_name'] ? ' / ' . e($ev['partner_name']) : '' ?>
                                                <?= !empty($ev['achievement']) ? ' &bull; <strong>' . e($ev['achievement']) . '</strong>' : '' ?></div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>

                                <h6 class="fw-bold small text-uppercase text-muted mb-1">Riwayat Pertandingan Terakhir (<?= count($tCard['matches']) ?>)</h6>
                                <?php if (empty($tCard['matches'])): ?>
                                    <p class="small text-muted mb-0">Belum ada riwayat pertandingan.</p>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush small mb-0 rounded border">
                                        <?php foreach (array_slice($tCard['matches'], 0, 5) as $m): ?>
                                            <li class="list-group-item py-1 px-2">
                                                <span class="text-muted"><?= date('d/m/Y', strtotime($m['match_date'])) ?>:</span>
                                                <?= e($m['team1_names']) ?> vs <?= e($m['team2_names']) ?>
                                                (<?= e($m['score_team1'] ?: '-') ?> / <?= e($m['score_team2'] ?: '-') ?>)
                                                <span class="badge <?= (int)$m['rating_change'] >= 0 ? 'bg-success' : 'bg-danger' ?>">
                                                    <?= (int)$m['rating_change'] >= 0 ? '+' . (int)$m['rating_change'] : (int)$m['rating_change'] ?> ELO
                                                </span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Source (Duplicate) Player Column -->
                        <div class="col-md-6">
                            <div class="border border-danger border-2 rounded-3 p-3 h-100 bg-danger bg-opacity-10">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-danger"><i class="bi bi-arrow-left-circle me-1"></i>PEMAIN DUPLIKAT (DIGABUNG &amp; DIHAPUS)</span>
                                    <span class="fw-bold text-muted">ID #<?= (int)$pS['id'] ?></span>
                                </div>
                                <h5 class="fw-bold mb-1"><?= e($pS['full_name']) ?></h5>
                                <div class="small text-muted mb-3">
                                    Klub: <strong><?= e($pS['club_name'] ?? 'Tanpa Klub') ?></strong> &bull;
                                    Gender: <strong><?= e($pS['gender']) ?></strong> &bull;
                                    Lahir: <strong><?= date('d M Y', strtotime($pS['birth_date'])) ?></strong>
                                </div>

                                <div class="row g-2 mb-3 text-center">
                                    <div class="col-4">
                                        <div class="bg-white border rounded p-2">
                                            <div class="fw-bold fs-5 text-primary"><?= count($sCard['matches']) ?></div>
                                            <div class="small text-muted">Pertandingan</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white border rounded p-2">
                                            <div class="fw-bold fs-5 text-success"><?= count($sCard['events']) ?></div>
                                            <div class="small text-muted">Partisipasi Event</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white border rounded p-2">
                                            <div class="fw-bold fs-5 text-warning text-dark"><?= count($sCard['bonuses']) ?></div>
                                            <div class="small text-muted">Bonus Poin</div>
                                        </div>
                                    </div>
                                </div>

                                <h6 class="fw-bold small text-uppercase text-muted mb-2">Rating &amp; Grade Saat Ini</h6>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <?php foreach ($sCard['ratings'] as $catKey => $r): ?>
                                        <?php if (!$r['applicable']) continue; ?>
                                        <span class="badge bg-white text-dark border p-2">
                                            <?= e($r['category_label']) ?>: <strong><?= (int)$r['rating'] ?></strong>
                                            (Grade <?= e($r['grade']) ?> &bull; <?= (int)$r['wins'] ?>W-<?= (int)$r['losses'] ?>L)
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <h6 class="fw-bold small text-uppercase text-muted mb-1">Riwayat Event yang Akan Dipindahkan (<?= count($sCard['events']) ?>)</h6>
                                <?php if (empty($sCard['events'])): ?>
                                    <p class="small text-muted mb-2">Belum ada riwayat event.</p>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush small mb-2 rounded border">
                                        <?php foreach (array_slice($sCard['events'], 0, 5) as $ev): ?>
                                            <li class="list-group-item py-1 px-2">
                                                <strong><?= e($ev['event_name']) ?></strong> — <span class="badge bg-light text-dark border"><?= e($ev['category']) ?></span>
                                                <div class="text-muted">Pasangan: <?= e($ev['primary_name']) ?><?= $ev['partner_name'] ? ' / ' . e($ev['partner_name']) : '' ?>
                                                <?= !empty($ev['achievement']) ? ' &bull; <strong>' . e($ev['achievement']) . '</strong>' : '' ?></div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>

                                <h6 class="fw-bold small text-uppercase text-muted mb-1">Riwayat Pertandingan yang Akan Dipindahkan (<?= count($sCard['matches']) ?>)</h6>
                                <?php if (empty($sCard['matches'])): ?>
                                    <p class="small text-muted mb-0">Belum ada riwayat pertandingan.</p>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush small mb-0 rounded border">
                                        <?php foreach (array_slice($sCard['matches'], 0, 5) as $m): ?>
                                            <li class="list-group-item py-1 px-2">
                                                <span class="text-muted"><?= date('d/m/Y', strtotime($m['match_date'])) ?>:</span>
                                                <?= e($m['team1_names']) ?> vs <?= e($m['team2_names']) ?>
                                                (<?= e($m['score_team1'] ?: '-') ?> / <?= e($m['score_team2'] ?: '-') ?>)
                                                <span class="badge <?= (int)$m['rating_change'] >= 0 ? 'bg-success' : 'bg-danger' ?>">
                                                    <?= (int)$m['rating_change'] >= 0 ? '+' . (int)$m['rating_change'] : (int)$m['rating_change'] ?> ELO
                                                </span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($preview['ok']): ?>
                        <!-- Merged Profile & Grade Configuration -->
                        <div class="border rounded-3 p-3 bg-light">
                            <h6 class="fw-bold mb-3">
                                <i class="bi bi-pencil-square text-primary me-1"></i>Data Profil &amp; Grade yang Dipertahankan Setelah Merge
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold">Nama Lengkap Final <span class="text-danger">*</span></label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" name="merge_full_name" id="mergeFullName" class="form-control fw-bold"
                                               value="<?= e($pT['full_name']) ?>" required>
                                        <button type="button" class="btn btn-outline-secondary"
                                                onclick="document.getElementById('mergeFullName').value = '<?= e(addslashes($pT['full_name'])) ?>'">
                                            Pakai #<?= (int)$pT['id'] ?>
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary"
                                                onclick="document.getElementById('mergeFullName').value = '<?= e(addslashes($pS['full_name'])) ?>'">
                                            Pakai #<?= (int)$pS['id'] ?>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Tanggal Lahir Final <span class="text-danger">*</span></label>
                                    <input type="date" name="merge_birth_date" class="form-control form-control-sm"
                                           value="<?= e($pT['birth_date']) ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Klub Asal Final</label>
                                    <?php $defaultClubId = $pT['club_id'] !== null ? (int)$pT['club_id'] : ($pS['club_id'] !== null ? (int)$pS['club_id'] : ''); ?>
                                    <select name="merge_club_id" class="form-select form-select-sm">
                                        <option value="">-- Tanpa Klub / Independen --</option>
                                        <?php foreach ($clubs as $cl): ?>
                                            <option value="<?= (int)$cl['id'] ?>" <?= (string)$defaultClubId === (string)$cl['id'] ? 'selected' : '' ?>>
                                                <?= e($cl['club_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Nomor Telepon</label>
                                    <input type="text" name="merge_phone" class="form-control form-control-sm"
                                           value="<?= e($pT['phone'] ?: $pS['phone']) ?>">
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label small fw-semibold">Alamat</label>
                                    <input type="text" name="merge_address" class="form-control form-control-sm"
                                           value="<?= e($pT['address'] ?: $pS['address']) ?>">
                                </div>

                                <?php foreach (ELO_CATEGORIES_ACTIVE as $catKey => $catLabel): ?>
                                    <?php if (!is_category_applicable($pT['gender'], $catKey)) continue; ?>
                                    <?php $selGrade = $recGrades[$catKey] ?? PLAYER_GRADE_DEFAULT; ?>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold">Grade <?= e($catLabel) ?></label>
                                        <select name="merge_grade[<?= e($catKey) ?>]" class="form-select form-select-sm">
                                            <?php foreach (PLAYER_GRADES as $gKey): ?>
                                                <option value="<?= e($gKey) ?>" <?= $selGrade === $gKey ? 'selected' : '' ?>>
                                                    Grade <?= e($gKey) ?> (Rating Awal: <?= (int)(GRADE_STARTING_RATING[$gKey] ?? 0) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($preview['ok']): ?>
                    <div class="card-footer bg-light py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="small text-muted">
                            <i class="bi bi-shield-lock-fill text-success me-1"></i>
                            Proses penggabungan menggunakan <strong>Transaksi Database Atomik</strong> dan langsung menghitung ulang seluruh rating ELO &amp; prestasi.
                        </div>
                        <button type="submit" class="btn btn-success btn-lg px-4 fw-bold"
                                onclick="return confirm('Gabungkan seluruh riwayat #<?= (int)$pS['id'] ?> (<?= e(addslashes($pS['full_name'])) ?>) ke #<?= (int)$pT['id'] ?> (<?= e(addslashes($pT['full_name'])) ?>) dan sinkronkan ulang poin ELO?');">
                            <i class="bi bi-intersect me-2"></i>Konfirmasi &amp; Gabungkan Pemain
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>

    <!-- ===== AUTO-DETECTED DUPLICATE CANDIDATES TABLE ===== -->
    <div class="card shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-magic text-primary me-2"></i>Deteksi Otomatis Kandidat Pemain Duplikat di Database (<?= count($duplicateCandidates) ?> Pasang)
                </h5>
                <p class="text-muted small mb-0">
                    Daftar pemain dengan nama dan kode klub yang sangat mirip namun terdaftar sebagai 2 ID berbeda. Klik <strong>Bandingkan &amp; Merge</strong> untuk meninjau detailnya.
                </p>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:110px;" class="text-center">Kemiripan</th>
                            <th>Rekomendasi Pemain Utama (Dipertahankan)</th>
                            <th>Kandidat Duplikat (Akan Digabung)</th>
                            <th>Alasan Deteksi</th>
                            <th class="text-end" style="width:190px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($duplicateCandidates)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    Tidak ditemukan kandidat nama pemain yang terindikasi duplikat.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($duplicateCandidates as $cand): ?>
                                <?php
                                $isATarget = (int)$cand['player_a']['id'] === (int)$cand['recommended_target_id'];
                                $recT = $isATarget ? $cand['player_a'] : $cand['player_b'];
                                $recS = $isATarget ? $cand['player_b'] : $cand['player_a'];
                                $sim = (int)$cand['similarity'];
                                $badgeCls = $sim >= 90 ? 'bg-danger' : ($sim >= 82 ? 'bg-warning text-dark' : 'bg-info text-dark');
                                ?>
                                <tr>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeCls ?> fs-6"><?= $sim ?>%</span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-success">
                                            #<?= (int)$recT['id'] ?> — <?= e($recT['full_name']) ?>
                                        </div>
                                        <div class="small text-muted">
                                            <?= e($recT['club_name'] ?? 'Tanpa Klub') ?> &bull;
                                            <?= (int)$recT['match_count'] ?> match &bull;
                                            <?= (int)$recT['event_count'] ?> event
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-danger">
                                            #<?= (int)$recS['id'] ?> — <?= e($recS['full_name']) ?>
                                        </div>
                                        <div class="small text-muted">
                                            <?= e($recS['club_name'] ?? 'Tanpa Klub') ?> &bull;
                                            <?= (int)$recS['match_count'] ?> match &bull;
                                            <?= (int)$recS['event_count'] ?> event
                                        </div>
                                    </td>
                                    <td class="small text-muted"><?= e($cand['reason']) ?></td>
                                    <td class="text-end">
                                        <a href="merge.php?target_id=<?= (int)$recT['id'] ?>&source_id=<?= (int)$recS['id'] ?>"
                                           class="btn btn-sm btn-primary">
                                            <i class="bi bi-intersect me-1"></i>Bandingkan &amp; Merge
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<script>
function swapSelectedPlayers() {
    const selTarget = document.getElementById('selectTargetId');
    const selSource = document.getElementById('selectSourceId');
    if (!selTarget || !selSource) return;
    const tmp = selTarget.value;
    selTarget.value = selSource.value;
    selSource.value = tmp;
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
