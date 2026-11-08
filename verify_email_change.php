<?php
// verify_email_change.php
// Confirms a pending email address change when the user clicks the link in their inbox.

include 'db_connect.php';
session_start();

$token      = strip_tags(trim($_GET['token'] ?? ''));
$page_state = 'invalid'; // 'success' | 'expired' | 'invalid'

if (preg_match('/^[a-f0-9]{64}$/', $token)) {

    $stmt = $conn->prepare(
        'SELECT id, pending_email, pending_email_expires FROM students
         WHERE pending_email_token = ? AND pending_email IS NOT NULL LIMIT 1'
    );
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        $page_state = 'invalid';
    } elseif (strtotime($row['pending_email_expires']) < time()) {
        $page_state = 'expired';
        // Clear the expired pending change
        $uid_clear = intval($row['id']);
        $stmt_c = $conn->prepare('UPDATE students SET pending_email = NULL, pending_email_token = NULL, pending_email_expires = NULL WHERE id = ? LIMIT 1');
        $stmt_c->bind_param('i', $uid_clear);
        $stmt_c->execute(); $stmt_c->close();
    } else {
        // ── Valid — apply the email change ────────────────────────────────────
        $new_email = $row['pending_email'];
        $uid       = intval($row['id']);

        // Final uniqueness check (race-condition safety)
        $stmt_chk = $conn->prepare('SELECT id FROM students WHERE email = ? AND id != ? LIMIT 1');
        $stmt_chk->bind_param('si', $new_email, $uid);
        $stmt_chk->execute();
        $conflict = $stmt_chk->get_result()->fetch_assoc();
        $stmt_chk->close();

        if ($conflict) {
            $page_state = 'invalid';
        } else {
            $stmt_u = $conn->prepare(
                'UPDATE students
                 SET email = ?, email_verified = 1,
                     pending_email = NULL, pending_email_token = NULL, pending_email_expires = NULL
                 WHERE id = ? LIMIT 1'
            );
            $stmt_u->bind_param('si', $new_email, $uid);
            $stmt_u->execute(); $stmt_u->close();

            // If the user clicking this is already logged in as this account, update session
            if (isset($_SESSION['user_id']) && intval($_SESSION['user_id']) === $uid) {
                // Session already valid — nothing extra needed
            }

            $page_state   = 'success';
            $safe_email   = htmlspecialchars(strip_tags($new_email), ENT_QUOTES, 'UTF-8');
        }
    }
}

session_write_close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Updated — ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <?php if ($page_state === 'success'): ?>
    <meta http-equiv="refresh" content="4;url=/account_settings">
    <?php endif; ?>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #f8fafc;
            color: #111827;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05), 0 8px 30px rgba(0,0,0,0.06);
            padding: 2.5rem 2rem;
            max-width: 420px;
            width: 100%;
            text-align: center;
            animation: fadeIn 0.4s ease;
        }
        .state-icon {
            width: 60px; height: 60px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem; margin: 0 auto 1.25rem;
        }
        .icon-green { background: rgba(5,150,105,0.07); border: 1px solid rgba(5,150,105,0.18); color: #059669; }
        .icon-amber { background: rgba(245,158,11,0.07); border: 1px solid rgba(245,158,11,0.2); color: #d97706; }
        .icon-red   { background: rgba(239,68,68,0.06); border: 1px solid rgba(239,68,68,0.18); color: #dc2626; }
        h2 { font-size: 1.3rem; font-weight: 700; color: #111827; letter-spacing: -0.3px; margin-bottom: 0.6rem; }
        p  { color: #6b7280; font-size: 0.88rem; line-height: 1.65; margin-bottom: 0.75rem; }
        .progress-wrap { height: 3px; background: #f3f4f6; border-radius: 3px; overflow: hidden; margin: 1rem 0; }
        .progress-fill { height: 100%; background: #059669; border-radius: 3px; animation: drain 4s linear forwards; }
        .btn { display: inline-block; padding: 0.6rem 1.5rem; background: #059669; color: white; border-radius: 8px; font-size: 0.9rem; font-weight: 600; text-decoration: none; transition: background 0.15s; }
        .btn:hover { background: #047857; }
        .btn-ghost { display: inline-block; margin-top: 0.75rem; color: #6b7280; font-size: 0.84rem; font-weight: 600; text-decoration: none; }
        .btn-ghost:hover { color: #059669; }
        @keyframes fadeIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
        @keyframes drain  { from { width:100%; } to { width:0%; } }
    </style>
    <link rel="stylesheet" href="/assets/css/auth.css">
</head>
<body>
    <div class="card">

        <?php if ($page_state === 'success'): ?>
            <div class="state-icon icon-green"><i class="fas fa-check"></i></div>
            <h2>Email updated!</h2>
            <p>Your ZPortal email is now <strong style="color:#111827;"><?php echo $safe_email; ?></strong>. Redirecting to Account Settings&hellip;</p>
            <div class="progress-wrap"><div class="progress-fill"></div></div>
            <a href="/account_settings" class="btn">Go to Settings</a>

        <?php elseif ($page_state === 'expired'): ?>
            <div class="state-icon icon-amber"><i class="fas fa-clock"></i></div>
            <h2>Link expired</h2>
            <p>This email confirmation link has expired. Please go to Account Settings and request a new one.</p>
            <a href="/account_settings" class="btn">Account Settings</a>

        <?php else: ?>
            <div class="state-icon icon-red"><i class="fas fa-times"></i></div>
            <h2>Invalid link</h2>
            <p>This confirmation link is invalid or has already been used. No changes have been made to your account.</p>
            <a href="/account_settings" class="btn">Account Settings</a><br>
            <a href="/login" class="btn-ghost">Back to Login</a>
        <?php endif; ?>

    </div>
</body>
</html>
