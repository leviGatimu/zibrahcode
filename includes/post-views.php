<?php
/**
 * Blog post view counting and reading analytics.
 *
 * A view is one person opening one post, counted once, ever. Coming back
 * later doesn't add a view; it is recorded as a returning visit, which only
 * analytics shows (admin/analytics).
 *
 * The post page carries a signed token; assets/js/main.js posts it back to
 * /actions/post-view as soon as the page loads, and again with read depth and
 * reading time when the reader leaves. Counting from the browser rather than
 * the page request filters out most automated traffic for free: crawlers,
 * link-preview fetchers (WhatsApp, X, Slack...) and scrapers download the
 * HTML but don't run scripts. Those that do are caught by isLikelyBot().
 *
 * Not counted: known bots, signed-in admins, and anything beyond the per-IP
 * hourly caps.
 */

const POST_VIEW_TOKEN_MAX_AGE = 86400;
const POST_VIEW_MAX_PER_IP_HOUR = 120;
const POST_ENGAGE_MAX_PER_IP_HOUR = 600;
const POST_VISIT_MAX_SECONDS = 7200;

/** Signed "postId.issued.signature" token proving the request came from a rendered post page. */
function postViewToken(int $postId): string
{
    $issued = time();
    return $postId . '.' . $issued . '.' . hash_hmac('sha256', 'post-view:' . $postId . ':' . $issued, APP_SECRET);
}

/** Returns the post id the token was issued for, or null if it is malformed, forged or expired. */
function postViewTokenPostId(string $token): ?int
{
    $parts = explode('.', $token, 3);
    if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])) {
        return null;
    }
    [$postId, $issued, $signature] = $parts;
    $expected = hash_hmac('sha256', 'post-view:' . $postId . ':' . $issued, APP_SECRET);
    if (!hash_equals($expected, $signature)) {
        return null;
    }
    $age = time() - (int) $issued;
    if ($age < 0 || $age > POST_VIEW_TOKEN_MAX_AGE) {
        return null;
    }
    return (int) $postId;
}

function isLikelyBot(string $userAgent): bool
{
    if (trim($userAgent) === '') {
        return true;
    }
    return (bool) preg_match(
        '~bot\b|bot/|crawl|spider|slurp|scrap|preview|facebookexternalhit|embedly|whatsapp|'
        . 'headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|'
        . 'curl|wget|python|java/|go-http|okhttp|axios|node-fetch|httpclient|libwww|feed|rss~i',
        $userAgent
    );
}

/**
 * Stable, non-reversible identity for de-duplicating views. Signed-in readers
 * are one visitor across all their devices; guests are identified by the
 * long-lived guest cookie, or by IP + user agent if their browser refuses
 * cookies (otherwise every one of their page loads would look like a new
 * visitor). Only the HMAC is stored, never the cookie or the IP.
 *
 * @param string|null $requestGuestCookie The guest cookie as sent by the browser,
 *   read before bootstrap.php, which mints a fresh one when it is missing.
 */
function postViewVisitorHash(?array $user, ?string $requestGuestCookie): string
{
    if ($user) {
        $identity = 'user:' . $user['id'];
    } elseif ($requestGuestCookie !== null && preg_match('/^[a-f0-9]{32}$/', $requestGuestCookie)) {
        $identity = 'guest:' . $requestGuestCookie;
    } else {
        $identity = 'anon:' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '');
    }
    return hash_hmac('sha256', $identity, APP_SECRET);
}

function postVisitDevice(string $userAgent): string
{
    if (preg_match('~iPad|Tablet|PlayBook|Silk|Kindle|(Android(?!.*Mobile))~i', $userAgent)) {
        return 'tablet';
    }
    if (preg_match('~Mobi|iPhone|iPod|Android|Opera Mini|IEMobile~i', $userAgent)) {
        return 'mobile';
    }
    return 'desktop';
}

/**
 * Classifies where a visit came from. $campaign is the ?ref= / ?utm_source=
 * value on the post URL (newsletter emails link with ref=newsletter, because
 * mail clients rarely send a referrer).
 *
 * @return array{0: string, 1: ?string} [source, referrer host or null]
 */
function postVisitSource(string $referrer, string $campaign, string $ownHost): array
{
    $campaign = strtolower(trim($campaign));
    $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
    $host = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $host);
    $host = $host !== '' ? substr($host, 0, 190) : null;
    $ownHost = preg_replace('/^www\./', '', strtolower($ownHost));

    if (in_array($campaign, ['newsletter', 'email'], true)) {
        return ['email', $host];
    }
    if ($host === null) {
        return ['direct', null];
    }
    if ($host === $ownHost) {
        return ['internal', null];
    }
    // Email first: webmail hosts (mail.google.com) would otherwise read as search.
    $patterns = [
        'email' => '~^(mail\.|webmail\.|outlook\.)~',
        'search' => '~(^|\.)(google|bing|duckduckgo|yahoo|yandex|baidu|ecosia|startpage|qwant|search\.brave|naver)\.~',
        'social' => '~(^|\.)(facebook|fb|instagram|t\.co|twitter|x\.com|linkedin|lnkd\.in|whatsapp|wa\.me|reddit|youtube|tiktok|pinterest|threads|telegram|t\.me|quora|medium)(\.|$)~',
    ];
    foreach ($patterns as $source => $pattern) {
        if (preg_match($pattern, $host)) {
            return [$source, $host];
        }
    }
    return ['referral', $host];
}

/**
 * Records one page open. Returns true when it counted as a new view (first
 * time this visitor has ever opened this post); a later open by the same
 * visitor only adds a returning visit, at most one per day.
 */
function recordPostView(int $postId, string $visitorHash, string $source, ?string $referrerHost, string $device): bool
{
    $db = getDb();
    $db->beginTransaction();
    try {
        $published = $db->prepare('SELECT 1 FROM posts WHERE id = ? AND status = "published"');
        $published->execute([$postId]);
        if (!$published->fetchColumn()) {
            $db->rollBack();
            return false;
        }

        $reader = $db->prepare('INSERT IGNORE INTO post_readers (post_id, visitor_hash, first_seen_at, last_seen_at) VALUES (?, ?, NOW(), NOW())');
        $reader->execute([$postId, $visitorHash]);
        $isNewView = $reader->rowCount() === 1;

        $visit = $db->prepare(
            'INSERT IGNORE INTO post_visits (post_id, visit_date, visitor_hash, first_at, is_return, source, referrer_host, device)
             VALUES (?, CURDATE(), ?, NOW(), ?, ?, ?, ?)'
        );
        $visit->execute([$postId, $visitorHash, $isNewView ? 0 : 1, $source, $referrerHost, $device]);
        $isNewVisitDay = $visit->rowCount() === 1;

        if ($isNewView) {
            $db->prepare('UPDATE posts SET view_count = view_count + 1 WHERE id = ?')->execute([$postId]);
        } elseif ($isNewVisitDay) {
            $db->prepare('UPDATE post_readers SET visit_days = visit_days + 1, last_seen_at = NOW() WHERE post_id = ? AND visitor_hash = ?')
                ->execute([$postId, $visitorHash]);
        }

        $db->commit();
        return $isNewView;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/**
 * Adds reading time and read depth to the visitor's latest visit of this post
 * (yesterday's too, so a read that crosses midnight isn't lost). Depth keeps
 * the furthest point reached; time accumulates, capped per visit.
 */
function recordPostEngagement(int $postId, string $visitorHash, int $depth, int $seconds): void
{
    $depth = max(0, min(100, $depth));
    $seconds = max(0, min(600, $seconds));
    getDb()->prepare(
        'UPDATE post_visits
         SET max_scroll = GREATEST(max_scroll, ?), active_seconds = LEAST(active_seconds + ?, ?)
         WHERE post_id = ? AND visitor_hash = ? AND visit_date >= CURDATE() - INTERVAL 1 DAY
         ORDER BY visit_date DESC LIMIT 1'
    )->execute([$depth, $seconds, POST_VISIT_MAX_SECONDS, $postId, $visitorHash]);
}
