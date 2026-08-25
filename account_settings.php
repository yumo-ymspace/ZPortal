<?php
// account_settings.php
session_start();
include 'db_connect.php';
require_once __DIR__ . '/mail_helper.php';

if (!isset($_SESSION['user_id'])) { header('Location: /login'); exit(); }
$uid = intval($_SESSION['user_id']);

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$feedback = ['type' => '', 'msg' => ''];

// ── POST handler ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST']    ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403); die('Security Error: Invalid Request Origin.');
    }

    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $submitted_token)) {
        $feedback = ['type' => 'error', 'msg' => 'Security token mismatch. Please refresh and try again.'];
    } else {
        $action = $_POST['action'] ?? '';

        // ── Update avatar ─────────────────────────────────────────────────────
        if ($action === 'update_avatar') {
            $avatar_idx = intval($_POST['avatar_idx'] ?? 0);
            if ($avatar_idx >= 1 && $avatar_idx <= 6) {
                $new_avatar = '/assets/avatars/default_' . $avatar_idx . '.svg';
                $stmt = $conn->prepare('UPDATE students SET avatar_url = ? WHERE id = ? LIMIT 1');
                $stmt->bind_param('si', $new_avatar, $uid);
                $stmt->execute(); $stmt->close();
                $feedback = ['type' => 'success', 'msg' => 'Profile picture updated.'];
            } else {
                $feedback = ['type' => 'error', 'msg' => 'Invalid avatar selection.'];
            }

        // ── Update name ───────────────────────────────────────────────────────
        } elseif ($action === 'update_name') {
            $new_name = mb_substr(strip_tags(trim($_POST['name'] ?? '')), 0, 100);
            if (empty($new_name)) {
                $feedback = ['type' => 'error', 'msg' => 'Name cannot be empty.'];
            } else {
                $stmt = $conn->prepare('UPDATE students SET name = ? WHERE id = ? LIMIT 1');
                $stmt->bind_param('si', $new_name, $uid);
                $stmt->execute(); $stmt->close();
                $feedback = ['type' => 'success', 'msg' => 'Display name updated.'];
            }

        // ── Request email change ──────────────────────────────────────────────
        } elseif ($action === 'update_email') {
            $new_email = filter_var(trim($_POST['new_email'] ?? ''), FILTER_SANITIZE_EMAIL);
            $curr_pass = $_POST['current_password'] ?? '';

            $stmt = $conn->prepare('SELECT email, password, google_id FROM students WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $curr_user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!empty($curr_user['google_id']) && empty($curr_user['password'])) {
                $feedback = ['type' => 'error', 'msg' => 'Google-only accounts cannot change their email here. Set a password first, then try again.'];
            } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
                $feedback = ['type' => 'error', 'msg' => 'Please enter a valid email address.'];
            } elseif ($new_email === $curr_user['email']) {
                $feedback = ['type' => 'error', 'msg' => 'The new email is the same as your current one.'];
            } elseif (!password_verify($curr_pass, $curr_user['password'] ?? '')) {
                $feedback = ['type' => 'error', 'msg' => 'Current password is incorrect.'];
            } else {
                // Check new email not taken
                $stmt = $conn->prepare('SELECT id FROM students WHERE email = ? AND id != ? LIMIT 1');
                $stmt->bind_param('si', $new_email, $uid);
                $stmt->execute();
                $taken = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($taken) {
                    $feedback = ['type' => 'error', 'msg' => 'This email is already linked to another account.'];
                } else {
                    $token   = bin2hex(random_bytes(32));
                    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    $stmt = $conn->prepare('UPDATE students SET pending_email = ?, pending_email_token = ?, pending_email_expires = ? WHERE id = ? LIMIT 1');
                    $stmt->bind_param('sssi', $new_email, $token, $expires, $uid);
                    $stmt->execute(); $stmt->close();
                    if (! _send_email_change_mail($new_email, $token)) {
                        error_log('account_settings: email change mail failed to ' . $new_email);
                        $feedback = ['type' => 'error', 'msg' => 'We could not send the verification email. Please try again later.'];
                    } else {
                        $safe_new = htmlspecialchars(strip_tags($new_email), ENT_QUOTES, 'UTF-8');
                        $feedback = ['type' => 'success', 'msg' => "Verification link sent to {$safe_new}. Click it to confirm your new email address."];
                    }
                }
            }

        // ── Change password ───────────────────────────────────────────────────
        } elseif ($action === 'update_password') {
            $curr_pass = $_POST['current_password'] ?? '';
            $new_pass  = $_POST['new_password']     ?? '';
            $confirm   = $_POST['confirm_password'] ?? '';

            $stmt = $conn->prepare('SELECT password FROM students WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $pw_row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (empty($pw_row['password'])) {
                $feedback = ['type' => 'error', 'msg' => 'You do not have a password set. Use "Set a password" in the Google section below.'];
            } elseif (!password_verify($curr_pass, $pw_row['password'])) {
                $feedback = ['type' => 'error', 'msg' => 'Current password is incorrect.'];
            } elseif (mb_strlen($new_pass) < 8) {
                $feedback = ['type' => 'error', 'msg' => 'New password must be at least 8 characters.'];
            } elseif ($new_pass !== $confirm) {
                $feedback = ['type' => 'error', 'msg' => 'New passwords do not match.'];
            } else {
                $hashed = password_hash($new_pass, PASSWORD_BCRYPT);
                $stmt = $conn->prepare('UPDATE students SET password = ? WHERE id = ? LIMIT 1');
                $stmt->bind_param('si', $hashed, $uid);
                $stmt->execute(); $stmt->close();
                $feedback = ['type' => 'success', 'msg' => 'Password updated successfully.'];
            }

        // ── Set a password (Google-only users) ────────────────────────────────
        } elseif ($action === 'set_password') {
            $new_pass = $_POST['new_password']  ?? '';
            $confirm  = $_POST['confirm_password'] ?? '';

            $stmt = $conn->prepare('SELECT password, google_id FROM students WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (empty($row['google_id'])) {
                $feedback = ['type' => 'error', 'msg' => 'This is only for Google-linked accounts.'];
            } elseif (!empty($row['password'])) {
                $feedback = ['type' => 'error', 'msg' => 'You already have a password. Use the Change Password section above.'];
            } elseif (mb_strlen($new_pass) < 8) {
                $feedback = ['type' => 'error', 'msg' => 'Password must be at least 8 characters.'];
            } elseif ($new_pass !== $confirm) {
                $feedback = ['type' => 'error', 'msg' => 'Passwords do not match.'];
            } else {
                $hashed = password_hash($new_pass, PASSWORD_BCRYPT);
                $stmt = $conn->prepare('UPDATE students SET password = ?, email_verified = 1 WHERE id = ? LIMIT 1');
                $stmt->bind_param('si', $hashed, $uid);
                $stmt->execute(); $stmt->close();
                $feedback = ['type' => 'success', 'msg' => 'Password set. You can now sign in with your email and password.'];
            }

        // ── Unlink Google ─────────────────────────────────────────────────────
        } elseif ($action === 'unlink_google') {
            $stmt = $conn->prepare('SELECT password, google_id FROM students WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (empty($row['google_id'])) {
                $feedback = ['type' => 'error', 'msg' => 'No Google account is currently linked.'];
            } elseif (empty($row['password'])) {
                $feedback = ['type' => 'error', 'msg' => 'Set a password first before unlinking Google — otherwise you will lose access to your account.'];
            } else {
                $stmt = $conn->prepare('UPDATE students SET google_id = NULL WHERE id = ? LIMIT 1');
                $stmt->bind_param('i', $uid);
                $stmt->execute(); $stmt->close();
                $feedback = ['type' => 'success', 'msg' => 'Google account unlinked. You can still sign in with your email and password.'];
            }
        }
    }
}

session_write_close();

// Load fresh user data
$stmt_user = $conn->prepare('SELECT id, name, email, avatar_url, google_id, password, is_admin, class_name, pending_email FROM students WHERE id = ? LIMIT 1');
$stmt_user->bind_param('i', $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();
$stmt_user->close();

if (!$user || empty($user['class_name'])) { header('Location: /onboarding'); exit(); }

// Fallback from URL params (e.g. after Google link redirect)
if (empty($feedback['type'])) {
    if (isset($_GET['linked']))      $feedback = ['type' => 'success', 'msg' => 'Google account linked successfully.'];
    if (isset($_GET['link_error'])) $feedback = ['type' => 'error',   'msg' => htmlspecialchars(strip_tags(urldecode($_GET['link_error'])), ENT_QUOTES, 'UTF-8')];
}

$active_tab = 'account_settings';
$has_google  = !empty($user['google_id']);
$has_password = !empty($user['password']);
$current_avatar = !empty($user['avatar_url']) ? $user['avatar_url'] : '/assets/avatars/default_' . (($uid % 6) + 1) . '.svg';

function _send_email_change_mail(string $email, string $token): bool
{
    $url     = 'https://zportal.zhonghuasec.school/verify_email_change?token=' . urlencode($token);
    $subject = 'Confirm your new ZPortal email address';
    $text = "Click the link below to confirm your new email address:\n{$url}\n\nThis link expires in 1 hour. If you did not request this change, ignore this email.";
    $html = <<<HTML
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f8fafc;font-family:'Segoe UI',Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;padding:40px 20px;">
    <tr><td align="center">
      <table width="100%" style="max-width:520px;background:#fff;border-radius:16px;border:1px solid #e5e7eb;overflow:hidden;" cellpadding="0" cellspacing="0">
        <tr><td style="background:linear-gradient(135deg,#059669,#047857);padding:32px 40px;text-align:center;">
          <div style="font-size:24px;font-weight:800;color:#fff;">ZPortal</div>
        </td></tr>
        <tr><td style="padding:36px 40px;">
          <h2 style="margin:0 0 12px;color:#111827;font-size:18px;font-weight:700;">Confirm your new email</h2>
          <p style="color:#6b7280;font-size:14px;line-height:1.65;margin:0 0 24px;">Click the button below to set <strong style="color:#374151;">{$email}</strong> as your ZPortal email address. This link expires in 1 hour.</p>
          <div style="text-align:center;margin:0 0 24px;"><a href="{$url}" style="display:inline-block;background:#059669;color:#fff;text-decoration:none;padding:12px 32px;border-radius:8px;font-weight:600;font-size:14px;">Confirm New Email &rarr;</a></div>
          <p style="color:#9ca3af;font-size:12px;margin:0;">If you did not request this change, you can safely ignore this email.</p>
        </td></tr>
        <tr><td style="border-top:1px solid #f3f4f6;padding:16px 40px;text-align:center;">
          <p style="color:#d1d5db;font-size:11px;margin:0;">&copy; 2026 ZPortal &mdash; Unofficial Student Utility App</p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body></html>
HTML;
    return zportal_smtp_send($email, $subject, $text, $html);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Settings — ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/zportal.css">
    <!-- GSI for Google link button -->
    <script src="https://accounts.google.com/gsi/client" async defer></script>

    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>

    <style>
        /* ── Page layout ─────────────────────────────────────────────────── */
        .main-content {
            padding: 2.5rem 2rem;
        }

        .settings-wrap {
            max-width: 680px;
            margin: 0 auto;
        }

        /* Page header */
        .page-header {
            margin-bottom: 2rem;
        }
        .page-header h1 {
            font-size: 1.65rem;
            font-weight: 800;
            letter-spacing: -0.5px;
            color: var(--text);
            margin-bottom: 0.3rem;
        }
        .page-header p {
            font-size: 0.9rem;
            color: var(--text-light);
        }

        /* Toast feedback */
        .feedback-toast {
            display: flex;
            align-items: flex-start;
            gap: 0.65rem;
            padding: 0.8rem 1rem;
            border-radius: 10px;
            font-size: 0.87rem;
            font-weight: 500;
            margin-bottom: 1.75rem;
            line-height: 1.45;
            animation: slideDown 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .feedback-toast.success {
            background: rgba(5, 150, 105, 0.06);
            border: 1px solid rgba(5, 150, 105, 0.2);
            border-left: 3px solid #059669;
            color: #065f46;
        }
        html.dark .feedback-toast.success { color: #6ee7b7; }
        .feedback-toast.error {
            background: rgba(239, 68, 68, 0.05);
            border: 1px solid rgba(239, 68, 68, 0.18);
            border-left: 3px solid #dc2626;
            color: #991b1b;
        }
        html.dark .feedback-toast.error { color: #fca5a5; }

        /* Settings card */
        .settings-card {
            background: var(--white);
            border: 1px solid var(--card-border);
            border-radius: 10px;
            box-shadow: var(--shadow-premium);
            margin-bottom: 1.25rem;
            overflow: hidden;
            transition: background 0.3s, border-color 0.3s;
        }
        .card-top {
            padding: 1.35rem 1.5rem 1.1rem;
            border-bottom: 1px solid var(--card-border);
        }
        .card-top h2 {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text);
            letter-spacing: -0.2px;
            margin-bottom: 0.2rem;
        }
        .card-top p {
            font-size: 0.82rem;
            color: var(--text-light);
            line-height: 1.5;
        }
        .card-body {
            padding: 1.35rem 1.5rem;
        }

        /* Avatar picker */
        .avatar-preview {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            margin-bottom: 1.25rem;
        }
        .avatar-preview img {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--card-border);
            background: var(--empty-bg);
            flex-shrink: 0;
        }
        .avatar-preview-info {
            font-size: 0.84rem;
            color: var(--text-light);
            line-height: 1.6;
        }
        .avatar-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 0.6rem;
            margin-bottom: 1rem;
        }
        .avatar-option {
            width: 100%;
            aspect-ratio: 1;
            border-radius: 50%;
            overflow: hidden;
            cursor: pointer;
            border: 3px solid transparent;
            transition: border-color 0.15s ease, transform 0.15s ease;
            position: relative;
        }
        .avatar-option:hover { transform: scale(1.08); }
        .avatar-option.selected { border-color: var(--primary); }
        .avatar-option img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .avatar-option .check {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(5, 150, 105, 0.45);
            color: white;
            font-size: 1.1rem;
            opacity: 0;
            transition: opacity 0.15s;
        }
        .avatar-option.selected .check { opacity: 1; }

        /* Form elements */
        .form-group { margin-bottom: 1rem; }
        .form-hint {
            font-size: 0.76rem;
            color: var(--text-light);
            margin-top: 0.3rem;
        }

        /* Inline field row */
        .field-row {
            display: flex;
            gap: 0.75rem;
            align-items: flex-end;
        }
        .field-row .form-group { flex: 1; margin-bottom: 0; }

        /* Danger button */
        .btn-danger {
            padding: 0.55rem 1.2rem;
            background: transparent;
            color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.3);
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            white-space: nowrap;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .btn-danger:hover { background: rgba(220, 38, 38, 0.06); border-color: #dc2626; }

        /* Full-width button */
        .btn-full {
            width: 100%;
            padding: 0.65rem 1rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: background 0.15s ease, transform 0.15s ease;
            margin-top: 0.25rem;
        }
        .btn-full:hover { background: var(--primary-dark); transform: translateY(-1px); }

        /* Connected account row */
        .linked-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .linked-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .linked-icon {
            width: 38px; height: 38px;
            border-radius: 10px;
            border: 1px solid var(--card-border);
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--empty-bg);
            flex-shrink: 0;
        }
        .linked-icon svg { width: 20px; height: 20px; }
        .linked-label { font-size: 0.88rem; font-weight: 600; color: var(--text); }
        .linked-sub { font-size: 0.78rem; color: var(--text-light); margin-top: 2px; }

        /* Status badge */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
        }
        .badge-green {
            background: rgba(5, 150, 105, 0.08);
            border: 1px solid rgba(5, 150, 105, 0.2);
            color: #059669;
        }
        .badge-gray {
            background: var(--empty-bg);
            border: 1px solid var(--card-border);
            color: var(--text-light);
        }

        /* Divider within card */
        .card-divider {
            border: none;
            border-top: 1px solid var(--card-border);
            margin: 1.25rem 0;
        }

        /* Google GSI button wrapper */
        .gsi-wrap {
            border: 1px solid var(--card-border);
            border-radius: 8px;
            overflow: hidden;
            display: inline-flex;
            background: var(--white);
            transition: border-color 0.15s;
            margin-top: 0.75rem;
        }
        .gsi-wrap:hover { border-color: #9ca3af; }

        /* Pending email notice */
        .pending-notice {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            background: rgba(245, 158, 11, 0.06);
            border: 1px solid rgba(245, 158, 11, 0.2);
            border-radius: 8px;
            padding: 0.65rem 0.85rem;
            font-size: 0.82rem;
            color: #92400e;
            margin-top: 0.75rem;
            line-height: 1.5;
        }
        html.dark .pending-notice { color: #fcd34d; }

        @media (max-width: 900px) {
            .main-content { padding: 1.5rem 1rem; }
            .avatar-grid { grid-template-columns: repeat(6, 1fr); }
        }
        @media (max-width: 480px) {
            .page-header h1 { font-size: 1.35rem; }
            .avatar-grid { grid-template-columns: repeat(3, 1fr); }
            .linked-row { flex-direction: column; align-items: flex-start; }
        }
    </style>
</head>
<body>

<div class="app-container">
    <?php include 'lefttab.php'; ?>

    <main class="main-content">
        <div class="settings-wrap">

            <div class="page-header">
                <h1>Account Settings</h1>
                <p>Manage your profile, security, and connected accounts.</p>
            </div>

            <?php if (!empty($feedback['type'])): ?>
                <div class="feedback-toast <?php echo $feedback['type'] === 'success' ? 'success' : 'error'; ?>">
                    <i class="fas <?php echo $feedback['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <span><?php echo htmlspecialchars(strip_tags($feedback['msg']), ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <!-- ── Profile Picture ──────────────────────────────────────────── -->
            <div class="settings-card">
                <div class="card-top">
                    <h2>Profile Picture</h2>
                    <p>Choose one of the default avatars below.</p>
                </div>
                <div class="card-body">
                    <div class="avatar-preview">
                        <img id="avatarPreview" src="<?php echo htmlspecialchars($current_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="Current avatar">
                        <div class="avatar-preview-info">
                            This is how you appear across ZPortal.<br>
                            <span style="color: var(--primary); font-weight: 600;">Click an avatar to select it.</span>
                        </div>
                    </div>
                    <form method="POST" id="avatarForm">
                        <input type="hidden" name="action" value="update_avatar">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="avatar_idx" id="avatarIdxInput" value="0">
                        <div class="avatar-grid">
                            <?php for ($i = 1; $i <= 6; $i++):
                                $av = '/assets/avatars/default_' . $i . '.svg';
                                $is_selected = $current_avatar === $av;
                            ?>
                            <div class="avatar-option <?php echo $is_selected ? 'selected' : ''; ?>"
                                 data-idx="<?php echo $i; ?>"
                                 onclick="selectAvatar(this, <?php echo $i; ?>)">
                                <img src="<?php echo $av; ?>" alt="Avatar <?php echo $i; ?>">
                                <div class="check"><i class="fas fa-check"></i></div>
                            </div>
                            <?php endfor; ?>
                        </div>
                        <button type="submit" class="btn-primary" id="saveAvatarBtn" disabled>Save Picture</button>
                    </form>
                </div>
            </div>

            <!-- ── Display Name ─────────────────────────────────────────────── -->
            <div class="settings-card">
                <div class="card-top">
                    <h2>Display Name</h2>
                    <p>This name appears on your profile and in notes.</p>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_name">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="field-row">
                            <div class="form-group">
                                <label class="form-label" for="name">Full name</label>
                                <input class="form-input" type="text" id="name" name="name"
                                       value="<?php echo htmlspecialchars(strip_tags($user['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                       maxlength="100" required>
                            </div>
                            <button type="submit" class="btn-primary">Save</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ── Email Address ────────────────────────────────────────────── -->
            <div class="settings-card">
                <div class="card-top">
                    <h2>Email Address</h2>
                    <p>Your current email address. Changing it requires password verification.</p>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="form-label">Current email</label>
                        <input class="form-input" type="email"
                               value="<?php echo htmlspecialchars(strip_tags($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                               readonly style="background: var(--empty-bg); cursor: default; opacity: 0.8;">
                    </div>

                    <?php if (!empty($user['pending_email'])): ?>
                        <div class="pending-notice">
                            <i class="fas fa-clock" style="margin-top:2px;flex-shrink:0;"></i>
                            <span>Pending change to <strong><?php echo htmlspecialchars(strip_tags($user['pending_email']), ENT_QUOTES, 'UTF-8'); ?></strong> — check your inbox and click the verification link.</span>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($user['google_id']) || !empty($user['password'])): ?>
                    <hr class="card-divider">
                    <details>
                        <summary style="cursor:pointer; font-size:0.85rem; font-weight:600; color:var(--primary); list-style:none; display:flex; align-items:center; gap:6px;">
                            <i class="fas fa-chevron-right" style="font-size:0.7rem;transition:transform 0.2s;" id="emailChevron"></i>
                            Change email address
                        </summary>
                        <div style="margin-top:1rem;">
                            <form method="POST">
                                <input type="hidden" name="action" value="update_email">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="form-group">
                                    <label class="form-label" for="new_email">New email address</label>
                                    <input class="form-input" type="email" id="new_email" name="new_email"
                                           placeholder="your@new-email.com" required autocomplete="email">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="email_curr_pass">Current password</label>
                                    <input class="form-input" type="password" id="email_curr_pass" name="current_password"
                                           placeholder="Enter your password to confirm" required autocomplete="current-password">
                                </div>
                                <button type="submit" class="btn-full">Send verification to new email</button>
                            </form>
                        </div>
                    </details>
                    <?php else: ?>
                        <p class="form-hint" style="margin-top:0.5rem;">Google-linked accounts: set a password first, then you can change your email.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ── Password ─────────────────────────────────────────────────── -->
            <?php if ($has_password): ?>
            <div class="settings-card">
                <div class="card-top">
                    <h2>Password</h2>
                    <p>Keep your account secure with a strong password.</p>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_password">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="form-group">
                            <label class="form-label" for="current_password">Current password</label>
                            <input class="form-input" type="password" id="current_password" name="current_password"
                                   placeholder="••••••••" required autocomplete="current-password">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="new_password">New password</label>
                            <input class="form-input" type="password" id="new_password" name="new_password"
                                   placeholder="Min. 8 characters" required minlength="8" autocomplete="new-password">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="confirm_password">Confirm new password</label>
                            <input class="form-input" type="password" id="confirm_password" name="confirm_password"
                                   placeholder="Re-enter new password" required autocomplete="new-password">
                        </div>
                        <button type="submit" class="btn-full">Update password</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── Connected Accounts ────────────────────────────────────────── -->
            <div class="settings-card">
                <div class="card-top">
                    <h2>Connected Accounts</h2>
                    <p>Link Google to sign in with either method.</p>
                </div>
                <div class="card-body">
                    <div class="linked-row">
                        <div class="linked-info">
                            <div class="linked-icon">
                                <!-- Google G icon -->
                                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                                    <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                                    <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                                    <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                                </svg>
                            </div>
                            <div>
                                <div class="linked-label">Google Account</div>
                                <div class="linked-sub">
                                    <?php if ($has_google): ?>
                                        Sign in with Google is enabled
                                    <?php else: ?>
                                        Not connected
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <span class="badge <?php echo $has_google ? 'badge-green' : 'badge-gray'; ?>">
                            <?php if ($has_google): ?><i class="fas fa-check"></i> Linked<?php else: ?>Not linked<?php endif; ?>
                        </span>
                    </div>

                    <?php if ($has_google): ?>
                        <hr class="card-divider">
                        <?php if (!$has_password): ?>
                            <!-- Google-only: offer to set a password -->
                            <p style="font-size:0.85rem;color:var(--text-light);margin-bottom:1rem;">Set a password so you can also sign in with your email.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="set_password">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="form-group">
                                    <label class="form-label" for="set_new_password">New password</label>
                                    <input class="form-input" type="password" id="set_new_password" name="new_password"
                                           placeholder="Min. 8 characters" required minlength="8" autocomplete="new-password">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="set_confirm_password">Confirm password</label>
                                    <input class="form-input" type="password" id="set_confirm_password" name="confirm_password"
                                           placeholder="Re-enter password" required autocomplete="new-password">
                                </div>
                                <button type="submit" class="btn-full">Set password</button>
                            </form>
                            <hr class="card-divider">
                        <?php endif; ?>

                        <form method="POST" onsubmit="return confirm('Unlink your Google account? You\'ll need your email and password to sign in.');">
                            <input type="hidden" name="action" value="unlink_google">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="btn-danger"
                                <?php echo !$has_password ? 'disabled title="Set a password first before unlinking"' : ''; ?>>
                                <i class="fas fa-unlink"></i> Unlink Google
                            </button>
                            <?php if (!$has_password): ?>
                                <p class="form-hint" style="margin-top:0.4rem;">Set a password above before you can unlink Google.</p>
                            <?php endif; ?>
                        </form>

                    <?php else: ?>
                        <!-- Not linked — show GSI button -->
                        <hr class="card-divider">
                        <p style="font-size:0.85rem;color:var(--text-light);margin-bottom:0.75rem;">Connect your Google account to sign in with either method.</p>
                        <div class="gsi-wrap">
                            <div id="g_id_onload"
                                 data-client_id="<?php echo htmlspecialchars($GOOGLE_CLIENT_ID, ENT_QUOTES, 'UTF-8'); ?>"
                                 data-context="use"
                                 data-ux_mode="redirect"
                                 data-login_uri="https://zportal.zhonghuasec.school/link_google"
                                 data-auto_prompt="false">
                            </div>
                            <div class="g_id_signin"
                                 data-type="standard"
                                 data-shape="rectangular"
                                 data-theme="outline"
                                 data-text="continue_with"
                                 data-size="large"
                                 data-logo_alignment="left"
                                 data-width="280">
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div><!-- /.settings-wrap -->
    </main>
</div><!-- /.app-container -->

<script>
function selectAvatar(el, idx) {
    document.querySelectorAll('.avatar-option').forEach(o => o.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById('avatarIdxInput').value = idx;
    document.getElementById('saveAvatarBtn').disabled = false;
    document.getElementById('avatarPreview').src = '/assets/avatars/default_' + idx + '.svg';
}

// Animate the email section chevron
const emailDetails = document.querySelector('details');
if (emailDetails) {
    const chevron = document.getElementById('emailChevron');
    emailDetails.addEventListener('toggle', () => {
        if (chevron) chevron.style.transform = emailDetails.open ? 'rotate(90deg)' : 'rotate(0deg)';
    });
}
</script>

</body>
</html>
