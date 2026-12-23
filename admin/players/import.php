<?php
/**
 * admin/players/import.php
 * Bulk import of players from a CSV file.
 *
 * Flow:  1) upload CSV  ->  2) preview + validation (nothing saved yet)
 *        ->  3) confirm  ->  rows are inserted in one DB transaction.
 *
 * Columns (header row required, order does not matter):
 *   nama*, gender* (L/P, Male/Female, Laki-laki/Perempuan),
 *   tanggal_lahir* (YYYY-MM-DD or DD/MM/YYYY), klub, grade (A-D),
 *   telepon, alamat
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

const IMPORT_MAX_ROWS = 500;
const IMPORT_MAX_BYTES = 2 * 1024 * 1024;

$pageTitle = 'Import Players';
$activeMenu = 'players';

/** Header aliases -> canonical column key. */
function import_header_key(string $h): ?string
{
    $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h)));
    $h = str_replace([' ', '-'], '_', $h);
    $map = [
        'nama' => 'name', 'name' => 'name', 'full_name' => 'name', 'nama_lengkap' => 'name', 'nama_pemain' => 'name',
        'gender' => 'gender', 'jenis_kelamin' => 'gender', 'jk' => 'gender',
        'tanggal_lahir' => 'birth', 'tgl_lahir' => 'birth', 'birth_date' => 'birth', 'birthdate' => 'birth',
        'klub' => 'club', 'club' => 'club', 'club_name' => 'club', 'pb' => 'club',
        'grade' => 'grade', 'level' => 'grade',
        'telepon' => 'phone', 'phone' => 'phone', 'no_hp' => 'phone', 'hp' => 'phone', 'telp' => 'phone',
        'alamat' => 'address', 'address' => 'address',
    ];
    return $map[$h] ?? null;
}

function import_parse_gender(string $v): ?string
{
    $v = strtolower(trim($v));
    if (in_array($v, ['l', 'm', 'male', 'laki-laki', 'laki laki', 'pria', 'putra'], true)) return 'Male';
    if (in_array($v, ['p', 'f', 'female', 'perempuan', 'wanita', 'putri'], true)) return 'Female';
    return null;
}

function import_parse_date(string $v): ?string
{
    $v = trim($v);
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'j-n-Y'] as $fmt) {
        $d = DateTime::createFromFormat('!' . $fmt, $v);
        $err = DateTime::getLastErrors();
        if ($d && (!$err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

$errors = [];
$rows = null;      // parsed + validated rows for the preview
$step = 'upload';

// ----- Step 3: confirm & save -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } elseif (empty($_SESSION['player_import_rows'])) {
        $errors[] = 'Import session expired. Please upload the file again.';
    } else {
        $pending = $_SESSION['player_import_rows'];
        unset($_SESSION['player_import_rows']);
        $createClubs = !empty($_POST['create_clubs']);

        // Club lookup (case-insensitive)
        $clubMap = [];
        $res = $conn->query("SELECT id, club_name FROM clubs");
        while ($c = $res->fetch_assoc()) $clubMap[mb_strtolower($c['club_name'])] = (int)$c['id'];

        $inserted = 0; $skipped = 0; $clubsCreated = 0;
        $conn->begin_transaction();
        try {
            foreach ($pending as $r) {
                if ($r['status'] !== 'ok') { $skipped++; continue; }

                $clubId = null;
                if ($r['club'] !== '') {
                    $key = mb_strtolower($r['club']);
                    if (isset($clubMap[$key])) {
                        $clubId = $clubMap[$key];
                    } elseif ($createClubs) {
                        $slug = get_unique_slug($conn, 'clubs', $r['club']);
                        $city = '-';
                        $st = $conn->prepare("INSERT INTO clubs (club_name, slug, city) VALUES (?, ?, ?)");
                        $st->bind_param('sss', $r['club'], $slug, $city);
                        $st->execute();
                        $clubId = $st->insert_id;
                        $st->close();
                        $clubMap[$key] = $clubId;
                        $clubsCreated++;
                    } else {
                        $skipped++; continue; // club unknown and auto-create not ticked
                    }
                }

                $slug = get_unique_slug($conn, 'players', $r['name']);
                $photo = null;
                $st = $conn->prepare("INSERT INTO players (club_id, photo, full_name, slug, gender, birth_date, phone, address)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $st->bind_param('isssssss', $clubId, $photo, $r['name'], $slug, $r['gender'], $r['birth'], $r['phone'], $r['address']);
                $st->execute();
                $pid = $st->insert_id;
                $st->close();

                $grades = [];
                foreach (array_keys(ELO_CATEGORIES_ACTIVE) as $catKey) $grades[$catKey] = $r['grade'];
                initialize_player_grades($conn, $pid, $grades);
                sync_player_category_ratings($conn, $pid, $r['gender']);
                $inserted++;
            }
            $conn->commit();
            $msg = "Import selesai: {$inserted} pemain ditambahkan";
            if ($clubsCreated) $msg .= ", {$clubsCreated} klub baru dibuat";
            if ($skipped) $msg .= ", {$skipped} baris dilewati";
            set_flash('success', $msg . '.');
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            $conn->rollback();
            $errors[] = 'Import gagal dan dibatalkan (tidak ada data tersimpan): ' . $ex->getMessage();
        }
    }
}

// ----- Step 1 -> 2: upload & validate -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } elseif (empty($_FILES['csv']['name']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Pilih file CSV terlebih dahulu.';
    } elseif ($_FILES['csv']['size'] > IMPORT_MAX_BYTES) {
        $errors[] = 'Ukuran file maksimal 2MB.';
    } elseif (strtolower(pathinfo($_FILES['csv']['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $errors[] = 'File harus berformat .csv (di Excel: Save As → CSV).';
    } else {
        $raw = file_get_contents($_FILES['csv']['tmp_name']);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        $lines = preg_split('/\r\n|\n|\r/', $raw);
        $first = $lines[0] ?? '';
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $header = fgetcsv($fh, 0, $delim, '"', '');
        $cols = [];
        foreach ((array)$header as $i => $h) {
            $k = import_header_key((string)$h);
            if ($k !== null && !isset($cols[$k])) $cols[$k] = $i;
        }
        foreach (['name' => 'nama', 'gender' => 'gender', 'birth' => 'tanggal_lahir'] as $k => $label) {
            if (!isset($cols[$k])) $errors[] = "Kolom wajib '{$label}' tidak ditemukan di baris header.";
        }

        if (empty($errors)) {
            $clubMap = [];
            $res = $conn->query("SELECT id, club_name FROM clubs");
            while ($c = $res->fetch_assoc()) $clubMap[mb_strtolower($c['club_name'])] = (int)$c['id'];

            // Existing players, for duplicate detection (name + club)
            $existing = [];
            $res = $conn->query("SELECT LOWER(full_name) AS n, COALESCE(club_id,0) AS c FROM players");
            while ($p = $res->fetch_assoc()) $existing[$p['n'] . '|' . $p['c']] = true;

            $rows = [];
            $seen = [];
            $lineNo = 1;
            while (($data = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
                $lineNo++;
                if (count($data) === 1 && trim((string)$data[0]) === '') continue; // blank line
                if (count($rows) >= IMPORT_MAX_ROWS) {
                    $errors[] = 'Maksimal ' . IMPORT_MAX_ROWS . ' baris per import; sisanya diabaikan.';
                    break;
                }
                $get = fn(string $k) => isset($cols[$k]) ? trim((string)($data[$cols[$k]] ?? '')) : '';

                $r = [
                    'line' => $lineNo,
                    'name' => clean_input($get('name')),
                    'gender' => import_parse_gender($get('gender')),
                    'birth' => import_parse_date($get('birth')),
                    'club' => clean_input($get('club')),
                    'grade' => sanitize_grade(strtoupper($get('grade')) ?: null),
                    'phone' => clean_input($get('phone')),
                    'address' => clean_input($get('address')),
                    'status' => 'ok',
                    'note' => '',
                    'newclub' => false,
                ];
                $problems = [];
                if ($r['name'] === '') $problems[] = 'nama kosong';
                if ($r['gender'] === null) $problems[] = 'gender tidak valid';
                if ($r['birth'] === null) $problems[] = 'tanggal lahir tidak valid';
                elseif (strtotime($r['birth']) > time()) $problems[] = 'tanggal lahir di masa depan';
                if ($r['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $r['phone'])) $problems[] = 'format telepon salah';
                if (mb_strlen($r['name']) > 150) $problems[] = 'nama terlalu panjang';

                if (!$problems) {
                    $ckey = $r['club'] === '' ? 0 : ($clubMap[mb_strtolower($r['club'])] ?? -1);
                    if ($ckey === -1) $r['newclub'] = true;
                    $dupKey = mb_strtolower($r['name']) . '|' . ($ckey === -1 ? 'new:' . mb_strtolower($r['club']) : $ckey);
                    if (isset($existing[$dupKey]) || isset($seen[$dupKey])) {
                        $r['status'] = 'dup';
                        $r['note'] = 'duplikat (nama + klub sudah ada) — dilewati';
                    }
                    $seen[$dupKey] = true;
                } else {
                    $r['status'] = 'error';
                    $r['note'] = implode(', ', $problems);
                }
                $rows[] = $r;
            }
            fclose($fh);

            if (empty($rows) && empty($errors)) $errors[] = 'File tidak berisi data pemain.';
            if ($rows) {
                $_SESSION['player_import_rows'] = $rows;
                $step = 'preview';
            }
        }
    }
}

$csrfToken = generate_csrf_token();
$okCount = $rows ? count(array_filter($rows, fn($r) => $r['status'] === 'ok')) : 0;
$newClubNames = $rows ? array_unique(array_map(fn($r) => $r['club'], array_filter($rows, fn($r) => $r['status'] === 'ok' && $r['newclub']))) : [];

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="fw-bold mb-0"><i class="bi bi-file-earmark-arrow-up me-2"></i>Import Players</h3>
        <a href="index.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
    </div>

    <?php display_flash(); ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger"><ul class="mb-0">
            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul></div>
    <?php endif; ?>

    <?php if ($step === 'preview'): ?>
        <div class="card mb-3">
            <div class="card-body">
                <h5 class="fw-bold mb-3">Preview — belum ada data yang disimpan</h5>
                <p class="mb-2">
                    <span class="badge bg-success"><?= $okCount ?> siap diimpor</span>
                    <span class="badge bg-warning text-dark"><?= count(array_filter($rows, fn($r) => $r['status'] === 'dup')) ?> duplikat</span>
                    <span class="badge bg-danger"><?= count(array_filter($rows, fn($r) => $r['status'] === 'error')) ?> error</span>
                </p>
                <div class="table-responsive" style="max-height:480px;overflow:auto;">
                    <table class="table table-sm align-middle">
                        <thead class="table-light"><tr>
                            <th>Baris</th><th>Nama</th><th>Gender</th><th>Tgl Lahir</th><th>Klub</th><th>Grade</th><th>Status</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr class="<?= $r['status'] === 'error' ? 'table-danger' : ($r['status'] === 'dup' ? 'table-warning' : '') ?>">
                                <td><?= (int)$r['line'] ?></td>
                                <td><?= e($r['name']) ?></td>
                                <td><?= e($r['gender'] ?? '-') ?></td>
                                <td><?= e($r['birth'] ?? '-') ?></td>
                                <td><?= e($r['club'] ?: '— (independen)') ?><?= $r['newclub'] ? ' <span class="badge bg-info text-dark">klub baru</span>' : '' ?></td>
                                <td><?= e($r['grade']) ?></td>
                                <td class="small"><?= $r['status'] === 'ok' ? '<span class="text-success">OK</span>' : e($r['note']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <form method="POST" class="mt-3">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="confirm">
                    <?php if ($newClubNames): ?>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="create_clubs" id="createClubs" value="1">
                            <label class="form-check-label" for="createClubs">
                                Buat otomatis klub yang belum ada (kota diisi "-"):
                                <strong><?= e(implode(', ', $newClubNames)) ?></strong>.
                                <span class="text-muted">Jika tidak dicentang, baris dengan klub tersebut dilewati.</span>
                            </label>
                        </div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary" <?= $okCount === 0 ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i>Import <?= $okCount ?> Pemain
                    </button>
                    <a href="import.php" class="btn btn-outline-secondary">Batal</a>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <h5 class="fw-bold mb-3">1. Siapkan file CSV</h5>
                <p class="text-muted">Unduh template, isi data pemain (bisa dari Excel → <em>Save As → CSV</em>), lalu upload di bawah.</p>
                <a href="import_template.php" class="btn btn-outline-success mb-3"><i class="bi bi-download me-1"></i>Download Template CSV</a>

                <table class="table table-sm w-auto">
                    <thead class="table-light"><tr><th>Kolom</th><th>Wajib</th><th>Isi</th></tr></thead>
                    <tbody>
                        <tr><td><code>nama</code></td><td>Ya</td><td>Nama lengkap</td></tr>
                        <tr><td><code>gender</code></td><td>Ya</td><td>L / P (atau Male / Female)</td></tr>
                        <tr><td><code>tanggal_lahir</code></td><td>Ya</td><td>YYYY-MM-DD atau DD/MM/YYYY (dipakai untuk kategori Junior, tidak ditampilkan publik)</td></tr>
                        <tr><td><code>klub</code></td><td>Tidak</td><td>Nama klub persis seperti di menu Clubs; kosong = tanpa klub</td></tr>
                        <tr><td><code>grade</code></td><td>Tidak</td><td>A / B / C / D (default <?= e(PLAYER_GRADE_DEFAULT) ?>)</td></tr>
                        <tr><td><code>telepon</code>, <code>alamat</code></td><td>Tidak</td><td>Opsional</td></tr>
                    </tbody>
                </table>

                <h5 class="fw-bold mb-3 mt-4">2. Upload</h5>
                <form method="POST" enctype="multipart/form-data" class="row g-2">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="upload">
                    <div class="col-md-6">
                        <input type="file" name="csv" accept=".csv" class="form-control" required>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-eye me-1"></i>Upload &amp; Preview</button>
                    </div>
                    <div class="form-text">Maksimal <?= IMPORT_MAX_ROWS ?> baris, 2MB. Foto pemain bisa ditambahkan nanti lewat Edit.</div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
