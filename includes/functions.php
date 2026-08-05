<?php
/**
 * includes/functions.php
 * ---------------------------------------------------------
 * Reusable helper functions used across the whole app.
 * ---------------------------------------------------------
 */

/**
 * Generate (or reuse) a CSRF token for the current session.
 */
function generate_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify a submitted CSRF token against the session token.
 */
function verify_csrf_token(?string $token): bool
{
    return isset($_SESSION['csrf_token']) && $token !== null
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Sanitize a plain text input (trim + strip tags + escape).
 */
function clean_input($data): string
{
    $data = trim($data ?? '');
    $data = strip_tags($data);
    return $data;
}

/**
 * Escape output for safe HTML rendering (prevents XSS).
 */
function e($string): string
{
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Set a one-time flash message shown on the next page load.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Render (and clear) the flash message, if any.
 */
function display_flash(): void
{
    if (!empty($_SESSION['flash'])) {
        $type = $_SESSION['flash']['type'] === 'error' ? 'danger' : $_SESSION['flash']['type'];
        $message = e($_SESSION['flash']['message']);
        echo "<div class='alert alert-{$type} alert-dismissible fade show shadow-sm' role='alert'>
                {$message}
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
              </div>";
        unset($_SESSION['flash']);
    }
}

/**
 * Handle a player photo upload safely.
 * Returns the generated filename on success, or false on failure.
 * Populates $error by reference with a message on failure.
 */
function handle_photo_upload(array $file, ?string &$error = null)
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // no file uploaded -> not an error, just optional
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed with error code ' . $file['error'];
        return false;
    }

    if ($file['size'] > MAX_UPLOAD_SIZE) {
        $error = 'Image size must not exceed 2MB.';
        return false;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        $error = 'Only JPG, JPEG, and PNG files are allowed.';
        return false;
    }

    // Verify actual MIME type (not just extension) to block disguised files
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ALLOWED_MIME_TYPES, true)) {
        $error = 'Invalid image file.';
        return false;
    }

    // Double-check it's a real image (blocks disguised executables)
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        $error = 'The uploaded file is not a valid image.';
        return false;
    }

    // Generate a unique, safe filename
    $newFilename = uniqid('player_', true) . '.' . $ext;
    $destination = UPLOAD_DIR . $newFilename;

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = 'Failed to save the uploaded file.';
        return false;
    }

    // Make sure the uploaded file can never be executed as a script
    @chmod($destination, 0644);

    return $newFilename;
}

/**
 * Delete a player's photo file from disk (if it exists).
 */
function delete_photo_file(?string $filename): void
{
    if (!empty($filename)) {
        $path = UPLOAD_DIR . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * Build a simple Bootstrap pagination widget.
 * $baseUrl should already include any existing query string params
 * except "page", and end with either "?" or "&".
 */
function render_pagination(int $currentPage, int $totalPages, string $baseUrl): void
{
    if ($totalPages <= 1) {
        return;
    }
    echo "<nav aria-label='Page navigation'><ul class='pagination justify-content-center'>";

    $prevDisabled = $currentPage <= 1 ? 'disabled' : '';
    echo "<li class='page-item {$prevDisabled}'><a class='page-link' href='{$baseUrl}page=" . max(1, $currentPage - 1) . "'>Previous</a></li>";

    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $currentPage ? 'active' : '';
        echo "<li class='page-item {$active}'><a class='page-link' href='{$baseUrl}page={$i}'>{$i}</a></li>";
    }

    $nextDisabled = $currentPage >= $totalPages ? 'disabled' : '';
    echo "<li class='page-item {$nextDisabled}'><a class='page-link' href='{$baseUrl}page=" . min($totalPages, $currentPage + 1) . "'>Next</a></li>";

    echo "</ul></nav>";
}

/**
 * Calculate age from a birth date (Y-m-d).
 */
function calculate_age(string $birthDate): int
{
    $birth = new DateTime($birthDate);
    $today = new DateTime('today');
    return $birth->diff($today)->y;
}
