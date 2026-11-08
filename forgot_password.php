<?php
// forgot_password.php
// User enters their email; receives a password reset link if the account exists.

include 'db_connect.php';
require_once __DIR__ . '/mail_helper.php';
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: /index');
    exit();
}

$error   = '';
$success = false; // always show success to prevent email enumeration

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ── SECURITY: Origin check ────────────────────────────────────────────────
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST']    ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die('Security Error: Invalid Request Origin.');
    }

    // ── SECURITY: CSRF check ──────────────────────────────────────────────────
    $submitted_token = $_POST['csrf_token'] ?? '';
    $session_token   = $_SESSION['csrf_token'] ?? '';
    if (empty($session_token) || !hash_equals($session_token, $submitted_token)) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Look up account by email (allow both Google-linked and email/password accounts)
            $stmt = $conn->prepare(
                'SELECT id, name FROM students WHERE email = ? LIMIT 1'
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            // Send reset link if account exists (allows establishing or resetting password)
            if ($user) {
                $token   = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                $uid     = intval($user['id']);

                $stmt_u = $conn->prepare(
                    'UPDATE students SET reset_token = ?, reset_token_expires = ? WHERE id = ? LIMIT 1'
                );
                $stmt_u->bind_param('ssi', $token, $expires, $uid);
                $stmt_u->execute();
                $stmt_u->close();

                $recipient_name = !empty($user['name']) ? $user['name'] : 'Student';
                if (! _send_reset_email($email, $recipient_name, $token)) {
                    error_log('forgot_password: reset email failed to ' . $email);
                }
            }
            // Always set success — prevents email enumeration
            $success = true;
        }
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
session_write_close();

function _send_reset_email(string $email, string $name, string $token): bool
{
    $reset_url = 'https://zportal.zhonghuasec.school/reset_password?token=' . urlencode($token);
    $safe_name = htmlspecialchars(strip_tags($name), ENT_QUOTES, 'UTF-8');
    $subject   = 'Reset your ZPortal password';
    $text = "Hi {$safe_name},\n\n"
          . "We received a request to reset your ZPortal password.\n\n"
          . "Click the link below to choose a new password:\n"
          . "{$reset_url}\n\n"
          . "This link expires in 1 hour.\n"
          . "If you did not request a password reset, you can safely ignore this email — your account is unchanged.";
    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f8fafc;font-family:'Segoe UI',Arial,sans-serif;-webkit-font-smoothing:antialiased;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;padding:40px 20px;">
    <tr><td align="center">
      <table width="100%" style="max-width:520px;background:#ffffff;border-radius:16px;border:1px solid #e5e7eb;box-shadow:0 8px 30px rgba(0,0,0,0.07);overflow:hidden;" cellpadding="0" cellspacing="0">
        <tr>
          <td style="background:linear-gradient(135deg,#059669 0%,#047857 100%);padding:36px 40px;text-align:center;">
            <div style="font-size:26px;font-weight:800;color:#ffffff;letter-spacing:-0.5px;">ZPortal</div>
            <div style="color:rgba(255,255,255,0.7);margin-top:6px;font-size:12px;font-weight:500;letter-spacing:0.8px;">ZHONGHUA SECONDARY SCHOOL</div>
          </td>
        </tr>
        <tr>
          <td style="padding:40px 40px 28px;">
            <h2 style="margin:0 0 12px;color:#111827;font-size:20px;font-weight:700;letter-spacing:-0.3px;">Reset your password, {$safe_name}</h2>
            <p style="color:#6b7280;line-height:1.65;margin:0 0 28px;font-size:14px;">We received a request to reset the password for your ZPortal account. Click the button below to choose a new password. This link expires in <strong style="color:#374151;">1 hour</strong>.</p>
            <div style="text-align:center;margin:0 0 28px;">
              <a href="{$reset_url}" style="display:inline-block;background:#059669;color:#ffffff;text-decoration:none;padding:13px 36px;border-radius:8px;font-weight:600;font-size:15px;">Reset My Password &rarr;</a>
            </div>
            <div style="background:#f9fafb;border-radius:8px;padding:14px 18px;border:1px solid #f3f4f6;">
              <p style="color:#9ca3af;font-size:12px;line-height:1.6;margin:0;">
                <strong style="color:#6b7280;">Link not working?</strong> Copy and paste this URL into your browser:<br>
                <span style="color:#059669;word-break:break-all;font-size:11px;">{$reset_url}</span>
              </p>
            </div>
          </td>
        </tr>
        <tr>
          <td style="border-top:1px solid #f3f4f6;padding:18px 40px;text-align:center;">
            <p style="color:#d1d5db;font-size:12px;margin:0;line-height:1.5;">
              If you didn't request a password reset, you can safely ignore this email &mdash; your account is unchanged.<br><br>
              &copy; 2026 ZPortal &mdash; Unofficial Student Utility App
            </p>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
    return zportal_smtp_send($email, $subject, $text, $html);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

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
            width: 30px;
            height: 30px;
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
            line-height: 1.5;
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

        .login-line {
            text-align: center;
            margin-top: 1.1rem;
            font-size: 0.82rem;
            color: #6b7280;
        }
        .login-line a {
            color: #059669;
            font-weight: 600;
            text-decoration: none;
        }
        .login-line a:hover { text-decoration: underline; }

        /* Success state */
        .success-state { text-align: center; padding: 0.5rem 0; }
        .success-icon {
            width: 60px; height: 60px;
            border-radius: 50%;
            background: rgba(5, 150, 105, 0.07);
            border: 1px solid rgba(5, 150, 105, 0.18);
            color: #059669;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 1.25rem;
        }
        .success-state h2 {
            font-size: 1.3rem;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.3px;
            margin-bottom: 0.6rem;
        }
        .success-state p {
            color: #6b7280;
            line-height: 1.65;
            font-size: 0.88rem;
            margin-bottom: 0.75rem;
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

            <?php if ($success): ?>

                <!-- Sent state — always shown, prevents email enumeration -->
                <div class="success-state">
                    <div class="success-icon"><i class="fas fa-paper-plane"></i></div>
                    <h2>Check your inbox</h2>
                    <p>If that email is registered with a ZPortal account, we've sent a password reset link. It expires in <strong style="color:#374151;">1 hour</strong>.</p>
                    <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 8px; padding: 12px 16px; margin: 16px 0; text-align: left;">
                        <p style="font-size: 0.82rem; color: #92400e; margin: 0; line-height: 1.5;">
                            <i class="fas fa-info-circle" style="margin-right: 4px;"></i>
                            <strong>Using a @students.edu.sg email?</strong> School filters often route automated emails to your <strong>Junk / Spam</strong> folder. Please check your Spam folder if you do not see the email in your Inbox.
                        </p>
                    </div>
                    <p style="font-size:0.8rem;color:#9ca3af;">Didn't receive it? Check your spam folder, or make sure you used the correct email address.</p>
                    <a href="/login" class="back-link"><i class="fas fa-arrow-left"></i> Back to Login</a>
                </div>

            <?php else: ?>

                <!-- Request form -->
                <div class="card-header">
                    <h1>Forgot your password?</h1>
                    <p>Enter your account email and we'll send you a link to reset your password.</p>
                </div>

                <?php if ($error): ?>
                    <div class="error-msg">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?php echo htmlspecialchars(strip_tags($error), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="form-group">
                        <label class="form-label" for="email">Email address</label>
                        <input class="form-input" type="email" id="email" name="email"
                               placeholder="you@students.edu.sg"
                               value="<?php echo htmlspecialchars(strip_tags($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                               required autocomplete="email">
                        <p class="field-hint">Enter the email address linked to your ZPortal account.</p>
                    </div>

                    <button type="submit" class="btn-submit">Send reset link</button>
                </form>

                <p class="login-line">Remembered it? <a href="/login">Sign in</a></p>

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

</body>
</html>
