<?php
/**
 * Read-side queries for admin/analytics. Data is written by
 * includes/post-views.php; see the migration 035 docblock for the tables.
 *
 * Every function takes an inclusive [from, to] date range (Y-m-d, database
 * dates) and an optional post id to narrow to one post.
 */

const ANALYTICS_RANGES = [
    '7d' => ['label' => '7 days', 'short' => '7D', 'days' => 7],
    '30d' => ['label' => '30 days', 'short' => '30D', 'days' => 30],
    '90d' => ['label' => '90 days', 'short' => '90D', 'days' => 90],
    '12m' => ['label' => '12 months', 'short' => '12M', 'days' => 365],
    'all' => ['label' => 'All time', 'short' => 'All', 'days' => null],
];

/**
 * Resolves a range key into dates, the matching previous period (for the
 * change figures), and the bucket size the charts group by.
 */
function analyticsRange(string $key): array
{
    if (!isset(ANALYTICS_RANGES[$key])) {
        $key = '30d';
    }
    $db = getDb();
    $today = $db->query('SELECT CURDATE()')->fetchColumn();
    $days = ANALYTICS_RANGES[$key]['days'];

    if ($days === null) {
        $earliest = $db->query(
            'SELECT LEAST(
                COALESCE((SELECT MIN(visit_date) FROM post_visits), CURDATE()),
                COALESCE((SELECT DATE(MIN(subscribed_at)) FROM newsletter_subscribers), CURDATE()),
                COALESCE((SELECT DATE(MIN(created_at)) FROM users), CURDATE())
            )'
        )->fetchColumn();
        $from = $earliest;
        $days = (int) ((strtotime($today) - strtotime($from)) / 86400) + 1;
    } else {
        $from = date('Y-m-d', strtotime($today . ' -' . ($days - 1) . ' days'));
    }

    return [
        'key' => $key,
        'from' => $from,
        'to' => $today,
        'prevFrom' => $key === 'all' ? null : date('Y-m-d', strtotime($from . ' -' . $days . ' days')),
        'prevTo' => $key === 'all' ? null : date('Y-m-d', strtotime($from . ' -1 day')),
        'bucket' => $days <= 90 ? 'day' : ($days <= 400 ? 'week' : 'month'),
    ];
}

/** [sql fragment, params] narrowing a query to one post, or nothing. */
function analyticsPostFilter(?int $postId, string $column = 'post_id'): array
{
    return $postId ? [' AND ' . $column . ' = ?', [$postId]] : ['', []];
}

function analyticsKpis(string $from, string $to, ?int $postId): array
{
    $db = getDb();
    [$postSql, $postParams] = analyticsPostFilter($postId);

    $views = $db->prepare('SELECT COUNT(*) FROM post_readers WHERE first_seen_at >= ? AND first_seen_at < ? + INTERVAL 1 DAY' . $postSql);
    $views->execute(array_merge([$from, $to], $postParams));

    // Reading time and depth only exist for visits whose reader left the page
    // normally (the engagement beacon); visits without them are left out of
    // the averages rather than counted as zero.
    $visits = $db->prepare(
        'SELECT COUNT(*) AS visits,
                COALESCE(SUM(is_return), 0) AS returning_visits,
                COUNT(DISTINCT visitor_hash) AS readers,
                AVG(CASE WHEN active_seconds > 0 OR max_scroll > 0 THEN active_seconds END) AS avg_seconds,
                AVG(CASE WHEN active_seconds > 0 OR max_scroll > 0 THEN max_scroll END) AS avg_depth,
                100 * SUM(max_scroll >= 90) / NULLIF(SUM(active_seconds > 0 OR max_scroll > 0), 0) AS completion
         FROM post_visits WHERE visit_date BETWEEN ? AND ?' . $postSql
    );
    $visits->execute(array_merge([$from, $to], $postParams));
    $row = $visits->fetch();

    return [
        'views' => (int) $views->fetchColumn(),
        'readers' => (int) $row['readers'],
        'visits' => (int) $row['visits'],
        'returning' => (int) $row['returning_visits'],
        'avg_seconds' => $row['avg_seconds'] !== null ? (float) $row['avg_seconds'] : null,
        'avg_depth' => $row['avg_depth'] !== null ? (float) $row['avg_depth'] : null,
        'completion' => $row['completion'] !== null ? (float) $row['completion'] : null,
    ];
}

/** Bucket start (Y-m-d) that a date falls in. Weeks start on Monday. */
function analyticsBucketStart(string $date, string $bucket): string
{
    $time = strtotime($date);
    if ($bucket === 'week') {
        return date('Y-m-d', strtotime('monday this week', $time));
    }
    if ($bucket === 'month') {
        return date('Y-m-01', $time);
    }
    return date('Y-m-d', $time);
}

/** Every bucket start from $from to $to, in order, each mapped to 0. */
function analyticsEmptySeries(string $from, string $to, string $bucket): array
{
    $series = [];
    $step = ['day' => '+1 day', 'week' => '+1 week', 'month' => '+1 month'][$bucket];
    for ($cursor = analyticsBucketStart($from, $bucket); $cursor <= $to; $cursor = date('Y-m-d', strtotime($cursor . ' ' . $step))) {
        $series[$cursor] = 0;
    }
    return $series;
}

/** Folds [date => count] rows into the bucketed series. */
function analyticsFold(array $series, array $dailyRows, string $bucket): array
{
    foreach ($dailyRows as $date => $count) {
        $key = analyticsBucketStart($date, $bucket);
        if (isset($series[$key])) {
            $series[$key] += (int) $count;
        }
    }
    return $series;
}

function analyticsBucketLabel(string $start, string $bucket): string
{
    return $bucket === 'month' ? date('M Y', strtotime($start)) : date('M j', strtotime($start));
}

/** Views and returning visits per bucket. */
function analyticsTraffic(array $range, ?int $postId): array
{
    $db = getDb();
    [$postSql, $postParams] = analyticsPostFilter($postId);
    $params = array_merge([$range['from'], $range['to']], $postParams);

    $views = $db->prepare(
        'SELECT DATE(first_seen_at) AS d, COUNT(*) FROM post_readers
         WHERE first_seen_at >= ? AND first_seen_at < ? + INTERVAL 1 DAY' . $postSql . ' GROUP BY d'
    );
    $views->execute($params);

    $returning = $db->prepare(
        'SELECT visit_date AS d, SUM(is_return) FROM post_visits
         WHERE visit_date BETWEEN ? AND ?' . $postSql . ' GROUP BY d'
    );
    $returning->execute($params);

    $empty = analyticsEmptySeries($range['from'], $range['to'], $range['bucket']);
    return [
        'labels' => array_map(fn ($d) => analyticsBucketLabel($d, $range['bucket']), array_keys($empty)),
        'views' => array_values(analyticsFold($empty, $views->fetchAll(PDO::FETCH_KEY_PAIR), $range['bucket'])),
        'returning' => array_values(analyticsFold($empty, $returning->fetchAll(PDO::FETCH_KEY_PAIR), $range['bucket'])),
    ];
}

/** [value => count] for one post_visits column, largest first. */
function analyticsBreakdown(string $column, array $range, ?int $postId, int $limit = 10): array
{
    if (!in_array($column, ['source', 'device', 'referrer_host'], true)) {
        throw new InvalidArgumentException('Unknown breakdown column: ' . $column);
    }
    [$postSql, $postParams] = analyticsPostFilter($postId);
    $stmt = getDb()->prepare(
        "SELECT $column, COUNT(*) AS c FROM post_visits
         WHERE visit_date BETWEEN ? AND ? AND $column IS NOT NULL" . $postSql . "
         GROUP BY $column ORDER BY c DESC LIMIT " . (int) $limit
    );
    $stmt->execute(array_merge([$range['from'], $range['to']], $postParams));
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Visits by hour of day (0-23, server time). */
function analyticsHours(array $range, ?int $postId): array
{
    [$postSql, $postParams] = analyticsPostFilter($postId);
    $stmt = getDb()->prepare(
        'SELECT HOUR(first_at) AS h, COUNT(*) FROM post_visits WHERE visit_date BETWEEN ? AND ?' . $postSql . ' GROUP BY h'
    );
    $stmt->execute(array_merge([$range['from'], $range['to']], $postParams));
    $hours = array_fill(0, 24, 0);
    foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $hour => $count) {
        $hours[(int) $hour] = (int) $count;
    }
    return $hours;
}

/** Every published post with its numbers for the range, most-viewed first. */
function analyticsTopPosts(array $range): array
{
    $from = $range['from'];
    $to = $range['to'];
    $stmt = getDb()->prepare(
        'SELECT p.id, p.title, p.slug, p.published_at, p.view_count AS total_views,
                COALESCE(r.views, 0) AS views,
                COALESCE(v.returning_visits, 0) AS returning_visits,
                v.avg_seconds, v.avg_depth,
                COALESCE(l.likes, 0) AS likes,
                COALESCE(c.comments, 0) AS comments
         FROM posts p
         LEFT JOIN (
             SELECT post_id, COUNT(*) AS views FROM post_readers
             WHERE first_seen_at >= ? AND first_seen_at < ? + INTERVAL 1 DAY GROUP BY post_id
         ) r ON r.post_id = p.id
         LEFT JOIN (
             SELECT post_id, SUM(is_return) AS returning_visits,
                    AVG(CASE WHEN active_seconds > 0 OR max_scroll > 0 THEN active_seconds END) AS avg_seconds,
                    AVG(CASE WHEN active_seconds > 0 OR max_scroll > 0 THEN max_scroll END) AS avg_depth
             FROM post_visits WHERE visit_date BETWEEN ? AND ? GROUP BY post_id
         ) v ON v.post_id = p.id
         LEFT JOIN (
             SELECT likeable_id, COUNT(*) AS likes FROM likes
             WHERE likeable_type = "post" AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY GROUP BY likeable_id
         ) l ON l.likeable_id = p.id
         LEFT JOIN (
             SELECT commentable_id, COUNT(*) AS comments FROM comments
             WHERE commentable_type = "post" AND status = "visible" AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY
             GROUP BY commentable_id
         ) c ON c.commentable_id = p.id
         WHERE p.status = "published"
         ORDER BY views DESC, total_views DESC'
    );
    $stmt->execute([$from, $to, $from, $to, $from, $to, $from, $to]);
    return $stmt->fetchAll();
}

/**
 * Cumulative newsletter subscribers and reader accounts at the end of each
 * bucket. Subscribers are sign-ups minus unsubscribes; a re-subscribe isn't
 * dated in the table, so it shows from the original sign-up date.
 */
function analyticsAudienceGrowth(array $range): array
{
    $db = getDb();
    $from = $range['from'];
    $to = $range['to'];
    $bucket = $range['bucket'];
    $empty = analyticsEmptySeries($from, $to, $bucket);

    $count = function (string $sql, array $params) use ($db): int {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    };
    $daily = function (string $column, string $table, string $extra = '') use ($db, $from, $to): array {
        $stmt = $db->prepare(
            "SELECT DATE($column) AS d, COUNT(*) FROM $table
             WHERE $column >= ? AND $column < ? + INTERVAL 1 DAY $extra GROUP BY d"
        );
        $stmt->execute([$from, $to]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    };

    $subscriberBase = $count('SELECT COUNT(*) FROM newsletter_subscribers WHERE subscribed_at < ?', [$from])
        - $count('SELECT COUNT(*) FROM newsletter_subscribers WHERE unsubscribed_at < ?', [$from]);
    $accountBase = $count('SELECT COUNT(*) FROM users WHERE created_at < ?', [$from]);

    $joins = analyticsFold($empty, $daily('subscribed_at', 'newsletter_subscribers'), $bucket);
    $leaves = analyticsFold($empty, $daily('unsubscribed_at', 'newsletter_subscribers'), $bucket);
    $signups = analyticsFold($empty, $daily('created_at', 'users'), $bucket);

    $subscribers = [];
    $accounts = [];
    $runningSubscribers = $subscriberBase;
    $runningAccounts = $accountBase;
    foreach (array_keys($empty) as $key) {
        $runningSubscribers += $joins[$key] - $leaves[$key];
        $runningAccounts += $signups[$key];
        $subscribers[] = $runningSubscribers;
        $accounts[] = $runningAccounts;
    }

    return [
        'labels' => array_map(fn ($d) => analyticsBucketLabel($d, $bucket), array_keys($empty)),
        'subscribers' => $subscribers,
        'accounts' => $accounts,
        'new_subscribers' => array_sum($joins),
        'unsubscribes' => array_sum($leaves),
        'new_accounts' => array_sum($signups),
    ];
}

/** All-time totals, including views counted before per-reader tracking began. */
function analyticsLifetime(?int $postId): array
{
    $db = getDb();
    [$postSql, $postParams] = analyticsPostFilter($postId, 'id');
    $total = $db->prepare('SELECT COALESCE(SUM(view_count), 0) FROM posts WHERE 1 = 1' . $postSql);
    $total->execute($postParams);

    [$postSql, $postParams] = analyticsPostFilter($postId);
    $tracked = $db->prepare('SELECT COUNT(*), MIN(first_seen_at) FROM post_readers WHERE 1 = 1' . $postSql);
    $tracked->execute($postParams);
    [$trackedViews, $since] = $tracked->fetch(PDO::FETCH_NUM);

    return [
        'total_views' => (int) $total->fetchColumn(),
        'tracked_views' => (int) $trackedViews,
        'tracking_since' => $since,
    ];
}

function analyticsDuration(?float $seconds): string
{
    if ($seconds === null) {
        return '—';
    }
    $seconds = (int) round($seconds);
    return $seconds >= 60 ? intdiv($seconds, 60) . 'm ' . ($seconds % 60) . 's' : $seconds . 's';
}

/** Change from previous to current, as [text, direction] where direction is up/down/flat/new. */
function analyticsChange(?float $current, ?float $previous, bool $isPercentagePoints = false): array
{
    if ($current === null || $previous === null) {
        return ['', 'none'];
    }
    if ($isPercentagePoints) {
        $diff = round($current - $previous);
        return [$diff == 0 ? 'No change' : sprintf('%+d pts', $diff), $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'flat')];
    }
    if ($previous == 0) {
        return $current > 0 ? ['New', 'up'] : ['No change', 'flat'];
    }
    $pct = round(($current - $previous) / $previous * 100);
    return [$pct == 0 ? 'No change' : sprintf('%+d%%', $pct), $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat')];
}
