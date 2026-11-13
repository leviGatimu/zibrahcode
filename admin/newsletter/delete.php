<?php
require_once __DIR__ . '/../includes/admin-auth-check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfVerify()) {
    redirectTo('/admin/newsletter/index.php');
}

// Hard delete, not "unsubscribed": this is for junk rows (bot sign-ups, typos).
// A real reader who wants out uses the unsubscribe link, which keeps the record.
$id = (int) ($_POST['id'] ?? 0);
$stmt = getDb()->prepare('DELETE FROM newsletter_subscribers WHERE id = ?');
$stmt->execute([$id]);

flashSet($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Subscriber removed.' : 'That subscriber no longer exists.');
redirectTo('/admin/newsletter/index.php');
