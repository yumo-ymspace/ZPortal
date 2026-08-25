<?php
session_start();
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

// Security: Check login & Strict Integer Cast
if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']); 

// Security: Use Prepared Statements for user fetch
$stmt_user = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }

// =========================================================================================
// ⚡ SECURE AJAX TIME SYNC ENDPOINT
// =========================================================================================
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_time') {
    header('Content-Type: application/json');
    // We return slashes (Y/m/d) to force Javascript to read it as face-value local time, neutralizing TZ bugs.
    echo json_encode(['status' => 'success', 'datetime' => date('Y/m/d H:i:s')]);
    exit;
}

// =========================================================================================
// 🛡️ SECURE POST HANDLER (CSRF PROTECTION & SANITIZATION)
// =========================================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    
    // 1. STRICT ORIGIN CHECK: Block Cross-Site Request Forgery (CSRF) attempts
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die("Security Error: Invalid Request Origin. Action Blocked.");
    }

    $action = $_POST['action'];
    
    if ($action === 'delete' && isset($_POST['event_id'])) {
        $eid = intval($_POST['event_id']);
        // Security: Lock deletion to the authenticated user's ID
        $stmt = $conn->prepare("DELETE FROM calendar_events WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $eid, $uid);
        $stmt->execute();
        header("Location: /calendar");
        exit();
        
    } elseif ($action === 'edit' && isset($_POST['event_id'])) {
        $eid = intval($_POST['event_id']);
        $edate = $_POST['event_date'];
        
        // Security: Violent Sanitization & Length Cap
        $etitle = trim(htmlspecialchars(strip_tags($_POST['event_title'] ?? ''), ENT_QUOTES, 'UTF-8'));
        if (mb_strlen($etitle) > 150) $etitle = mb_substr($etitle, 0, 150);
        
        // Security: CSS Injection Prevention (Must be exact hex)
        $raw_color = $_POST['event_color'] ?? '#059669';
        $ecolor = preg_match('/^#[a-fA-F0-9]{6}$/', $raw_color) ? $raw_color : '#059669';
        
        // Security: Validate date format
        if (!empty($etitle) && preg_match("/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/", $edate)) {
            $stmt = $conn->prepare("UPDATE calendar_events SET event_date=?, event_title=?, event_color=? WHERE id=? AND user_id=?");
            $stmt->bind_param("sssii", $edate, $etitle, $ecolor, $eid, $uid);
            $stmt->execute();
        }
        header("Location: /calendar");
        exit();
        
    } elseif ($action === 'add') {
        $edate = $_POST['event_date'];
        
        // Security: Violent Sanitization & Length Cap
        $etitle = trim(htmlspecialchars(strip_tags($_POST['event_title'] ?? ''), ENT_QUOTES, 'UTF-8'));
        if (mb_strlen($etitle) > 150) $etitle = mb_substr($etitle, 0, 150);
        
        // Security: CSS Injection Prevention
        $raw_color = $_POST['event_color'] ?? '#059669';
        $ecolor = preg_match('/^#[a-fA-F0-9]{6}$/', $raw_color) ? $raw_color : '#059669';

        if (!empty($etitle) && preg_match("/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/", $edate)) {
            $stmt = $conn->prepare("INSERT INTO calendar_events (user_id, event_date, event_title, event_color) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $uid, $edate, $etitle, $ecolor);
            $stmt->execute();
        }
        header("Location: /calendar");
        exit();
    }
}
// =========================================================================================

// --- FETCH PERSONAL EVENTS SAFELY ---
$personal_events = [];
$check_events_table = $conn->query("SHOW TABLES LIKE 'calendar_events'");
if ($check_events_table && $check_events_table->num_rows > 0) {
    $stmt = $conn->prepare("SELECT id, event_date, event_title, event_color FROM calendar_events WHERE user_id = ? AND YEAR(event_date) = 2026");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    while($row = $res->fetch_assoc()) {
        // Ensure strictly safe output for JSON injection
        $row['event_title'] = htmlspecialchars(htmlspecialchars_decode($row['event_title'], ENT_QUOTES), ENT_QUOTES, 'UTF-8');
        $personal_events[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Calendar - ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="/assets/css/zportal.css">

    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>

    <style>
        /* Calendar card */
        .calendar-card {
            background: var(--white);
            backdrop-filter: none; -webkit-backdrop-filter: none;
            border-radius: 10px;
            box-shadow: var(--shadow-premium);
            padding: 1.25rem;
            border: 1px solid var(--card-border);
            transition: background-color 0.3s, border-color 0.3s;
            animation: fadeIn 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) forwards; opacity: 0;
        }
        .calendar-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 1rem; }
        .calendar-header h2 { margin: 0; font-size: 1.2rem; color: var(--text); font-weight: 800; letter-spacing: -0.4px; display: flex; align-items: center; gap: 8px; }
        .header-controls { display: flex; align-items: center; gap: 0.875rem; flex-wrap: wrap; }

        .calendar-view-toggle {
            display: flex; background: var(--empty-bg); border-radius: 50px;
            padding: 3px; border: 1px solid var(--card-border);
        }
        .calendar-view-toggle button {
            background: transparent; border: none; padding: 5px 14px; border-radius: 50px;
            font-size: 0.82rem; font-weight: 700; color: var(--text-light); cursor: pointer;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); font-family: inherit;
        }
        .calendar-view-toggle button.active { background: var(--white); color: var(--primary); box-shadow: 0 2px 6px rgba(0,0,0,0.06); }

        .calendar-nav { display: flex; gap: 0.4rem; }
        .calendar-nav-btn {
            background: var(--white); border: 1px solid var(--card-border); width: 34px; height: 34px;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            color: var(--text); font-size: 0.875rem; cursor: pointer; transition: all 0.2s ease;
        }
        .calendar-nav-btn:hover { background: var(--primary); color: white; transform: translateY(-1px); box-shadow: 0 3px 8px rgba(5,150,105,0.2); border-color: var(--primary); }

        .calendar-grid-wrapper { border: 1px solid var(--card-border); border-radius: 8px; overflow: hidden; }

        /* Month Grid */
        .calendar-grid { display: grid; grid-template-columns: 50px repeat(7, 1fr); background: var(--card-border); gap: 1px; transition: all 0.3s ease; }
        .day-header { background: var(--empty-bg); padding: 0.75rem 0; text-align: center; font-weight: 800; font-size: 0.75rem; color: var(--text-light); text-transform: uppercase; letter-spacing: 0.5px; }
        .week-label-cell { background: var(--hover-bg); color: var(--primary-dark); font-weight: 800; font-size: 0.65rem; display: flex; align-items: center; justify-content: center; text-align: center; line-height: 1.4; text-transform: uppercase; border-right: 1px solid var(--card-border); }
        .calendar-cell { background: var(--white); min-height: 90px; padding: 0.4rem; display: flex; flex-direction: column; transition: background 0.15s; cursor: pointer; position: relative; }
        .calendar-cell:hover { background: var(--hover-bg); }
        .calendar-cell.empty { background: var(--empty-bg); opacity: 0.6; cursor: default; }
        .calendar-cell.empty:hover { box-shadow: none; background: var(--empty-bg); }
        .calendar-cell.is-holiday { background: var(--holiday-bg); }
        .calendar-cell.is-break { background: var(--break-bg); }
        .cell-date-wrapper { display: flex; flex-direction: column; align-items: center; }
        .day-name-mobile { display: none; }
        .date-num { font-weight: 800; font-size: 0.9rem; color: var(--text); display: inline-block; width: 26px; height: 26px; line-height: 26px; text-align: center; border-radius: 50%; margin-bottom: 0.2rem; transition: all 0.2s; }
        .calendar-cell.today .date-num { background: linear-gradient(135deg, var(--primary), var(--accent)); color: white; box-shadow: 0 3px 8px rgba(5,150,105,0.3); }
        .holiday-label { background: rgba(229,62,62,0.08); color: #e53e3e; font-size: 0.6rem; font-weight: 800; padding: 2px 5px; border-radius: 4px; margin-top: auto; border: 1px solid rgba(229,62,62,0.15); text-align: center; line-height: 1.2; margin-bottom: 2px; }
        .break-label { background: rgba(59,130,246,0.08); color: #3b82f6; font-size: 0.6rem; font-weight: 800; padding: 2px 5px; border-radius: 4px; margin-top: auto; border: 1px solid rgba(59,130,246,0.15); text-align: center; line-height: 1.2; margin-bottom: 2px; }
        .events-container { display: flex; flex-direction: column; gap: 3px; margin-top: 3px; flex-grow: 1; }
        .personal-event { color: white; font-size: 0.68rem; font-weight: 700; padding: 2px 5px; border-radius: 3px; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; line-height: 1.2; cursor: pointer; transition: transform 0.15s, filter 0.15s; }
        .personal-event:hover { filter: brightness(1.1); transform: scale(1.02); }

        /* Week mode */
        .calendar-grid.week-mode { display: flex; flex-direction: column; gap: 0; background: transparent; }
        .calendar-grid.week-mode .calendar-cell { flex-direction: row; align-items: flex-start; min-height: auto; padding: 1rem; border-bottom: 1px solid var(--card-border); background: var(--white); }
        .calendar-grid.week-mode .calendar-cell:last-child { border-bottom: none; }
        .calendar-grid.week-mode .cell-date-wrapper { width: 56px; flex-shrink: 0; border-right: 2px solid var(--empty-bg); margin-right: 1rem; padding-right: 0.875rem; display: flex; flex-direction: column; align-items: center; }
        .calendar-grid.week-mode .day-name-mobile { display: block; font-size: 0.7rem; font-weight: 800; color: var(--text-light); text-transform: uppercase; margin-bottom: 4px; text-align: center; letter-spacing: 0.5px; }
        .calendar-grid.week-mode .date-num { margin-bottom: 0; width: 34px; height: 34px; line-height: 34px; font-size: 1rem; }
        .calendar-grid.week-mode .events-container { flex-direction: column; flex-wrap: nowrap; gap: 6px; margin-top: 0; align-items: flex-start; width: 100%; }
        .calendar-grid.week-mode .personal-event { font-size: 0.82rem; padding: 5px 10px; border-radius: 6px; display: block; width: 100%; box-sizing: border-box; }
        .calendar-grid.week-mode .holiday-label, .calendar-grid.week-mode .break-label { font-size: 0.78rem; padding: 5px 10px; border-radius: 6px; margin: 0; display: block; width: 100%; box-sizing: border-box; text-align: left; }

        /* Event modal specifics */
        .event-modal { padding: 1.5rem; width: 90%; max-width: 420px; }
        .modal-close-btn { top: 1rem; right: 1rem; }
        .event-form-group { margin-bottom: 1rem; }
        .event-form-group label { display: block; font-weight: 700; margin-bottom: 0.4rem; font-size: 0.75rem; color: var(--text-light); text-transform: uppercase; letter-spacing: 0.5px; }
        .event-input { width: 100%; padding: 0.7rem 0.875rem; border: 1px solid var(--card-border); border-radius: 7px; font-size: 0.9rem; box-sizing: border-box; background: var(--empty-bg); color: var(--text); transition: border-color 0.2s, box-shadow 0.2s; font-family: inherit; outline: none; }
        .event-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(5,150,105,0.09); }
        .color-picker-container { display: flex; gap: 8px; margin-top: 4px; }
        .color-option { width: 28px; height: 28px; border-radius: 50%; cursor: pointer; border: 3px solid transparent; transition: transform 0.2s, box-shadow 0.2s; }
        .color-option:hover { transform: scale(1.15); }
        .color-option.selected { border-color: var(--text); transform: scale(1.15); box-shadow: 0 3px 6px rgba(0,0,0,0.15); }
        .btn-save-event { width: 100%; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; padding: 0.75rem; border: none; border-radius: 7px; font-weight: 700; font-size: 0.9rem; cursor: pointer; margin-top: 0.875rem; transition: transform 0.2s, box-shadow 0.2s; box-shadow: 0 3px 8px rgba(5,150,105,0.2); font-family: inherit; }
        .btn-save-event:hover { transform: translateY(-1px); box-shadow: 0 5px 12px rgba(5,150,105,0.3); }

        /* Date picker */
        .dp-card { background: var(--white); border-radius: 10px; overflow: hidden; width: 300px; box-shadow: 0 20px 40px -10px rgba(0,0,0,0.3); border: 1px solid var(--card-border); animation: slideDown 0.3s cubic-bezier(0.2, 0.8, 0.2, 1); }
        .dp-header { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; padding: 1.25rem; position: relative; overflow: hidden; }
        .dp-header::after { content: ''; position: absolute; top: -20px; right: -20px; width: 70px; height: 70px; background: rgba(255,255,255,0.08); border-radius: 50%; }
        .dp-header-year { font-size: 0.85rem; opacity: 0.85; margin-bottom: 0.2rem; font-weight: 700; }
        .dp-header-date { font-size: 1.6rem; font-weight: 900; letter-spacing: -0.5px; line-height: 1.1; }
        .dp-body { padding: 1rem; }
        .dp-nav { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; color: var(--text); font-weight: 800; font-size: 0.9rem; }
        .dp-nav button { background: var(--empty-bg); border: 1px solid var(--card-border); border-radius: 50%; width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; cursor: pointer; color: var(--text); transition: all 0.2s; font-family: inherit; }
        .dp-nav button:hover { background: var(--primary); color: white; border-color: var(--primary); }
        .dp-grid-header { display: grid; grid-template-columns: repeat(7, 1fr); text-align: center; font-size: 0.7rem; color: var(--text-light); margin-bottom: 0.4rem; font-weight: 700; letter-spacing: 0.4px; }
        .dp-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; text-align: center; }
        .dp-cell { cursor: pointer; color: var(--text); border-radius: 50%; width: 30px; height: 30px; line-height: 30px; padding: 0; margin: 0 auto; transition: all 0.15s; font-weight: 600; font-size: 0.85rem; }
        .dp-cell:hover:not(.empty) { background: var(--hover-bg); transform: scale(1.1); }
        .dp-cell.empty { cursor: default; }
        .dp-cell.selected { background: var(--primary); color: white; font-weight: 800; box-shadow: 0 3px 6px rgba(5,150,105,0.3); transform: scale(1.1); }
        .dp-actions { display: flex; justify-content: flex-end; gap: 0.5rem; margin-top: 1.25rem; }
        .dp-btn { background: var(--empty-bg); border: 1px solid var(--card-border); color: var(--text); font-weight: 700; cursor: pointer; padding: 0.5rem 1rem; border-radius: 6px; font-size: 0.82rem; transition: all 0.15s; font-family: inherit; }
        .dp-btn.primary { background: var(--primary); color: white; border-color: var(--primary); }
        .dp-btn:hover { transform: translateY(-1px); }

        @media (max-width: 768px) {
            .calendar-card { padding: 0.875rem; }
            .calendar-header { flex-direction: column; align-items: flex-start; }
            .header-controls { width: 100%; justify-content: space-between; }
            .calendar-grid { grid-template-columns: 36px repeat(7, 1fr); }
            .calendar-cell { min-height: 70px; padding: 0.2rem; }
            .day-header { font-size: 0.55rem; padding: 0.5rem 0; }
            .week-label-cell { font-size: 0.5rem; padding: 2px; }
            .date-num { font-size: 0.78rem; width: 20px; height: 20px; line-height: 20px; margin-bottom: 2px; }
            .holiday-label, .break-label { font-size: 0.48rem; padding: 1px 3px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
            .personal-event { font-size: 0.48rem; padding: 1px 3px; }
            .calendar-header h2 { font-size: 1.1rem; }
            .calendar-grid.week-mode .calendar-cell { padding: 0.875rem; }
            .calendar-grid.week-mode .cell-date-wrapper { width: 42px; margin-right: 0.875rem; padding-right: 0.625rem; }
            .calendar-grid.week-mode .day-name-mobile { font-size: 0.65rem; }
            .calendar-grid.week-mode .date-num { width: 30px; height: 30px; line-height: 30px; font-size: 0.95rem; }
            .calendar-grid.week-mode .events-container { gap: 6px; }
            .calendar-grid.week-mode .personal-event { font-size: 0.78rem; padding: 6px 10px; white-space: normal; display: block; width: 100%; box-sizing: border-box; }
            .calendar-grid.week-mode .holiday-label, .calendar-grid.week-mode .break-label { font-size: 0.72rem; padding: 6px 10px; width: 100%; box-sizing: border-box; text-align: left; }
        }
    </style>
</head>
<body>

<div class="app-container">

    <?php 
    $active_tab = 'calendar';
    include 'lefttab.php'; 
    ?>

    <main class="main-content">

        <div class="content-wrapper">
            
            <div class="header-area">
                <div class="header-text">
                    <h1><i class="far fa-calendar-alt" style="color: var(--primary);"></i> Master Planner</h1>
                    <p>Manage your events, holidays, and school terms efficiently.</p>
                </div>
            </div>
            
            <div class="calendar-card">
                <div class="calendar-header">
                    <h2 id="monthYearDisplay">Loading...</h2>
                    <div class="header-controls">
                        <div class="calendar-view-toggle">
                            <button id="btnMonthView" onclick="setViewMode('month')">Month</button>
                            <button id="btnWeekView" onclick="setViewMode('week')">Week</button>
                        </div>
                        
                        <div class="calendar-nav">
                            <button class="calendar-nav-btn" onclick="navigateCalendar(-1)"><i class="fas fa-chevron-left"></i></button>
                            <button class="calendar-nav-btn" onclick="navigateCalendar(1)"><i class="fas fa-chevron-right"></i></button>
                        </div>
                    </div>
                </div>

                <div class="calendar-grid-wrapper">
                    <!-- Days of Week Headers (Hidden in Week View) -->
                    <div class="calendar-grid" id="calendarHeaders" style="border-bottom: 1px solid var(--card-border); border-radius: 0;">
                        <div class="day-header" style="background: transparent;">Wk</div>
                        <div class="day-header">Sun</div>
                        <div class="day-header">Mon</div>
                        <div class="day-header">Tue</div>
                        <div class="day-header">Wed</div>
                        <div class="day-header">Thu</div>
                        <div class="day-header">Fri</div>
                        <div class="day-header">Sat</div>
                    </div>
                    
                    <!-- Dynamic Calendar Cells -->
                    <div class="calendar-grid" id="calendarGrid">
                        <!-- Filled by JS -->
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <?php include 'footer.php'; ?>

        </div>
    </main>

    <!-- Floating Action Button for Add Event -->
    <button class="fab-btn" onclick="openEventModal()" title="Add Event">
        <i class="fas fa-plus"></i>
    </button>

</div> <!-- End app-container -->

    <!-- Event Context Menu (Edit / Delete) -->
    <div id="eventContextMenu" class="context-menu" style="display: none;">
        <button onclick="triggerEditEvent()"><i class="fas fa-edit" style="color: var(--primary);"></i> Edit Event</button>
        <div style="height: 1px; background: var(--card-border); margin: 4px 0;"></div>
        <button onclick="triggerDeleteEvent()" class="text-red"><i class="fas fa-trash-alt"></i> Delete Event</button>
    </div>

    <!-- Mobile Experience Warning Modal -->
    <div id="mobileWarningModal" class="event-modal-overlay" style="z-index: 3000;">
        <div class="event-modal" style="text-align: center;">
            <i class="fas fa-mobile-alt" style="font-size: 3rem; color: var(--primary); margin-bottom: 1rem;"></i>
            <h2 style="color: var(--text); margin-top: 0; font-weight: 900; letter-spacing: -0.5px;">Desktop Recommended</h2>
            <p style="color: var(--text-light); font-size: 0.95rem; line-height: 1.5;">
                For the best viewing experience, we highly recommend using the ZPortal Calendar on a larger screen. We've switched you to <strong>Weekly View</strong> to fit your device.
            </p>
            
            <div style="margin: 1.5rem 0; display: flex; align-items: center; justify-content: center; gap: 8px;">
                <input type="checkbox" id="dontShowAgainCheckbox" style="cursor: pointer; width: 18px; height: 18px; accent-color: var(--primary);">
                <label for="dontShowAgainCheckbox" style="font-size: 0.85rem; color: var(--text); font-weight: 600; cursor: pointer; margin: 0; user-select: none;">Don't show again this session</label>
            </div>
            
            <button onclick="closeMobileWarning()" class="btn-save-event" style="margin-top: 0;">
                Acknowledge
            </button>
        </div>
    </div>

    <!-- Add / Edit Event Modal -->
    <div id="addEventModal" class="event-modal-overlay">
        <div class="event-modal">
            <button class="modal-close-btn" onclick="closeEventModal()"><i class="fas fa-times"></i></button>
            <h2 style="color: var(--text); margin-top: 0; margin-bottom: 1.5rem; font-size: 1.4rem; font-weight: 900; display: flex; align-items: center; gap: 8px;">
                <div style="width: 36px; height: 36px; background: rgba(5,150,105,0.1); color: var(--primary); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1rem;"><i class="fas fa-calendar-plus"></i></div>
                <span id="modalTitleText">Add Event</span>
            </h2>
            
            <form action="/calendar" method="POST" id="eventForm">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="event_id" id="formEventId" value="">
                
                <div class="event-form-group">
                    <label>Event Date (2026)</label>
                    <div class="event-input" style="cursor:pointer; display: flex; justify-content: space-between; align-items: center; font-weight: 600;" onclick="openCustomDatePicker()">
                        <span id="displayEventDate">Select a date...</span>
                        <i class="fas fa-calendar-day" style="color: var(--primary);"></i>
                    </div>
                    <input type="hidden" name="event_date" id="modalDateInput" required>
                </div>
                <div class="event-form-group">
                    <label>Event Title</label>
                    <!-- Security: Max length enforced on client side too -->
                    <input type="text" name="event_title" id="formEventTitle" class="event-input" placeholder="e.g. Math Test, Dentist Appt" required maxlength="150">
                </div>
                <div class="event-form-group">
                    <label>Color Tag</label>
                    <input type="hidden" name="event_color" id="selectedColor" value="#059669">
                    <div class="color-picker-container">
                        <div class="color-option selected" data-color="#059669" style="background: #059669;" onclick="selectColor(this, '#059669')"></div>
                        <div class="color-option" data-color="#d4af37" style="background: #d4af37;" onclick="selectColor(this, '#d4af37')"></div>
                        <div class="color-option" data-color="#e53e3e" style="background: #e53e3e;" onclick="selectColor(this, '#e53e3e')"></div>
                        <div class="color-option" data-color="#3182ce" style="background: #3182ce;" onclick="selectColor(this, '#3182ce')"></div>
                        <div class="color-option" data-color="#805ad5" style="background: #805ad5;" onclick="selectColor(this, '#805ad5')"></div>
                        <div class="color-option" data-color="#d53f8c" style="background: #d53f8c;" onclick="selectColor(this, '#d53f8c')"></div>
                    </div>
                </div>
                <button type="submit" class="btn-save-event">
                    Save Event
                </button>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteConfirmModal" class="event-modal-overlay" onclick="closeDeleteModal()">
        <div class="event-modal" onclick="event.stopPropagation()">
            <h2 style="color: #ef4444; margin-top: 0; font-weight: 900; font-size: 1.3rem;"><i class="fas fa-exclamation-triangle"></i> Delete Event</h2>
            <p style="color: var(--text-light); font-size: 0.95rem; line-height: 1.5;">Are you sure you want to delete this event? This action is irreversible.</p>
            <form action="/calendar" method="POST" style="display:flex; gap:10px; margin-top:1.5rem;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="event_id" id="deleteEventId" value="">
                <button type="button" onclick="closeDeleteModal()" style="flex:1; padding:0.8rem; border-radius:0.5rem; border:2px solid var(--card-border); background:var(--empty-bg); color:var(--text); font-weight:800; font-size:0.9rem; cursor:pointer; transition:all 0.2s;">Cancel</button>
                <button type="submit" style="flex:1; padding:0.8rem; border-radius:0.5rem; border:none; background:#ef4444; color:white; font-weight:800; font-size:0.9rem; cursor:pointer; transition:transform 0.2s; box-shadow: 0 4px 10px rgba(239,68,68,0.2);">Delete</button>
            </form>
        </div>
    </div>

    <!-- Material Style Custom Date Picker Overlay -->
    <div id="customDatePickerOverlay" class="event-modal-overlay" style="z-index: 1001;">
        <div class="dp-card" onclick="event.stopPropagation()">
            <div class="dp-header">
                <div class="dp-header-year">2026</div>
                <div id="dp-header-date" class="dp-header-date">Thu, 1 Jan</div>
            </div>
            <div class="dp-body">
                <div class="dp-nav">
                    <button type="button" onclick="dpChangeMonth(-1)"><i class="fas fa-chevron-left"></i></button>
                    <span id="dp-month-label">January 2026</span>
                    <button type="button" onclick="dpChangeMonth(1)"><i class="fas fa-chevron-right"></i></button>
                </div>
                <div class="dp-grid-header">
                    <span>S</span><span>M</span><span>T</span><span>W</span><span>T</span><span>F</span><span>S</span>
                </div>
                <div id="dp-grid" class="dp-grid">
                    <!-- JS Injected Cells -->
                </div>
                <div class="dp-actions">
                    <button type="button" class="dp-btn" onclick="closeCustomDatePicker()">Cancel</button>
                    <button type="button" class="dp-btn primary" onclick="confirmCustomDatePicker()">Confirm</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Data injected securely from PHP
        const personalEvents = <?php echo json_encode($personal_events); ?>;
        const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
        const dayNamesShort = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

        // --- GLOBAL STATE ---
        // 1. Securely fetch the exact Singapore Server Time. 
        // By using slashes, JS parses this as a "face-value" local time, 
        // preventing the browser from attempting to apply its own timezone offsets!
        let sgToday = new Date("<?php echo date('Y/m/d H:i:s'); ?>");

        // ⚡ 12-HOUR SECURE ACTIVE SYNC
        // Polls the server exactly every 12 hours (43,200,000 ms) to fetch the authoritative date.
        // If midnight passes, it permanently recalibrates "Today" without a page refresh.
        setInterval(async () => {
            try {
                const res = await fetch('/calendar.php?ajax=get_time');
                const data = await res.json();
                if (data.status === 'success') {
                    sgToday = new Date(data.datetime.replace(/-/g, "/"));
                    renderCalendar();
                    console.log("12-Hour Sync: Calendar securely recalibrated to Singapore Time.");
                }
            } catch (e) {
                console.error("Time sync failed", e);
            }
        }, 43200000);

        let currentDate = new Date(sgToday);
        if(currentDate.getFullYear() !== 2026) currentDate.setFullYear(2026);
        
        let currentViewMode = 'month'; // default

        // Mobile Initialization Check
        document.addEventListener('DOMContentLoaded', () => {
            if (window.innerWidth <= 768) {
                currentViewMode = 'week';
                
                // Show Warning Modal if they haven't explicitly dismissed it for this session
                if (!sessionStorage.getItem('hideMobileCalendarWarning')) {
                    document.getElementById('mobileWarningModal').style.display = 'flex';
                }
            }
            renderCalendar();
        });

        function closeMobileWarning() {
            if (document.getElementById('dontShowAgainCheckbox').checked) {
                sessionStorage.setItem('hideMobileCalendarWarning', 'true');
            }
            document.getElementById('mobileWarningModal').style.display = 'none';
        }

        // --- CONTEXT MENU (EDIT / DELETE) LOGIC ---
        let activeEventId = null;
        
        function openEventOptions(event, id) {
            event.stopPropagation(); // Prevents cell click from firing
            activeEventId = id;
            const menu = document.getElementById('eventContextMenu');
            menu.style.display = 'block';
            
            // Ensure menu stays within window bounds
            const menuWidth = 160;
            const menuHeight = 100;
            let left = event.clientX;
            let top = event.clientY;
            
            if (left + menuWidth > window.innerWidth) left = window.innerWidth - menuWidth - 20;
            if (top + menuHeight > window.innerHeight) top = window.innerHeight - menuHeight - 20;

            menu.style.left = left + 'px';
            menu.style.top = top + 'px';
        }

        // Close context menu if clicked outside
        document.addEventListener('click', () => {
            document.getElementById('eventContextMenu').style.display = 'none';
        });

        function triggerEditEvent() {
            document.getElementById('eventContextMenu').style.display = 'none';
            if (!activeEventId) return;
            
            const evt = personalEvents.find(e => e.id == activeEventId);
            if (evt) {
                document.getElementById('formAction').value = 'edit';
                document.getElementById('formEventId').value = evt.id;
                
                // Set the value (already unescaped by PHP before json encoding)
                document.getElementById('formEventTitle').value = evt.event_title;
                
                document.getElementById('modalTitleText').innerText = 'Edit Event';

                const colorOpt = document.querySelector(`.color-option[data-color="${evt.event_color}"]`);
                if(colorOpt) {
                    selectColor(colorOpt, evt.event_color);
                } else {
                    selectColor(document.querySelector('.color-option'), '#059669'); // fallback
                }

                currentModalDate = new Date(evt.event_date.replace(/-/g, "/"));
                updateEventDateDisplay();

                document.getElementById('addEventModal').style.display = 'flex';
            }
        }

        function triggerDeleteEvent() {
            document.getElementById('eventContextMenu').style.display = 'none';
            if (!activeEventId) return;
            document.getElementById('deleteEventId').value = activeEventId;
            document.getElementById('deleteConfirmModal').style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteConfirmModal').style.display = 'none';
            activeEventId = null;
        }

        // --- ADD EVENT MODAL LOGIC ---
        let currentModalDate = new Date(2026, 0, 1);

        function openEventModal(presetDateStr = null) {
            document.getElementById('formAction').value = 'add';
            document.getElementById('formEventId').value = '';
            document.getElementById('formEventTitle').value = '';
            document.getElementById('modalTitleText').innerText = 'Add Event';

            document.getElementById('addEventModal').style.display = 'flex';
            
            if (presetDateStr) {
                currentModalDate = new Date(presetDateStr.replace(/-/g, "/"));
            } else {
                let td = new Date(sgToday);
                currentModalDate = (td.getFullYear() === 2026) ? td : new Date(2026, 0, 1);
            }
            updateEventDateDisplay();
        }
        
        function closeEventModal() {
            document.getElementById('addEventModal').style.display = 'none';
        }
        
        function selectColor(element, colorHex) {
            document.querySelectorAll('.color-option').forEach(el => el.classList.remove('selected'));
            element.classList.add('selected');
            document.getElementById('selectedColor').value = colorHex;
        }

        function updateEventDateDisplay() {
            const y = currentModalDate.getFullYear();
            const m = String(currentModalDate.getMonth() + 1).padStart(2, '0');
            const d = String(currentModalDate.getDate()).padStart(2, '0');
            const formatted = `${y}-${m}-${d}`;
            
            document.getElementById('modalDateInput').value = formatted;
            document.getElementById('displayEventDate').innerText = `${dayNamesShort[currentModalDate.getDay()]}, ${currentModalDate.getDate()} ${monthNames[currentModalDate.getMonth()]}`;
        }

        // --- CUSTOM DATE PICKER (MATERIAL STYLE) LOGIC ---
        let dpViewDate = new Date(2026, 0, 1);
        let dpSelectedDate = new Date(2026, 0, 1);

        function openCustomDatePicker() {
            dpSelectedDate = new Date(currentModalDate);
            dpViewDate = new Date(currentModalDate);
            renderDatePicker();
            document.getElementById('customDatePickerOverlay').style.display = 'flex';
        }

        function closeCustomDatePicker() {
            document.getElementById('customDatePickerOverlay').style.display = 'none';
        }

        function confirmCustomDatePicker() {
            currentModalDate = new Date(dpSelectedDate);
            updateEventDateDisplay();
            closeCustomDatePicker();
        }

        function dpChangeMonth(dir) {
            let m = dpViewDate.getMonth() + dir;
            if (m > 11) m = 0; 
            if (m < 0) m = 11; 
            dpViewDate.setMonth(m);
            renderDatePicker();
        }

        function dpSelectDate(d) {
            dpSelectedDate = new Date(2026, dpViewDate.getMonth(), d);
            renderDatePicker();
        }

        function renderDatePicker() {
            document.getElementById('dp-header-date').innerText = `${dayNamesShort[dpSelectedDate.getDay()]}, ${dpSelectedDate.getDate()} ${monthNames[dpSelectedDate.getMonth()].substring(0,3)}`;
            document.getElementById('dp-month-label').innerText = `${monthNames[dpViewDate.getMonth()]} 2026`;

            const grid = document.getElementById('dp-grid');
            grid.innerHTML = '';

            const firstDayIndex = new Date(2026, dpViewDate.getMonth(), 1).getDay();
            const daysInMonth = new Date(2026, dpViewDate.getMonth() + 1, 0).getDate();

            for(let i = 0; i < firstDayIndex; i++) {
                grid.innerHTML += `<div class="dp-cell empty"></div>`;
            }

            for(let i = 1; i <= daysInMonth; i++) {
                let isSelected = (i === dpSelectedDate.getDate() && dpViewDate.getMonth() === dpSelectedDate.getMonth());
                let cellClass = isSelected ? 'dp-cell selected' : 'dp-cell';
                grid.innerHTML += `<div class="${cellClass}" onclick="dpSelectDate(${i})">${i}</div>`;
            }
        }


        // --- MAIN CALENDAR RENDERING LOGIC ---
        function getHoliday(date) {
            const y = date.getFullYear();
            const m = String(date.getMonth() + 1).padStart(2, '0');
            const d = String(date.getDate()).padStart(2, '0');
            const dateStr = `${y}-${m}-${d}`;
            
            const hols = {
                "2026-01-01": "New Year's Day",
                "2026-02-17": "Chinese New Year",
                "2026-02-18": "Chinese New Year",
                "2026-03-21": "Hari Raya Puasa",
                "2026-03-23": "Hari Raya Puasa (In-lieu)",
                "2026-04-03": "Good Friday",
                "2026-05-01": "Labour Day",
                "2026-05-27": "Hari Raya Haji",
                "2026-05-31": "Vesak Day",
                "2026-06-01": "Vesak Day (In-lieu)",
                "2026-07-06": "Youth Day (In-lieu)",
                "2026-08-09": "National Day",
                "2026-08-10": "National Day (In-lieu)",
                "2026-09-04": "Teachers' Day",
                "2026-10-02": "Children's Day",
                "2026-11-08": "Deepavali",
                "2026-11-09": "Deepavali (In-lieu)",
                "2026-12-25": "Christmas Day"
            };
            return hols[dateStr] || null;
        }

        function isSchoolBreak(date) {
            const time = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
            const h1_start = new Date(2026, 2, 14).getTime(); 
            const h1_end = new Date(2026, 2, 22).getTime(); 
            const h2_start = new Date(2026, 4, 30).getTime(); 
            const h2_end = new Date(2026, 5, 28).getTime(); 
            const h3_start = new Date(2026, 8, 5).getTime(); 
            const h3_end = new Date(2026, 8, 13).getTime(); 
            const h4_start = new Date(2026, 10, 21).getTime(); 
            const h4_end = new Date(2026, 11, 31).getTime(); 
            
            if (time >= h1_start && time <= h1_end) return "Term 1 Break";
            if (time >= h2_start && time <= h2_end) return "Mid-Year Break";
            if (time >= h3_start && time <= h3_end) return "Term 3 Break";
            if (time >= h4_start && time <= h4_end) return "End of Year Break";
            return null;
        }

        // Used by Month Mode
        function getTermAndWeek(date) {
            const time = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
            const T1 = new Date(2026, 0, 5).getTime(); 
            const T2 = new Date(2026, 2, 23).getTime(); 
            const T3 = new Date(2026, 5, 29).getTime(); 
            const T4 = new Date(2026, 8, 14).getTime(); 

            if (isSchoolBreak(date)) return `Hol`;

            let term = 0, start = 0;
            if (time >= T4) { term = 4; start = T4; }
            else if (time >= T3) { term = 3; start = T3; }
            else if (time >= T2) { term = 2; start = T2; }
            else if (time >= new Date(2025, 11, 29).getTime()) { term = 1; start = T1; } 
            else return `-`;

            let diffDays = Math.floor((time - start) / (86400 * 1000));
            let wk = Math.floor(diffDays / 7) + 1;
            if (wk <= 0) wk = 1; 

            return `T${term}<br>W${wk}`;
        }
        
        // Used by Week Mode Header
        function getTermAndWeekFull(date) {
            const time = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
            const T1 = new Date(2026, 0, 5).getTime(); 
            const T2 = new Date(2026, 2, 23).getTime(); 
            const T3 = new Date(2026, 5, 29).getTime(); 
            const T4 = new Date(2026, 8, 14).getTime(); 

            let breakName = isSchoolBreak(date);
            if (breakName) return breakName;

            let term = 0, start = 0;
            if (time >= T4) { term = 4; start = T4; }
            else if (time >= T3) { term = 3; start = T3; }
            else if (time >= T2) { term = 2; start = T2; }
            else if (time >= new Date(2025, 11, 29).getTime()) { term = 1; start = T1; } 
            else return `Holiday`;

            let diffDays = Math.floor((time - start) / (86400 * 1000));
            let wk = Math.floor(diffDays / 7) + 1;
            if (wk <= 0) wk = 1; 

            return `Term ${term} Week ${wk}`;
        }

        function escapeHTML(str) {
            return str.replace(/[&<>'"]/g, 
                tag => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    "'": '&#39;',
                    '"': '&quot;'
                }[tag] || tag)
            );
        }

        function generateDayCellHTML(dateObj, todayDate, isCurrentMonth) {
            let isToday = (dateObj.getDate() === todayDate.getDate() && dateObj.getMonth() === todayDate.getMonth() && dateObj.getFullYear() === todayDate.getFullYear());
            
            let cellClass = 'calendar-cell';
            if (!isCurrentMonth) cellClass += ' empty';
            if (isToday) cellClass += ' today';
            
            let holidayName = getHoliday(dateObj);
            let schoolBreakName = isSchoolBreak(dateObj);
            
            const mStr = String(dateObj.getMonth() + 1).padStart(2, '0');
            const dStr = String(dateObj.getDate()).padStart(2, '0');
            const formattedDate = `${dateObj.getFullYear()}-${mStr}-${dStr}`;

            let onClickAttr = ``;
            if (dateObj.getFullYear() === 2026) {
                onClickAttr = `onclick="openEventModal('${formattedDate}')"`;
            }
            
            let contentHtml = `
                <div class="cell-date-wrapper">
                    <span class="day-name-mobile">${dayNamesShort[dateObj.getDay()]}</span>
                    <span class="date-num" ${onClickAttr}>${dateObj.getDate()}</span>
                </div>
                <div class="events-container">
            `;

            const todaysEvents = personalEvents.filter(e => e.event_date === formattedDate);
            todaysEvents.forEach(evt => {
                // Secondary safety escape for injection into HTML attributes/content
                const safeTitle = escapeHTML(evt.event_title);
                contentHtml += `<div class="personal-event" style="background-color: ${escapeHTML(evt.event_color)};" title="${safeTitle}" onclick="openEventOptions(event, ${evt.id})">${safeTitle}</div>`;
            });

            if (holidayName) {
                cellClass += ' is-holiday';
                contentHtml += `<div class="holiday-label" title="${holidayName}">${holidayName}</div>`;
            } else if (schoolBreakName) {
                cellClass += ' is-break';
                contentHtml += `<div class="break-label" title="${schoolBreakName}">${schoolBreakName}</div>`;
            }
            
            contentHtml += `</div>`; 
            return `<div class="${cellClass}">${contentHtml}</div>`;
        }

        function setViewMode(mode) {
            currentViewMode = mode;
            renderCalendar();
        }

        function navigateCalendar(direction) {
            if (currentViewMode === 'week') {
                // Move back or forward by 7 days
                currentDate.setDate(currentDate.getDate() + (direction * 7));
            } else {
                // Move back or forward by 1 month
                let newMonth = currentDate.getMonth() + direction;
                if (newMonth > 11) newMonth = 0; 
                else if (newMonth < 0) newMonth = 11; 
                currentDate.setMonth(newMonth);
            }
            currentDate.setFullYear(2026);
            renderCalendar();
        }

        function renderCalendar() {
            // Update active state of toggle buttons
            document.getElementById('btnMonthView').className = currentViewMode === 'month' ? 'active' : '';
            document.getElementById('btnWeekView').className = currentViewMode === 'week' ? 'active' : '';

            const year = currentDate.getFullYear();
            const month = currentDate.getMonth();
            const grid = document.getElementById('calendarGrid');
            grid.innerHTML = '';
            
            const today = sgToday;

            if (currentViewMode === 'week') {
                document.getElementById('calendarHeaders').style.display = 'none'; // Hide vertical layout headers
                grid.classList.add('week-mode');
                
                // Find the Sunday of the current target week
                let startOfWeek = new Date(currentDate);
                startOfWeek.setDate(currentDate.getDate() - currentDate.getDay());
                
                // Set Header to show Term X Week X based on Thursday of the week
                let midWeek = new Date(startOfWeek);
                midWeek.setDate(midWeek.getDate() + 4);
                document.getElementById('monthYearDisplay').innerHTML = `<i class="far fa-calendar-check" style="color: var(--primary);"></i> ${getTermAndWeekFull(midWeek)}`;

                // Render exactly 7 days horizontally (row-by-row list)
                let renderDate = new Date(startOfWeek);
                for (let d = 0; d < 7; d++) {
                    grid.innerHTML += generateDayCellHTML(renderDate, today, true); 
                    renderDate.setDate(renderDate.getDate() + 1);
                }

            } else {
                // MONTH VIEW
                document.getElementById('calendarHeaders').style.display = 'grid'; // Show vertical layout headers
                grid.classList.remove('week-mode');
                document.getElementById('monthYearDisplay').innerHTML = `<i class="far fa-calendar-check" style="color: var(--primary);"></i> ${monthNames[month]} ${year}`;
                
                const firstDayIndex = new Date(year, month, 1).getDay();
                let currentGridDate = new Date(year, month, 1 - firstDayIndex);
                
                while (
                    currentGridDate.getMonth() === month ||
                    (currentGridDate.getMonth() < month && currentGridDate.getFullYear() === year) ||
                    currentGridDate.getFullYear() < year
                ) {
                    let mondayDate = new Date(currentGridDate);
                    mondayDate.setDate(mondayDate.getDate() + 1); 
                    let termWkHtml = getTermAndWeek(mondayDate);

                    grid.innerHTML += `<div class="week-label-cell">${termWkHtml}</div>`;

                    for (let d = 0; d < 7; d++) {
                        let isCurrentMonth = currentGridDate.getMonth() === month;
                        grid.innerHTML += generateDayCellHTML(currentGridDate, today, isCurrentMonth);
                        currentGridDate.setDate(currentGridDate.getDate() + 1);
                    }

                    if (currentGridDate.getMonth() > month && currentGridDate.getFullYear() === year) break;
                    if (currentGridDate.getFullYear() > year) break;
                }
            }
        }
    </script>
</body>
</html>