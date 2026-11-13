<?php
// Captured before bootstrap: guestToken() mints a new cookie when the browser
// sent none, and a freshly minted one must not count as a returning visitor.
$requestGuestCookie = isset($_COOKIE['zibrah_guest']) ? (string) $_COOKIE['zibrah_guest'] : null;

require_once __DIR__ . '/../includes/bootstrap.php';

// Always 204: the page fires and forgets, and a uniform answer gives nothing
// away to someone probing which requests count.
http_response_code(204);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit;
}

$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$postId = postViewTokenPostId((string) ($_POST['token'] ?? ''));
if ($postId === null || isLikelyBot($userAgent) || currentAdmin()) {
    exit;
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$visitorHash = postViewVisitorHash(currentUser(), $requestGuestCookie);

if (($_POST['type'] ?? 'view') === 'engage') {
    if (!spamGuardRateLimited('post-engage:' . $ip, POST_ENGAGE_MAX_PER_IP_HOUR, 3600)) {
        recordPostEngagement($postId, $visitorHash, (int) ($_POST['depth'] ?? 0), (int) ($_POST['seconds'] ?? 0));
    }
    exit;
}

if (spamGuardRateLimited('post-view:' . $ip, POST_VIEW_MAX_PER_IP_HOUR, 3600)) {
    exit;
}

[$source, $referrerHost] = postVisitSource(
    (string) ($_POST['ref'] ?? ''),
    (string) ($_POST['campaign'] ?? ''),
    (string) parse_url(SITE_URL, PHP_URL_HOST)
);
recordPostView($postId, $visitorHash, $source, $referrerHost, postVisitDevice($userAgent));
