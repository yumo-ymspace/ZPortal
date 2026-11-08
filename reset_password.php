<?php
// reset_password.php
// Validates the reset token from email and allows user to set a new password.

include 'db_connect.php';
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: /index');
    exit();
}

$token      = strip_tags(trim($_GET['token'] ?? ''));
$page_state = 'invalid'; // 'form' | 'success' | 'expired' | 'invalid'
$error      = '';
$user       = null;

// Validate token format — must be 64 lowercase hex chars (bin2hex(random_bytes(32)))
$valid_format = preg_match('/^[a-f0-9]{64}$/', $token);

if ($valid_format) {
    $stmt = $conn->prepare(
        'SELECT id, name, reset_token_expires FROM students
         WHERE reset_token = ? LIMIT 1'
    );
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        $page_state = 'invalid';
    } elseif (strtotime($user['reset_token_expires']) < time()) {
        $page_state = 'expired';
        // Clear expired token
        $uid_clear = intval($user['id']);
        $stmt_c = $conn->prepare(
            'UPDATE students SET reset_token = NULL, reset_token_expires = NULL WHERE id = ? LIMIT 1'
        );
        $stmt_c->bind_param('i', $uid_clear);
        $stmt_c->execute();
        $stmt_c->close();
    } else {
        $page_state = 'form';
    }
}

// ── Handle password reset submission ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page_state === 'form') {

    // ── SECURITY: Origin check ────────────────────────────────────────────────
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST']    ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die('Security Error: Invalid Request Origin.');
    }

    // ── SECURITY: CSRF check ──────────────────────────────────────────────────
    $submitted_csrf  = $_POST['csrf_token'] ?? '';
    $session_csrf    = $_SESSION['csrf_token'] ?? '';
    if (empty($session_csrf) || !hash_equals($session_csrf, $submitted_csrf)) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        $new_password = $_POST['password']         ?? '';
        $confirm      = $_POST['confirm_password'] ?? '';
        $post_token   = strip_tags(trim($_POST['reset_token'] ?? ''));

        if (empty($new_password) || empty($confirm)) {
            $error = 'All fields are required.';
        } elseif (mb_strlen($new_password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($new_password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif (!preg_match('/^[a-f0-9]{64}$/', $post_token)) {
            $error = 'Invalid reset token. Please use the link from your email.';
        } else {
            // Re-query DB with the posted token — never trust client state alone
            $stmt_v = $conn->prepare(
                'SELECT id, reset_token_expires FROM students
                 WHERE reset_token = ? LIMIT 1'
            );
            $stmt_v->bind_param('s', $post_token);
            $stmt_v->execute();
            $fresh_user = $stmt_v->get_result()->fetch_assoc();
            $stmt_v->close();

            if (!$fresh_user) {
                $error = 'This reset link is invalid or has already been used.';
            } elseif (strtotime($fresh_user['reset_token_expires']) < time()) {
                $error = 'This reset link has expired. Please request a new one.';
                $page_state = 'expired';
            } else {
                $hashed = password_hash($new_password, PASSWORD_BCRYPT);
                $uid    = intval($fresh_user['id']);

                $stmt_r = $conn->prepare(
                    'UPDATE students SET password = ?, email_verified = 1, reset_token = NULL, reset_token_expires = NULL WHERE id = ? LIMIT 1'
                );
                $stmt_r->bind_param('si', $hashed, $uid);
                $stmt_r->execute();
                $stmt_r->close();

                $page_state = 'success';
            }
        }
    }
}

// Generate CSRF token for the form
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
session_write_close();

$safe_name = isset($user['name']) ? htmlspecialchars(strip_tags($user['name']), ENT_QUOTES, 'UTF-8') : '';
$safe_token = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <?php if ($page_state === 'success'): ?>
    <meta http-equiv="refresh" content="4;url=/login">
    <?php endif; ?>

    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #f0fdf8;
            color: #111827;
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
            display: flex;
            flex-direction: column;
        }

        /* Ambient background blobs */
        .ambient {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
            overflow: hidden;
        }
        .blob-1 {
            position: absolute;
            top: -10%; left: -8%;
            width: 55vw; height: 55vw;
            background: radial-gradient(circle, rgba(5, 150, 105, 0.07) 0%, transparent 60%);
            filter: blur(50px);
        }
        .blob-2 {
            position: absolute;
            bottom: -15%; right: -10%;
            width: 50vw; height: 50vw;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.05) 0%, transparent 60%);
            filter: blur(60px);
        }

        /* Navbar */
        .navbar {
            position: relative;
            z-index: 10;
            padding: 1.4rem 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .nav-brand {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            font-weight: 800;
            font-size: 1.15rem;
            color: #111827;
            text-decoration: none;
            letter-spacing: -0.3px;
        }
        .nav-logo {
            width: 30px; height: 30px;
            object-fit: contain;
            border-radius: 7px;
            border: 1px solid #e5e7eb;
            background: #fff;
            padding: 1px;
        }
        .nav-back {
            display: flex;
            align-items: center;
            gap: 6px;
            color: #6b7280;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            transition: color 0.15s ease;
        }
        .nav-back:hover { color: #059669; }
        .nav-back i { font-size: 0.75rem; }

        /* Page body */
        .page-body {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1.5rem 3rem;
            position: relative;
            z-index: 10;
        }

        /* Auth card */
        .auth-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05), 0 8px 30px rgba(0,0,0,0.06);
            padding: 2.25rem 2rem;
            width: 100%;
            max-width: 420px;
            animation: fadeIn 0.4s ease forwards;
        }

        .card-header { margin-bottom: 1.5rem; }
        .card-header h1 {
            font-size: 1.35rem;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.3px;
            margin-bottom: 0.25rem;
        }
        .card-header p {
            font-size: 0.86rem;
            color: #6b7280;
            line-height: 1.55;
        }

        /* Error message */
        .error-msg {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            background: rgba(239, 68, 68, 0.05);
            border: 1px solid rgba(239, 68, 68, 0.18);
            border-left: 2px solid #dc2626;
            color: #b91c1c;
            padding: 0.65rem 0.8rem;
            border-radius: 7px;
            font-size: 0.84rem;
            font-weight: 500;
            margin-bottom: 1rem;
            line-height: 1.45;
        }
        .error-msg i { margin-top: 2px; flex-shrink: 0; }

        /* Form */
        .form-group { margin-bottom: 0.85rem; }
        .form-label {
            display: block;
            font-size: 0.8rem;
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.35rem;
        }
        .form-input {
            width: 100%;
            padding: 0.58rem 0.72rem;
            border: 1px solid #d1d5db;
            border-radius: 7px;
            font-size: 0.9rem;
            font-family: inherit;
            color: #111827;
            background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
            outline: none;
        }
        .form-input:focus {
            border-color: #059669;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.09);
        }
        .form-input::placeholder { color: #9ca3af; }

        .field-hint {
            font-size: 0.76rem;
            color: #9ca3af;
            margin-top: 0.3rem;
        }

        /* Password strength indicator */
        .strength-bar {
            height: 3px;
            background: #f3f4f6;
            border-radius: 3px;
            margin-top: 6px;
            overflow: hidden;
        }
        .strength-fill {
            height: 100%;
            border-radius: 3px;
            width: 0%;
            transition: width 0.3s ease, background 0.3s ease;
        }

        /* Submit button */
        .btn-submit {
            width: 100%;
            padding: 0.65rem 1rem;
            background: #059669;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            margin-top: 0.5rem;
            transition: background 0.15s ease, transform 0.15s ease;
        }
        .btn-submit:hover { background: #047857; transform: translateY(-1px); }
        .btn-submit:active { transform: translateY(0); }

        /* State cards (success / expired / invalid) */
        .state-card { text-align: center; padding: 0.5rem 0; }
        .state-icon {
            width: 60px; height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 1.25rem;
        }
        .state-icon.green {
            background: rgba(5, 150, 105, 0.07);
            border: 1px solid rgba(5, 150, 105, 0.18);
            color: #059669;
        }
        .state-icon.red {
            background: rgba(239, 68, 68, 0.06);
            border: 1px solid rgba(239, 68, 68, 0.18);
            color: #dc2626;
        }
        .state-icon.amber {
            background: rgba(245, 158, 11, 0.07);
            border: 1px solid rgba(245, 158, 11, 0.2);
            color: #d97706;
        }
        .state-card h2 {
            font-size: 1.3rem;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.3px;
            margin-bottom: 0.6rem;
        }
        .state-card p {
            color: #6b7280;
            line-height: 1.65;
            font-size: 0.88rem;
            margin-bottom: 0.75rem;
        }

        /* Progress bar (auto-redirect) */
        .progress-wrap {
            height: 3px;
            background: #f3f4f6;
            border-radius: 3px;
            overflow: hidden;
            margin: 1rem 0;
        }
        .progress-fill {
            height: 100%;
            background: #059669;
            border-radius: 3px;
            animation: drainProgress 4s linear forwards;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 0.75rem;
            color: #6b7280;
            text-decoration: none;
            font-size: 0.84rem;
            font-weight: 600;
            transition: color 0.15s;
        }
        .back-link:hover { color: #059669; }

        .btn-link {
            display: inline-block;
            margin-top: 0.9rem;
            padding: 0.6rem 1.5rem;
            background: #059669;
            color: white;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.15s ease, transform 0.15s ease;
        }
        .btn-link:hover { background: #047857; transform: translateY(-1px); }

        /* Footer */
        .main-footer {
            position: relative;
            z-index: 10;
            padding: 1.5rem 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.8rem;
            color: #9ca3af;
            border-top: 1px solid #f1f5f9;
        }
        .footer-links { display: flex; gap: 1.5rem; }
        .footer-links a {
            color: #059669;
            text-decoration: none;
            font-weight: 600;
        }
        .footer-links a:hover { text-decoration: underline; }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes drainProgress {
            from { width: 100%; }
            to   { width: 0%; }
        }

        @media (max-width: 480px) {
            .navbar { padding: 1rem 1.25rem; }
            .auth-card { padding: 1.75rem 1.25rem; }
            .main-footer { flex-direction: column; gap: 0.75rem; text-align: center; }
        }
    </style>
    <link rel="stylesheet" href="/assets/css/auth.css">
</head>
<body>

    <div class="ambient">
        <div class="blob-1"></div>
        <div class="blob-2"></div>
    </div>

    <nav class="navbar">
        <a href="/login" class="nav-brand">
            <img src="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" alt="ZPortal Logo" class="nav-logo">
            ZPortal
        </a>
        <a href="/login" class="nav-back">
            <i class="fas fa-arrow-left"></i> Back to Login
        </a>
    </nav>

    <div class="page-body">
        <div class="auth-card">

            <?php if ($page_state === 'success'): ?>

                <!-- Password reset success -->
                <div class="state-card">
                    <div class="state-icon green"><i class="fas fa-check"></i></div>
                    <h2>Password updated!</h2>
                    <p>Your password has been reset successfully. Redirecting you to the login page&hellip;</p>
                    <div class="progress-wrap"><div class="progress-fill"></div></div>
                    <a href="/login" class="btn-link">Sign in now</a>
                </div>

            <?php elseif ($page_state === 'expired'): ?>

                <!-- Token expired -->
                <div class="state-card">
                    <div class="state-icon amber"><i class="fas fa-clock"></i></div>
                    <h2>Link expired</h2>
                    <p>This password reset link has expired. Reset links are only valid for <strong style="color:#374151;">1 hour</strong>.</p>
                    <a href="/forgot_password" class="btn-link">Request a new link</a>
                    <br>
                    <a href="/login" class="back-link"><i class="fas fa-arrow-left"></i> Back to Login</a>
                </div>

            <?php elseif ($page_state === 'invalid'): ?>

                <!-- Token invalid / already used -->
                <div class="state-card">
                    <div class="state-icon red"><i class="fas fa-times"></i></div>
                    <h2>Invalid link</h2>
                    <p>This reset link is invalid or has already been used. Please request a new one from the forgot password page.</p>
                    <a href="/forgot_password" class="btn-link">Forgot password</a>
                    <br>
                    <a href="/login" class="back-link"><i class="fas fa-arrow-left"></i> Back to Login</a>
                </div>

            <?php else: ?>

                <!-- Password reset form -->
                <div class="card-header">
                    <h1>Set a new password<?php echo $safe_name ? ", {$safe_name}" : ''; ?></h1>
                    <p>Choose a strong password for your ZPortal account.</p>
                </div>

                <?php if ($error): ?>
                    <div class="error-msg">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?php echo htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="/reset_password?token=<?php echo $safe_token; ?>" autocomplete="off">
                    <input type="hidden" name="csrf_token"  value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="reset_token" value="<?php echo $safe_token; ?>">

                    <div class="form-group">
                        <label class="form-label" for="password">New password</label>
                        <input class="form-input" type="password" id="password" name="password"
                               placeholder="Min. 8 characters"
                               required autocomplete="new-password" minlength="8"
                               oninput="updateStrength(this.value)">
                        <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
                        <p class="field-hint" id="strength-label">At least 8 characters.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm new password</label>
                        <input class="form-input" type="password" id="confirm_password" name="confirm_password"
                               placeholder="Re-enter your password"
                               required autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn-submit">Update password</button>
                </form>

            <?php endif; ?>

        </div>
    </div>

    <footer class="main-footer">
        <div>&copy; 2026 ZPortal &nbsp;&middot;&nbsp; Unofficial Student Utility App</div>
        <div class="footer-links">
            <a href="/privacy_policy">Privacy Policy</a>
            <a href="/terms_of_service">Terms of Service</a>
        </div>
    </footer>

    <script>
    function updateStrength(val) {
        const fill  = document.getElementById('strength-fill');
        const label = document.getElementById('strength-label');
        if (!fill) return;
        const len = val.length;
        let score = 0;
        if (len >= 8)  score++;
        if (len >= 12) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;
        const levels = [
            { pct: '20%', color: '#ef4444', text: 'Very weak' },
            { pct: '40%', color: '#f97316', text: 'Weak' },
            { pct: '60%', color: '#eab308', text: 'Fair' },
            { pct: '80%', color: '#22c55e', text: 'Strong' },
            { pct: '100%', color: '#059669', text: 'Very strong' },
        ];
        const lvl = levels[Math.min(score, 4)];
        fill.style.width    = lvl.pct;
        fill.style.background = lvl.color;
        label.textContent   = len === 0 ? 'At least 8 characters.' : lvl.text;
        label.style.color   = len === 0 ? '#9ca3af' : lvl.color;
    }
    </script>

</body>
</html>
