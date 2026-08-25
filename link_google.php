<?php
// link_google.php
// Receives a GSI credential POST from account_settings, links Google to the current session.

session_start();
include 'db_connect.php';

// Must be logged in to link an account
if (!isset($_SESSION['user_id'])) {
    header('Location: /login');
    exit();
}

$uid = intval($_SESSION['user_id']);

// GSI posts a credential via POST. Only accept POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['credential'])) {
    header('Location: /account_settings');
    exit();
}

// ── SECURITY: Origin check ────────────────────────────────────────────────────
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$host    = $_SERVER['HTTP_HOST']    ?? '';
if (empty($referer) || strpos($referer, $host) === false) {
    header('Location: /account_settings?link_error=' . urlencode('Invalid request origin.'));
    exit();
}

$id_token = $_POST['credential'];

// ── Verify the credential via Google tokeninfo ────────────────────────────────
$ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($id_token));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);
$verify_json = curl_exec($ch);
curl_close($ch);

$payload = $verify_json ? json_decode($verify_json, true) : null;

if (!$payload || !isset($payload['email'])) {
    header('Location: /account_settings?link_error=' . urlencode('Could not verify Google identity. Please try again.'));
    exit();
}

// ── Audience check ────────────────────────────────────────────────────────────
if (!isset($payload['aud']) || $payload['aud'] !== $GOOGLE_CLIENT_ID) {
    header('Location: /account_settings?link_error=' . urlencode('Token audience mismatch. Please try again.'));
    exit();
}

// ── Email must be verified by Google ─────────────────────────────────────────
if (empty($payload['email_verified']) || $payload['email_verified'] !== 'true') {
    header('Location: /account_settings?link_error=' . urlencode('Your Google account email is not verified.'));
    exit();
}

$g_email     = filter_var($payload['email'],  FILTER_SANITIZE_EMAIL);
$google_id   = strip_tags($payload['sub']     ?? '');
$picture     = filter_var($payload['picture'] ?? '', FILTER_SANITIZE_URL);

// ── Check Google ID not already linked to a DIFFERENT account ─────────────────
$stmt = $conn->prepare('SELECT id FROM students WHERE google_id = ? AND id != ? LIMIT 1');
$stmt->bind_param('si', $google_id, $uid);
$stmt->execute();
$conflict = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($conflict) {
    header('Location: /account_settings?link_error=' . urlencode('This Google account is already linked to a different ZPortal account.'));
    exit();
}

// ── Check the Google email isn't used by a different account ──────────────────
$stmt = $conn->prepare('SELECT id FROM students WHERE email = ? AND id != ? LIMIT 1');
$stmt->bind_param('si', $g_email, $uid);
$stmt->execute();
$email_conflict = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($email_conflict) {
    header('Location: /account_settings?link_error=' . urlencode('The email on this Google account is already registered to another ZPortal account.'));
    exit();
}

// ── Link: update google_id and back-fill avatar if currently empty ────────────
$stmt = $conn->prepare(
    'UPDATE students
     SET google_id  = ?,
         avatar_url = CASE WHEN (avatar_url IS NULL OR avatar_url = \'\') THEN ? ELSE avatar_url END,
         email_verified = 1
     WHERE id = ? LIMIT 1'
);
$stmt->bind_param('ssi', $google_id, $picture, $uid);
$stmt->execute();
$stmt->close();

session_write_close();
header('Location: /account_settings?linked=1');
exit();
?>
