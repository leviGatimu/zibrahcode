# HANDOFF

## Current Task
2026-11-28: Secrets leak. The public repo leviGatimu/zibrahcode had the live DB password, Gmail app
password and APP_SECRET in config.php, plus a full DB dump (users, admin hashes, subscriber emails)
in ship/zibrah_db.sql and copies of both in ibrah.zip / oldbackup.zip / .well-known.zip.

## Status
In progress. Repo side solved; credential rotation + server steps are on the owner.
Secrets now live in a git-ignored config.local.php (template config.local.example.php); config.php
requires it and fails with HTTP 500 / exit 1 if it is missing. .gitignore added. History rewritten
with git filter-repo (paths removed + secret strings replaced by ***REMOVED***), force-pushed
2026-11-28: origin/main = 81e0051 (was e1107a5; all hashes changed). Verified 0 hits in history.

## Progress
- [x] Config split, .gitignore, untrack dump/zips/.user.ini/ibrah/, history purge, force-push.
- [x] Local config.local.php created here (dev values, new APP_SECRET).
- [ ] OWNER: change cPanel MySQL user password; revoke + recreate the Gmail app password; change
      admin passwords (hashes were in the dump).
- [ ] OWNER: delete ibrah.zip, oldbackup.zip, .well-known.zip from public_html (they were
      downloadable, HTTP 200, on 2026-11-28) and ship/ if present.
- [ ] OWNER: upload config.local.php (new passwords + new APP_SECRET) to public_html BEFORE deploying.
- [ ] Server repo: history was rewritten, so cPanel "Update from Remote" may refuse; reset/re-clone it
      to origin/main. Same for C:/xampp/htdocs/zibrahcode (old clone: re-clone, don't pull).
- [ ] If a cPanel cron calls the purge URL with ?token=, regenerate it: the token is
      hash_hmac('sha256','purge-spam-messages',APP_SECRET) and APP_SECRET changed.
- [ ] Old commits are still viewable on GitHub by direct SHA (checked 8b68942): ask GitHub Support
      to purge cached views / or make the repo private.
- [x] SITE_URL is now overridable in config.local.php (site moved to a new domain + new DB). Pushed c0b6043.
- [x] Auto-deploy: .github/workflows/deploy.yml (push to main -> php -l -> FTPS upload of changed
      files via SamKirkland/FTP-Deploy-Action@v4.3.5). .htaccess blocks .ftp-deploy-sync-state.json
      (tested 200 -> 403 on the 8081 vhost). Pushed 594b20e.
- [ ] Deploy secrets: FTP_USERNAME = zibrahcode@zibrahcode.com (cPanel FTP account, Directory switched
      to /home/zibrxwdi/public_html = the site's document root), FTP_SERVER_DIR = ./, FTP_SERVER = host
      from cPanel "Configure FTP Client". Deploy #2 failed "530 Login authentication failed" (wrong
      user/password/server); owner is resetting the password. Confirm a green run + site loads.
      /home/zibrxwdi/zibrahcode.com/zibrahcode is a cPanel Git clone, not served; ignore it.
- [ ] New domain: robots.txt + static sitemap.xml still say zibrahcode.com; .htaccess carries the old
      account's cPanel php_value error_log block (/home/ybeqkcet/...) and every deploy overwrites the
      server's .htaccess, so cPanel MultiPHP edits there get reverted. Cron path also old account.
- [ ] Earlier, still open: deploy analytics (main.js?v=1.0.43), remove 5 *@immenseignite.info rows.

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
This folder (C:/Users/user/Downloads/zibrahcode-main) is now a working clone: its main tracks origin/main
with full history. C:/xampp/htdocs/zibrahcode (the 8081 vhost) is an older clone, 3 commits behind;
run `git pull` there before working in it. GitHub connections from this machine are flaky
("Connection was reset"); a retry usually works.

The master artwork folder `Zibrahcode logo/` sits untracked in the web root; decide whether to
commit it (e.g. under assets/brand/) or keep it out of the repo.

Follow-ups worth doing: a white/inverted logo variant for the footer (still text on black) and
for the mobile post-page hero where the nav is transparent over a dark image (black strokes
vanish there, only the gold shows — same as the old black text did).

Local dev: secrets are in config.local.php (git-ignored). Apache vhost http://localhost:8081/ → this repo. On this machine port 3306 is held by
an unrelated Docker container (central-mis-db), so XAMPP's MySQL can't start on its default port.
For this session it was run ad hoc on 3316 (`mysqld --defaults-file=C:/xampp/mysql/bin/my.ini
--port=3316 --standalone`) with DB_HOST temporarily set to `127.0.0.1;port=3316` in config.local.php,
then reverted. Git Bash mangles `/index`-style URLs in curl; use `/home` or Playwright. Local DB
`zibrah_db` has the live poem post seeded as `3qt-mindset`.

Migrations run automatically on first request after deploy (includes/db.php).

Known, out of scope (not changed):
- CSP `connect-src` blocks GA4 beacons to analytics.google.com / www.google.com — Google
  Analytics is probably recording nothing. Add `https://analytics.google.com
  https://www.google.com https://stats.g.doubleclick.net` to connect-src.
- Migration file `021_create_events.php` is missing from the repo (DBs already have it applied),
  so a fresh install would lack the `events` table.

## Recently Completed
- 2026-11-13: Blog analytics (strict once-per-reader views + admin Analytics page), newsletter Remove button, registration spam guard, pinned admin sidebar.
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
