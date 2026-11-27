<?php
/**
 * Configuration for Zibrah Code Website
 */

// Secrets (APP_SECRET, DB_*, SMTP_*) and per-server settings (SITE_URL) live in config.local.php, which is
// git-ignored and exists separately on each machine (XAMPP and the live host),
// so credentials never enter the repository. To set up a machine, copy
// config.local.example.php to config.local.php and fill it in.
$localConfig = __DIR__ . '/config.local.php';
if (!is_file($localConfig)) {
    error_log('config.local.php is missing: copy config.local.example.php and fill it in.');
    http_response_code(500);
    echo "Site configuration is incomplete. Please try again later.\n";
    exit(1);
}
require_once $localConfig;

// Site Constants
define('SITE_NAME', 'ZIBRAH CODE™');
define('SITE_TAGLINE', 'The Geometry of Truth and Wisdom Model');
if (!defined('SITE_URL')) {
    define('SITE_URL', 'https://zibrahcode.com'); // override in config.local.php on another domain
}
define('AUTHOR_NAME', 'Ibrahim Ngugi');

// SEO Meta
define('META_DESCRIPTION', 'The Zibrah Code presents a spatial framework where truth and perception exist as independent dimensions.');

// Amazon Purchase Link
define('AMAZON_URL', 'https://www.amazon.com/Zibrah-Code-Geometry-Truth-Wisdom-ebook/dp/B0GY1MZJNR/'); // User to confirm/update with actual link

// Social Media
define('YOUTUBE_URL', 'https://www.youtube.com/@zibrahcode');
define('X_URL', 'https://x.com/zlbrahcode');

// Ibrahim's personal portfolio site (bio, journey, ventures) — linked from the About page.
define('PORTFOLIO_URL', 'https://ibrahim.zibrahcode.com');

// Assets versioning to bust cache
define('ASSETS_VERSION', '1.0.43');

// How long a login stays valid, in seconds. Deliberately long: authors work in
// the post editor for hours at a stretch without the browser making a single
// request, and the host's 24-minute default was expiring them mid-article.
// See includes/bootstrap.php for how this is enforced despite shared hosting.
define('SESSION_LIFETIME', 12 * 60 * 60);
