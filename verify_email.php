<?php
// verify_email.php
// Handles email verification token click-through from registration email.

include 'db_connect.php';
session_start();

// Already logged in — go to dashboard
if (isset($_SESSION['user_id'])) {
    header('Location: /index');
    exit();
}

$token = strip_tags(trim($_GET['token'] ?? ''));
$page_state = 'invalid'; // 'success' | 'expired' | 'invalid' | 'already_verified'

if (!empty($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {

    $stmt = $conn->prepare(
        'SELECT id, name, verification_expires, email_verified, class_name, cca_name
         FROM students WHERE verification_token = ? LIMIT 1'
    );
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $user   = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
        $page_state = 'invalid';
    } elseif (intval($user['email_verified']) === 1) {
        $page_state = 'already_verified';
    } elseif (strtotime($user['verification_expires']) < time()) {
        $page_state = 'expired';
        // Clear expired token
        $stmt_c = $conn->prepare('UPDATE students SET verification_token = NULL, verification_expires = NULL WHERE id = ? LIMIT 1');
        $stmt_c->bind_param('i', $user['id']);
        $stmt_c->execute();
        $stmt_c->close();
    } else {
        // ── Valid token — activate account ────────────────────────────────────
        $uid = intval($user['id']);
        $default_avatar = '/assets/avatars/default_' . (($uid % 6) + 1) . '.svg';
        $stmt_v = $conn->prepare(
            'UPDATE students
             SET email_verified = 1, verification_token = NULL, verification_expires = NULL,
                 avatar_url = CASE WHEN (avatar_url IS NULL OR avatar_url = \'\') THEN ? ELSE avatar_url END
             WHERE id = ? LIMIT 1'
        );
        $stmt_v->bind_param('si', $default_avatar, $uid);
        $stmt_v->execute();
        $stmt_v->close();

        session_regenerate_id(true);
        $_SESSION['user_id'] = $uid;
        session_write_close();

        $page_state = 'success';
        $redirect_url = (empty($user['class_name']) || empty($user['cca_name'])) ? '/onboarding' : '/index';
    }
}

$safe_name = isset($user['name']) ? htmlspecialchars(strip_tags($user['name']), ENT_QUOTES, 'UTF-8') : 'there';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verified - ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <?php if ($page_state === 'success'): ?>
    <meta http-equiv="refresh" content="4;url=<?php echo htmlspecialchars($redirect_url, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <style>
        :root {
            --brand-green: #059669;
            --brand-dark: #047857;
            --text-main: #1e293b;
            --text-muted: #64748b;
        }

        body {
            font-family: 'Inter','Segoe UI',system-ui,sans-serif;
            background: #f0fdf8;
            color: var(--text-main);
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            box-sizing: border-box;
            -webkit-font-smoothing: antialiased;
            background-image: radial-gradient(circle, rgba(5,150,105,0.13) 1px, transparent 1px);
            background-size: 22px 22px;
        }

        .card {
            background: #ffffff;
            padding: 3rem 2.5rem;
            border-radius: 14px;
            box-shadow: 0 1px 3px rgba(5,150,105,0.06), 0 8px 24px rgba(5,150,105,0.07);
            border: 1px solid #d1fae5;
            max-width: 420px;
            width: 100%;
            text-align: center;
            position: relative;
            animation: fadeIn 0.5s cubic-bezier(0.2,0.8,0.2,1) forwards;
        }
        .card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; width: 100%; height: 3px;
            background: var(--brand-green);
            border-radius: 12px 12px 0 0;
        }

        .icon-circle {
            width: 72px; height: 72px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 1.25rem;
            font-size: 1.75rem;
        }
        .icon-circle.success { background: rgba(5,150,105,0.08); color: var(--brand-green); border: 2px solid rgba(5,150,105,0.2); }
        .icon-circle.error   { background: rgba(239,68,68,0.08);  color: #dc2626; border: 2px solid rgba(239,68,68,0.15); }
        .icon-circle.info    { background: rgba(59,130,246,0.08); color: #2563eb; border: 2px solid rgba(59,130,246,0.15); }

        h1 { font-size: 1.7rem; font-weight: 800; letter-spacing: -0.5px; margin: 0 0 0.6rem; }
        p  { color: var(--text-muted); line-height: 1.6; margin: 0 0 1.5rem; font-size: 0.95rem; }

        .progress-bar { height: 3px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin-bottom: 1.5rem; }
        .progress-bar-fill { height: 100%; background: var(--brand-green); border-radius: 4px; animation: progress 4s linear forwards; }

        .btn {
            display: inline-block; background: var(--brand-green); color: white;
            padding: 0.8rem 1.75rem; border-radius: 7px; text-decoration: none;
            font-weight: 700; font-size: 0.95rem;
            transition: all 0.3s cubic-bezier(0.4,0,0.2,1);
        }
        .btn:hover { background: var(--brand-dark); box-shadow: 0 4px 12px rgba(5,150,105,0.3); }
        .btn-ghost { display: inline-block; color: var(--brand-green); text-decoration: none; font-weight: 600; font-size: 0.9rem; margin-top: 0.75rem; transition: opacity 0.2s; }
        .btn-ghost:hover { opacity: 0.75; }

        @keyframes fadeIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes progress { from { width: 100%; } to { width: 0%; } }
    </style>
    <link rel="stylesheet" href="/assets/css/auth.css">
</head>
<body>
    <div class="card">

        <?php if ($page_state === 'success'): ?>
            <div class="icon-circle success"><i class="fas fa-check"></i></div>
            <h1>You're verified!</h1>
            <p>Welcome to ZPortal, <strong><?php echo $safe_name; ?></strong>! Your account is now active. Let's set up your profile.</p>
            <div class="progress-bar"><div class="progress-bar-fill"></div></div>
            <a href="<?php echo htmlspecialchars($redirect_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn">
                Continue to Setup <i class="fas fa-arrow-right" style="margin-left:6px;"></i>
            </a>

        <?php elseif ($page_state === 'expired'): ?>
            <div class="icon-circle error"><i class="fas fa-clock"></i></div>
            <h1>Link Expired</h1>
            <p>This verification link has expired. Links are valid for 24 hours. Please register again to receive a new one.</p>
            <a href="/register" class="btn">Register Again</a><br>
            <a href="/login" class="btn-ghost">Back to Login</a>

        <?php elseif ($page_state === 'already_verified'): ?>
            <div class="icon-circle info"><i class="fas fa-info"></i></div>
            <h1>Already Verified</h1>
            <p>This account is already verified. You can log in right away.</p>
            <a href="/login" class="btn">Go to Login</a>

        <?php else: ?>
            <div class="icon-circle error"><i class="fas fa-exclamation-triangle"></i></div>
            <h1>Invalid Link</h1>
            <p>This verification link is invalid or has already been used. Please register to get a new one.</p>
            <a href="/register" class="btn">Register</a><br>
            <a href="/login" class="btn-ghost">Back to Login</a>
        <?php endif; ?>

    </div>
</body>
</html>
