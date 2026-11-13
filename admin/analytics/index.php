<?php
require_once __DIR__ . '/../includes/admin-auth-check.php';
require_once __DIR__ . '/../../includes/analytics.php';

$range = analyticsRange((string) ($_GET['range'] ?? '30d'));
$postId = (int) ($_GET['post'] ?? 0) ?: null;

$db = getDb();
$allPosts = $db->query('SELECT id, title, slug FROM posts WHERE status = "published" ORDER BY published_at DESC')->fetchAll();
$post = null;
if ($postId) {
    foreach ($allPosts as $candidate) {
        if ((int) $candidate['id'] === $postId) {
            $post = $candidate;
        }
    }
    if (!$post) {
        redirectTo('/admin/analytics/index.php?range=' . urlencode($range['key']));
    }
}

$kpis = analyticsKpis($range['from'], $range['to'], $postId);
$previous = $range['prevFrom'] ? analyticsKpis($range['prevFrom'], $range['prevTo'], $postId) : null;
$traffic = analyticsTraffic($range, $postId);
$sources = analyticsBreakdown('source', $range, $postId);
$devices = analyticsBreakdown('device', $range, $postId);
$referrers = analyticsBreakdown('referrer_host', $range, $postId, 8);
$hours = analyticsHours($range, $postId);
$lifetime = analyticsLifetime($postId);
$topPosts = $post ? [] : analyticsTopPosts($range);
$growth = $post ? null : analyticsAudienceGrowth($range);

$kpiCards = [
    ['label' => 'Views', 'value' => number_format($kpis['views']), 'hint' => 'People who opened a post for the first time', 'change' => analyticsChange($kpis['views'], $previous['views'] ?? null)],
    ['label' => 'Readers', 'value' => number_format($kpis['readers']), 'hint' => 'Different people who read anything', 'change' => analyticsChange($kpis['readers'], $previous['readers'] ?? null)],
    ['label' => 'Returning visits', 'value' => number_format($kpis['returning']), 'hint' => 'Days someone came back to a post they had already read', 'change' => analyticsChange($kpis['returning'], $previous['returning'] ?? null)],
    ['label' => 'Avg. reading time', 'value' => analyticsDuration($kpis['avg_seconds']), 'hint' => 'Active time on the post per visit', 'change' => analyticsChange($kpis['avg_seconds'], $previous['avg_seconds'] ?? null)],
    ['label' => 'Avg. read depth', 'value' => $kpis['avg_depth'] !== null ? round($kpis['avg_depth']) . '%' : '—', 'hint' => 'How far down the article people scroll', 'change' => analyticsChange($kpis['avg_depth'], $previous['avg_depth'] ?? null, true)],
    ['label' => 'Finished reading', 'value' => $kpis['completion'] !== null ? round($kpis['completion']) . '%' : '—', 'hint' => 'Visits that reached the end of the article', 'change' => analyticsChange($kpis['completion'], $previous['completion'] ?? null, true)],
];

$sourceLabels = ['direct' => 'Direct / unknown', 'search' => 'Search engines', 'social' => 'Social media', 'email' => 'Email & newsletter', 'referral' => 'Other websites', 'internal' => 'From another post'];
$deviceLabels = ['mobile' => 'Phone', 'tablet' => 'Tablet', 'desktop' => 'Desktop'];

$hasData = $kpis['visits'] > 0 || $kpis['views'] > 0;
$rangeQuery = fn (array $overrides = []) => '?' . http_build_query(array_filter(array_merge(['range' => $range['key'], 'post' => $postId], $overrides)));

$pageTitle = 'Analytics | Zibrah Code Admin';
$activeAdminNav = 'analytics';
require __DIR__ . '/../includes/admin-header.php';

/** Horizontal bar list: label, bar, count and share. Plain HTML so it reads without the chart script. */
function analyticsBarList(array $rows, array $labels = []): void
{
    $total = array_sum($rows);
    if ($total === 0) {
        echo '<p class="text-sm text-gray-400 italic py-6">No data for this period yet.</p>';
        return;
    }
    $max = max($rows);
    echo '<ul class="space-y-4">';
    foreach ($rows as $key => $count) {
        $share = round($count / $total * 100);
        $width = max(2, round($count / $max * 100));
        echo '<li>';
        echo '<div class="flex justify-between items-baseline gap-4 text-sm mb-1.5">';
        echo '<span class="text-brand-black font-medium truncate">' . e($labels[$key] ?? (string) $key) . '</span>';
        echo '<span class="text-gray-500 tabular-nums flex-shrink-0">' . number_format($count) . ' <span class="text-gray-400">· ' . $share . '%</span></span>';
        echo '</div>';
        echo '<div class="h-2 bg-brand-gray-100 rounded-full overflow-hidden"><div class="h-full rounded-full" style="width:' . $width . '%;background:var(--series-1)"></div></div>';
        echo '</li>';
    }
    echo '</ul>';
}
?>

<style>
    .analytics { --series-1: #a07a1f; --series-2: #2a78d6; }
    .analytics .chart-box { position: relative; height: 300px; }
    .analytics .chart-box-sm { position: relative; height: 220px; }
</style>

<div class="analytics">
    <!-- Heading + filters -->
    <div class="flex flex-col gap-6 mb-10">
        <div class="min-w-0 max-w-3xl">
            <?php if ($post): ?>
                <a href="<?php echo e($rangeQuery(['post' => null])); ?>" class="text-xs font-bold uppercase tracking-widest text-gray-400 hover:text-brand-black">← All posts</a>
                <h1 class="font-display font-black text-3xl text-brand-black mt-2 leading-tight"><?php echo e($post['title']); ?></h1>
                <a href="/post.php?slug=<?php echo e($post['slug']); ?>" target="_blank" rel="noopener" class="text-sm text-brand-gold hover:underline">View post ↗</a>
            <?php else: ?>
                <h1 class="font-display font-black text-3xl text-brand-black">Blog Analytics</h1>
                <p class="text-sm text-gray-500 mt-2">How your posts are read, where readers come from, and how your audience grows.</p>
            <?php endif; ?>
        </div>
        <div class="flex flex-col sm:flex-row gap-3 sm:items-center">
            <form method="get" class="flex-shrink-0">
                <input type="hidden" name="range" value="<?php echo e($range['key']); ?>">
                <label for="analytics-post" class="sr-only">Show analytics for</label>
                <select id="analytics-post" name="post" onchange="this.form.submit()" class="w-full sm:w-64 h-10 border border-gray-200 bg-white px-3 text-sm text-brand-black focus:outline-none focus:border-brand-black">
                    <option value="">All posts</option>
                    <?php foreach ($allPosts as $option): ?>
                        <option value="<?php echo (int) $option['id']; ?>" <?php echo $postId === (int) $option['id'] ? 'selected' : ''; ?>><?php echo e(mb_strimwidth($option['title'], 0, 60, '…')); ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="h-10 px-4 bg-brand-black text-white text-xs font-bold uppercase">Go</button></noscript>
            </form>
            <nav class="grid grid-cols-5 sm:flex bg-white border border-gray-200 p-1" aria-label="Date range">
                <?php foreach (ANALYTICS_RANGES as $key => $option): ?>
                    <a href="<?php echo e($rangeQuery(['range' => $key])); ?>"
                       <?php echo $range['key'] === $key ? 'aria-current="page"' : ''; ?>
                       class="px-2 sm:px-3 py-1.5 text-center text-xs font-bold uppercase tracking-widest whitespace-nowrap transition-colors <?php echo $range['key'] === $key ? 'bg-brand-black text-white' : 'text-gray-500 hover:text-brand-black'; ?>"><span class="sm:hidden"><?php echo e($option['short']); ?></span><span class="hidden sm:inline"><?php echo e($option['label']); ?></span></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>

    <!-- Lifetime strip -->
    <div class="bg-brand-black text-white px-6 md:px-8 py-5 mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-2">
        <p class="text-sm"><span class="font-display font-black text-2xl mr-2 tabular-nums"><?php echo number_format($lifetime['total_views']); ?></span><span class="text-white/60">all-time views<?php echo $post ? ' on this post' : ' across all posts'; ?></span></p>
        <p class="text-xs text-white/40">
            <?php if ($lifetime['tracking_since']): ?>
                Detailed tracking since <?php echo date('M j, Y', strtotime($lifetime['tracking_since'])); ?>.
                <?php if ($lifetime['total_views'] > $lifetime['tracked_views']): ?>
                    <?php echo number_format($lifetime['total_views'] - $lifetime['tracked_views']); ?> earlier views have no breakdown.
                <?php endif; ?>
            <?php else: ?>
                Detailed tracking starts with the first read after this update went live.
            <?php endif; ?>
        </p>
    </div>

    <?php if (!$hasData): ?>
        <div class="border border-dashed border-gray-300 bg-white px-6 py-5 mb-6 text-sm text-gray-500">
            No reads recorded in the last <?php echo e(strtolower(ANALYTICS_RANGES[$range['key']]['label'])); ?><?php echo $post ? ' for this post' : ''; ?>. Try a longer range, or check back once readers arrive.
        </div>
    <?php endif; ?>

    <!-- KPI cards -->
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-px bg-gray-100 border border-gray-100 mb-6">
        <?php foreach ($kpiCards as $card): [$changeText, $direction] = $card['change']; ?>
            <div class="bg-white p-5 md:p-6">
                <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-gray-400"><?php echo e($card['label']); ?></p>
                <p class="font-display font-black text-3xl text-brand-black mt-2 tabular-nums"><?php echo e($card['value']); ?></p>
                <?php if ($direction !== 'none'): ?>
                    <p class="text-xs mt-2 font-semibold <?php echo $direction === 'up' ? 'text-emerald-700' : ($direction === 'down' ? 'text-red-600' : 'text-gray-400'); ?>">
                        <span aria-hidden="true"><?php echo $direction === 'up' ? '▲' : ($direction === 'down' ? '▼' : '–'); ?></span>
                        <?php echo e($changeText); ?> <span class="font-normal text-gray-400">vs previous</span>
                    </p>
                <?php endif; ?>
                <p class="text-[11px] text-gray-400 mt-2 leading-snug"><?php echo e($card['hint']); ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Views over time -->
    <section class="bg-white border border-gray-100 p-6 md:p-8 mb-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-6">
            <h2 class="font-display font-black text-lg text-brand-black">Views and returning visits</h2>
            <p class="text-xs text-gray-400">Per <?php echo e($range['bucket']); ?><?php echo $range['bucket'] !== 'day' ? ' · the latest ' . e($range['bucket']) . ' is still in progress' : ''; ?></p>
        </div>
        <div class="chart-box"><canvas id="chart-traffic" role="img" aria-label="Line chart of views and returning visits per <?php echo e($range['bucket']); ?>"></canvas></div>
        <details class="mt-4 text-sm">
            <summary class="cursor-pointer text-xs font-bold uppercase tracking-widest text-gray-400 hover:text-brand-black">Show as table</summary>
            <div class="overflow-x-auto mt-3 max-h-72">
                <table class="w-full text-left text-sm">
                    <thead><tr class="text-xs uppercase tracking-widest text-gray-400 border-b border-gray-100"><th class="py-2 pr-4">Period</th><th class="py-2 pr-4">Views</th><th class="py-2">Returning visits</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        <?php foreach ($traffic['labels'] as $i => $label): ?>
                            <tr><td class="py-1.5 pr-4 text-gray-500"><?php echo e($label); ?></td><td class="py-1.5 pr-4 tabular-nums"><?php echo $traffic['views'][$i]; ?></td><td class="py-1.5 tabular-nums"><?php echo $traffic['returning'][$i]; ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </section>

    <!-- Sources + devices -->
    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        <section class="bg-white border border-gray-100 p-6 md:p-8">
            <h2 class="font-display font-black text-lg text-brand-black mb-1">Where readers come from</h2>
            <p class="text-xs text-gray-400 mb-6">Visits by traffic source</p>
            <?php analyticsBarList($sources, $sourceLabels); ?>
        </section>
        <section class="bg-white border border-gray-100 p-6 md:p-8">
            <h2 class="font-display font-black text-lg text-brand-black mb-1">Devices</h2>
            <p class="text-xs text-gray-400 mb-6">Visits by device type</p>
            <?php analyticsBarList($devices, $deviceLabels); ?>
        </section>
    </div>

    <!-- Referrers + hours -->
    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        <section class="bg-white border border-gray-100 p-6 md:p-8">
            <h2 class="font-display font-black text-lg text-brand-black mb-1">Top referring sites</h2>
            <p class="text-xs text-gray-400 mb-6">Websites and apps that sent readers</p>
            <?php analyticsBarList($referrers); ?>
        </section>
        <section class="bg-white border border-gray-100 p-6 md:p-8">
            <h2 class="font-display font-black text-lg text-brand-black mb-1">When people read</h2>
            <p class="text-xs text-gray-400 mb-6">Visits by hour of day (server time)</p>
            <?php if (array_sum($hours) === 0): ?>
                <p class="text-sm text-gray-400 italic py-6">No data for this period yet.</p>
            <?php else: ?>
                <div class="chart-box-sm"><canvas id="chart-hours" role="img" aria-label="Column chart of visits by hour of day"></canvas></div>
            <?php endif; ?>
        </section>
    </div>

    <?php if (!$post): ?>
        <!-- Top posts -->
        <section class="bg-white border border-gray-100 mb-6">
            <div class="p-6 md:p-8 pb-0 md:pb-0">
                <h2 class="font-display font-black text-lg text-brand-black mb-1">Posts</h2>
                <p class="text-xs text-gray-400 mb-6">Numbers are for the selected period, except the all-time column. Select a post for its full breakdown.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="border-y border-gray-100 text-[10px] uppercase tracking-widest text-gray-400">
                            <th class="px-6 md:px-8 py-4 w-full">Post</th>
                            <th class="px-3 py-4 text-right">Views</th>
                            <th class="px-3 py-4 text-right">Returning</th>
                            <th class="px-3 py-4 text-right whitespace-nowrap">Avg. time</th>
                            <th class="px-3 py-4 text-right whitespace-nowrap">Read depth</th>
                            <th class="px-3 py-4 text-right">Likes</th>
                            <th class="px-3 py-4 text-right">Comments</th>
                            <th class="px-6 md:px-8 py-4 text-right whitespace-nowrap">All-time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <?php foreach ($topPosts as $row): ?>
                            <tr class="hover:bg-brand-gray-50">
                                <td class="px-6 md:px-8 py-4">
                                    <a href="<?php echo e($rangeQuery(['post' => (int) $row['id']])); ?>" class="font-bold text-brand-black hover:text-brand-gold leading-snug line-clamp-2"><?php echo e($row['title']); ?></a>
                                    <p class="text-xs text-gray-400 mt-0.5"><?php echo $row['published_at'] ? date('M j, Y', strtotime($row['published_at'])) : ''; ?></p>
                                </td>
                                <td class="px-3 py-4 text-right font-bold tabular-nums"><?php echo number_format($row['views']); ?></td>
                                <td class="px-3 py-4 text-right text-gray-500 tabular-nums"><?php echo number_format($row['returning_visits']); ?></td>
                                <td class="px-3 py-4 text-right text-gray-500 tabular-nums"><?php echo e(analyticsDuration($row['avg_seconds'] !== null ? (float) $row['avg_seconds'] : null)); ?></td>
                                <td class="px-3 py-4 text-right text-gray-500 tabular-nums"><?php echo $row['avg_depth'] !== null ? round($row['avg_depth']) . '%' : '—'; ?></td>
                                <td class="px-3 py-4 text-right text-gray-500 tabular-nums"><?php echo number_format($row['likes']); ?></td>
                                <td class="px-3 py-4 text-right text-gray-500 tabular-nums"><?php echo number_format($row['comments']); ?></td>
                                <td class="px-6 md:px-8 py-4 text-right text-gray-500 tabular-nums"><?php echo number_format($row['total_views']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($topPosts)): ?>
                            <tr><td colspan="8" class="p-10 text-center text-gray-400 italic">No published posts yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Audience growth -->
        <section class="bg-white border border-gray-100 p-6 md:p-8 mb-6">
            <div class="flex flex-wrap items-baseline justify-between gap-4 mb-6">
                <div>
                    <h2 class="font-display font-black text-lg text-brand-black mb-1">Audience growth</h2>
                    <p class="text-xs text-gray-400">Newsletter subscribers and reader accounts, running total</p>
                </div>
                <dl class="flex gap-6 text-sm">
                    <div><dt class="text-[10px] uppercase tracking-widest text-gray-400">New subscribers</dt><dd class="font-bold tabular-nums">+<?php echo number_format($growth['new_subscribers']); ?><?php echo $growth['unsubscribes'] ? ' <span class="font-normal text-gray-400">/ −' . number_format($growth['unsubscribes']) . ' left</span>' : ''; ?></dd></div>
                    <div><dt class="text-[10px] uppercase tracking-widest text-gray-400">New accounts</dt><dd class="font-bold tabular-nums">+<?php echo number_format($growth['new_accounts']); ?></dd></div>
                </dl>
            </div>
            <div class="chart-box"><canvas id="chart-growth" role="img" aria-label="Line chart of newsletter subscribers and reader accounts over time"></canvas></div>
        </section>
    <?php endif; ?>
</div>

<script type="application/json" id="analytics-data"><?php echo json_encode([
    'traffic' => $traffic,
    'hours' => $hours,
    'growth' => $growth,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(() => {
    if (!window.Chart) { return; }
    const data = JSON.parse(document.getElementById('analytics-data').textContent);
    const styles = getComputedStyle(document.querySelector('.analytics'));
    const series1 = styles.getPropertyValue('--series-1').trim();
    const series2 = styles.getPropertyValue('--series-2').trim();

    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = '#737373';

    const grid = { color: '#efefef', drawTicks: false };
    const tooltip = { backgroundColor: '#1A1A1A', padding: 10, cornerRadius: 4, boxPadding: 4, usePointStyle: true };
    const integerAxis = { beginAtZero: true, grid, border: { display: false }, ticks: { precision: 0, padding: 8 } };
    const timeAxis = { grid: { display: false }, border: { color: '#e5e5e5' }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: window.innerWidth < 640 ? 4 : 8, padding: 8 } };
    const line = (label, values, color) => ({
        label, data: values, borderColor: color, backgroundColor: color, borderWidth: 2,
        pointRadius: values.length <= 31 ? 3 : 0, pointHoverRadius: 5, pointBorderColor: '#fff', pointBorderWidth: 2, tension: 0.25,
    });
    const lineOptions = {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 16 } },
            tooltip,
        },
        scales: { x: timeAxis, y: { ...integerAxis, grace: '10%' } },
    };

    new Chart(document.getElementById('chart-traffic'), {
        type: 'line',
        data: { labels: data.traffic.labels, datasets: [
            line('Views', data.traffic.views, series1),
            line('Returning visits', data.traffic.returning, series2),
        ] },
        options: lineOptions,
    });

    const hoursCanvas = document.getElementById('chart-hours');
    if (hoursCanvas) {
        new Chart(hoursCanvas, {
            type: 'bar',
            data: {
                labels: data.hours.map((_, h) => String(h).padStart(2, '0') + ':00'),
                datasets: [{ label: 'Visits', data: data.hours, backgroundColor: series1, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 24 }],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip },
                scales: { x: { ...timeAxis, ticks: { ...timeAxis.ticks, maxTicksLimit: 6 } }, y: integerAxis },
            },
        });
    }

    const growthCanvas = document.getElementById('chart-growth');
    if (growthCanvas && data.growth) {
        new Chart(growthCanvas, {
            type: 'line',
            data: { labels: data.growth.labels, datasets: [
                line('Subscribers', data.growth.subscribers, series1),
                line('Accounts', data.growth.accounts, series2),
            ] },
            options: lineOptions,
        });
    }
})();
</script>

<?php require __DIR__ . '/../includes/admin-footer.php'; ?>
