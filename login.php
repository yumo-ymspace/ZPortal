<?php
include 'db_connect.php';
session_start();

// If already logged in, skip to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: /index");
    exit();
}

// Generate CSRF token for email login form
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Unlock session immediately — no heavy queries on this page
session_write_close();

// Map auth_error codes to user-friendly messages
$auth_errors = [
    '1' => 'Incorrect email or password. Please try again.',
    '2' => 'Please verify your email before logging in. Check your inbox for the verification link.',
    '3' => 'This account uses Google Sign-In. Please use the "Continue with Google" button above.',
    '4' => 'Security token expired. Please try again.',
];
$auth_error_msg = '';
if (isset($_GET['auth_error']) && array_key_exists($_GET['auth_error'], $auth_errors)) {
    $auth_error_msg = $auth_errors[$_GET['auth_error']];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <!-- Google Identity Library -->
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <!-- FontAwesome Icons -->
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

        /* Ambient background blobs — very subtle */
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
            background: radial-gradient(circle, rgba(5, 150, 105, 0.10) 0%, transparent 60%);
            filter: blur(50px);
        }
        .blob-2 {
            position: absolute;
            bottom: -15%; right: -10%;
            width: 50vw; height: 50vw;
            background: radial-gradient(circle, rgba(14, 165, 233, 0.06) 0%, transparent 60%);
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
        .nav-badge {
            display: flex;
            align-items: center;
            gap: 6px;
            background: rgba(5, 150, 105, 0.07);
            border: 1px solid rgba(5, 150, 105, 0.15);
            color: #059669;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.3px;
        }
        .pulse-dot {
            width: 5px; height: 5px; border-radius: 50%;
            background: #059669;
            animation: pulse 2s infinite;
        }

        /* Hero layout */
        .hero {
            flex: 1;
            display: flex;
            align-items: center;
            padding: 3rem 5% 4rem;
            position: relative;
            z-index: 10;
        }
        .hero-inner {
            display: flex;
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            gap: 4rem;
            align-items: center;
            justify-content: space-between;
        }

        /* Left: Hero copy */
        .hero-copy {
            flex: 1.3;
            min-width: 0;
        }
        .hero-copy h1 {
            font-size: 3rem;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -1px;
            color: #111827;
            margin-bottom: 1rem;
        }
        .hero-copy h1 span {
            background: linear-gradient(135deg, #059669, #047857);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .hero-copy p {
            font-size: 1.05rem;
            color: #6b7280;
            line-height: 1.7;
            font-weight: 450;
            max-width: 420px;
            margin-bottom: 2rem;
        }
        .hero-stats {
            display: flex;
            gap: 2rem;
        }
        .stat {
            display: flex;
            flex-direction: column;
        }
        .stat-num {
            font-size: 1.5rem;
            font-weight: 800;
            color: #111827;
            letter-spacing: -0.5px;
        }
        .stat-label {
            font-size: 0.78rem;
            color: #9ca3af;
            font-weight: 500;
            margin-top: 2px;
        }

        /* Right: Auth card */
        .auth-wrapper {
            flex: 0 0 380px;
        }
        .auth-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05), 0 8px 30px rgba(0,0,0,0.06);
            padding: 2.25rem 2rem;
        }

        .auth-card-header {
            margin-bottom: 1.5rem;
        }
        .auth-card-header h2 {
            font-size: 1.35rem;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.3px;
            margin-bottom: 0.25rem;
        }
        .auth-card-header p {
            font-size: 0.86rem;
            color: #6b7280;
        }

        /* Google button wrapper — keeps GSI button centered and clean */
        .google-btn-wrapper {
            width: 100%;
            display: flex;
            justify-content: center;
            padding: 0.2rem 0;
            margin-bottom: 0.25rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #ffffff;
            overflow: hidden;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .google-btn-wrapper:hover {
            border-color: #9ca3af;
            background: #f9fafb;
        }

        /* Divider */
        .divider {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin: 1.1rem 0;
            color: #9ca3af;
            font-size: 0.78rem;
            font-weight: 500;
        }
        .divider::before, .divider::after {
            content: ''; flex: 1; height: 1px; background: #f3f4f6;
        }

        /* Auth error */
        .auth-error-msg {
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
            margin-bottom: 0.9rem;
            line-height: 1.45;
        }
        .auth-error-msg i { margin-top: 2px; flex-shrink: 0; }

        /* Form */
        .form-group { margin-bottom: 0.8rem; }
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

        .form-row {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 0.9rem;
        }
        .forgot-link {
            font-size: 0.8rem;
            color: #059669;
            text-decoration: none;
            font-weight: 500;
        }
        .forgot-link:hover { text-decoration: underline; }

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
            transition: background 0.15s ease, transform 0.15s ease;
        }
        .btn-submit:hover {
            background: #047857;
            transform: translateY(-1px);
        }
        .btn-submit:active { transform: translateY(0); }

        .register-line {
            text-align: center;
            margin-top: 1.1rem;
            font-size: 0.82rem;
            color: #6b7280;
        }
        .register-line a {
            color: #059669;
            font-weight: 600;
            text-decoration: none;
        }
        .register-line a:hover { text-decoration: underline; }

        .auth-note {
            text-align: center;
            margin-top: 0.85rem;
            font-size: 0.76rem;
            color: #9ca3af;
            line-height: 1.5;
        }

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
        .footer-links {
            display: flex;
            gap: 1.5rem;
        }
        .footer-links a {
            color: #059669;
            text-decoration: none;
            font-weight: 600;
        }
        .footer-links a:hover { text-decoration: underline; }

        /* Animations */
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(0.85); }
        }

        /* Responsive */
        @media (max-width: 900px) {
            .hero-inner { flex-direction: column; gap: 2.5rem; }
            .hero-copy { text-align: center; }
            .hero-copy h1 { font-size: 2.4rem; }
            .hero-copy p { max-width: 100%; margin: 0 auto 2rem; }
            .hero-stats { justify-content: center; }
            .auth-wrapper { flex: none; width: 100%; max-width: 420px; }
        }
        @media (max-width: 480px) {
            .navbar { padding: 1rem 1.25rem; }
            .nav-badge { display: none; }
            .hero { padding: 2rem 1.25rem 3rem; }
            .hero-copy h1 { font-size: 2rem; }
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
        <a href="/index" class="nav-brand">
            <img src="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" alt="ZPortal Logo" class="nav-logo">
            ZPortal
        </a>
        <div class="nav-badge">
            <span class="pulse-dot"></span>
            Platform v2.0
        </div>
    </nav>

    <div class="hero">
        <div class="hero-inner">

            <!-- Left: Hero copy -->
            <div class="hero-copy">
                <h1>Elevate your<br><span>Academic Journey.</span></h1>
                <p>The definitive smart dashboard for Zhonghua Secondary. Timetables, Google Classroom, CCA schedules — beautifully unified.</p>
                <div class="hero-stats">
                    <div class="stat">
                        <span class="stat-num">4+</span>
                        <span class="stat-label">Integrated tools</span>
                    </div>
                    <div class="stat">
                        <span class="stat-num">100%</span>
                        <span class="stat-label">Secure login</span>
                    </div>
                    <div class="stat">
                        <span class="stat-num">2026</span>
                        <span class="stat-label">Calendar synced</span>
                    </div>
                </div>
            </div>

            <!-- Right: Auth card -->
            <div class="auth-wrapper">
                <div class="auth-card">

                    <div class="auth-card-header">
                        <h2>Welcome back</h2>
                        <p>Sign in to your student portal</p>
                    </div>

                    <!-- Google Sign-In -->
                    <div class="google-btn-wrapper">
                        <div id="g_id_onload"
                             data-client_id="<?php echo htmlspecialchars($GOOGLE_CLIENT_ID, ENT_QUOTES, 'UTF-8'); ?>"
                             data-context="signin"
                             data-ux_mode="redirect"
                             data-login_uri="<?php echo htmlspecialchars($BASE_URL, ENT_QUOTES, 'UTF-8'); ?>/auth_google.php"
                             data-auto_prompt="false">
                        </div>
                        <div class="g_id_signin"
                             data-type="standard"
                             data-shape="rectangular"
                             data-theme="outline"
                             data-text="continue_with"
                             data-size="large"
                             data-logo_alignment="left"
                             data-width="336">
                        </div>
                    </div>

                    <div class="divider">or continue with email</div>

                    <!-- Email/Password Form -->
                    <form method="POST" action="/auth_email" autocomplete="on">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                        <?php if ($auth_error_msg): ?>
                            <div class="auth-error-msg">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo htmlspecialchars(strip_tags($auth_error_msg), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label class="form-label" for="email">Email address</label>
                            <input class="form-input" type="email" id="email" name="email"
                                   placeholder="you@students.edu.sg"
                                   required autocomplete="email"
                                   value="<?php echo isset($_GET['email']) ? htmlspecialchars(strip_tags($_GET['email']), ENT_QUOTES, 'UTF-8') : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="password">Password</label>
                            <input class="form-input" type="password" id="password" name="password"
                                   placeholder="••••••••"
                                   required autocomplete="current-password">
                        </div>

                        <div class="form-row">
                            <a href="/forgot_password" class="forgot-link">Forgot password?</a>
                        </div>

                        <button type="submit" class="btn-submit">Sign in</button>
                    </form>

                    <p class="register-line">
                        No account yet? <a href="/register">Register</a>
                    </p>

                    <p class="auth-note">Use your official <strong>@students.edu.sg</strong> Google account or a registered email.</p>
                </div>
            </div>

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
