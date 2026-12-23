<?php
/**
 * admin/events/challonge_import.php
 * Batch Import Challonge Tournament (Participants, Singles/Doubles Players,
 * Bracket Tree, Match Scores, Achievements, Bonus Points & ELO Replay).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

@set_time_limit(120);

$pageTitle = 'Import Batch Challonge';
$activeMenu = 'events';

// ----- Load all events for selector -----
$allEvents = $conn->query("SELECT id, event_name, start_date, end_date, location FROM events ORDER BY start_date DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
$eventsById = [];
foreach ($allEvents as $ev) {
    $eventsById[(int)$ev['id']] = $ev;
}

$selectedEventId = (int)($_POST['event_id'] ?? $_GET['event_id'] ?? 0);
if ($selectedEventId <= 0 && !empty($allEvents)) {
    $selectedEventId = (int)$allEvents[0]['id'];
}
$currentEvent = $eventsById[$selectedEventId] ?? null;

$selectedCategory = clean_input($_POST['category'] ?? $_GET['category'] ?? '');
$sourceType = clean_input($_POST['source_type'] ?? 'project_file');
$selectedProjectFile = clean_input($_POST['project_file'] ?? '');
$rawJsonInput = $_POST['raw_json'] ?? '';

$projectJsonFiles = challonge_list_project_json_files();
if ($selectedProjectFile === '' && !empty($projectJsonFiles)) {
    $selectedProjectFile = $projectJsonFiles[0]['name'];
}

$parseErrors = [];
$confirmErrors = [];
$importSuccessSummary = null;
$draft = null;
$mappingData = null;
$existingState = null;
$postOverrides = [];

// ----- Handle POST Actions -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $parseErrors[] = 'Sesi keamanan (CSRF token) tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $action = $_POST['action'] ?? 'preview';

        if ($action === 'preview') {
            if (!$currentEvent) {
                $parseErrors[] = 'Pilih event tujuan terlebih dahulu.';
            } else {
                $rawPayload = '';
                $sourceLabel = '';

                if ($sourceType === 'project_file') {
                    $matchedFile = null;
                    foreach ($projectJsonFiles as $pf) {
                        if ($pf['name'] === $selectedProjectFile) {
                            $matchedFile = $pf;
                            break;
                        }
                    }
                    if (!$matchedFile || !is_readable($matchedFile['path'])) {
                        $parseErrors[] = 'File JSON proyek yang dipilih tidak ditemukan atau tidak dapat dibaca.';
                    } else {
                        $rawPayload = (string)file_get_contents($matchedFile['path']);
                        $sourceLabel = 'File Proyek: ' . $matchedFile['name'];
                    }
                } elseif ($sourceType === 'upload_file') {
                    if (empty($_FILES['json_file']['tmp_name']) || ($_FILES['json_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        $parseErrors[] = 'Silakan pilih file .json untuk diunggah.';
                    } else {
                        $rawPayload = (string)file_get_contents($_FILES['json_file']['tmp_name']);
                        $sourceLabel = 'Upload File: ' . basename((string)$_FILES['json_file']['name']);
                    }
                } elseif ($sourceType === 'raw_json') {
                    $trimmedInput = trim($rawJsonInput);
                    if ($trimmedInput === '') {
                        $parseErrors[] = 'Silakan tempelkan isi JSON Challonge atau URL sumber.';
                    } elseif (preg_match('~^https?://~i', $trimmedInput)) {
                        // Check if user pasted a Challonge URL that matches a local project JSON file
                        $parsedUrl = challonge_parse_url($trimmedInput);
                        $matchedByUrl = null;
                        if ($parsedUrl) {
                            $slugLower = strtolower($parsedUrl['id'] ?? $parsedUrl['slug'] ?? '');
                            foreach ($projectJsonFiles as $pf) {
                                $content = (string)file_get_contents($pf['path']);
                                if ($slugLower !== '' && stripos($content, $slugLower) !== false) {
                                    $matchedByUrl = $pf;
                                    break;
                                }
                            }
                        }
                        if ($matchedByUrl) {
                            $rawPayload = (string)file_get_contents($matchedByUrl['path']);
                            $sourceLabel = 'Ekstraksi Lokal untuk URL ' . $trimmedInput . ' (' . $matchedByUrl['name'] . ')';
                        } else {
                            $parseErrors[] = 'URL Challonge publik tidak menyediakan endpoint JSON terbuka tanpa API Key / file ekstraksi. Silakan gunakan opsi "File JSON Proyek" atau unggah/tempel JSON hasil ekstraksi.';
                        }
                    } else {
                        $rawPayload = $trimmedInput;
                        $sourceLabel = 'Input JSON Manual';
                    }
                }

                if (empty($parseErrors) && $rawPayload !== '') {
                    $parsed = challonge_parse_import_payload($rawPayload, $selectedCategory);
                    if (!$parsed['ok']) {
                        $parseErrors = array_merge($parseErrors, $parsed['errors']);
                    } else {
                        // Use inferred category if admin left category empty or auto
                        if ($selectedCategory === '' && !empty($parsed['meta']['inferred_category'])) {
                            $selectedCategory = $parsed['meta']['inferred_category'];
                        }
                        if ($selectedCategory === '') {
                            $selectedCategory = 'Ganda Putra A';
                        }
                        $parsed['meta']['source_label'] = $sourceLabel;
                        $_SESSION['challonge_import_draft'] = [
                            'event_id'     => $selectedEventId,
                            'category'     => $selectedCategory,
                            'meta'         => $parsed['meta'],
                            'warnings'     => $parsed['warnings'],
                            'participants' => $parsed['participants'],
                            'matches'      => $parsed['matches'],
                        ];
                        $draft = $_SESSION['challonge_import_draft'];
                    }
                }
            }
        } elseif ($action === 'confirm') {
            $draft = $_SESSION['challonge_import_draft'] ?? null;
            if (!$draft || !$currentEvent) {
                $parseErrors[] = 'Data sesi preview tidak ditemukan atau telah kedaluwarsa. Silakan lakukan Proses & Preview ulang.';
            } else {
                if ($selectedCategory === '') {
                    $selectedCategory = $draft['category'] ?? 'Ganda Putra A';
                }
                $execResult = challonge_execute_batch_import($conn, $selectedEventId, $selectedCategory, $draft, $_POST);
                if ($execResult['ok']) {
                    $importSuccessSummary = $execResult['summary'];
                    $importSuccessSummary['event_id'] = $selectedEventId;
                    $importSuccessSummary['event_name'] = $currentEvent['event_name'];
                    $importSuccessSummary['category'] = $selectedCategory;
                    $importSuccessSummary['tournament_name'] = $draft['meta']['tournament_name'] ?? 'Turnamen Challonge';
                    unset($_SESSION['challonge_import_draft']);
                    $draft = null;
                } else {
                    $confirmErrors = $execResult['errors'];
                    $postOverrides = $_POST;
                }
            }
        }
    }
}

// If we have an active draft (from preview or failed confirm), prepare player mapping & existing state
if ($draft && $currentEvent) {
    $mappingData = challonge_match_participants_to_players($conn, $draft['participants'], $selectedCategory);
    $existingState = challonge_inspect_existing_category_state($conn, $selectedEventId, $selectedCategory);
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-cloud-arrow-down-fill text-primary me-2"></i>Import Batch Turnamen Challonge
            </h3>
            <p class="text-muted mb-0">
                Impor peserta, pasangan ganda, struktur bagan gugur, skor, pemenang, prestasi &amp; perhitungan ELO dalam satu transaksi aman.
            </p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($currentEvent): ?>
                <a href="view.php?id=<?= (int)$currentEvent['id'] ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Kembali ke Event
                </a>
            <?php else: ?>
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Daftar Event
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php display_flash(); ?>

    <?php if (!empty($parseErrors)): ?>
        <div class="alert alert-danger shadow-sm">
            <h6 class="fw-bold mb-2"><i class="bi bi-exclamation-octagon-fill me-2"></i>Gagal Memproses Sumber Data</h6>
            <ul class="mb-0 ps-3">
                <?php foreach ($parseErrors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($confirmErrors)): ?>
        <div class="alert alert-danger shadow-sm">
            <h6 class="fw-bold mb-2"><i class="bi bi-shield-exclamation me-2"></i>Validasi Penyimpanan Gagal (Belum Ada Data yang Diubah)</h6>
            <ul class="mb-0 ps-3">
                <?php foreach ($confirmErrors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($importSuccessSummary): ?>
        <!-- ===== STEP 3: IMPORT RESULT SUMMARY ===== -->
        <div class="card border-success mb-4 shadow-sm">
            <div class="card-header bg-success text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-check-circle-fill me-2"></i>Import Batch Challonge Berhasil Disimpan!
                </h5>
                <span class="badge bg-white text-success fw-bold"><?= e($importSuccessSummary['category']) ?></span>
            </div>
            <div class="card-body">
                <p class="mb-3">
                    Turnamen <strong><?= e($importSuccessSummary['tournament_name']) ?></strong> berhasil diimpor ke event
                    <strong><?= e($importSuccessSummary['event_name']) ?></strong> (Kategori: <strong><?= e($importSuccessSummary['category']) ?></strong>).
                </p>

                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-primary"><?= (int)$importSuccessSummary['participants_inserted'] ?></div>
                            <div class="small text-muted">Peserta Baru Ditambahkan</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-secondary"><?= (int)$importSuccessSummary['participants_reused'] ?></div>
                            <div class="small text-muted">Peserta Eksisting Dipertahankan</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-success"><?= (int)$importSuccessSummary['players_created'] ?></div>
                            <div class="small text-muted">Pemain Baru Dibuat di DB</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="border rounded-3 p-3 bg-light text-center h-100">
                            <div class="fs-3 fw-bold text-dark">
                                <?= (int)$importSuccessSummary['matches_inserted'] + (int)$importSuccessSummary['matches_updated'] ?>
                            </div>
                            <div class="small text-muted">
                                Partai Bagan (<?= (int)$importSuccessSummary['matches_inserted'] ?> baru, <?= (int)$importSuccessSummary['matches_updated'] ?> diperbarui)
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($importSuccessSummary['sync_notes'])): ?>
                    <div class="alert alert-warning mb-3">
                        <h6 class="fw-bold mb-1"><i class="bi bi-info-circle me-1"></i>Catatan Sinkronisasi ELO:</h6>
                        <ul class="mb-0 small">
                            <?php foreach ($importSuccessSummary['sync_notes'] as $sn): ?>
                                <li><?= e($sn) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info mb-3 small">
                        <i class="bi bi-stars me-1"></i>
                        Seluruh hasil pertandingan yang selesai telah disinkronkan ke riwayat pertandingan (<code>matches</code>), pencapaian babak (<code>achievement</code>), poin bonus turnamen, dan perhitungan ulang rating ELO.
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2">
                    <a href="bracket.php?event_id=<?= (int)$importSuccessSummary['event_id'] ?>&category=<?= urlencode($importSuccessSummary['category']) ?>"
                       class="btn btn-primary">
                        <i class="bi bi-diagram-3 me-1"></i>Lihat Bagan &amp; Jadwal (<?= e($importSuccessSummary['category']) ?>)
                    </a>
                    <a href="view.php?id=<?= (int)$importSuccessSummary['event_id'] ?>" class="btn btn-outline-primary">
                        <i class="bi bi-calendar-event me-1"></i>Lihat Detail Event &amp; Daftar Peserta
                    </a>
                    <a href="challonge_import.php?event_id=<?= (int)$importSuccessSummary['event_id'] ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-repeat me-1"></i>Impor Kategori Lainnya
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== STEP 1: DATA SOURCE INPUT CARD ===== -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0"><i class="bi bi-sliders me-2 text-primary"></i>1. Pilih Event, Kategori &amp; Sumber Data Challonge</h5>
        </div>
        <div class="card-body">
            <form method="POST" action="challonge_import.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" value="preview">

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Event Tujuan <span class="text-danger">*</span></label>
                        <select name="event_id" class="form-select" required>
                            <?php foreach ($allEvents as $ev): ?>
                                <option value="<?= (int)$ev['id'] ?>" <?= (int)$ev['id'] === $selectedEventId ? 'selected' : '' ?>>
                                    #<?= (int)$ev['id'] ?> — <?= e($ev['event_name']) ?> (<?= date('d M Y', strtotime($ev['start_date'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            Kategori Pertandingan
                            <span class="text-muted fw-normal small">(Kosongkan untuk deteksi otomatis dari JSON)</span>
                        </label>
                        <select name="category" class="form-select">
                            <option value="" <?= $selectedCategory === '' ? 'selected' : '' ?>>-- Deteksi Otomatis dari Sumber JSON --</option>
                            <?php foreach (EVENT_CATEGORY_GROUPS as $groupLabel => $options): ?>
                                <optgroup label="<?= e($groupLabel) ?>">
                                    <?php foreach ($options as $c): ?>
                                        <option value="<?= e($c) ?>" <?= $selectedCategory === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold d-block">Metode Input Sumber Data <span class="text-danger">*</span></label>
                    <div class="btn-group flex-wrap" role="group">
                        <input type="radio" class="btn-check" name="source_type" id="srcProjectFile" value="project_file"
                               <?= $sourceType === 'project_file' ? 'checked' : '' ?> onchange="toggleSourceInput()">
                        <label class="btn btn-outline-primary" for="srcProjectFile">
                            <i class="bi bi-folder2-open me-1"></i>File JSON Proyek (<?= count($projectJsonFiles) ?> tersedia)
                        </label>

                        <input type="radio" class="btn-check" name="source_type" id="srcUploadFile" value="upload_file"
                               <?= $sourceType === 'upload_file' ? 'checked' : '' ?> onchange="toggleSourceInput()">
                        <label class="btn btn-outline-primary" for="srcUploadFile">
                            <i class="bi bi-file-earmark-arrow-up me-1"></i>Upload File .JSON
                        </label>

                        <input type="radio" class="btn-check" name="source_type" id="srcRawJson" value="raw_json"
                               <?= $sourceType === 'raw_json' ? 'checked' : '' ?> onchange="toggleSourceInput()">
                        <label class="btn btn-outline-primary" for="srcRawJson">
                            <i class="bi bi-code-slash me-1"></i>Tempel JSON Mentah / URL Challonge
                        </label>
                    </div>
                </div>

                <!-- Option A: Project File Selector -->
                <div id="boxProjectFile" class="mb-3 <?= $sourceType === 'project_file' ? '' : 'd-none' ?>">
                    <label class="form-label small fw-semibold">Pilih File JSON Ekstraksi di Folder Proyek</label>
                    <?php if (empty($projectJsonFiles)): ?>
                        <div class="alert alert-warning small mb-0">
                            Belum ada file <code>.json</code> di direktori proyek. Silakan gunakan tab <strong>Upload File .JSON</strong> atau <strong>Tempel JSON Mentah</strong>.
                        </div>
                    <?php else: ?>
                        <select name="project_file" class="form-select">
                            <?php foreach ($projectJsonFiles as $pf): ?>
                                <option value="<?= e($pf['name']) ?>" <?= $selectedProjectFile === $pf['name'] ? 'selected' : '' ?>>
                                    <?= e($pf['name']) ?> (<?= number_format($pf['size'] / 1024, 1) ?> KB — diubah <?= date('d M Y H:i', $pf['mtime']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            Mendukung skema JSON ekstraksi Challonge (seperti <code>opentrisalacup_kategoriA.json</code>) maupun JSON standar Challonge API v1.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Option B: File Upload -->
                <div id="boxUploadFile" class="mb-3 <?= $sourceType === 'upload_file' ? '' : 'd-none' ?>">
                    <label class="form-label small fw-semibold">Unggah File JSON Turnamen Challonge (<code>.json</code>)</label>
                    <input type="file" name="json_file" class="form-control" accept=".json,application/json">
                </div>

                <!-- Option C: Raw JSON Paste / URL -->
                <div id="boxRawJson" class="mb-3 <?= $sourceType === 'raw_json' ? '' : 'd-none' ?>">
                    <label class="form-label small fw-semibold">Tempel Isi JSON Turnamen Challonge atau URL Turnamen</label>
                    <textarea name="raw_json" rows="6" class="form-control font-monospace small"
                              placeholder='{"tournament": {...}, "participants": [...], "matches": [...]}'><?= e($rawJsonInput) ?></textarea>
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-search me-1"></i>Proses &amp; Tampilkan Preview
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($draft && $mappingData && $currentEvent): ?>
        <?php
        $meta = $draft['meta'];
        $isDoubles = $mappingData['is_doubles'];
        $requiredGender = $mappingData['required_gender'];
        $clubs = $mappingData['clubs'];
        $allPlayers = $mappingData['all_players'];
        $mappedParticipants = $mappingData['participants'];
        $matches = $draft['matches'];

        // Calculate player matching stats
        $statExact = 0;
        $statSimilarHigh = 0;
        $statReview = 0;
        $statNew = 0;
        foreach ($mappedParticipants as $pKey => $mp) {
            foreach ($mp['slots'] as $sNum => $sl) {
                if ($sl['status'] === 'exact') $statExact++;
                elseif ($sl['status'] === 'similar_high') $statSimilarHigh++;
                elseif (in_array($sl['status'], ['similar_review', 'ambiguous', 'missing'], true)) $statReview++;
                else $statNew++;
            }
        }

        // Group matches by round_number
        $matchesByRound = [];
        foreach ($matches as $mKey => $m) {
            $matchesByRound[(int)$m['round_number']][$mKey] = $m;
        }
        ksort($matchesByRound);

        $defaultMatchDateVal = $postOverrides['default_match_date'] ?? ($currentEvent['start_date'] ?: date('Y-m-d'));
        $importModeVal = $postOverrides['import_mode'] ?? 'reconcile';
        ?>

        <!-- ===== STEP 2: PREVIEW, PLAYER MAPPING & CONFIRMATION FORM ===== -->
        <form method="POST" action="challonge_import.php" id="confirmImportForm">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action" value="confirm">
            <input type="hidden" name="event_id" value="<?= (int)$selectedEventId ?>">
            <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
            <input type="hidden" name="source_type" value="<?= e($sourceType) ?>">
            <input type="hidden" name="project_file" value="<?= e($selectedProjectFile) ?>">

            <!-- 2A. Tournament Summary & Reconciliation Settings -->
            <div class="card mb-4 border-primary shadow-sm">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-0">
                            <i class="bi bi-clipboard2-check me-2"></i>2. Preview Turnamen &amp; Pengaturan Sinkronisasi
                        </h5>
                        <small class="opacity-75"><?= e($meta['source_label'] ?? '') ?></small>
                    </div>
                    <span class="badge bg-white text-primary fs-6"><?= e($selectedCategory) ?></span>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <div class="p-3 border rounded-3 bg-light h-100">
                                <div class="text-muted small">Turnamen Sumber</div>
                                <div class="fw-bold"><?= e($meta['tournament_name']) ?></div>
                                <?php if (!empty($meta['source_url'])): ?>
                                    <a href="<?= e($meta['source_url']) ?>" target="_blank" rel="noopener noreferrer" class="small text-truncate d-block">
                                        <?= e($meta['source_url']) ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="p-3 border rounded-3 bg-light h-100">
                                <div class="text-muted small">Skala Bagan</div>
                                <div class="fw-bold fs-5">
                                    <?= (int)$meta['participant_count'] ?> <?= $isDoubles ? 'Pasangan' : 'Peserta' ?>
                                    &bull; <?= (int)$meta['match_count'] ?> Partai
                                </div>
                                <div class="small text-muted"><?= (int)$meta['round_count'] ?> Babak (Single Elimination)</div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="p-3 border rounded-3 bg-light h-100">
                                <div class="text-muted small">Identifikasi Pemain (<?= $statExact + $statSimilarHigh + $statReview + $statNew ?> Slot)</div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <span class="badge bg-success"><?= $statExact ?> Cocok Persis</span>
                                    <span class="badge bg-info text-dark"><?= $statSimilarHigh ?> Mirip Tinggi</span>
                                    <?php if ($statReview > 0): ?>
                                        <span class="badge bg-warning text-dark"><?= $statReview ?> Perlu Cek</span>
                                    <?php endif; ?>
                                    <?php if ($statNew > 0): ?>
                                        <span class="badge bg-primary"><?= $statNew ?> Pemain Baru</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="p-3 border rounded-3 bg-light h-100">
                                <div class="text-muted small">Data Kategori Saat Ini di DB</div>
                                <div class="fw-bold">
                                    <?= (int)$existingState['existing_participants'] ?> Peserta &bull;
                                    <?= (int)$existingState['existing_matches'] ?> Partai
                                </div>
                                <div class="small text-muted">
                                    <?= (int)$existingState['with_manual_schedule'] ?> partai berjadwal lapangan/jam
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($draft['warnings'])): ?>
                        <div class="alert alert-warning mb-3">
                            <h6 class="fw-bold mb-2">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i>Catatan Kualitas Data &amp; Rekonsiliasi Sumber (<?= count($draft['warnings']) ?>)
                            </h6>
                            <ul class="mb-0 small ps-3">
                                <?php foreach ($draft['warnings'] as $w): ?>
                                    <li><?= e($w) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 align-items-end pt-2 border-top">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">
                                Tanggal Pertandingan Default <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="default_match_date" class="form-control"
                                   value="<?= e($defaultMatchDateVal) ?>" required>
                            <div class="form-text small">
                                Digunakan untuk riwayat pertandingan &amp; urutan replay ELO jika partai tidak memiliki tanggal spesifik.
                            </div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">
                                Strategi Idempotensi &amp; Rekonsiliasi Bagan
                            </label>
                            <div class="row g-2">
                                <div class="col-sm-6">
                                    <label class="border rounded-3 p-2 d-flex align-items-start gap-2 w-100 cursor-pointer bg-light">
                                        <input type="radio" name="import_mode" value="reconcile" class="form-check-input mt-1"
                                               <?= $importModeVal === 'reconcile' ? 'checked' : '' ?>>
                                        <span class="small">
                                            <strong class="d-block">Rekonsiliasi Aman (Direkomendasikan)</strong>
                                            Pertahankan peserta yang sudah ada (termasuk pasangan A/B atau B/A) dan perbarui partai di tempat tanpa menghapus jadwal <code>court</code> / <code>match_time</code> manual.
                                        </span>
                                    </label>
                                </div>
                                <div class="col-sm-6">
                                    <label class="border rounded-3 p-2 d-flex align-items-start gap-2 w-100 cursor-pointer">
                                        <input type="radio" name="import_mode" value="replace" class="form-check-input mt-1"
                                               <?= $importModeVal === 'replace' ? 'checked' : '' ?>>
                                        <span class="small">
                                            <strong class="d-block text-danger">Ganti Ulang Bagan Kategori Ini</strong>
                                            Hapus seluruh partai bagan lama pada kategori <strong><?= e($selectedCategory) ?></strong> sebelum mengimpor struktur bagan baru.
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 pt-3 border-top">
                        <div class="small text-muted">
                            <i class="bi bi-shield-lock-fill text-success me-1"></i>
                            Periksa pemetaan peserta &amp; pertandingan di bawah, lalu klik <strong>Konfirmasi &amp; Simpan Import Batch</strong>.
                        </div>
                        <button type="submit" class="btn btn-success px-4 fw-bold"
                                onclick="return confirm('Konfirmasi penyimpanan Batch Import Challonge untuk kategori <?= e(addslashes($selectedCategory)) ?>?');">
                            <i class="bi bi-cloud-check-fill me-2"></i>Konfirmasi &amp; Simpan Import Batch
                        </button>
                    </div>
                </div>
            </div>
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-0">
                            <i class="bi bi-people-fill text-primary me-2"></i>3. Tabel Pemetaan Peserta &amp; Identifikasi Pemain (<?= count($mappedParticipants) ?> <?= $isDoubles ? 'Pasangan' : 'Peserta' ?>)
                        </h5>
                        <p class="text-muted small mb-0">
                            Periksa pemetaan setiap pemain ke database <code>players</code>. Untuk nama yang mirip atau belum terdaftar, Anda dapat memilih pemain yang sudah ada atau membuat pemain baru.
                        </p>
                    </div>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <a href="<?= BASE_URL ?>/admin/players/merge.php" target="_blank" class="btn btn-sm btn-outline-dark">
                            <i class="bi bi-intersect me-1"></i>Merge Pemain Duplikat di DB
                        </a>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-outline-secondary active" onclick="filterParticipantRows('all', this)">
                                Semua (<?= count($mappedParticipants) ?>)
                            </button>
                            <button type="button" class="btn btn-outline-warning text-dark" onclick="filterParticipantRows('attention', this)">
                                Mirip / Baru / Perlu Cek (<?= $statSimilarHigh + $statReview + $statNew ?> slot)
                            </button>
                            <button type="button" class="btn btn-outline-success" onclick="filterParticipantRows('exact', this)">
                                Cocok Persis
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="participantMappingTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:65px;" class="text-center">Kode</th>
                                    <th style="width:220px;">Nama Peserta Sumber (Challonge)</th>
                                    <th style="width:85px;" class="text-center">Seed #</th>
                                    <th>Pemain 1 <?= $requiredGender ? '(' . e($requiredGender) . ')' : '' ?></th>
                                    <?php if ($isDoubles): ?>
                                        <th>Pemain 2 (Pasangan Ganda)</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mappedParticipants as $pKey => $part): ?>
                                    <?php
                                    $rowNeedsAttention = false;
                                    foreach ($part['slots'] as $sl) {
                                        if ($sl['status'] !== 'exact') {
                                            $rowNeedsAttention = true;
                                            break;
                                        }
                                    }
                                    $seedVal = $postOverrides['seed'][$pKey] ?? ($part['seed_number'] ?? '');
                                    ?>
                                    <tr class="participant-row" data-row-status="<?= $rowNeedsAttention ? 'attention' : 'exact' ?>">
                                        <td class="text-center fw-bold text-muted"><?= e($pKey) ?></td>
                                        <td>
                                            <div class="fw-bold"><?= e($part['raw_name']) ?></div>
                                            <div class="small text-muted">
                                                <?php if ($part['standing_rank'] !== null && $part['standing_rank'] !== 999): ?>
                                                    Rank #<?= (int)$part['standing_rank'] ?>
                                                <?php endif; ?>
                                                <?php if ($part['standing_wins'] !== null || $part['standing_loss'] !== null): ?>
                                                    &bull; Rekor: <?= (int)$part['standing_wins'] ?>W - <?= (int)$part['standing_loss'] ?>L
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <input type="number" name="seed[<?= e($pKey) ?>]" class="form-control form-control-sm text-center"
                                                   min="1" value="<?= e((string)$seedVal) ?>" placeholder="-">
                                        </td>

                                        <?php for ($s = 1; $s <= ($isDoubles ? 2 : 1); $s++): ?>
                                            <?php
                                            $slot = $part['slots'][$s];
                                            $slotMode = $postOverrides['slot_mode'][$pKey][$s] ?? $slot['mode'];
                                            $selectedPid = (int)($postOverrides['slot_player_id'][$pKey][$s] ?? ($slot['selected_player_id'] ?? 0));
                                            $newNameVal = $postOverrides['new_name'][$pKey][$s] ?? $slot['new_player']['full_name'];
                                            $newGenderVal = $postOverrides['new_gender'][$pKey][$s] ?? $slot['new_player']['gender'];
                                            $newBirthVal = $postOverrides['new_birth'][$pKey][$s] ?? $slot['new_player']['birth_date'];
                                            $newClubVal = $postOverrides['new_club'][$pKey][$s] ?? ($slot['new_player']['club_id'] ?? '');
                                            $newGradeVal = $postOverrides['new_grade'][$pKey][$s] ?? $slot['new_player']['grade'];

                                            $badgeClass = 'bg-secondary';
                                            $badgeText = 'Belum Ditemukan';
                                            if ($slot['status'] === 'exact') {
                                                $badgeClass = 'bg-success';
                                                $badgeText = 'Cocok Persis (100%)';
                                            } elseif ($slot['status'] === 'similar_high') {
                                                $badgeClass = 'bg-info text-dark';
                                                $badgeText = 'Saran Mirip (' . (int)$slot['confidence'] . '%)';
                                            } elseif ($slot['status'] === 'similar_review') {
                                                $badgeClass = 'bg-warning text-dark';
                                                $badgeText = 'Perlu Cek Manual (' . (int)$slot['confidence'] . '%)';
                                            } elseif ($slot['status'] === 'ambiguous') {
                                                $badgeClass = 'bg-danger';
                                                $badgeText = 'Nama Ambigu (Pilih Manual)';
                                            } elseif ($slot['status'] === 'not_found') {
                                                $badgeClass = 'bg-primary';
                                                $badgeText = 'Pemain Baru (Belum Ada di DB)';
                                            }
                                            $domKey = $pKey . '_' . $s;
                                            ?>
                                            <td class="<?= $slot['status'] !== 'exact' ? 'bg-warning bg-opacity-10' : '' ?>">
                                                <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-1">
                                                    <span class="small fw-semibold">
                                                        Sumber: <code class="text-dark"><?= e($slot['raw_name'] ?: '-') ?></code>
                                                    </span>
                                                    <span class="badge <?= $badgeClass ?>"><?= e($badgeText) ?></span>
                                                </div>

                                                <!-- Mode Selector -->
                                                <div class="mb-2">
                                                    <select name="slot_mode[<?= e($pKey) ?>][<?= $s ?>]"
                                                            class="form-select form-select-sm fw-semibold"
                                                            onchange="toggleSlotMode('<?= e($domKey) ?>', this.value)">
                                                        <option value="existing" <?= $slotMode === 'existing' ? 'selected' : '' ?>>
                                                            🔗 Hubungkan ke Pemain Database
                                                        </option>
                                                        <option value="create_new" <?= $slotMode === 'create_new' ? 'selected' : '' ?>>
                                                            ➕ Buat Pemain Baru di Database
                                                        </option>
                                                    </select>
                                                </div>

                                                <!-- Existing Player Dropdown -->
                                                <?php $disEx = $slotMode !== 'existing' ? 'disabled' : ''; ?>
                                                <?php $disNew = $slotMode !== 'create_new' ? 'disabled' : ''; ?>
                                                <div id="slotExisting_<?= e($domKey) ?>" class="<?= $slotMode === 'existing' ? '' : 'd-none' ?>">
                                                    <select name="slot_player_id[<?= e($pKey) ?>][<?= $s ?>]" class="form-select form-select-sm" <?= $disEx ?>>
                                                        <option value="0">-- Pilih Pemain dari Database --</option>
                                                        <?php if (!empty($slot['candidates'])): ?>
                                                            <optgroup label="★ Saran Kandidat Terdekat">
                                                                <?php foreach ($slot['candidates'] as $cand): ?>
                                                                    <option value="<?= (int)$cand['id'] ?>" <?= $selectedPid === (int)$cand['id'] ? 'selected' : '' ?>>
                                                                        <?= e($cand['full_name']) ?>
                                                                        <?= !empty($cand['club_name']) ? ' (' . e($cand['club_name']) . ')' : '' ?>
                                                                        — [Kecocokan <?= (int)$cand['score'] ?>%]
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </optgroup>
                                                        <?php endif; ?>
                                                        <optgroup label="Semua Pemain (<?= count($allPlayers) ?>)">
                                                            <?php foreach ($allPlayers as $dbP): ?>
                                                                <?php if ($requiredGender !== null && $dbP['gender'] !== $requiredGender) continue; ?>
                                                                <option value="<?= (int)$dbP['id'] ?>" <?= $selectedPid === (int)$dbP['id'] ? 'selected' : '' ?>>
                                                                    #<?= (int)$dbP['id'] ?> — <?= e($dbP['full_name']) ?>
                                                                    <?= !empty($dbP['club_name']) ? ' [' . e($dbP['club_name']) . ']' : '' ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </optgroup>
                                                    </select>
                                                </div>

                                                <!-- Create New Player Inline Fields -->
                                                <div id="slotNew_<?= e($domKey) ?>" class="border rounded p-2 bg-white <?= $slotMode === 'create_new' ? '' : 'd-none' ?>">
                                                    <div class="row g-2">
                                                        <div class="col-12">
                                                            <label class="form-label small mb-0">Nama Lengkap Pemain Baru <span class="text-danger">*</span></label>
                                                            <input type="text" name="new_name[<?= e($pKey) ?>][<?= $s ?>]"
                                                                   class="form-control form-control-sm"
                                                                   value="<?= e($newNameVal) ?>" placeholder="Nama lengkap pemain" <?= $disNew ?>>
                                                        </div>
                                                        <div class="col-sm-4">
                                                            <label class="form-label small mb-0">Gender <span class="text-danger">*</span></label>
                                                            <select name="new_gender[<?= e($pKey) ?>][<?= $s ?>]" class="form-select form-select-sm" <?= $disNew ?>>
                                                                <option value="Male" <?= $newGenderVal === 'Male' ? 'selected' : '' ?>>Male (Putra)</option>
                                                                <option value="Female" <?= $newGenderVal === 'Female' ? 'selected' : '' ?>>Female (Putri)</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-sm-4">
                                                            <label class="form-label small mb-0">Tgl Lahir <span class="text-danger">*</span></label>
                                                            <input type="date" name="new_birth[<?= e($pKey) ?>][<?= $s ?>]"
                                                                   class="form-control form-control-sm"
                                                                   value="<?= e($newBirthVal) ?>" <?= $disNew ?>>
                                                        </div>
                                                        <div class="col-sm-4">
                                                            <label class="form-label small mb-0">Grade Awal</label>
                                                            <select name="new_grade[<?= e($pKey) ?>][<?= $s ?>]" class="form-select form-select-sm" <?= $disNew ?>>
                                                                <?php foreach (PLAYER_GRADES as $gKey): ?>
                                                                    <option value="<?= e($gKey) ?>" <?= $newGradeVal === $gKey ? 'selected' : '' ?>>
                                                                        Grade <?= e($gKey) ?> (<?= (int)(GRADE_STARTING_RATING[$gKey] ?? 0) ?>)
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label small mb-0">Klub Asal (Opsional)</label>
                                                            <select name="new_club[<?= e($pKey) ?>][<?= $s ?>]" class="form-select form-select-sm" <?= $disNew ?>>
                                                                <option value="">-- Tanpa Klub / Independen --</option>
                                                                <?php foreach ($clubs as $cl): ?>
                                                                    <option value="<?= (int)$cl['id'] ?>" <?= (string)$newClubVal === (string)$cl['id'] ? 'selected' : '' ?>>
                                                                        <?= e($cl['club_name']) ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-light py-2 d-flex justify-content-end">
                    <button type="submit" class="btn btn-success fw-bold"
                            onclick="return confirm('Konfirmasi penyimpanan Batch Import Challonge untuk kategori <?= e(addslashes($selectedCategory)) ?>?');">
                        <i class="bi bi-cloud-check-fill me-2"></i>Konfirmasi &amp; Simpan Import Batch
                    </button>
                </div>
            </div>

            <!-- 2C. Bracket & Matches Preview Table (Grouped by Round) -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-0">
                            <i class="bi bi-diagram-3-fill text-primary me-2"></i>4. Tabel Preview Pertandingan &amp; Relasi Bagan (<?= count($matches) ?> Partai dalam <?= count($matchesByRound) ?> Babak)
                        </h5>
                        <p class="text-muted small mb-0">
                            Urutan babak, prasyarat pemenang antarbabak (<code>source_match_id</code>), skor, status, dan pemenang telah dipetakan otomatis dan dapat disesuaikan sebelum disimpan.
                        </p>
                    </div>
                </div>
                <div class="card-body">
                    <!-- Round Filter Tabs -->
                    <ul class="nav nav-pills mb-3 gap-1" id="roundTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active btn-sm" type="button" onclick="filterMatchRounds('all', this)">
                                Semua Babak (<?= count($matches) ?>)
                            </button>
                        </li>
                        <?php foreach ($matchesByRound as $rNum => $rMatches): ?>
                            <?php $firstM = reset($rMatches); ?>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link btn-sm" type="button" onclick="filterMatchRounds('<?= (int)$rNum ?>', this)">
                                    R<?= (int)$rNum ?>: <?= e($firstM['round_name']) ?> (<?= count($rMatches) ?>)
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="matchesPreviewTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:90px;" class="text-center">Partai</th>
                                    <th style="width:155px;">Babak</th>
                                    <th>Slot 1 (Sumber &amp; Peserta)</th>
                                    <th>Slot 2 (Sumber &amp; Peserta)</th>
                                    <th style="width:165px;">Skor Gim</th>
                                    <th style="width:140px;">Status</th>
                                    <th style="width:190px;">Pemenang</th>
                                    <th style="width:135px;">Tanggal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($matchesByRound as $rNum => $rMatches): ?>
                                    <?php foreach ($rMatches as $mKey => $m): ?>
                                        <?php
                                        $roundNameVal = $postOverrides['match_round_name'][$mKey] ?? $m['round_name'];
                                        $scoreVal = $postOverrides['match_score'][$mKey] ?? $m['score'];
                                        $statusVal = $postOverrides['match_status'][$mKey] ?? $m['status'];
                                        $winnerVal = (int)($postOverrides['match_winner'][$mKey] ?? ($m['winner_slot'] ?? 0));
                                        $mDateVal = $postOverrides['match_date'][$mKey] ?? ($m['match_date'] ?? '');

                                        // Describe Slot 1 origin
                                        if (!empty($m['slot1_source_key'])) {
                                            $srcM = $matches[$m['slot1_source_key']] ?? null;
                                            $s1Badge = 'Pemenang ' . $m['slot1_source_key'] . ($srcM ? ' (R' . $srcM['round_number'] . ' #' . $srcM['match_order'] . ')' : '');
                                            $s1BadgeClass = 'bg-info text-dark';
                                        } elseif (!empty($m['slot1_direct_part_key'])) {
                                            $s1Badge = 'Peserta ' . $m['slot1_direct_part_key'];
                                            $s1BadgeClass = 'bg-secondary';
                                        } else {
                                            $s1Badge = 'BYE';
                                            $s1BadgeClass = 'bg-light text-muted border';
                                        }

                                        // Describe Slot 2 origin
                                        if (!empty($m['slot2_source_key'])) {
                                            $srcM = $matches[$m['slot2_source_key']] ?? null;
                                            $s2Badge = 'Pemenang ' . $m['slot2_source_key'] . ($srcM ? ' (R' . $srcM['round_number'] . ' #' . $srcM['match_order'] . ')' : '');
                                            $s2BadgeClass = 'bg-info text-dark';
                                        } elseif (!empty($m['slot2_direct_part_key'])) {
                                            $s2Badge = 'Peserta ' . $m['slot2_direct_part_key'];
                                            $s2BadgeClass = 'bg-secondary';
                                        } else {
                                            $s2Badge = 'BYE';
                                            $s2BadgeClass = 'bg-light text-muted border';
                                        }
                                        ?>
                                        <tr class="match-preview-row <?= !empty($m['warnings']) ? 'table-warning' : '' ?>"
                                            data-round="<?= (int)$rNum ?>">
                                            <td class="text-center">
                                                <span class="badge bg-dark"><?= e($mKey) ?></span>
                                                <div class="small text-muted mt-1">R<?= (int)$rNum ?> #<?= (int)$m['match_order'] ?></div>
                                            </td>
                                            <td>
                                                <input type="text" name="match_round_name[<?= e($mKey) ?>]"
                                                       class="form-control form-control-sm"
                                                       value="<?= e($roundNameVal) ?>" maxlength="100">
                                            </td>
                                            <td class="<?= $winnerVal === 1 ? 'bg-success bg-opacity-10' : '' ?>">
                                                <span class="badge <?= $s1BadgeClass ?> mb-1"><?= e($s1Badge) ?></span>
                                                <div class="fw-semibold <?= $winnerVal === 1 ? 'text-success' : '' ?>">
                                                    <?= e($m['slot1_label'] ?: 'BYE') ?>
                                                    <?php if ($winnerVal === 1): ?>
                                                        <i class="bi bi-trophy-fill text-warning ms-1" title="Pemenang"></i>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="<?= $winnerVal === 2 ? 'bg-success bg-opacity-10' : '' ?>">
                                                <span class="badge <?= $s2BadgeClass ?> mb-1"><?= e($s2Badge) ?></span>
                                                <div class="fw-semibold <?= $winnerVal === 2 ? 'text-success' : '' ?>">
                                                    <?= e($m['slot2_label'] ?: 'BYE') ?>
                                                    <?php if ($winnerVal === 2): ?>
                                                        <i class="bi bi-trophy-fill text-warning ms-1" title="Pemenang"></i>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <input type="text" name="match_score[<?= e($mKey) ?>]"
                                                       class="form-control form-control-sm"
                                                       value="<?= e($scoreVal) ?>" maxlength="50"
                                                       placeholder="21-15, 21-18">
                                                <?php if (!empty($m['corrected'])): ?>
                                                    <span class="badge bg-secondary mt-1" title="Skor dikoreksi di log Challonge">Dikoreksi Log</span>
                                                <?php endif; ?>
                                                <?php if (!empty($m['warnings'])): ?>
                                                    <?php foreach ($m['warnings'] as $mw): ?>
                                                        <div class="small text-danger fw-semibold mt-1">
                                                            <i class="bi bi-exclamation-circle me-1"></i><?= e($mw) ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <select name="match_status[<?= e($mKey) ?>]" class="form-select form-select-sm">
                                                    <?php foreach (BRACKET_MATCH_STATUS as $stKey => $stLabel): ?>
                                                        <option value="<?= e($stKey) ?>" <?= $statusVal === $stKey ? 'selected' : '' ?>>
                                                            <?= e($stLabel) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <select name="match_winner[<?= e($mKey) ?>]" class="form-select form-select-sm fw-semibold">
                                                    <option value="0" <?= $winnerVal === 0 ? 'selected' : '' ?>>-- Belum Ada --</option>
                                                    <option value="1" <?= $winnerVal === 1 ? 'selected' : '' ?>>
                                                        Slot 1: <?= e(mb_strimwidth($m['slot1_label'] ?: 'Slot 1', 0, 22, '...')) ?>
                                                    </option>
                                                    <option value="2" <?= $winnerVal === 2 ? 'selected' : '' ?>>
                                                        Slot 2: <?= e(mb_strimwidth($m['slot2_label'] ?: 'Slot 2', 0, 22, '...')) ?>
                                                    </option>
                                                </select>
                                                <?php if (!empty($m['was_slot_swapped'])): ?>
                                                    <div class="small text-primary mt-1">
                                                        <i class="bi bi-check2-all"></i> Diselaraskan ke Slot 2
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <input type="date" name="match_date[<?= e($mKey) ?>]"
                                                       class="form-control form-control-sm"
                                                       value="<?= e($mDateVal) ?>"
                                                       placeholder="Default">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-light py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="small text-muted">
                        <i class="bi bi-shield-lock-fill text-success me-1"></i>
                        Penyimpanan dilindungi transaksi database penuh (<strong>ACID Transaction</strong>). Jika terjadi kesalahan, seluruh perubahan di-<em>rollback</em> otomatis.
                    </div>
                    <button type="submit" class="btn btn-success btn-lg px-4 fw-bold"
                            onclick="return confirm('Konfirmasi penyimpanan Batch Import Challonge untuk kategori <?= e(addslashes($selectedCategory)) ?>?');">
                        <i class="bi bi-cloud-check-fill me-2"></i>Konfirmasi &amp; Simpan Import Batch
                    </button>
                </div>
            </div>
        </form>
    <?php endif; ?>
</main>

<script>
function toggleSourceInput() {
    const isProject = document.getElementById('srcProjectFile')?.checked;
    const isUpload  = document.getElementById('srcUploadFile')?.checked;
    const isRaw     = document.getElementById('srcRawJson')?.checked;

    document.getElementById('boxProjectFile')?.classList.toggle('d-none', !isProject);
    document.getElementById('boxUploadFile')?.classList.toggle('d-none', !isUpload);
    document.getElementById('boxRawJson')?.classList.toggle('d-none', !isRaw);
}

function toggleSlotMode(domKey, mode) {
    const existingBox = document.getElementById('slotExisting_' + domKey);
    const newBox      = document.getElementById('slotNew_' + domKey);
    if (existingBox && newBox) {
        const isExisting = mode === 'existing';
        existingBox.classList.toggle('d-none', !isExisting);
        newBox.classList.toggle('d-none', isExisting);
        existingBox.querySelectorAll('select, input').forEach(el => { el.disabled = !isExisting; });
        newBox.querySelectorAll('select, input').forEach(el => { el.disabled = isExisting; });
    }
}

function filterParticipantRows(filter, btn) {
    if (btn && btn.parentElement) {
        btn.parentElement.querySelectorAll('.btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
    }
    document.querySelectorAll('#participantMappingTable tbody tr.participant-row').forEach(row => {
        const status = row.getAttribute('data-row-status');
        if (filter === 'all') {
            row.classList.remove('d-none');
        } else if (filter === 'attention') {
            row.classList.toggle('d-none', status !== 'attention');
        } else if (filter === 'exact') {
            row.classList.toggle('d-none', status !== 'exact');
        }
    });
}

function filterMatchRounds(roundVal, btn) {
    if (btn) {
        document.querySelectorAll('#roundTabs .nav-link').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
    }
    document.querySelectorAll('#matchesPreviewTable tbody tr.match-preview-row').forEach(row => {
        if (roundVal === 'all') {
            row.classList.remove('d-none');
        } else {
            row.classList.toggle('d-none', row.getAttribute('data-round') !== String(roundVal));
        }
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
