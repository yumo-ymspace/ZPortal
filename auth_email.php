<?php
// auth_email.php
// POST-only handler for email/password authentication.

include 'db_connect.php';
session_start();

// Already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: /index');
    exit();
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /login');
    exit();
}

// ── SECURITY: Origin check ────────────────────────────────────────────────────
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$host    = $_SERVER['HTTP_HOST']    ?? '';
if (empty($referer) || strpos($referer, $host) === false) {
    http_response_code(403);
    die('Security Error: Invalid Request Origin.');
}

// ── SECURITY: CSRF token validation ──────────────────────────────────────────
$submitted_token = $_POST['csrf_token'] ?? '';
$session_token   = $_SESSION['csrf_token'] ?? '';
if (empty($session_token) || !hash_equals($session_token, $submitted_token)) {
    header('Location: /login?auth_error=4');
    exit();
}

$email    = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
$password = $_POST['password'] ?? '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || empty($password)) {
    header('Location: /login?auth_error=1');
    exit();
}

// ── Look up the account ───────────────────────────────────────────────────────
$stmt = $conn->prepare(
    'SELECT id, password, email_verified, google_id, class_name, cca_name
     FROM students WHERE email = ? LIMIT 1'
);
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();
$user   = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    // No account found — don't reveal whether email exists
    header('Location: /login?auth_error=1');
    exit();
}

// Google-only account — no password set
if (empty($user['password'])) {
    header('Location: /login?auth_error=3');
    exit();
}

// Email not yet verified
if (!intval($user['email_verified'])) {
    header('Location: /login?auth_error=2');
    exit();
}

// Wrong password
if (!password_verify($password, $user['password'])) {
    header('Location: /login?auth_error=1');
    exit();
}

// ── Auth success — create session ─────────────────────────────────────────────
session_regenerate_id(true);
$_SESSION['user_id'] = intval($user['id']);
session_write_close();

$redirect = (empty($user['class_name']) || empty($user['cca_name']))
    ? '/onboarding'
    : '/index';

header('Location: ' . $redirect);
exit();
?>
