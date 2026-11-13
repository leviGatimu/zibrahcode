<?php
/**
 * Blog analytics storage (see includes/post-views.php).
 *
 * post_readers: one row per visitor per post, ever. A new row is a view, and
 * posts.view_count is bumped in the same transaction, so view_count stays the
 * all-time total (including views counted before this table existed).
 *
 * post_visits: one row per visitor per post per day, for analytics only:
 * returning visits, traffic source, device, read depth and reading time.
 */
return function (PDO $pdo) {
    $pdo->exec(
        'CREATE TABLE post_readers (
            post_id INT UNSIGNED NOT NULL,
            visitor_hash CHAR(64) NOT NULL,
            first_seen_at DATETIME NOT NULL,
            last_seen_at DATETIME NOT NULL,
            visit_days INT UNSIGNED NOT NULL DEFAULT 1,
            PRIMARY KEY (post_id, visitor_hash),
            INDEX idx_first_seen (first_seen_at),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $pdo->exec(
        'CREATE TABLE post_visits (
            post_id INT UNSIGNED NOT NULL,
            visit_date DATE NOT NULL,
            visitor_hash CHAR(64) NOT NULL,
            first_at DATETIME NOT NULL,
            is_return TINYINT(1) NOT NULL DEFAULT 0,
            source ENUM("direct","search","social","email","referral","internal") NOT NULL DEFAULT "direct",
            referrer_host VARCHAR(190) NULL,
            device ENUM("mobile","tablet","desktop") NOT NULL DEFAULT "desktop",
            max_scroll TINYINT UNSIGNED NOT NULL DEFAULT 0,
            active_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (post_id, visit_date, visitor_hash),
            INDEX idx_visit_date (visit_date),
            INDEX idx_visitor (post_id, visitor_hash, visit_date),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
};
