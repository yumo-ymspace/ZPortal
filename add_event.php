<?php
session_start();
include 'db_connect.php';

// Security: Must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: /login");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Security: Strict origin check (CSRF guard)
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die("Security Error: Invalid Request Origin. Action Blocked.");
    }

    $uid = intval($_SESSION['user_id']);

    // Validate event date: must be YYYY-MM-DD and a real calendar date
    $raw_date   = trim($_POST['event_date'] ?? '');
    $event_date = null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_date) && strtotime($raw_date) !== false) {
        $event_date = $raw_date;
    }

    // Sanitize title via strip_tags + length cap
    $event_title = mb_substr(trim(strip_tags($_POST['event_title'] ?? '')), 0, 150);

    // Strict hex color validation — prevents CSS injection
    $raw_color   = $_POST['event_color'] ?? '#059669';
    $event_color = preg_match('/^#[a-fA-F0-9]{6}$/', $raw_color) ? $raw_color : '#059669';

    if (!empty($event_date) && !empty($event_title)) {
        $stmt = $conn->prepare("INSERT INTO calendar_events (user_id, event_date, event_title, event_color) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $uid, $event_date, $event_title, $event_color);
        $stmt->execute();
    }
}

header("Location: /calendar");
exit();
?>
