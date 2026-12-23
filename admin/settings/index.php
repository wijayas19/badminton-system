<?php
/**
 * admin/settings/index.php
 * Site-wide front-end settings: general (site name, hero title/tagline),
 * About page content, Contact info & social links, and default visitor
 * language (ID/EN). Single-row config stored in `site_settings`.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Settings';
$activeMenu = 'settings';

$settings = get_site_settings($conn);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid session token. Please try again.';
    } else {
        $data = [
            'site_name'             => clean_input($_POST['site_name'] ?? ''),
            'default_language'      => in_array($_POST['default_language'] ?? '', ['id', 'en'], true) ? $_POST['default_language'] : 'id',
            'hero_eyebrow'          => clean_input($_POST['hero_eyebrow'] ?? ''),
            'hero_title'            => clean_input($_POST['hero_title'] ?? ''),
            'hero_description'      => clean_input($_POST['hero_description'] ?? ''),
            'about_title'           => clean_input($_POST['about_title'] ?? ''),
            'about_subtitle'        => clean_input($_POST['about_subtitle'] ?? ''),
            'about_mission_eyebrow' => clean_input($_POST['about_mission_eyebrow'] ?? ''),
            'about_mission_title'   => clean_input($_POST['about_mission_title'] ?? ''),
            'about_paragraph_1'     => clean_input($_POST['about_paragraph_1'] ?? ''),
            'about_paragraph_2'     => clean_input($_POST['about_paragraph_2'] ?? ''),
            'contact_address'       => clean_input($_POST['contact_address'] ?? ''),
            'contact_email'         => clean_input($_POST['contact_email'] ?? ''),
            'contact_phone'         => clean_input($_POST['contact_phone'] ?? ''),
            'social_facebook'       => clean_input($_POST['social_facebook'] ?? ''),
            'social_instagram'      => clean_input($_POST['social_instagram'] ?? ''),
            'social_youtube'        => clean_input($_POST['social_youtube'] ?? ''),
            'social_twitter'        => clean_input($_POST['social_twitter'] ?? ''),
        ];

        if ($data['site_name'] === '') $errors[] = 'Site name is required.';
        if ($data['hero_title'] === '') $errors[] = 'Hero title is required.';

        if (empty($errors)) {
            if (save_site_settings($conn, $data)) {
                set_flash('success', 'Settings updated successfully.');
                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to save settings. Make sure migration_site_settings.sql has been imported.';
            }
        }

        // Re-render the form with what the admin just typed, on error.
        $settings = array_merge($settings, $data);
    }
}

$csrfToken = generate_csrf_token();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<main class="app-content">
    <h3 class="fw-bold mb-4"><i class="bi bi-gear-fill me-2"></i>Site Settings</h3>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endforeach; ?>

    <form method="POST" class="needs-validation" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <!-- ===== General ===== -->
        <div class="card mb-4">
            <div class="card-header fw-bold"><i class="bi bi-sliders me-2"></i>General</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label">Site Name <span class="text-danger">*</span></label>
                        <input type="text" name="site_name" class="form-control" required maxlength="150"
                               value="<?= e($settings['site_name']) ?>">
                        <div class="form-text">Shown in the navbar, footer, and browser tab title.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Default Visitor Language</label>
                        <select name="default_language" class="form-select">
                            <option value="id" <?= $settings['default_language'] === 'id' ? 'selected' : '' ?>>Bahasa Indonesia</option>
                            <option value="en" <?= $settings['default_language'] === 'en' ? 'selected' : '' ?>>English</option>
                        </select>
                        <div class="form-text">Used when a visitor hasn't picked ID/EN themselves.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== Homepage Hero ===== -->
        <div class="card mb-4">
            <div class="card-header fw-bold"><i class="bi bi-window me-2"></i>Homepage Hero</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Eyebrow Text</label>
                    <input type="text" name="hero_eyebrow" class="form-control" maxlength="150"
                           value="<?= e($settings['hero_eyebrow']) ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Big Title (H1) <span class="text-danger">*</span></label>
                    <input type="text" name="hero_title" class="form-control" required maxlength="255"
                           value="<?= e($settings['hero_title']) ?>">
                </div>
                <div class="mb-0">
                    <label class="form-label">Description</label>
                    <textarea name="hero_description" class="form-control" rows="3" maxlength="500"><?= e($settings['hero_description']) ?></textarea>
                </div>
            </div>
        </div>

        <!-- ===== About Page ===== -->
        <div class="card mb-4">
            <div class="card-header fw-bold"><i class="bi bi-info-circle me-2"></i>About Page</div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Page Title</label>
                        <input type="text" name="about_title" class="form-control" maxlength="150"
                               value="<?= e($settings['about_title']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Page Subtitle</label>
                        <input type="text" name="about_subtitle" class="form-control" maxlength="255"
                               value="<?= e($settings['about_subtitle']) ?>">
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Mission Eyebrow</label>
                        <input type="text" name="about_mission_eyebrow" class="form-control" maxlength="150"
                               value="<?= e($settings['about_mission_eyebrow']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Mission Title</label>
                        <input type="text" name="about_mission_title" class="form-control" maxlength="255"
                               value="<?= e($settings['about_mission_title']) ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Paragraph 1</label>
                    <textarea name="about_paragraph_1" class="form-control" rows="4" maxlength="1500"><?= e($settings['about_paragraph_1']) ?></textarea>
                </div>
                <div class="mb-0">
                    <label class="form-label">Paragraph 2</label>
                    <textarea name="about_paragraph_2" class="form-control" rows="4" maxlength="1500"><?= e($settings['about_paragraph_2']) ?></textarea>
                </div>
                <div class="alert alert-light border small mt-3 mb-0">
                    Preview: <a href="<?= BASE_URL ?>/about.php" target="_blank"><?= e(site_base_url() . '/about.php') ?></a>
                </div>
            </div>
        </div>

        <!-- ===== Contact & Social ===== -->
        <div class="card mb-4">
            <div class="card-header fw-bold"><i class="bi bi-share me-2"></i>Contact &amp; Social Links</div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Address</label>
                        <input type="text" name="contact_address" class="form-control" maxlength="255"
                               value="<?= e($settings['contact_address']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="text" name="contact_email" class="form-control" maxlength="150"
                               value="<?= e($settings['contact_email']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone</label>
                        <input type="text" name="contact_phone" class="form-control" maxlength="50"
                               value="<?= e($settings['contact_phone']) ?>">
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label"><i class="bi bi-facebook me-1"></i>Facebook URL</label>
                        <input type="text" name="social_facebook" class="form-control" maxlength="255"
                               value="<?= e($settings['social_facebook']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><i class="bi bi-instagram me-1"></i>Instagram URL</label>
                        <input type="text" name="social_instagram" class="form-control" maxlength="255"
                               value="<?= e($settings['social_instagram']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><i class="bi bi-youtube me-1"></i>YouTube URL</label>
                        <input type="text" name="social_youtube" class="form-control" maxlength="255"
                               value="<?= e($settings['social_youtube']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label"><i class="bi bi-twitter-x me-1"></i>X / Twitter URL</label>
                        <input type="text" name="social_twitter" class="form-control" maxlength="255"
                               value="<?= e($settings['social_twitter']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Settings</button>
        <a href="<?= BASE_URL ?>/index.php" target="_blank" class="btn btn-outline-secondary">
            <i class="bi bi-eye me-1"></i>Preview Website
        </a>
    </form>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
