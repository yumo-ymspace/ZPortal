<?php
session_start();
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']);

// =============================================================================
// AJAX API
// =============================================================================
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if ($action == 'get' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $conn->prepare("SELECT id, task_text as text, is_completed as completed FROM study_tasks WHERE user_id = ? ORDER BY created_at ASC");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $result = $stmt->get_result();
        $tasks = [];
        while($row = $result->fetch_assoc()) {
            $row['completed'] = (bool)$row['completed'];
            $row['text'] = htmlspecialchars_decode($row['text'], ENT_QUOTES);
            $tasks[] = $row;
        }
        echo json_encode($tasks);
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $host    = $_SERVER['HTTP_HOST'] ?? '';
        if (empty($referer) || strpos($referer, $host) === false) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Forbidden.']);
            exit();
        }

        if ($action == 'add') {
            $clean_text = trim(htmlspecialchars(strip_tags($_POST['text'] ?? ''), ENT_QUOTES, 'UTF-8'));
            if (mb_strlen($clean_text) > 250) { echo json_encode(['success' => false, 'error' => 'Too long.']); exit(); }
            if (!empty($clean_text)) {
                $stmt = $conn->prepare("INSERT INTO study_tasks (user_id, task_text) VALUES (?, ?)");
                $stmt->bind_param("is", $uid, $clean_text);
                $stmt->execute();
                echo json_encode(['id' => $conn->insert_id, 'success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Empty task.']);
            }
            exit();
        }

        if ($action == 'toggle') {
            $task_id   = intval($_POST['task_id']);
            $completed = intval($_POST['completed']) === 1 ? 1 : 0;
            $stmt = $conn->prepare("UPDATE study_tasks SET is_completed = ? WHERE id = ? AND user_id = ?");
            $stmt->bind_param("iii", $completed, $task_id, $uid);
            $stmt->execute();
            echo json_encode(['success' => true]);
            exit();
        }

        if ($action == 'delete') {
            $task_id = intval($_POST['task_id']);
            $stmt = $conn->prepare("DELETE FROM study_tasks WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $task_id, $uid);
            $stmt->execute();
            echo json_encode(['success' => $stmt->affected_rows > 0]);
            exit();
        }
    }
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit();
}
// =============================================================================

$stmt_user = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }

session_write_close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Study Tools - ZPortal</title>
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/zportal.css">
    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <style>
        /* ── Stats Strip ── */
        .stats-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem; margin-bottom: 1.25rem;
            animation: fadeIn 0.4s ease forwards; opacity: 0;
        }
        .stat-card {
            background: var(--white); border: 1px solid var(--card-border);
            border-radius: 10px; padding: 1rem 1.1rem;
            display: flex; align-items: center; gap: 12px;
        }
        .stat-icon {
            width: 36px; height: 36px; border-radius: 8px;
            background: rgba(5,150,105,0.08);
            display: flex; align-items: center; justify-content: center;
            color: var(--primary); font-size: 0.95rem; flex-shrink: 0;
        }
        .stat-info { min-width: 0; }
        .stat-value { font-size: 1.3rem; font-weight: 800; color: var(--text); letter-spacing: -0.5px; line-height: 1; }
        .stat-label { font-size: 0.68rem; color: var(--text-light); font-weight: 600; margin-top: 3px; white-space: nowrap; }

        /* ── Centered Timer Panel ── */
        .timer-panel {
            background: var(--white); border: 1px solid var(--card-border);
            border-radius: 10px; padding: 2rem;
            text-align: center; margin-bottom: 1.25rem;
            animation: fadeIn 0.5s ease forwards; opacity: 0; animation-delay: 0.1s;
        }
        .timer-panel-label {
            font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.8px; color: var(--text-light);
            display: flex; justify-content: center; align-items: center; gap: 6px;
            margin-bottom: 1.25rem;
        }

        /* Pill segmented control */
        .seg-pill {
            display: inline-flex; background: var(--empty-bg);
            border: 1px solid var(--card-border); border-radius: 50px;
            padding: 3px; gap: 2px; margin-bottom: 1.25rem;
        }
        .pill-btn {
            padding: 6px 18px; border-radius: 50px; border: none;
            font-size: 0.8rem; font-weight: 600; cursor: pointer;
            color: var(--text-light); background: transparent;
            font-family: inherit; transition: all 0.2s;
        }
        .pill-btn.active {
            background: var(--white); color: var(--text);
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }

        .session-count {
            font-size: 0.72rem; color: var(--text-light); font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .timer-xl {
            font-size: clamp(3.5rem, 8vw, 5.5rem);
            font-weight: 800; color: var(--text);
            letter-spacing: -3px; font-variant-numeric: tabular-nums;
            line-height: 1; margin: 0.5rem 0 1.5rem;
            font-family: -apple-system, BlinkMacSystemFont, sans-serif;
        }
        .dark .timer-xl { text-shadow: 0 4px 20px rgba(0,0,0,0.3); }

        .timer-actions { display: flex; justify-content: center; align-items: center; gap: 12px; margin-bottom: 1.5rem; }
        .btn-round-lg {
            width: 58px; height: 58px; border-radius: 50%; border: none;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white; font-size: 1.25rem; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 4px 14px rgba(5,150,105,0.25);
            transition: transform 0.15s, box-shadow 0.15s;
        }
        .btn-round-lg:hover { transform: scale(1.05); box-shadow: 0 6px 20px rgba(5,150,105,0.3); }
        .btn-round-sm {
            width: 38px; height: 38px; border-radius: 50%;
            border: 1px solid var(--card-border); background: var(--white);
            color: var(--text-light); font-size: 0.875rem; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.15s;
        }
        .btn-round-sm:hover { border-color: var(--primary); color: var(--primary); }

        /* Custom duration inputs */
        .duration-row {
            display: inline-grid; grid-template-columns: repeat(3, 100px);
            gap: 10px; padding-top: 1.25rem;
            border-top: 1px solid var(--card-border);
        }
        .dur-block { text-align: center; }
        .dur-label { font-size: 0.65rem; font-weight: 700; color: var(--text-light); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
        .dur-input {
            width: 100%; padding: 6px 8px; border: 1px solid var(--card-border);
            border-radius: 6px; font-size: 0.875rem; background: var(--empty-bg);
            color: var(--text); text-align: center; font-family: inherit;
            outline: none; transition: border-color 0.15s;
        }
        .dur-input:focus { border-color: var(--primary); background: var(--white); }

        /* ── Bottom 2-col: Tasks + Music ── */
        .study-bottom {
            display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem;
            animation: fadeIn 0.5s ease forwards; opacity: 0; animation-delay: 0.2s;
        }
        .bot-panel {
            background: var(--white); border: 1px solid var(--card-border);
            border-radius: 10px; padding: 1.25rem;
            display: flex; flex-direction: column;
        }
        .bot-label {
            font-size: 0.7rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.8px; color: var(--text-light);
            display: flex; align-items: center; gap: 6px; margin-bottom: 1rem; flex-shrink: 0;
        }

        /* Task progress */
        .task-progress-wrap { margin-bottom: 1rem; flex-shrink: 0; }
        .task-progress-info { display: flex; justify-content: space-between; font-size: 0.72rem; color: var(--text-light); font-weight: 600; margin-bottom: 5px; }
        .progress-bar { background: var(--card-border); border-radius: 10px; height: 4px; overflow: hidden; }
        .progress-fill { background: var(--primary); height: 100%; border-radius: 10px; transition: width 0.4s ease; }

        /* Task input */
        .todo-input-group { display: flex; gap: 8px; margin-bottom: 1rem; background: var(--empty-bg); padding: 5px; border-radius: 0.65rem; border: 1px solid var(--card-border); flex-shrink: 0; }
        .todo-input { flex-grow: 1; padding: 9px 12px; border: none; background: transparent; font-size: 0.875rem; color: var(--text); font-weight: 500; outline: none; font-family: inherit; }
        .todo-input::placeholder { color: var(--text-light); font-weight: 400; }
        .todo-add-btn { background: var(--primary); color: white; border: none; padding: 0 16px; border-radius: 0.5rem; font-weight: 700; font-size: 0.875rem; cursor: pointer; transition: background 0.15s; }
        .todo-add-btn:hover { background: var(--primary-dark); }

        /* Task list */
        .todo-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 6px; overflow-y: auto; flex: 1; }
        .todo-list::-webkit-scrollbar { width: 4px; }
        .todo-list::-webkit-scrollbar-thumb { background: var(--card-border); border-radius: 10px; }

        .todo-item {
            display: flex; align-items: center; gap: 11px; padding: 10px 12px;
            background: var(--white); border-radius: 8px; border: 1px solid var(--card-border);
            transition: all 0.15s; cursor: pointer;
        }
        .todo-item:hover { border-color: var(--primary); }
        .todo-item.completed { opacity: 0.45; background: transparent; }
        .todo-item.completed:hover { border-color: var(--card-border); }
        .todo-item.completed .todo-text { text-decoration: line-through; }

        .todo-checkbox {
            appearance: none; -webkit-appearance: none;
            width: 20px; height: 20px; border: 2px solid var(--text-light);
            border-radius: 50%; background: transparent; cursor: pointer;
            flex-shrink: 0; margin: 0; transition: all 0.15s; position: relative; outline: none;
        }
        .todo-checkbox:hover { border-color: var(--primary); }
        .todo-checkbox:checked { background: var(--primary); border-color: var(--primary); }
        .todo-checkbox:checked::after {
            content: ''; position: absolute; left: 5px; top: 2px;
            width: 4px; height: 8px; border: solid white;
            border-width: 0 2px 2px 0; transform: rotate(45deg);
        }

        .todo-text { font-size: 0.875rem; color: var(--text); font-weight: 500; flex: 1; word-break: break-word; }
        .todo-delete { background: transparent; border: none; color: var(--text-light); opacity: 0; cursor: pointer; padding: 4px; font-size: 0.875rem; transition: all 0.15s; border-radius: 4px; }
        .todo-item:hover .todo-delete { opacity: 1; }
        .todo-delete:hover { color: #ef4444; background: rgba(239,68,68,0.08); }

        .todo-empty { text-align: center; padding: 2rem 0; color: var(--text-light); display: none; }
        .todo-empty i { font-size: 2rem; opacity: 0.2; color: var(--primary); margin-bottom: 0.75rem; display: block; }
        .todo-empty h3 { font-size: 1rem; font-weight: 700; color: var(--text); margin: 0 0 4px; }
        .todo-empty p { margin: 0; font-size: 0.875rem; }

        /* Music */
        .music-iframe { width: 100%; flex: 1; min-height: 220px; border-radius: 8px; border: 1px solid var(--card-border); display: block; }

        /* Mobile */
        @media (max-width: 1024px) {
            .stats-strip { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 768px) {
            .stats-strip { grid-template-columns: repeat(2, 1fr); }
            .study-bottom { grid-template-columns: 1fr; }
            .timer-xl { font-size: 4rem; letter-spacing: -2px; }
            .duration-row { grid-template-columns: repeat(3, 80px); }
            .todo-input-group { flex-direction: column; background: transparent; border: none; padding: 0; }
            .todo-input { background: var(--empty-bg); border: 1px solid var(--card-border); border-radius: 0.65rem; }
            .todo-add-btn { padding: 10px; border-radius: 0.65rem; }
            .todo-delete { opacity: 1; color: #ef4444; }
        }
    </style>
</head>
<body>
<div class="app-container">

    <?php $active_tab = 'study_tools'; include 'lefttab.php'; ?>

    <main class="main-content">
        <div class="content-wrapper">

            <div class="header-area">
                <div class="header-text">
                    <h1><i class="fas fa-brain" style="color:var(--primary);"></i> Study Tools</h1>
                    <p>Maximise your focus and manage your study sessions.</p>
                </div>
            </div>

            <!-- Stats Strip -->
            <div class="stats-strip">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-fire"></i></div>
                    <div class="stat-info">
                        <div class="stat-value" id="statSessions">0</div>
                        <div class="stat-label">Sessions today</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                    <div class="stat-info">
                        <div class="stat-value" id="statFocus">0m</div>
                        <div class="stat-label">Focus time today</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(14,165,233,0.08); color:var(--accent);"><i class="fas fa-check-circle"></i></div>
                    <div class="stat-info">
                        <div class="stat-value" id="statTasks">–</div>
                        <div class="stat-label">Tasks completed</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:rgba(245,158,11,0.08); color:#f59e0b;"><i class="fas fa-trophy"></i></div>
                    <div class="stat-info">
                        <div class="stat-value" id="statStreak">0🔥</div>
                        <div class="stat-label">Day streak</div>
                    </div>
                </div>
            </div>

            <!-- Centered Timer -->
            <div class="timer-panel">
                <div class="timer-panel-label"><i class="fas fa-stopwatch" style="color:var(--primary);"></i> Pomodoro Timer</div>

                <div class="seg-pill" id="segmentControl">
                    <button class="pill-btn active" onclick="setMode('pomo', this)">Focus</button>
                    <button class="pill-btn" onclick="setMode('short', this)">Short Break</button>
                    <button class="pill-btn" onclick="setMode('long', this)">Long Break</button>
                </div>

                <div class="session-count" id="sessionCountLabel">🍅 0 sessions completed today</div>

                <div class="timer-xl" id="timeDisplay">25:00</div>

                <div class="timer-actions">
                    <button class="btn-round-sm" onclick="resetTimer()" title="Reset"><i class="fas fa-undo"></i></button>
                    <button class="btn-round-lg" id="startBtn" onclick="toggleTimer()"><i class="fas fa-play" style="margin-left:4px;"></i></button>
                    <button class="btn-round-sm" onclick="skipTimer()" title="Skip"><i class="fas fa-step-forward"></i></button>
                </div>

                <div class="duration-row">
                    <div class="dur-block">
                        <div class="dur-label">Focus (min)</div>
                        <input type="number" id="durFocus" class="dur-input" value="25" min="1" max="90" onchange="onDurationChange()">
                    </div>
                    <div class="dur-block">
                        <div class="dur-label">Short (min)</div>
                        <input type="number" id="durShort" class="dur-input" value="5" min="1" max="30" onchange="onDurationChange()">
                    </div>
                    <div class="dur-block">
                        <div class="dur-label">Long (min)</div>
                        <input type="number" id="durLong" class="dur-input" value="15" min="1" max="60" onchange="onDurationChange()">
                    </div>
                </div>
            </div>

            <!-- Tasks + Music -->
            <div class="study-bottom">
                <!-- Tasks -->
                <div class="bot-panel">
                    <div class="bot-label"><i class="fas fa-tasks" style="color:var(--primary);"></i> Study Tasks</div>

                    <div class="task-progress-wrap">
                        <div class="task-progress-info">
                            <span>Progress</span>
                            <span id="progressLabel">0 / 0 done</span>
                        </div>
                        <div class="progress-bar"><div class="progress-fill" id="progressFill" style="width:0%;"></div></div>
                    </div>

                    <form class="todo-input-group" id="todoForm" onsubmit="addTodo(event)">
                        <input type="text" id="todoInput" class="todo-input" placeholder="What needs your focus today?" required autocomplete="off" maxlength="250">
                        <button type="submit" class="todo-add-btn"><i class="fas fa-arrow-up"></i></button>
                    </form>

                    <ul class="todo-list" id="todoList"></ul>

                    <div id="emptyTodoState" class="todo-empty">
                        <i class="fas fa-check-circle"></i>
                        <h3>All clear!</h3>
                        <p>No pending tasks. Enjoy your break.</p>
                    </div>
                </div>

                <!-- Music -->
                <div class="bot-panel">
                    <div class="bot-label"><i class="fas fa-headphones-alt" style="color:var(--primary);"></i> Ambient Audio</div>
                    <iframe class="music-iframe" src="https://www.youtube.com/embed/jfKfPfyJRdk?autoplay=0" title="Lofi Girl Radio" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                </div>
            </div>

            <?php include 'footer.php'; ?>
        </div>
    </main>

</div>

<script>
/* =========================================================
   STATS (localStorage-based, resets daily)
========================================================= */
function getTodayKey() {
    return new Date().toISOString().slice(0, 10);
}
function loadStats() {
    const today = getTodayKey();
    const saved = JSON.parse(localStorage.getItem('zp_study_stats') || '{}');
    if (saved.date !== today) {
        return { date: today, sessions: 0, focusMin: 0 };
    }
    return saved;
}
function saveStats(stats) {
    localStorage.setItem('zp_study_stats', JSON.stringify(stats));
}
function loadStreak() {
    const today = getTodayKey();
    const data  = JSON.parse(localStorage.getItem('zp_study_streak') || '{"streak":0,"last":""}');
    const yesterday = new Date(); yesterday.setDate(yesterday.getDate() - 1);
    const yKey = yesterday.toISOString().slice(0, 10);
    if (data.last === today) return data.streak;
    if (data.last === yKey) return data.streak; // still valid, session not done yet today
    return 0;
}
function bumpStreak() {
    const today = getTodayKey();
    const data  = JSON.parse(localStorage.getItem('zp_study_streak') || '{"streak":0,"last":""}');
    const yesterday = new Date(); yesterday.setDate(yesterday.getDate() - 1);
    const yKey = yesterday.toISOString().slice(0, 10);
    if (data.last === today) return; // already bumped
    const newStreak = (data.last === yKey || data.last === '') ? data.streak + 1 : 1;
    localStorage.setItem('zp_study_streak', JSON.stringify({ streak: newStreak, last: today }));
}
function renderStats(sessionsOverride) {
    const stats = loadStats();
    const sessions = sessionsOverride !== undefined ? sessionsOverride : stats.sessions;
    document.getElementById('statSessions').textContent = sessions;
    document.getElementById('statFocus').textContent = stats.focusMin + 'm';
    document.getElementById('statStreak').textContent = loadStreak() + '🔥';
    document.getElementById('sessionCountLabel').textContent = '🍅 ' + sessions + ' session' + (sessions !== 1 ? 's' : '') + ' completed today';
}

/* =========================================================
   POMODORO TIMER
========================================================= */
let timerInterval, timeRemaining, isRunning = false, currentMode = 'pomo';

function getModes() {
    return {
        pomo:  { time: Math.max(1, parseInt(document.getElementById('durFocus').value, 10)) * 60 },
        short: { time: Math.max(1, parseInt(document.getElementById('durShort').value, 10)) * 60 },
        long:  { time: Math.max(1, parseInt(document.getElementById('durLong').value, 10)) * 60 },
    };
}

function updateDisplay() {
    const m = Math.floor(timeRemaining / 60);
    const s = timeRemaining % 60;
    const txt = `${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
    document.getElementById('timeDisplay').textContent = txt;
    document.title = isRunning ? `${txt} - Study Tools` : 'Study Tools - ZPortal';
}

function setMode(mode, btn) {
    clearInterval(timerInterval);
    isRunning = false;
    currentMode = mode;
    timeRemaining = getModes()[mode].time;
    document.querySelectorAll('.pill-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('startBtn').innerHTML = '<i class="fas fa-play" style="margin-left:4px;"></i>';
    updateDisplay();
}

function toggleTimer() {
    const btn = document.getElementById('startBtn');
    if (isRunning) {
        clearInterval(timerInterval);
        isRunning = false;
        btn.innerHTML = '<i class="fas fa-play" style="margin-left:4px;"></i>';
        updateDisplay();
    } else {
        isRunning = true;
        btn.innerHTML = '<i class="fas fa-pause"></i>';
        updateDisplay();
        timerInterval = setInterval(() => {
            timeRemaining--;
            updateDisplay();
            if (timeRemaining <= 0) timerComplete();
        }, 1000);
    }
}

function resetTimer() {
    clearInterval(timerInterval);
    isRunning = false;
    timeRemaining = getModes()[currentMode].time;
    document.getElementById('startBtn').innerHTML = '<i class="fas fa-play" style="margin-left:4px;"></i>';
    updateDisplay();
}

function skipTimer() {
    if (confirm("Skip current session?")) timerComplete();
}

function onDurationChange() {
    if (!isRunning) {
        timeRemaining = getModes()[currentMode].time;
        updateDisplay();
    }
}

function timerComplete() {
    clearInterval(timerInterval);
    isRunning = false;
    document.getElementById('startBtn').innerHTML = '<i class="fas fa-play" style="margin-left:4px;"></i>';
    document.title = 'Study Tools - ZPortal';
    playAlarm();

    if (currentMode === 'pomo') {
        const stats = loadStats();
        stats.sessions++;
        stats.focusMin += Math.max(1, parseInt(document.getElementById('durFocus').value, 10));
        saveStats(stats);
        bumpStreak();
        renderStats(stats.sessions);
    }

    const msg = document.createElement('div');
    msg.innerHTML = `<div style="position:fixed;top:28px;left:50%;transform:translateX(-50%);background:var(--surface);backdrop-filter:blur(20px);color:var(--text);padding:0.9rem 1.75rem;border-radius:50px;box-shadow:0 8px 24px rgba(0,0,0,0.12);border:1px solid var(--glass-border);z-index:9999;font-weight:700;font-size:0.95rem;display:flex;align-items:center;gap:8px;"><i class="fas fa-bell" style="color:var(--primary);"></i> Time's up — great work!</div>`;
    document.body.appendChild(msg);
    setTimeout(() => {
        msg.firstElementChild.style.opacity = '0';
        msg.firstElementChild.style.transition = 'opacity 0.5s';
        setTimeout(() => msg.remove(), 500);
    }, 5000);

    resetTimer();
}

function playAlarm() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(800, ctx.currentTime);
        gain.gain.setValueAtTime(0, ctx.currentTime);
        gain.gain.linearRampToValueAtTime(0.45, ctx.currentTime + 0.05);
        gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.6);
        osc.connect(gain); gain.connect(ctx.destination);
        osc.start(); setTimeout(() => osc.stop(), 700);
    } catch(e) {}
}

/* =========================================================
   TODO LIST
========================================================= */
let todos = [];

function escapeHtml(str) {
    return (str || '').toString()
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}

function updateProgress() {
    const done  = todos.filter(t => t.completed).length;
    const total = todos.length;
    const pct   = total > 0 ? Math.round((done / total) * 100) : 0;
    document.getElementById('progressFill').style.width = pct + '%';
    document.getElementById('progressLabel').textContent = `${done} / ${total} done`;
    document.getElementById('statTasks').textContent = total > 0 ? `${done}/${total}` : '–';
}

async function fetchTodos() {
    try {
        const res = await fetch('/study_tool.php?ajax=1&action=get');
        todos = await res.json();
        renderTodos();
    } catch(e) { console.error("Error loading tasks", e); }
}

function renderTodos() {
    const list  = document.getElementById('todoList');
    const empty = document.getElementById('emptyTodoState');
    list.innerHTML = '';

    if (todos.length === 0) {
        empty.style.display = 'block';
    } else {
        empty.style.display = 'none';
        todos.forEach((todo, i) => {
            const li = document.createElement('li');
            li.className = `todo-item${todo.completed ? ' completed' : ''}`;
            li.onclick = e => {
                if (e.target.tagName !== 'INPUT' && !e.target.closest('button')) toggleTodo(i);
            };
            li.innerHTML = `
                <input type="checkbox" class="todo-checkbox" ${todo.completed ? 'checked' : ''} onclick="toggleTodo(${i}); event.stopPropagation();">
                <span class="todo-text">${escapeHtml(todo.text)}</span>
                <button class="todo-delete" onclick="deleteTodo(${i}); event.stopPropagation();" title="Remove">
                    <i class="fas fa-times"></i>
                </button>`;
            list.appendChild(li);
        });
    }
    updateProgress();
}

async function addTodo(e) {
    e.preventDefault();
    const input = document.getElementById('todoInput');
    const text  = input.value.trim();
    if (!text) return;
    input.value = '';
    const fd = new FormData();
    fd.append('action', 'add'); fd.append('text', text);
    try {
        const res  = await fetch('/study_tool.php?ajax=1', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success !== false) {
            todos.push({ id: data.id, text, completed: false });
            renderTodos();
        } else { alert(data.error || 'Failed to add task.'); }
    } catch(e) { console.error(e); }
}

async function toggleTodo(index) {
    todos[index].completed = !todos[index].completed;
    renderTodos();
    const fd = new FormData();
    fd.append('action', 'toggle');
    fd.append('task_id', todos[index].id);
    fd.append('completed', todos[index].completed ? 1 : 0);
    try {
        const res  = await fetch('/study_tool.php?ajax=1', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) throw new Error(data.error);
    } catch(e) {
        todos[index].completed = !todos[index].completed;
        renderTodos();
    }
}

async function deleteTodo(index) {
    const taskId  = todos[index].id;
    const removed = todos.splice(index, 1)[0];
    renderTodos();
    const fd = new FormData();
    fd.append('action', 'delete'); fd.append('task_id', taskId);
    try {
        const res  = await fetch('/study_tool.php?ajax=1', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) throw new Error(data.error);
    } catch(e) {
        todos.splice(index, 0, removed);
        renderTodos();
    }
}

/* =========================================================
   INIT
========================================================= */
document.addEventListener('DOMContentLoaded', () => {
    timeRemaining = getModes()['pomo'].time;
    updateDisplay();
    renderStats();
    fetchTodos();
});
</script>
</body>
</html>
