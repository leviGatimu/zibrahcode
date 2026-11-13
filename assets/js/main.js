document.addEventListener('DOMContentLoaded', () => {
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('active');
            }
        });
    }, { threshold: 0.1 });
    document.querySelectorAll('.reveal').forEach(el => observer.observe(el));

    recordPostView();
});

// Blog post analytics (see includes/post-views.php). The view is sent as soon
// as the page opens; read depth and active reading time are sent whenever the
// reader leaves or switches away. A page the browser prerenders in the
// background is only counted if the reader actually opens it.
function recordPostView() {
    const el = document.querySelector('[data-post-view]');
    if (!el) { return; }
    const token = el.dataset.postView;
    const send = (fields) => {
        const body = new URLSearchParams({ token, ...fields });
        if (navigator.sendBeacon && navigator.sendBeacon('/actions/post-view', body)) { return; }
        fetch('/actions/post-view', { method: 'POST', body, keepalive: true }).catch(() => {});
    };
    const start = () => {
        const params = new URLSearchParams(location.search);
        send({ type: 'view', ref: document.referrer, campaign: params.get('ref') || params.get('utm_source') || '' });
        trackReading(el.querySelector('.article-body') || el, send);
    };
    if (document.prerendering) {
        document.addEventListener('prerenderingchange', start, { once: true });
    } else {
        start();
    }
}

// Time only counts while the tab is visible and the reader has done something
// (scrolled, moved, typed, touched) in the last 30 seconds, so a tab left open
// overnight doesn't read as an eight-hour read.
function trackReading(body, send) {
    const TICK = 5, IDLE_MS = 30000;
    let maxDepth = 0, sentDepth = 0, unsentSeconds = 0, lastActivity = Date.now();

    const measure = () => {
        const rect = body.getBoundingClientRect();
        if (rect.height <= 0) { return; }
        const seen = Math.min(Math.max(window.innerHeight - rect.top, 0), rect.height);
        maxDepth = Math.max(maxDepth, Math.round(seen / rect.height * 100));
    };
    const markActive = () => { lastActivity = Date.now(); };

    window.addEventListener('scroll', () => { markActive(); measure(); }, { passive: true });
    ['mousemove', 'keydown', 'touchstart', 'click'].forEach(ev => window.addEventListener(ev, markActive, { passive: true }));
    measure();

    setInterval(() => {
        if (document.visibilityState === 'visible' && Date.now() - lastActivity < IDLE_MS) {
            unsentSeconds += TICK;
        }
    }, TICK * 1000);

    const flush = () => {
        if (unsentSeconds === 0 && maxDepth === sentDepth) { return; }
        send({ type: 'engage', depth: maxDepth, seconds: unsentSeconds });
        unsentSeconds = 0;
        sentDepth = maxDepth;
    };
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') { flush(); } else { markActive(); }
    });
    window.addEventListener('pagehide', flush);
}

function toggleBookmark(button, type, id) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    fetch('/actions/bookmark-toggle', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `type=${encodeURIComponent(type)}&id=${encodeURIComponent(id)}&csrf_token=${encodeURIComponent(csrfToken)}`
    })
        .then(res => res.json())
        .then(data => {
            if (data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            if (data.bookmarked) {
                button.classList.add('text-brand-gold');
                button.dataset.bookmarked = '1';
            } else {
                button.classList.remove('text-brand-gold');
                button.dataset.bookmarked = '0';
            }
        })
        .catch(() => {});
}

function toggleLike(button, type, id) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    fetch('/actions/like-toggle', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `type=${encodeURIComponent(type)}&id=${encodeURIComponent(id)}&csrf_token=${encodeURIComponent(csrfToken)}`
    })
        .then(res => res.json())
        .then(data => {
            if (data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            const outline = button.querySelector('.icon-heart-outline');
            const filled = button.querySelector('.icon-heart-filled');
            const count = button.querySelector('.like-count');
            if (data.liked) {
                button.classList.add('text-brand-gold');
                outline.classList.add('hidden');
                filled.classList.remove('hidden');
            } else {
                button.classList.remove('text-brand-gold');
                filled.classList.add('hidden');
                outline.classList.remove('hidden');
            }
            if (count) { count.textContent = data.count; }
        })
        .catch(() => {});
}

function copyShareLink(url, feedbackEl) {
    navigator.clipboard.writeText(url).then(() => {
        if (feedbackEl) {
            const original = feedbackEl.textContent;
            feedbackEl.textContent = 'Copied!';
            setTimeout(() => { feedbackEl.textContent = original; }, 1500);
        }
    }).catch(() => {});
}
