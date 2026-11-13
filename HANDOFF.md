# HANDOFF

## Current Task
2026-11-13: Blog analytics. Strict views (once per person per post, ever) + admin Analytics page.
Same day, also done: newsletter Remove button, registration spam guard, admin sidebar pinned.

## Status
Solved in code (this folder, C:/Users/user/Downloads/zibrahcode-main). NOT yet deployed.

## Progress
- [x] Views: post.php embeds a signed token (data-post-view on <main>); assets/js/main.js posts
      it to /actions/post-view on load (type=view, with document.referrer and ?ref=/utm_source),
      then on hide/pagehide sends type=engage (max read depth % of .article-body, active seconds:
      visible + interaction in last 30s). Logic in includes/post-views.php. Skips bot UAs and
      signed-in admins; caps 120 views and 600 engage pings per IP per hour.
- [x] Migration 035_create_post_readers_and_visits.php: post_readers (one row per person per
      post EVER = a view; bumps posts.view_count in the same transaction, so old counts are kept)
      and post_visits (one row per person/post/day: is_return, source, referrer_host, device,
      max_scroll, active_seconds). Identity = HMAC of user id / guest cookie / IP+UA.
- [x] admin/analytics/index.php + includes/analytics.php: range tabs (7D/30D/90D/12M/All), per-post
      drill-down (?post=id), lifetime strip, 6 KPI cards with change vs previous period, views vs
      returning visits line chart (+ table view), sources, devices, referrers, hour of day, posts
      table, audience growth (subscribers/accounts). Chart.js 4.4.1 from jsdelivr (CSP allows it).
      Palette validated with the dataviz skill: #a07a1f (deepened brand gold) + #2a78d6.
- [x] Sidebar nav item "Analytics"; "Stats" link per post on admin/posts; 7/30-day columns there
      now count new readers from post_readers.
- [x] New-post newsletter emails link with &ref=newsletter so email reads are attributed.
- [x] ASSETS_VERSION 1.0.43. Admin sidebar pinned (lg:sticky h-screen, hidden-scrollbar nav).
- [x] Newsletter Remove button (admin/newsletter/delete.php); spam guard on registration.
- [x] All tested locally (scratch copy + PHP built-in server + MySQL 3316 + real Chrome, incl.
      seeded 60-day data for the page). All test data removed afterwards.
- [ ] Deploy. Migration 035 runs on the first request after deploy.
- [ ] After deploy: remove the 5 *@immenseignite.info rows in /admin/newsletter.

Changed/new files: admin/analytics/index.php (new), includes/analytics.php (new),
includes/post-views.php (new), actions/post-view.php (new), admin/newsletter/delete.php (new),
includes/migrations/035_create_post_readers_and_visits.php (new), admin/newsletter/index.php,
admin/posts/index.php, admin/posts/edit.php, admin/includes/admin-header.php, register.php,
actions/register-submit.php, includes/bootstrap.php, post.php, assets/js/main.js,
config.php (ASSETS_VERSION only).

## Working Notes
Analytics caveats: hour-of-day and "day" boundaries use MySQL server time (CURDATE/HOUR). Read
time/depth only exist for visits whose engage beacon arrived; averages skip visits without it.
Subscriber growth uses subscribed_at/unsubscribed_at (re-subscribes keep the original date).
Readers who already read a post before deploy count once more on their first visit after it
(no way to know them). A local DB that ran the earlier, never-deployed 035_create_post_views
needs: DROP TABLE post_views; DELETE FROM schema_migrations WHERE migration_name='035_create_post_views'.
Ideas not built: country (needs a GeoIP DB or Cloudflare's CF-IPCountry header), podcast analytics,
CSV export of analytics.
Diagnosis: the bots all arrived Jul 28, 2026, before the spam guard went live on the newsletter
forms; nothing bot-like since. One bot row has source "unknown" = a hand-crafted POST, not the form.
If bots ever get past the guard again, the next step is double opt-in (confirmation email).
A .git was being initialised in this folder by another tool (GitKraken) during this session;
the old repo with history is C:/xampp/htdocs/zibrahcode (the 8081 vhost points there, not here).

The master artwork folder `Zibrahcode logo/` sits untracked in the web root; decide whether to
commit it (e.g. under assets/brand/) or keep it out of the repo.

Follow-ups worth doing: a white/inverted logo variant for the footer (still text on black) and
for the mobile post-page hero where the nav is transparent over a dark image (black strokes
vanish there, only the gold shows — same as the old black text did).

Local dev: Apache vhost http://localhost:8081/ → this repo. On this machine port 3306 is held by
an unrelated Docker container (central-mis-db), so XAMPP's MySQL can't start on its default port.
For this session it was run ad hoc on 3316 (`mysqld --defaults-file=C:/xampp/mysql/bin/my.ini
--port=3316 --standalone`) with DB_HOST temporarily set to `127.0.0.1;port=3316` in config.php,
then reverted. Git Bash mangles `/index`-style URLs in curl; use `/home` or Playwright. Local DB
`zibrah_db` has the live poem post seeded as `3qt-mindset`.

Migrations run automatically on first request after deploy (includes/db.php).

Known, out of scope (not changed):
- config.php commits live DB/SMTP passwords and APP_SECRET to git.
- CSP `connect-src` blocks GA4 beacons to analytics.google.com / www.google.com — Google
  Analytics is probably recording nothing. Add `https://analytics.google.com
  https://www.google.com https://stats.g.doubleclick.net` to connect-src.
- Migration file `021_create_events.php` is missing from the repo (DBs already have it applied),
  so a fresh install would lack the `events` table.

## Recently Completed
- 2026-09-18: Brand logo added (favicon set + header logo).
- 2026-09-16: Blog listing rebuilt as an editorial index (featured post + grid, filter row, no sidebar).
- 2026-09-16: Phone pass: smaller type/spacing scale under 640px, compact angle cards and axiom rows.
- 2026-09-16: Footer rebalanced into a quiet four-column layout (third pass).
- 2026-09-16: Home page sections restyled on the shared section system; hero tidied.
- 2026-09-16: Book + author pages rebuilt as sectioned pages on the framework system (after two rejected one-column 'brief' versions).
- 2026-09-16: Fonts: Poppins (cover face) for brand/headings/UI + Source Serif 4 for post bodies only; Inter dropped.
- 2026-09-16: Footer restyled on its original structure (owner rejected the colophon layout).
- 2026-09-16: Dash purge across public copy + migration 034; home section separator lines removed.
- 2026-09-15: Home page rebuilt on one section system (eyebrow → serif h2 4xl/5xl → light body → CTA; alternating white/gray-50/black). Removed dead cruft: undefined pattern-bg/zebra-wedge classes, the 'Details' button whose modal never existed (modalBook state dropped from header.php). Angle devices trimmed back to the framework + home cards only (footer strip, page-header marks, book strip removed; angleScale() deleted).
- 2026-09-14: Mobile pass — vertical rhythm is now responsive on all public pages (unprefixed py/pt/pb/mb/mt 40/32/24/20/16 get phone values, original kept behind md:), home book/asset images fit the phone width, footer angle strip fits one row. Desktop values unchanged (owner rejected desktop-scale changes earlier).
- 2026-09-14: Angle glyph made a shared brand device: angleGlyph()/angleStates()/angleScale() in includes/functions.php + includes/angle-cards.php (home + framework). Home: scroll-reveal animations and spinning ring removed; A/W/Q cards replaced by Open/Hardening/Closed. Book: compact scale under the argument. Footer: scale on every page. Blog/Podcast/Events/Contact/Inquire headers: small gold angle mark.
- 2026-09-14: Framework page rebuilt around the model diagram (assets/images/blog.png): hero + diagram, 'reading the angle' (open/hardening/closed with inline SVG angle glyphs), five axioms in an indexed dark section with sticky TOC, where it applies, further reading (two foundational posts).
- 2026-09-14: Book page rebuilt (hero with uncropped cover, argument, five axioms from includes/axioms.php, audiences, details, author teaser, CTA). Nav: Book before The Author. auther.jpeg <img> tags carry ?v=ASSETS_VERSION so the new portrait bypasses the 7-day image cache (OG URL left plain because header.php reads the file's size from disk).
- 2026-09-14: About page rebuilt around portfolio content + new portrait (ASSETS_VERSION 1.0.37).
- 2026-09-14: blog spacing fix + migration, spam guard, mobile bottom bar, header grouping.
