<?php
/**
 * Per-machine secrets. Copy this file to config.local.php (git-ignored) and fill
 * it in. Each machine has its own copy: local XAMPP uses the dev values below,
 * the live host uses the cPanel database user and the Gmail app password.
 */

// The site's public address, no trailing slash. Omit to use https://zibrahcode.com.
// define('SITE_URL', 'https://example.com');

// HMAC key for unsubscribe links, post-view tokens, reader identity, the spam
// guard and the cron URL token. Generate with: php -r "echo bin2hex(random_bytes(32));"
// Changing it breaks unsubscribe links in emails already sent.
define('APP_SECRET', 'replace-with-64-hex-chars');

// MySQL
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'zibrah_db');

// SMTP, used to notify newsletter subscribers about new posts/episodes.
// Leave SMTP_HOST blank to disable sending.
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls'); // 'tls' or 'ssl'
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', ''); // a Gmail app password, never the account password
define('SMTP_FROM_EMAIL', '');
define('SMTP_FROM_NAME', 'Zibrah Code');
