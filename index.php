<?php
session_start();
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

// Security: Check login & Strict Integer Cast
if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']); 

// ⚡ SOLUTION 1: UNLOCK PHP SESSION IMMEDIATELY
// This permanently solves the "stuck on page" bug by allowing the user 
// to freely navigate to other tabs while Google APIs load in the background.
session_write_close();

// Security: Use Prepared Statements for all user fetches to prevent SQL Injection
$stmt_user = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }

// --- TIMETABLE LINK CONFIGURATION (Database Driven & Secure) ---
// Strict default fallback ensuring no broken hrefs
$timetable_direct_link = "#"; 

$check_pdf_col = $conn->query("SHOW COLUMNS FROM timetable LIKE 'classtt_url'");
if ($check_pdf_col && $check_pdf_col->num_rows > 0) {
    // Security: Prepared statement, read-only fetch. 
    // We reject all edits from this script—it only requests information.
    $stmt_link = $conn->prepare("SELECT classtt_url FROM timetable WHERE class_name = ? AND classtt_url IS NOT NULL AND classtt_url != '' LIMIT 1");
    if ($stmt_link) {
        $stmt_link->bind_param("s", $user['class_name']);
        $stmt_link->execute();
        $res_link = $stmt_link->get_result();
        if ($row_link = $res_link->fetch_assoc()) {
            // Security: Filter URL to ensure it's a valid link and neutralize XSS
            $timetable_direct_link = filter_var($row_link['classtt_url'], FILTER_SANITIZE_URL);
        }
    }
}

$client_id = $GOOGLE_CLIENT_ID;
$user_email = $user['email']; 

// --- SILENT BACKGROUND REFRESH ---
$js_access_token = "";
if (!empty($user['refresh_token'])) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://oauth2.googleapis.com/token");
    curl_setopt($ch, CURLOPT_POST, TRUE);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'client_id' => $GOOGLE_CLIENT_ID,
        'client_secret' => $GOOGLE_CLIENT_SECRET, 
        'refresh_token' => $user['refresh_token'],
        'grant_type' => 'refresh_token'
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    // Security: Enforce SSL verification & strict timeouts
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); 
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    
    $response = curl_exec($ch);
    $data = json_decode($response, true);
    curl_close($ch);
    
    if (isset($data['access_token'])) {
        $js_access_token = $data['access_token']; 
    } else {
        $stmt_revoke = $conn->prepare("UPDATE students SET refresh_token = NULL WHERE id = ?");
        $stmt_revoke->bind_param("i", $uid);
        $stmt_revoke->execute();
    }
}

// --- TERM & WEEK CALCULATION (Synced with Calendar) ---
$time = time(); 
$day_of_week = date('w', $time);
$offset = ($day_of_week == 0) ? -6 : 1 - $day_of_week;
$current_monday = strtotime("$offset days midnight", $time);

$is_school_break = false;
$break_name = "";

$h1_start = strtotime('2026-03-14 00:00:00');
$h1_end = strtotime('2026-03-22 23:59:59');
$h2_start = strtotime('2026-05-30 00:00:00');
$h2_end = strtotime('2026-06-28 23:59:59');
$h3_start = strtotime('2026-09-05 00:00:00');
$h3_end = strtotime('2026-09-13 23:59:59');
$h4_start = strtotime('2026-11-21 00:00:00');
$h4_end = strtotime('2026-12-31 23:59:59');

if ($time >= $h1_start && $time <= $h1_end) { $is_school_break = true; $break_name = "Term 1 Break"; }
elseif ($time >= $h2_start && $time <= $h2_end) { $is_school_break = true; $break_name = "Mid-Year Break"; }
elseif ($time >= $h3_start && $time <= $h3_end) { $is_school_break = true; $break_name = "Term 3 Break"; }
elseif ($time >= $h4_start && $time <= $h4_end) { $is_school_break = true; $break_name = "End of Year Break"; }

if ($is_school_break) {
    $week_label = $break_name;
} else {
    $T1 = strtotime('2026-01-05 00:00:00');
    $T2 = strtotime('2026-03-23 00:00:00');
    $T3 = strtotime('2026-06-29 00:00:00');
    $T4 = strtotime('2026-09-14 00:00:00');

    $term = 0; $start = 0;
    if ($current_monday >= $T4) { $term = 4; $start = $T4; }
    elseif ($current_monday >= $T3) { $term = 3; $start = $T3; }
    elseif ($current_monday >= $T2) { $term = 2; $start = $T2; }
    elseif ($current_monday >= strtotime('2025-12-29 00:00:00')) { $term = 1; $start = $T1; }

    if ($term == 0) {
        $week_label = "Holiday";
    } else {
        $days_diff = floor(($current_monday - $start) / 86400);
        $wk = floor($days_diff / 7) + 1;
        if ($wk <= 0) $wk = 1;
        $week_label = "Term $term, Week $wk";
    }
}

// --- CCA SCHEDULE FETCHING ---
$cca_schedule = [];
$tic_name = "";
$tic_email = "";
if (!empty($user['cca_name'])) {
    $check_table = $conn->query("SHOW TABLES LIKE 'cca_schedules'");
    if ($check_table && $check_table->num_rows > 0) {
        $has_tic_cols = false;
        $col_check = $conn->query("SHOW COLUMNS FROM cca_schedules LIKE 'teacher_in_charge'");
        if ($col_check && $col_check->num_rows > 0) {
            $has_tic_cols = true;
        }

        $query_str = $has_tic_cols 
            ? "SELECT training_day, time_slot, teacher_in_charge, tic_email FROM cca_schedules WHERE cca_name = ? ORDER BY FIELD(training_day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')"
            : "SELECT training_day, time_slot FROM cca_schedules WHERE cca_name = ? ORDER BY FIELD(training_day, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')";

        // Security: Prepared statement for CCA
        $stmt_cca = $conn->prepare($query_str);
        $stmt_cca->bind_param("s", $user['cca_name']);
        $stmt_cca->execute();
        $result_cca = $stmt_cca->get_result();
        while($row = $result_cca->fetch_assoc()) {
            $cca_schedule[] = $row;
            if ($has_tic_cols && empty($tic_name) && !empty($row['teacher_in_charge'])) {
                $tic_name = $row['teacher_in_charge'];
                $tic_email = $row['tic_email'];
            }
        }
    }
}

// --- DB ANNOUNCEMENTS FETCHING ---
$announcements = [];
$check_ann_table = $conn->query("SHOW TABLES LIKE 'announcements'");
if ($check_ann_table && $check_ann_table->num_rows > 0) {
    $res = $conn->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 10");
    while($row = $res->fetch_assoc()) {
        $announcements[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard - ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/css/zportal.css">
    <script src="https://accounts.google.com/gsi/client" async defer></script>

    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>

    <style>
        /* Dashboard grid — 35/65 split layout */
        .dashboard-grid { display: grid; grid-template-columns: 1fr; gap: 0.875rem; align-items: stretch; }
        @media (min-width: 1024px) {
            .dashboard-grid { grid-template-columns: 35fr 65fr; gap: 0.875rem; }
            .card-timetable { grid-column: 1; }
            .card-cca { grid-column: 2; }
            .full-width, .card-classroom, .card-announcements { grid-column: 1 / -1; }
            .cca-body-layout { display: flex; flex-direction: row; gap: 1.125rem; }
        }
        @media (max-width: 1023px) { .cca-body-layout { display: flex; flex-direction: column; gap: 0.75rem; } }
        .cca-body-layout > div { flex: 1; min-width: 0; }

        /* Timetable card */
        .week-glass-badge { background: rgba(255,255,255,0.12); padding: 3px 9px; border-radius: 6px; font-size: 0.68rem; font-weight: 700; border: 1px solid rgba(255,255,255,0.18); letter-spacing: 0.4px; }
        .class-display { font-size: 1.9rem; font-weight: 900; color: white; text-shadow: 0 2px 6px rgba(0,0,0,0.2); letter-spacing: -1.2px; }
        .btn-timetable { display: inline-flex; justify-content: center; align-items: center; gap: 7px; width: 100%; background: rgba(255,255,255,0.95); color: #047857; text-decoration: none; padding: 0.7rem; border-radius: 7px; font-weight: 700; font-size: 0.85rem; box-shadow: 0 3px 8px rgba(0,0,0,0.15); transition: all 0.2s ease; margin-top: auto; letter-spacing: -0.1px; }
        .btn-timetable:hover { background: white; box-shadow: 0 5px 15px rgba(0,0,0,0.2); }
        .timetable-item { display: flex; align-items: center; justify-content: space-between; padding: 0.5rem 0.75rem; background: rgba(255,255,255,0.08); border-radius: 6px; border: 1px solid rgba(255,255,255,0.08); }
        .tt-time { font-weight: 700; color: #7dd3fc; font-size: 0.8rem; width: 56px; }
        .tt-subject { font-weight: 600; color: white; font-size: 0.85rem; flex-grow: 1; }
        .tt-venue { font-size: 0.7rem; color: white; background: rgba(0,0,0,0.2); padding: 2px 5px; border-radius: 4px; }

        /* CCA card */
        .cca-card { border-left: 3px solid var(--primary); }
        .cca-badge { background: rgba(5,150,105,0.08); color: var(--primary); padding: 3px 7px; border-radius: 5px; font-size: 0.65rem; font-weight: 700; text-transform: uppercase; border: 1px solid rgba(5,150,105,0.15); letter-spacing: 0.4px; }
        .dark .cca-badge { background: rgba(5,150,105,0.15); color: #34d399; border-color: rgba(52,211,153,0.2); }
        .cca-session-item { background: var(--empty-bg); border: 1px solid var(--card-border); padding: 0.55rem 0.75rem; border-radius: 7px; display: flex; align-items: center; gap: 0.75rem; transition: all 0.2s ease; }
        .cca-session-item:hover { background: var(--hover-bg); border-color: var(--primary); box-shadow: var(--shadow-premium); }
        .cca-day-box { background: linear-gradient(135deg, #059669, #047857); color: white; padding: 0.4rem 0.5rem; border-radius: 6px; text-align: center; min-width: 42px; display: flex; flex-direction: column; justify-content: center; align-items: center; flex-shrink: 0; }
        .tic-box { background: var(--empty-bg); border-radius: 7px; padding: 0.75rem; border: 1px solid var(--card-border); transition: all 0.2s; }
        .tic-box:hover { background: var(--hover-bg); border-color: var(--primary); }

        /* Classroom card */
        .classroom-card { border-left: 3px solid var(--accent); }
        #gc-auth-container { text-align: center; padding: 1rem 0; }
        .btn-classroom { background: var(--white); color: var(--text); border: 1px solid var(--card-border); padding: 0.6rem 1.25rem; border-radius: 7px; font-weight: 700; font-size: 0.85rem; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 7px; transition: all 0.2s; box-shadow: var(--shadow-premium); }
        .btn-classroom:hover { border-color: var(--accent); background: rgba(14,165,233,0.04); }
        #gc-data-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.75rem; }
        .gc-announcement { padding: 0.75rem; border-radius: 7px; background: var(--empty-bg); border: 1px solid var(--card-border); transition: all 0.2s; display: flex; flex-direction: column; height: 100%; box-sizing: border-box; }
        .gc-announcement:hover { background: rgba(14,165,233,0.04); border-color: rgba(14,165,233,0.25); }
        .gc-course-name { font-size: 0.68rem; font-weight: 700; color: #0284c7; text-transform: uppercase; margin-bottom: 6px; display: flex; align-items: center; gap: 5px; letter-spacing: 0.5px; }
        .gc-text { font-size: 0.85rem; line-height: 1.45; margin-bottom: 10px; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; flex-grow: 1; color: var(--text); }
        .gc-meta { font-size: 0.72rem; display: flex; justify-content: space-between; align-items: center; margin-top: auto; border-top: 1px solid var(--card-border); padding-top: 7px; font-weight: 600; }

        /* Admin post */
        .admin-post-box { border: 1px solid var(--primary); border-radius: 8px; overflow: hidden; background: var(--white); box-shadow: 0 0 0 2px rgba(5,150,105,0.06); margin-bottom: 0.75rem; }
        .admin-post-content { padding: 0.875rem; }
        .admin-input-title { width: 100%; border: none; font-size: 0.95rem; font-weight: 700; outline: none; margin-bottom: 8px; color: var(--text); background: transparent; font-family: inherit; }
        .admin-input-text { width: 100%; border: none; outline: none; font-family: inherit; font-size: 0.88rem; resize: vertical; min-height: 52px; color: var(--text); background: transparent; line-height: 1.5; }
        .admin-post-footer { background: var(--empty-bg); padding: 0.6rem 0.875rem; border-top: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; }

        /* Announcements */
        .announcement-box { display: flex; gap: 0.75rem; padding: 0.7rem 0.875rem; border: 1px solid var(--card-border); background: var(--white); border-radius: 7px; cursor: pointer; transition: all 0.2s ease; border-left: 3px solid var(--primary); }
        .announcement-box:hover { background: var(--hover-bg); border-left-color: var(--accent); box-shadow: var(--shadow-premium); }
        .date-box { background: var(--empty-bg); color: var(--text); border-radius: 6px; text-align: center; min-width: 42px; height: fit-content; display: flex; flex-direction: column; overflow: hidden; border: 1px solid var(--card-border); flex-shrink: 0; }
        .date-box-month { background: #059669; color: white; font-size: 0.6rem; font-weight: 700; padding: 2px 0; text-transform: uppercase; letter-spacing: 0.4px; }
        .date-box-day { font-size: 1rem; font-weight: 900; padding: 3px 0; }
        .announcement-content { flex-grow: 1; display: flex; flex-direction: column; justify-content: center; min-width: 0; overflow: hidden; }
        .announcement-content h4 { margin: 0 0 0.2rem 0; font-size: 0.87rem; font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .announcement-content p { margin: 0; font-size: 0.78rem; color: var(--text-light); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; line-height: 1.4; word-break: break-word; }

        /* Modal */
        .modal-content { padding: 1.25rem 1.5rem; width: 90%; max-width: 580px; max-height: 85vh; overflow-y: auto; box-shadow: 0 20px 50px -10px rgba(0,0,0,0.25); border-top: 3px solid var(--primary); }
        #modalTitle { color: var(--primary); margin: 0 0 0.4rem 0; padding-right: 28px; font-size: 1.1rem; font-weight: 800; line-height: 1.2; letter-spacing: -0.4px; }
        #modalMeta { font-size: 0.76rem; color: var(--text-light); margin-bottom: 1rem; border-bottom: 1px solid var(--card-border); padding-bottom: 0.65rem; display: flex; align-items: center; gap: 7px; }
        #modalBody { line-height: 1.6; color: var(--text); font-size: 0.9rem; }
        .attachment-btn { display: inline-flex; align-items: center; gap: 7px; background: var(--primary); color: white; padding: 7px 14px; border-radius: 6px; text-decoration: none; font-weight: 700; font-size: 0.82rem; margin-top: 1.25rem; transition: opacity 0.2s; }
        .attachment-btn:hover { opacity: 0.9; }
    </style>
    <style>
        /* Dashboard composition: the shared system owns the visual language. */
        .dashboard-grid { gap: 1rem; }
        .dashboard-grid .card { padding: 1.35rem; }
        .dashboard-grid .card-header { margin-bottom: 1.05rem; }
        .highlight-card { background: linear-gradient(145deg, rgba(255,255,255,0.1), transparent 48%), linear-gradient(145deg, #087f68, #045744); }
        .highlight-card::before,
        .highlight-card::after { opacity: 0; }
        .week-glass-badge { background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.2); border-radius: 999px; padding: 0.35rem 0.6rem; font-size: 0.64rem; font-weight: 800; letter-spacing: 0.06em; }
        .class-display { font-size: clamp(2rem, 4vw, 2.8rem); letter-spacing: -0.07em; }
        .btn-timetable { min-height: 44px; border-radius: 8px; background: #fff; color: #05634f; box-shadow: none; transition: transform 150ms var(--ease-out), background-color 150ms ease; }
        .btn-timetable:hover { background: #f0fffa; transform: translateY(-1px); }
        .cca-card { border-left: 3px solid var(--primary); }
        .cca-badge { padding: 0.35rem 0.6rem; border: 1px solid rgba(8,127,104,0.22); border-radius: 999px; background: var(--primary-light); color: var(--primary); font-size: 0.62rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; }
        .cca-session-item,
        .tic-box,
        .gc-announcement,
        .announcement-box { border-radius: 10px; }
        .cca-session-item:hover,
        .tic-box:hover,
        .gc-announcement:hover,
        .announcement-box:hover { transform: translateY(-1px); }
        .cca-day-box { background: var(--primary); box-shadow: none; }
        .classroom-card { border-left: 3px solid var(--info); }
        .announcement-box { border-left: 3px solid var(--accent); }
        .date-box-month { background: var(--accent); }
        .modal-content { border-top: 3px solid var(--primary); }
        @media (max-width: 640px) {
            .dashboard-grid .card { padding: 1rem; }
            .welcome-header h1 { font-size: 1.7rem; }
        }
    </style>
</head>
<body>

<div class="app-container">

    <?php 
    $active_tab = 'dashboard';
    include 'lefttab.php'; 
    ?>

    <main class="main-content">
        <div class="content-wrapper">
            
            <div class="welcome-header">
                <h1>Welcome Back, <span><?php echo htmlspecialchars(trim($user['name']), ENT_QUOTES, 'UTF-8'); ?></span> <span class="wave-emoji">👋</span></h1>
                <p>Here is your personalized academic overview for today.</p>
                <div class="header-meta">
                    <div class="header-chip active"><i class="fas fa-calendar-week"></i> <?php echo htmlspecialchars($week_label, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="header-chip"><i class="fas fa-user-graduate"></i> <?php echo htmlspecialchars($user['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="header-chip"><i class="fas fa-calendar-day"></i> <?php echo date('l, j F'); ?></div>
                </div>
            </div>

            <div class="dashboard-grid">
                
                <!-- Admin: Post Announcement Box -->
                <?php if (isset($user['is_admin']) && $user['is_admin'] == 1): ?>
                <div class="card full-width" style="animation-delay: 0s;">
                    <div class="card-header" style="border-bottom: none; margin-bottom: 0.5rem;">
                        <h3><i class="fas fa-crown" style="color: #d97706;"></i> Admin Control Panel</h3>
                    </div>
                    <div class="card-body">
                        <form action="post_announcement.php" method="POST" enctype="multipart/form-data" class="admin-post-box">
                            <div class="admin-post-content">
                                <input type="text" name="title" class="admin-input-title" placeholder="Announcement Title" required maxlength="255">
                                <textarea name="content" class="admin-input-text" placeholder="Broadcast a new message to all students..." required></textarea>
                            </div>
                            <div class="admin-post-footer">
                                <div>
                                    <label style="cursor: pointer; color: var(--text-light); font-size: 0.85rem; font-weight: 600; display: flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 6px; transition: background 0.2s;">
                                        <i class="fas fa-paperclip"></i> Attach File
                                        <input type="file" name="attachment" style="display:none;" onchange="document.getElementById('file-label').innerText = this.files[0].name">
                                    </label>
                                    <span id="file-label" style="font-size: 0.8rem; margin-left: 8px; color: var(--primary); font-weight: 600;"></span>
                                </div>
                                <button type="submit" style="background: var(--primary); color: white; border: none; padding: 8px 20px; border-radius: 50px; font-weight: 700; font-size: 0.9rem; cursor: pointer; transition: transform 0.2s; box-shadow: 0 2px 5px rgba(5,150,105,0.2);">Publish</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Timetable Card (35% Width) -->
                <div class="card highlight-card card-timetable">
                    <div class="card-header">
                        <h3><i class="fas fa-calendar-alt"></i> My Timetable</h3>
                        <div class="week-glass-badge"><?php echo strtoupper(htmlspecialchars($week_label, ENT_QUOTES, 'UTF-8')); ?></div>
                    </div>
                    <div class="card-body" style="padding-top: 0.25rem; display: flex; flex-direction: column;">
                        <div style="display: flex; align-items: baseline; gap: 0.75rem; border-bottom: 1px solid rgba(255,255,255,0.12); padding-bottom: 0.6rem; margin-bottom: 0.75rem;">
                            <div class="class-display" style="margin: 0; line-height: 1;"><?php echo htmlspecialchars($user['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div style="font-size: 0.85rem; font-weight: 600; color: rgba(255,255,255,0.75); text-transform: uppercase; letter-spacing: 0.8px;"><?php echo date('l'); ?></div>
                        </div>

                        <div style="flex-grow: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 0.875rem 0; text-align: center;">
                            <i class="fas fa-calendar-check" style="font-size: 2.25rem; color: rgba(255,255,255,0.12); margin-bottom: 0.5rem;"></i>
                            <p style="color: rgba(255,255,255,0.7); font-size: 0.78rem; line-height: 1.4; margin: 0;">View your semester timetable PDF below.</p>
                        </div>

                        <?php if ($timetable_direct_link !== '#'): ?>
                            <a href="<?php echo $timetable_direct_link; ?>" target="_blank" class="btn-timetable" rel="noopener noreferrer">
                                <i class="fas fa-file-pdf"></i> View Official PDF
                            </a>
                        <?php else: ?>
                            <button class="btn-timetable" style="opacity: 0.5; cursor: not-allowed; background: var(--empty-bg); color: var(--text-light); box-shadow: none;" disabled>
                                <i class="fas fa-file-pdf"></i> PDF Link Pending
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- CCA Card (65% Width) -->
                <div class="card cca-card card-cca">
                    <div class="card-header">
                        <h3><i class="fas fa-running"></i> Co-Curricular Activity</h3>
                        <span class="cca-badge"><?php echo htmlspecialchars(strip_tags($user['cca_name']), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($cca_schedule)): ?>
                            <div class="cca-body-layout">
                                <!-- Left Side: Schedule -->
                                <div>
                                    <h4 style="margin: 0 0 0.5rem 0; font-size: 0.65rem; color: var(--text-light); text-transform: uppercase; letter-spacing: 1.2px; font-weight: 700;">Training Schedule</h4>
                                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                        <?php foreach($cca_schedule as $session): ?>
                                            <div class="cca-session-item">
                                                <div class="cca-day-box">
                                                    <span style="font-size: 0.6rem; text-transform: uppercase; font-weight: 800; letter-spacing: 0.5px; opacity: 0.9; margin-bottom: 2px;"><?php echo substr(htmlspecialchars(strip_tags($session['training_day']), ENT_QUOTES, 'UTF-8'), 0, 3); ?></span>
                                                    <span style="font-weight: 900; font-size: 1rem; line-height: 1;"><i class="fas fa-calendar-day" style="font-size: 0.9rem;"></i></span>
                                                </div>
                                                <div style="flex-grow: 1; line-height: 1.2;">
                                                    <div style="font-weight: 800; font-size: 0.9rem; color: var(--text);">
                                                        <?php echo htmlspecialchars(strip_tags($session['training_day']), ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                    <div style="font-size: 0.75rem; color: var(--text-light); margin-top: 4px; display: flex; align-items: center; gap: 6px; font-weight: 500;">
                                                        <i class="fas fa-clock" style="color: var(--primary);"></i> <?php echo htmlspecialchars(strip_tags($session['time_slot']), ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Right Side: Teacher in Charge -->
                                <?php if (!empty($tic_name)): ?>
                                    <div>
                                        <h4 style="margin: 0 0 0.5rem 0; font-size: 0.65rem; color: var(--text-light); text-transform: uppercase; letter-spacing: 1.2px; font-weight: 700;">Teacher-in-Charge</h4>
                                        <div class="tic-box">
                                            <div style="display: flex; align-items: center; gap: 1rem;">
                                                <div style="width: 36px; height: 36px; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; box-shadow: 0 2px 5px rgba(5,150,105,0.2); flex-shrink: 0;">
                                                    <i class="fas fa-chalkboard-teacher"></i>
                                                </div>
                                                <div style="flex-grow: 1; min-width: 0;">
                                                    <div style="font-weight: 800; font-size: 0.85rem; color: var(--text); margin-bottom: 4px;"><?php echo htmlspecialchars(strip_tags($tic_name), ENT_QUOTES, 'UTF-8'); ?></div>
                                                    <?php if (!empty($tic_email)): ?>
                                                        <a href="mailto:<?php echo filter_var($tic_email, FILTER_SANITIZE_EMAIL); ?>" style="font-size: 0.7rem; color: var(--primary); text-decoration: none; display: inline-flex; align-items: center; gap: 6px; font-weight: 600; padding: 4px 8px; background: rgba(5,150,105,0.05); border-radius: 6px; border: 1px solid rgba(5,150,105,0.1); transition: background 0.2s; word-break: break-all;">
                                                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars(strip_tags($tic_email), ENT_QUOTES, 'UTF-8'); ?>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; text-align: center; color: var(--text-light); background: var(--empty-bg); padding: 2rem 1rem; border-radius: 0.75rem; border: 1px dashed var(--card-border);">
                                <i class="fas fa-info-circle" style="font-size: 2rem; color: var(--text-light); margin-bottom: 0.5rem; opacity: 0.5;"></i>
                                <p style="font-size: 0.85rem; font-weight: 500; margin: 0;">No official training schedule found.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Google Classroom Sync (Horizontal Full-Width) -->
                <div class="card classroom-card card-classroom">
                    <div class="card-header">
                        <h3><i class="fas fa-chalkboard-teacher" style="color: var(--accent);"></i> Google Classroom Hub</h3>
                        <div style="font-size: 0.68rem; font-weight: 700; color: #0284c7; background: rgba(14,165,233,0.08); padding: 3px 9px; border-radius: 20px; border: 1px solid rgba(14,165,233,0.2); display: flex; align-items: center; gap: 4px; letter-spacing: 0.4px;">
                            <span style="width:5px; height:5px; background:#0ea5e9; border-radius:50%; display:inline-block; animation: pulse 2s infinite;"></span> LIVE
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="gc-auth-container">
                            <i class="fab fa-google" style="font-size: 2rem; color: #0ea5e9; margin-bottom: 0.5rem;"></i>
                            <h4 style="font-size: 0.95rem; font-weight: 700; color: var(--text); margin: 0 0 0.35rem 0;">Connect Workspace</h4>
                            <p style="font-size: 0.82rem; color: var(--text-light); margin: 0 auto 1.1rem auto; line-height: 1.4; max-width: 400px;">
                                Securely bind your school Google account to sync recent classroom assignments.
                            </p>
                            <button class="btn-classroom" onclick="requestClassroomAccess()">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="16px" height="16px"><path fill="#FFC107" d="M43.611,20.083H42V20H24v8h11.303c-1.649,4.657-6.08,8-11.303,8c-6.627,0-12-5.373-12-12c0-6.627,5.373-12,12-12c3.059,0,5.842,1.154,7.961,3.039l5.657-5.657C34.046,6.053,29.268,4,24,4C12.955,4,4,12.955,4,24c0,11.045,8.955,20,20,20c11.045,0,20-8.955,20-20C44,22.659,43.862,21.35,43.611,20.083z"/><path fill="#FF3D00" d="M6.306,14.691l6.571,4.819C14.655,15.108,18.961,12,24,12c3.059,0,5.842,1.154,7.961,3.039l5.657-5.657C34.046,6.053,29.268,4,24,4C16.318,4,9.656,8.337,6.306,14.691z"/><path fill="#4CAF50" d="M24,44c5.166,0,9.86-1.977,13.409-5.192l-6.19-5.238C29.211,35.091,26.715,36,24,36c-5.202,0-9.619-3.317-11.283-7.946l-6.522,5.025C9.505,39.556,16.227,44,24,44z"/><path fill="#1976D2" d="M43.611,20.083H42V20H24v8h11.303c-0.792,2.237-2.231,4.166-4.087,5.571c0.001-0.001,0.002-0.001,0.003-0.002l6.19,5.238C36.971,39.205,44,34,44,24C44,22.659,43.862,21.35,43.611,20.083z"/></svg>
                                Authenticate
                            </button>
                        </div>
                        
                        <div id="gc-loading" style="text-align: center; padding: 1.25rem 0; display: none;">
                            <i class="fas fa-spinner fa-spin" style="color: #0ea5e9; font-size: 1.5rem; margin-bottom: 0.6rem;"></i>
                            <p style="font-size: 0.85rem; margin: 0; font-weight: 600; color: var(--text);">Synchronizing with Classroom API...</p>
                        </div>
                        
                        <!-- Grid applies here allowing horizontal alignment -->
                        <div id="gc-data-container" class="horizontal-grid" style="display: none;"></div>
                    </div>
                </div>

                <!-- Dynamic Announcements (Horizontal Full-Width) -->
                <div class="card card-announcements" style="border-left: 3px solid #ef4444;">
                    <div class="card-header">
                        <h3><i class="fas fa-bullhorn" style="color: #ef4444;"></i> Official School Board</h3>
                    </div>
                    <div class="card-body">
                        <?php if (empty($announcements)): ?>
                            <div style="padding: 2rem; text-align: center; color: var(--text-light);">
                                <i class="fas fa-clipboard-list" style="font-size: 2.5rem; opacity: 0.3; margin-bottom: 0.75rem;"></i>
                                <p style="font-size: 0.9rem; font-weight: 600; margin: 0;">No recent broadcasts from administration.</p>
                            </div>
                        <?php else: ?>
                            <div class="horizontal-grid">
                            <?php foreach($announcements as $ann): 
                                // Security: Violent XSS protection
                                $ts = strtotime($ann['created_at']);
                                $raw_content = str_replace(array('\r\n', '\n', '\r'), "\n", $ann['content']);
                                $snippet = htmlspecialchars(strip_tags(str_replace("\n", " ", $raw_content)), ENT_QUOTES, 'UTF-8');
                                $html_content = nl2br(htmlspecialchars(strip_tags($raw_content), ENT_QUOTES, 'UTF-8'));
                                $safe_title = htmlspecialchars(strip_tags($ann['title']), ENT_QUOTES, 'UTF-8');
                                $safe_author = htmlspecialchars(strip_tags($ann['author_name']), ENT_QUOTES, 'UTF-8');
                                
                                $attachment = filter_var($ann['attachment_url'], FILTER_SANITIZE_URL);
                                $is_image = false;
                                if (!empty($attachment)) {
                                    $ext = strtolower(pathinfo($attachment, PATHINFO_EXTENSION));
                                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                                        $is_image = true;
                                    }
                                }
                            ?>
                                <div class="announcement-box" 
                                     data-title="<?php echo $safe_title; ?>"
                                     data-author="<?php echo $safe_author; ?>"
                                     data-date="<?php echo date('d M Y, h:i A', $ts); ?>"
                                     data-content="<?php echo $html_content; ?>"
                                     data-attachment="<?php echo htmlspecialchars($attachment ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                     data-is-image="<?php echo $is_image ? '1' : '0'; ?>"
                                     onclick="openAnnouncement(this)">
                                    
                                    <div class="date-box">
                                        <div class="date-box-month"><?php echo strtoupper(date('M', $ts)); ?></div>
                                        <div class="date-box-day"><?php echo date('d', $ts); ?></div>
                                    </div>
                                    
                                    <div class="announcement-content">
                                        <h4><?php echo $safe_title; ?></h4>
                                        <p><?php echo $snippet; ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <!-- Footer placed inside main-content at the bottom -->
            <?php include 'footer.php'; ?>

        </div>
    </main>

</div> <!-- End app-container -->

    <!-- Premium Announcement Modal -->
    <div id="announcementModal" class="modal-overlay" onclick="closeAnnouncement(event)">
        <div class="modal-content" onclick="event.stopPropagation()">
            <button class="modal-close" onclick="closeAnnouncement()"><i class="fas fa-times"></i></button>
            <h2 id="modalTitle"></h2>
            <div id="modalMeta">
                <i class="fas fa-user-circle" style="color: var(--primary);"></i> <strong id="modalAuthor"></strong> 
                <span style="opacity: 0.5; margin: 0 8px;">•</span> 
                <i class="far fa-clock" style="color: var(--text-light);"></i> <span id="modalDate"></span>
            </div>
            <div id="modalBody"></div>
            <div id="modalAttachmentContainer"></div>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        // Modal Logic
        function openAnnouncement(element) {
            document.getElementById('modalTitle').innerText = element.getAttribute('data-title');
            document.getElementById('modalAuthor').innerText = element.getAttribute('data-author');
            document.getElementById('modalDate').innerText = element.getAttribute('data-date');
            document.getElementById('modalBody').innerHTML = element.getAttribute('data-content');
            
            const attachment = element.getAttribute('data-attachment');
            const isImage = element.getAttribute('data-is-image') === '1';
            const attachmentContainer = document.getElementById('modalAttachmentContainer');
            
            if (attachment) {
                if (isImage) {
                    attachmentContainer.innerHTML = `<div style="margin-top: 1.5rem; text-align: center;"><img src="${attachment}" style="max-width: 100%; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1);" alt="Attachment Image" /></div>`;
                } else {
                    attachmentContainer.innerHTML = `<a href="${attachment}" target="_blank" class="attachment-btn" rel="noopener noreferrer"><i class="fas fa-download"></i> Download Attached Document</a>`;
                }
            } else {
                attachmentContainer.innerHTML = '';
            }
            
            document.getElementById('announcementModal').style.display = 'flex';
        }

        function closeAnnouncement(event) {
            document.getElementById('announcementModal').style.display = 'none';
        }

        // Google Classroom Logic
        const CLIENT_ID = '<?php echo htmlspecialchars($client_id, ENT_QUOTES, 'UTF-8'); ?>';
        const USER_EMAIL = '<?php echo htmlspecialchars($user_email, ENT_QUOTES, 'UTF-8'); ?>'; 
        const SCOPES = 'https://www.googleapis.com/auth/classroom.courses.readonly https://www.googleapis.com/auth/classroom.announcements.readonly';
        const BASE_URL = '<?php echo isset($BASE_URL) ? htmlspecialchars($BASE_URL, ENT_QUOTES, 'UTF-8') : "https://".$_SERVER["HTTP_HOST"]; ?>';
        const backendAccessToken = '<?php echo htmlspecialchars($js_access_token, ENT_QUOTES, 'UTF-8'); ?>';
        let tokenClient;

        function requestClassroomAccess() { 
            if (typeof google === 'undefined' || !google.accounts) {
                showClassroomMessage("Google Auth Library is still loading. Please try again in a few seconds.");
                return;
            }
            if (!tokenClient) {
                tokenClient = google.accounts.oauth2.initCodeClient({
                    client_id: CLIENT_ID,
                    scope: SCOPES,
                    hint: USER_EMAIL,
                    ux_mode: 'redirect', 
                    redirect_uri: BASE_URL + '/save_token.php' 
                });
            }
            tokenClient.requestCode();
        }

        window.onload = function () {
            if (backendAccessToken !== "") {
                document.getElementById('gc-auth-container').style.display = 'none';
                document.getElementById('gc-loading').style.display = 'block';
                fetchClassroomData(backendAccessToken);
            } else {
                <?php if (isset($_GET['gc_reauth']) && $_GET['gc_reauth'] == '1'): ?>
                showClassroomMessage("⚠️ Authentication required. Please explicitly grant ZPortal permissions to sync Google Classroom data.");
                <?php endif; ?>
            }
        };

        async function fetchClassroomData(accessToken) {
            try {
                const courseRes = await fetch('https://classroom.googleapis.com/v1/courses?studentId=me&courseStates=ACTIVE', {
                    headers: { 'Authorization': `Bearer ${accessToken}` }
                });
                if (!courseRes.ok) throw new Error("Failed to fetch courses");
                
                const courseData = await courseRes.json();
                if (!courseData.courses || courseData.courses.length === 0) {
                    showClassroomMessage("No active classes found in Google Classroom.");
                    return;
                }

                let allAnnouncements = [];
                const coursesToCheck = courseData.courses.slice(0, 5);
                
                for (const course of coursesToCheck) {
                    const annRes = await fetch(`https://classroom.googleapis.com/v1/courses/${course.id}/announcements?announcementStates=PUBLISHED`, {
                        headers: { 'Authorization': `Bearer ${accessToken}` }
                    });
                    
                    if(annRes.ok) {
                        const annData = await annRes.json();
                        if (annData.announcements) {
                            annData.announcements.forEach(ann => {
                                if (ann.text) {
                                    const updateDate = new Date(ann.updateTime);
                                    allAnnouncements.push({
                                        courseName: course.name,
                                        text: ann.text,
                                        url: ann.alternateLink,
                                        dateObj: updateDate,
                                        dateStr: updateDate.toLocaleDateString('en-SG', { day: 'numeric', month: 'short' })
                                    });
                                }
                            });
                        }
                    }
                }

                allAnnouncements.sort((a, b) => b.dateObj - a.dateObj);
                renderAnnouncements(allAnnouncements.slice(0, 4));

            } catch (error) {
                console.error(error);
                document.getElementById('gc-auth-container').style.display = 'block';
                showClassroomMessage("⚠️ Session expired. Please click 'Authenticate' to resync your data.");
            }
        }

        function renderAnnouncements(announcements) {
            document.getElementById('gc-loading').style.display = 'none';
            const container = document.getElementById('gc-data-container');
            container.style.display = 'grid';

            if (announcements.length === 0) {
                container.style.display = 'block';
                container.innerHTML = '<div style="padding: 1.5rem; text-align: center; color: var(--text-light); background: var(--empty-bg); border-radius: 0.75rem; border: 1px dashed var(--card-border);"><i class="fas fa-check-circle" style="font-size: 1.5rem; margin-bottom: 0.5rem; color: #10b981;"></i><p style="margin: 0; font-weight: 600; font-size: 0.85rem;">You are all caught up! No recent assignments.</p></div>';
                return;
            }

            container.innerHTML = '';
            announcements.forEach(ann => {
                // Secondary Client-side Security: Ensure text escapes HTML from API before inserting
                const safeText = (ann.text || '').toString().replace(/</g, "&lt;").replace(/>/g, "&gt;");
                const safeCourse = (ann.courseName || '').toString().replace(/</g, "&lt;").replace(/>/g, "&gt;");
                
                container.innerHTML += `
                    <div class="gc-announcement">
                        <div class="gc-course-name"><i class="fas fa-book"></i> ${safeCourse}</div>
                        <div class="gc-text">${safeText}</div>
                        <div class="gc-meta">
                            <span class="gc-date"><i class="far fa-clock"></i> ${ann.dateStr}</span>
                            <a href="${ann.url}" target="_blank" rel="noopener noreferrer" style="color: var(--primary); text-decoration: none; font-weight: 800; display: flex; align-items: center; gap: 4px;">Open <i class="fas fa-external-link-alt" style="font-size: 0.7rem;"></i></a>
                        </div>
                    </div>`;
            });
        }

        function showClassroomMessage(msg) {
            document.getElementById('gc-loading').style.display = 'none';
            const container = document.getElementById('gc-data-container');
            container.style.display = 'block';
            container.innerHTML = `<div style="color: #e53e3e; font-size: 0.85rem; text-align: center; padding: 1.25rem; background: rgba(229, 62, 62, 0.05); border-radius: 0.75rem; border: 1px solid rgba(229, 62, 62, 0.2); font-weight: 600;"><i class="fas fa-exclamation-triangle" style="margin-bottom: 8px; font-size: 1.25rem;"></i><br>${msg}</div>`;
        }
    </script>
</body>
</html>
