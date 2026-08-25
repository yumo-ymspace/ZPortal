<?php
// auth_google.php
// ============================================================================
// ZPortal Google OAuth 2.0 — Authorization Code Flow
// ============================================================================

session_start();
include 'db_connect.php';

$REDIRECT_URI = $BASE_URL . '/auth_google';

// ============================================================================
//  STEP 0 — Already logged in
// ============================================================================
if (isset($_SESSION['user_id'])) {
    header('Location: /index');
    exit();
}

// ============================================================================
//  STEP 1 — No code, no credential → build auth URL and redirect to Google
// ============================================================================
if (!isset($_GET['code']) && !isset($_POST['credential'])) {

    $state = bin2hex(random_bytes(24));
    $_SESSION['oauth_state']      = $state;
    $_SESSION['oauth_state_time'] = time();

    $auth_url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id'              => $GOOGLE_CLIENT_ID,
        'redirect_uri'           => $REDIRECT_URI,
        'response_type'          => 'code',
        'scope'                  => 'openid email profile',
        'state'                  => $state,
        'access_type'            => 'online',
        'prompt'                 => 'select_account',
        'include_granted_scopes' => 'true',
    ]);

    header('Location: ' . $auth_url);
    exit();
}

// ============================================================================
//  STEP 2 — Google redirected back with authorization code
// ============================================================================
if (isset($_GET['code'])) {

    // ── SECURITY: Verify state token (CSRF guard) ────────────────────────────
    $received_state = $_GET['state'] ?? '';
    $stored_state   = $_SESSION['oauth_state'] ?? '';
    $state_age      = time() - (int)($_SESSION['oauth_state_time'] ?? 0);

    // Single-use — clear immediately
    unset($_SESSION['oauth_state'], $_SESSION['oauth_state_time']);

    if (
        empty($stored_state)   ||
        empty($received_state) ||
        !hash_equals($stored_state, $received_state) ||
        $state_age > 600
    ) {
        _google_error('Security check failed. Please try signing in again.');
    }

    // ── Check for Google-side errors ─────────────────────────────────────────
    if (isset($_GET['error'])) {
        $err = htmlspecialchars(strip_tags($_GET['error']), ENT_QUOTES, 'UTF-8');
        _google_error("Google returned an error: {$err}. Please try again.");
    }

    // ── Exchange auth code for tokens ────────────────────────────────────────
    $token_response = _http_post('https://oauth2.googleapis.com/token', [
        'code'          => $_GET['code'],
        'client_id'     => $GOOGLE_CLIENT_ID,
        'client_secret' => $GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => $REDIRECT_URI,
        'grant_type'    => 'authorization_code',
    ]);

    if (!$token_response) {
        _google_error('Could not reach the Google token server. Please try again.');
    }

    $token_data = json_decode($token_response, true);

    if (!isset($token_data['id_token'])) {
        error_log('[ZPortal Google OAuth] Token exchange failed: ' . $token_response);
        _google_error('Google did not return a valid token. Please try again.');
    }

    // ── Verify id_token via Google's tokeninfo endpoint ──────────────────────
    $verify_url  = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($token_data['id_token']);
    $verify_json = _http_get($verify_url);
    $payload     = $verify_json ? json_decode($verify_json, true) : null;

    if (!$payload || !isset($payload['email'])) {
        _google_error('Could not verify your Google identity. Please try again.');
    }

    // ── SECURITY: Verify audience — token must be issued FOR this app ─────────
    if (!isset($payload['aud']) || $payload['aud'] !== $GOOGLE_CLIENT_ID) {
        error_log('[ZPortal Google OAuth] Audience mismatch. aud=' . ($payload['aud'] ?? 'null'));
        _google_error('Token audience mismatch. Please try again.');
    }

    // ── SECURITY: Require Google-verified email ───────────────────────────────
    if (empty($payload['email_verified']) || $payload['email_verified'] !== 'true') {
        _google_error('Your Google account email is not verified. Please verify it with Google first.');
    }

    // ── Sanitize extracted fields ─────────────────────────────────────────────
    $email     = filter_var($payload['email'],    FILTER_SANITIZE_EMAIL);
    $name      = mb_substr(strip_tags($payload['name']    ?? 'Student'), 0, 255);
    $google_id = strip_tags($payload['sub']       ?? '');
    $picture   = filter_var($payload['picture']   ?? '', FILTER_SANITIZE_URL);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        _google_error('The email address returned by Google is invalid.');
    }

    _process_google_user($conn, $email, $name, $google_id, $picture);
}

// ============================================================================
//  STEP 3 — Legacy: POST credential (GSI redirect mode — login.php sends this)
// ============================================================================
if (isset($_POST['credential'])) {

    $id_token = $_POST['credential'];

    // Verify via Google's tokeninfo endpoint (with SSL + timeout)
    $verify_url  = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($id_token);
    $verify_json = _http_get($verify_url);
    $payload     = $verify_json ? json_decode($verify_json, true) : null;

    if (!$payload || !isset($payload['email'])) {
        _google_error('Invalid Google token. Please try signing in again.');
    }

    // ── SECURITY: Audience check ──────────────────────────────────────────────
    if (!isset($payload['aud']) || $payload['aud'] !== $GOOGLE_CLIENT_ID) {
        error_log('[ZPortal Google OAuth] POST credential audience mismatch. aud=' . ($payload['aud'] ?? 'null'));
        _google_error('Token audience mismatch. Please try again.');
    }

    // ── SECURITY: Email verified ──────────────────────────────────────────────
    if (empty($payload['email_verified']) || $payload['email_verified'] !== 'true') {
        _google_error('Your Google account email is not verified. Please verify it with Google first.');
    }

    $email     = filter_var($payload['email'],    FILTER_SANITIZE_EMAIL);
    $name      = mb_substr(strip_tags($payload['name']    ?? 'Student'), 0, 255);
    $google_id = strip_tags($payload['sub']       ?? '');
    $picture   = filter_var($payload['picture']   ?? '', FILTER_SANITIZE_URL);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        _google_error('The email address returned by Google is invalid.');
    }

    _process_google_user($conn, $email, $name, $google_id, $picture);
}

// Fallback — no recognized input
header('Location: /login');
exit();

// ============================================================================
//  SHARED HELPER: _process_google_user
// ============================================================================
function _process_google_user(
    mysqli $conn,
    string $email,
    string $name,
    string $google_id,
    string $picture
): void {
    $stmt = $conn->prepare('SELECT id, class_name, cca_name FROM students WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();

        // Back-fill google_id / avatar if missing; mark email as verified via Google
        $stmt_upd = $conn->prepare(
            'UPDATE students
             SET google_id      = COALESCE(NULLIF(google_id, \'\'), ?),
                 avatar_url     = COALESCE(NULLIF(avatar_url, \'\'), ?),
                 email_verified = 1
             WHERE id = ?
             LIMIT 1'
        );
        $uid = intval($user['id']);
        $stmt_upd->bind_param('ssi', $google_id, $picture, $uid);
        $stmt_upd->execute();
        $stmt_upd->close();

        session_regenerate_id(true);
        $_SESSION['user_id'] = intval($user['id']);
        session_write_close();

        $redirect = (empty($user['class_name']) || empty($user['cca_name']))
            ? '/onboarding'
            : '/index';

    } else {
        // New user — Google-verified email, so email_verified = 1
        $stmt_ins = $conn->prepare(
            'INSERT INTO students (name, email, google_id, avatar_url, email_verified) VALUES (?, ?, ?, ?, 1)'
        );
        $stmt_ins->bind_param('ssss', $name, $email, $google_id, $picture);
        $stmt_ins->execute();
        $new_id = $conn->insert_id;
        $stmt_ins->close();

        session_regenerate_id(true);
        $_SESSION['user_id'] = intval($new_id);
        session_write_close();

        $redirect = '/onboarding';
    }

    header('Location: ' . $redirect);
    exit();
}

// ============================================================================
//  HELPER: HTTP POST via cURL (SSL verified, 10s timeout)
// ============================================================================
function _http_post(string $url, array $params): string|false
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    ]);
    $result = curl_exec($ch);
    curl_close($ch);
    return $result;
}

// ============================================================================
//  HELPER: HTTP GET via cURL (SSL verified, 10s timeout)
// ============================================================================
function _http_get(string $url): string|false
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $result = curl_exec($ch);
    curl_close($ch);
    return $result;
}

// ============================================================================
//  HELPER: Error page (HTTP 400, escaped HTML)
// ============================================================================
function _google_error(string $message): void
{
    $safe_msg = htmlspecialchars(strip_tags($message), ENT_QUOTES, 'UTF-8');
    http_response_code(400);
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Sign-In Failed - ZPortal</title>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 1rem; box-sizing: border-box; }
            .card { background: white; border-radius: 1rem; padding: 2.5rem; max-width: 420px; width: 100%; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; }
            .icon { font-size: 3rem; margin-bottom: 1rem; }
            h1 { color: #1e293b; font-size: 1.5rem; margin: 0 0 0.75rem; }
            p { color: #64748b; line-height: 1.6; margin: 0 0 1.5rem; }
            a { display: inline-block; background: #006a4e; color: white; padding: 0.75rem 1.5rem; border-radius: 50px; text-decoration: none; font-weight: 700; transition: background 0.2s; }
            a:hover { background: #004d38; }
        </style>
    </head>
    <body>
        <div class="card">
            <div class="icon">⚠️</div>
            <h1>Google Sign-In Failed</h1>
            <p>{$safe_msg}</p>
            <a href="/login">← Back to Login</a>
        </div>
    </body>
    </html>
    HTML;
    exit();
}
?>
