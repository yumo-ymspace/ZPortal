<?php
session_start();
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']);
session_write_close();

$stmt_user = $conn->prepare("SELECT name, email, class_name FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }

$gradients = [
    'linear-gradient(135deg, #059669 0%, #047857 100%)',
    'linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)',
    'linear-gradient(135deg, #d4af37 0%, #b48c1a 100%)',
    'linear-gradient(135deg, #ec4899 0%, #be185d 100%)',
    'linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%)',
    'linear-gradient(135deg, #10b981 0%, #047857 100%)',
    'linear-gradient(135deg, #f43f5e 0%, #be123c 100%)',
    'linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%)',
];

// ─── AJAX: Add Class ────────────────────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'add_class') {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['status' => 'error']); exit; }

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) { echo json_encode(['status' => 'forbidden']); exit; }

    $name           = htmlspecialchars(strip_tags(trim($_POST['name'] ?? '')), ENT_QUOTES, 'UTF-8');
    $section        = htmlspecialchars(strip_tags(trim($_POST['section'] ?? '')), ENT_QUOTES, 'UTF-8');
    $raw_url        = trim($_POST['url'] ?? '');
    $gradient_index = max(0, min(7, intval($_POST['gradient_index'] ?? 0)));

    if (empty($name)) { echo json_encode(['status' => 'error', 'message' => 'Class name is required.']); exit; }

    // Validate URL only if provided
    $url = '';
    if (!empty($raw_url)) {
        $url = filter_var($raw_url, FILTER_SANITIZE_URL);
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid URL.']); exit;
        }
    }

    $section_val = $section ?: null;
    $url_val     = $url ?: null;

    $stmt = $conn->prepare("INSERT INTO user_classes (user_id, name, section, url, gradient_index) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("isssi", $uid, $name, $section_val, $url_val, $gradient_index);

    if ($stmt->execute()) {
        $new_id = $stmt->insert_id;
        echo json_encode([
            'status'         => 'success',
            'id'             => $new_id,
            'name'           => $name,
            'section'        => $section,
            'url'            => $url,
            'gradient'       => $gradients[$gradient_index],
            'gradient_index' => $gradient_index,
            'initial'        => strtoupper(mb_substr($name, 0, 1)),
            'is_hidden'      => 0,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error.']);
    }
    exit;
}

// ─── AJAX: Delete Class ─────────────────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'delete_class') {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['status' => 'error']); exit; }

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) { echo json_encode(['status' => 'forbidden']); exit; }

    $class_id = intval($_POST['class_id'] ?? 0);
    if ($class_id <= 0) { echo json_encode(['status' => 'error']); exit; }

    $stmt = $conn->prepare("DELETE FROM user_classes WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $class_id, $uid);
    $stmt->execute();

    echo json_encode(['status' => 'success']);
    exit;
}

// ─── AJAX: Toggle Hide ──────────────────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'toggle_hide') {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['status' => 'error']); exit; }

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) { echo json_encode(['status' => 'forbidden']); exit; }

    $class_id = intval($_POST['class_id'] ?? 0);
    if ($class_id <= 0) { echo json_encode(['status' => 'error']); exit; }

    // Flip the is_hidden flag (only if it belongs to this user)
    $stmt = $conn->prepare("UPDATE user_classes SET is_hidden = NOT is_hidden WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $class_id, $uid);
    $stmt->execute();

    echo json_encode(['status' => 'success']);
    exit;
}

// ─── Initial Page Load: Fetch classes ───────────────────────────────────────
$stmt_classes = $conn->prepare("SELECT id, name, section, url, gradient_index, is_hidden FROM user_classes WHERE user_id = ? ORDER BY is_hidden ASC, created_at ASC");
$stmt_classes->bind_param("i", $uid);
$stmt_classes->execute();
$all_classes = $stmt_classes->get_result()->fetch_all(MYSQLI_ASSOC);

$gradients_json = json_encode($gradients);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Groups & Classes - ZPortal</title>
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
        /* --- Add Class Button --- */
        .btn-add-class {
            display: inline-flex; align-items: center; gap: 8px;
            background: var(--primary); color: white;
            padding: 0.7rem 1.4rem; border-radius: 50px;
            font-weight: 700; font-size: 0.9rem; border: none; cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
            white-space: nowrap;
        }
        .btn-add-class:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 6px 18px rgba(5, 150, 105, 0.35); }

        /* --- Grid --- */
        .gc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.25rem; align-items: stretch; }

        .gc-card {
            background: var(--white);
            border-radius: 10px; border: 1px solid var(--card-border);
            display: flex; flex-direction: column; height: 100%;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none; color: inherit;
            box-shadow: var(--shadow-premium); position: relative;
            opacity: 0; animation: fadeIn 0.4s ease-out forwards; min-width: 0;
        }
        .gc-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-hover); border-color: var(--card-border); }
        .gc-card.no-link { cursor: default; }
        .gc-card.no-link:hover { transform: translateY(-2px); }

        .gc-card-header {
            padding: 1.25rem 4.5rem 2.5rem 1.25rem; color: white;
            position: relative; min-height: 100px; box-sizing: border-box;
            z-index: 2; width: 100%; min-width: 0;
        }
        .gc-card-header-bg {
            position: absolute; inset: 0; border-radius: 10px 10px 0 0; overflow: hidden; z-index: -1;
        }
        .gc-card-header-bg::after {
            content: ''; position: absolute; top: -30px; right: -30px; width: 120px; height: 120px;
            background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
            border-radius: 50%; pointer-events: none;
        }

        .course-options-btn {
            position: absolute; top: 0.8rem; right: 0.8rem;
            color: rgba(255,255,255,0.8); cursor: pointer; padding: 6px;
            border-radius: 50%; transition: all 0.2s ease; z-index: 20;
            display: flex; align-items: center; justify-content: center;
            width: 30px; height: 30px;
        }
        .course-options-btn:hover { background: rgba(255,255,255,0.25); color: white; }

        .gc-card-title, .gc-card-section { position: relative; z-index: 1; display: block; width: 100%; }
        .gc-card-title {
            font-size: 1.1rem; font-weight: 800; margin: 0;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            color: white; letter-spacing: -0.2px; text-shadow: 0 1px 3px rgba(0,0,0,0.2);
            transition: opacity 0.2s; line-height: 1.3; padding-right: 2rem;
        }
        .gc-card-section {
            font-size: 0.85rem; font-weight: 600; opacity: 0.9;
            margin: 0.25rem 0 0 0; white-space: nowrap; overflow: hidden;
            text-overflow: ellipsis; color: white;
        }

        .gc-card-avatar {
            position: absolute; bottom: -20px; right: 1.25rem;
            width: 50px; height: 50px; border-radius: 50%;
            background: var(--white);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem; color: var(--text);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            border: 2px solid var(--white); overflow: hidden;
            font-weight: 800; z-index: 10;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .gc-card:hover .gc-card-avatar { transform: scale(1.05) rotate(-5deg); }

        .gc-card-body {
            padding: 2rem 1.25rem 1.25rem 1.25rem; flex-grow: 1;
            background: transparent; display: flex; flex-direction: column;
            min-width: 0; width: 100%; box-sizing: border-box;
        }

        .gc-card-footer {
            border-top: 1px solid var(--card-border);
            padding: 0.75rem 1.25rem;
            display: flex; justify-content: flex-end; gap: 1rem;
            color: var(--text-light); margin-top: auto;
        }
        .gc-card-footer i {
            cursor: pointer; transition: all 0.2s ease; font-size: 1.1rem;
            padding: 6px; border-radius: 50%;
        }
        .gc-card-footer i:hover { color: var(--primary); background: var(--hover-bg); transform: scale(1.1); }

        /* --- Context menu --- */
        .context-menu {
            position: fixed; background: var(--white); border: 1px solid var(--card-border);
            box-shadow: var(--shadow-premium); border-radius: 0.75rem; overflow: hidden;
            z-index: 2000; min-width: 170px; padding: 0.5rem;
            animation: fadeIn 0.2s ease-out;
        }
        .context-menu button {
            display: flex; align-items: center; gap: 10px; width: 100%; text-align: left;
            padding: 0.75rem 1rem; border: none; background: transparent; color: var(--text);
            cursor: pointer; transition: background 0.2s, color 0.2s; font-size: 0.9rem;
            font-weight: 600; border-radius: 0.5rem;
        }
        .context-menu button:hover { background: var(--hover-bg); color: var(--primary); }
        .context-menu button.danger:hover { color: #e53e3e; }
        .context-menu .menu-divider { height: 1px; background: var(--card-border); margin: 0.25rem 0; }

        /* --- Hidden section --- */
        .hidden-section { margin-top: 3rem; padding-top: 2rem; border-top: 1px dashed var(--card-border); display: none; animation: fadeIn 0.4s ease-out; }
        .hidden-section-header { display: flex; align-items: center; gap: 10px; font-size: 1.2rem; font-weight: 800; color: var(--text-light); margin-bottom: 1.5rem; }
        .btn-toggle-hidden {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            background: var(--empty-bg); color: var(--text-light); border: 1px solid var(--card-border);
            padding: 0.75rem 1.5rem; border-radius: 50px; font-weight: 700; font-size: 0.9rem;
            cursor: pointer; transition: all 0.2s ease; margin-top: 2.5rem; width: 100%; max-width: 320px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        .btn-toggle-hidden:hover { background: var(--hover-bg); color: var(--text); border-color: var(--text-light); transform: translateY(-2px); box-shadow: 0 4px 10px rgba(0,0,0,0.05); }

        /* --- Modal card (page-specific sizing/layout) --- */
        .modal-overlay.open { display: flex; opacity: 1; pointer-events: all; }

        .modal-card {
            background: var(--white); border-radius: 10px;
            border: 1px solid var(--card-border);
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
            width: 100%; max-width: 480px; padding: 2rem;
            transform: translateY(20px) scale(0.97);
            transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        .modal-overlay.open .modal-card { transform: translateY(0) scale(1); }

        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; }
        .modal-header h2 { margin: 0; font-size: 1.3rem; font-weight: 800; color: var(--text); letter-spacing: -0.3px; }
        .modal-close {
            width: 32px; height: 32px; border-radius: 50%; border: none;
            background: var(--empty-bg); color: var(--text-light); cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.2s ease; font-size: 1rem;
        }
        .modal-close:hover { background: var(--hover-bg); color: var(--text); }

        .form-group { margin-bottom: 1.25rem; }
        .form-group label { display: block; font-weight: 700; margin-bottom: 0.5rem; color: var(--text); font-size: 0.9rem; }
        .form-group input {
            width: 100%; padding: 0.8rem 1rem;
            border: 1.5px solid var(--card-border); border-radius: 0.75rem;
            font-size: 0.95rem; background: var(--empty-bg); color: var(--text);
            transition: border-color 0.2s, box-shadow 0.2s; box-sizing: border-box;
        }
        .form-group input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(5,150,105,0.1); }
        .form-group input::placeholder { color: var(--text-light); }

        /* --- Color picker swatches --- */
        .color-swatches { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 0.5rem; }
        .color-swatch {
            width: 36px; height: 36px; border-radius: 50%; cursor: pointer;
            border: 3px solid transparent; transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(0,0,0,0.15);
        }
        .color-swatch:hover { transform: scale(1.15); }
        .color-swatch.selected { border-color: var(--text); box-shadow: 0 0 0 2px var(--white), 0 0 0 4px var(--text); }

        /* --- Preview strip in modal --- */
        .preview-strip {
            height: 6px; border-radius: 3px; margin-bottom: 1.5rem;
            transition: background 0.3s ease;
        }

        .btn-modal-submit {
            width: 100%; background: var(--primary); color: white;
            padding: 0.9rem; border: none; border-radius: 0.75rem;
            font-weight: 800; font-size: 1rem; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 12px rgba(5,150,105,0.25); margin-top: 0.5rem;
        }
        .btn-modal-submit:hover { background: var(--primary-dark); transform: translateY(-1px); box-shadow: 0 6px 16px rgba(5,150,105,0.35); }
        .btn-modal-submit:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }

        .modal-error {
            background: rgba(229,62,62,0.1); color: #e53e3e;
            border: 1px solid rgba(229,62,62,0.2); border-radius: 0.5rem;
            padding: 0.75rem 1rem; font-size: 0.9rem; font-weight: 600;
            margin-bottom: 1rem; display: none;
        }

        @media (max-width: 768px) {
            .gc-grid { grid-template-columns: minmax(0, 1fr); gap: 1rem; }
            .btn-toggle-hidden { max-width: 100%; }
            .modal-card { padding: 1.5rem; }
        }
    </style>
</head>
<body>

<div class="app-container">

    <?php
    $active_tab = 'groups';
    include 'lefttab.php';
    ?>

    <main class="main-content">
        <div class="content-wrapper">

            <div class="header-area">
                <div class="header-text">
                    <h1><i class="fas fa-layer-group" style="color: var(--primary);"></i> Groups & Classes</h1>
                    <p>Manage and access your personal class modules.</p>
                </div>
                <button class="btn-add-class" onclick="openAddModal()">
                    <i class="fas fa-plus"></i> Add Class
                </button>
            </div>

            <!-- Rendered server-side for instant load -->
            <div id="dynamic-content">
                <?php
                $visible = array_filter($all_classes, fn($c) => !$c['is_hidden']);
                $hidden  = array_filter($all_classes, fn($c) => $c['is_hidden']);

                if (empty($all_classes)):
                ?>
                    <div class="empty-state">
                        <i class="fas fa-chalkboard main-icon"></i>
                        <h2>No Classes Yet</h2>
                        <p>Add your first class using the button above. You can include a link to Google Classroom, a shared Google Drive folder, or any other resource.</p>
                    </div>
                <?php else: ?>
                    <div class="gc-grid">
                        <?php foreach ($visible as $i => $cls):
                            $gradient = $gradients[$cls['gradient_index']] ?? $gradients[0];
                            $initial  = htmlspecialchars(strtoupper(mb_substr($cls['name'], 0, 1)), ENT_QUOTES, 'UTF-8');
                            $tag      = !empty($cls['url']) ? 'a' : 'div';
                            $href_attr = !empty($cls['url']) ? 'href="' . htmlspecialchars($cls['url'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer"' : '';
                            $delay    = number_format(0.1 + ($i * 0.05), 2);
                        ?>
                        <<?= $tag ?> <?= $href_attr ?> class="gc-card<?= empty($cls['url']) ? ' no-link' : '' ?>" style="animation-delay: <?= $delay ?>s;" data-id="<?= intval($cls['id']) ?>">
                            <div class="gc-card-header">
                                <div class="gc-card-header-bg" style="background: <?= $gradient ?>;"></div>
                                <div class="course-options-btn" onclick="openCourseOptions(event, <?= intval($cls['id']) ?>, false)">
                                    <i class="fas fa-ellipsis-v"></i>
                                </div>
                                <h2 class="gc-card-title" title="<?= htmlspecialchars($cls['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cls['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                <?php if (!empty($cls['section'])): ?>
                                    <p class="gc-card-section" title="<?= htmlspecialchars($cls['section'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cls['section'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>
                                <div class="gc-card-avatar">
                                    <span style="background: <?= $gradient ?>; -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                                        <?= $initial ?>
                                    </span>
                                </div>
                            </div>
                            <div class="gc-card-body"></div>
                            <div class="gc-card-footer">
                                <?php if (!empty($cls['url'])): ?>
                                <i class="fas fa-external-link-alt" title="Open Link"></i>
                                <?php endif; ?>
                                <i class="fas fa-eye-slash" title="Hide Class" onclick="toggleHide(event, <?= intval($cls['id']) ?>, false)"></i>
                                <i class="fas fa-trash-alt" title="Delete Class" onclick="deleteClass(event, <?= intval($cls['id']) ?>)"></i>
                            </div>
                        </<?= $tag ?>>
                        <?php endforeach; ?>
                    </div>

                    <?php if (!empty($hidden)): ?>
                    <div style="text-align: center;">
                        <button class="btn-toggle-hidden" onclick="toggleHiddenSection()" id="toggleHiddenBtn">
                            <i class="fas fa-eye"></i> Show <?= count($hidden) ?> Hidden Class<?= count($hidden) > 1 ? 'es' : '' ?>
                        </button>
                    </div>
                    <div id="hiddenCoursesSection" class="hidden-section">
                        <div class="hidden-section-header">
                            <i class="fas fa-archive"></i> Hidden Classes
                        </div>
                        <div class="gc-grid" style="opacity: 0.6; filter: grayscale(30%);">
                            <?php foreach ($hidden as $i => $cls):
                                $gradient = $gradients[$cls['gradient_index']] ?? $gradients[0];
                                $initial  = htmlspecialchars(strtoupper(mb_substr($cls['name'], 0, 1)), ENT_QUOTES, 'UTF-8');
                                $tag      = !empty($cls['url']) ? 'a' : 'div';
                                $href_attr = !empty($cls['url']) ? 'href="' . htmlspecialchars($cls['url'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer"' : '';
                                $delay    = number_format(0.1 + ($i * 0.05), 2);
                            ?>
                            <<?= $tag ?> <?= $href_attr ?> class="gc-card<?= empty($cls['url']) ? ' no-link' : '' ?>" style="animation-delay: <?= $delay ?>s;" data-id="<?= intval($cls['id']) ?>">
                                <div class="gc-card-header">
                                    <div class="gc-card-header-bg" style="background: <?= $gradient ?>;"></div>
                                    <div class="course-options-btn" onclick="openCourseOptions(event, <?= intval($cls['id']) ?>, true)">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </div>
                                    <h2 class="gc-card-title" title="<?= htmlspecialchars($cls['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cls['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                    <?php if (!empty($cls['section'])): ?>
                                        <p class="gc-card-section" title="<?= htmlspecialchars($cls['section'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cls['section'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                    <div class="gc-card-avatar">
                                        <span style="background: <?= $gradient ?>; -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                                            <?= $initial ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="gc-card-body"></div>
                                <div class="gc-card-footer">
                                    <?php if (!empty($cls['url'])): ?>
                                    <i class="fas fa-external-link-alt" title="Open Link"></i>
                                    <?php endif; ?>
                                    <i class="fas fa-eye" title="Unhide Class" onclick="toggleHide(event, <?= intval($cls['id']) ?>, true)"></i>
                                    <i class="fas fa-trash-alt" title="Delete Class" onclick="deleteClass(event, <?= intval($cls['id']) ?>)"></i>
                                </div>
                            </<?= $tag ?>>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php include 'footer.php'; ?>
        </div>
    </main>

    <!-- Context menu -->
    <div id="courseContextMenu" class="context-menu" style="display: none;">
        <button id="ctxToggleHide" onclick="ctxToggleHide()"><i class="fas fa-eye-slash"></i> Hide Class</button>
        <div class="menu-divider"></div>
        <button class="danger" id="ctxDelete" onclick="ctxDelete()"><i class="fas fa-trash-alt"></i> Delete Class</button>
    </div>

</div>

<!-- Add Class Modal -->
<div class="modal-overlay" id="addModal" onclick="handleOverlayClick(event)">
    <div class="modal-card">
        <div class="modal-header">
            <h2><i class="fas fa-plus-circle" style="color:var(--primary);margin-right:8px;"></i>Add a Class</h2>
            <button class="modal-close" onclick="closeAddModal()"><i class="fas fa-times"></i></button>
        </div>

        <div class="preview-strip" id="previewStrip" style="background: linear-gradient(135deg, #059669 0%, #047857 100%);"></div>

        <div id="modalError" class="modal-error"></div>

        <div class="form-group">
            <label for="inputName">Class / Subject Name <span style="color:#e53e3e;">*</span></label>
            <input type="text" id="inputName" placeholder="e.g. Additional Mathematics" maxlength="150">
        </div>
        <div class="form-group">
            <label for="inputSection">Teacher / Section <span style="color:var(--text-light);font-weight:500;">(optional)</span></label>
            <input type="text" id="inputSection" placeholder="e.g. Mr Tan Wei Ming" maxlength="100">
        </div>
        <div class="form-group">
            <label for="inputUrl">Link <span style="color:var(--text-light);font-weight:500;">(optional)</span></label>
            <input type="url" id="inputUrl" placeholder="e.g. https://classroom.google.com/..." maxlength="500">
        </div>
        <div class="form-group">
            <label>Colour</label>
            <div class="color-swatches" id="colorSwatches"></div>
        </div>

        <button class="btn-modal-submit" id="modalSubmitBtn" onclick="submitAddClass()">
            <i class="fas fa-plus"></i> Add Class
        </button>
    </div>
</div>

<script>
    const GRADIENTS = <?= $gradients_json ?>;
    const GRADIENT_COLORS = ['#059669','#3b82f6','#d4af37','#ec4899','#8b5cf6','#10b981','#f43f5e','#0ea5e9'];

    let activeClassId  = null;
    let activeIsHidden = false;
    let selectedGradientIndex = 0;

    // ── Colour swatches setup ────────────────────────────────────────────────
    (function buildSwatches() {
        const container = document.getElementById('colorSwatches');
        GRADIENT_COLORS.forEach((color, i) => {
            const el = document.createElement('div');
            el.className = 'color-swatch' + (i === 0 ? ' selected' : '');
            el.style.background = GRADIENTS[i];
            el.title = 'Color ' + (i + 1);
            el.onclick = () => selectGradient(i);
            container.appendChild(el);
        });
    })();

    function selectGradient(index) {
        selectedGradientIndex = index;
        document.querySelectorAll('.color-swatch').forEach((el, i) => {
            el.classList.toggle('selected', i === index);
        });
        document.getElementById('previewStrip').style.background = GRADIENTS[index];
    }

    // ── Modal ────────────────────────────────────────────────────────────────
    function openAddModal() {
        document.getElementById('inputName').value = '';
        document.getElementById('inputSection').value = '';
        document.getElementById('inputUrl').value = '';
        document.getElementById('modalError').style.display = 'none';
        selectGradient(0);
        document.getElementById('addModal').classList.add('open');
        setTimeout(() => document.getElementById('inputName').focus(), 100);
    }

    function closeAddModal() {
        document.getElementById('addModal').classList.remove('open');
    }

    function handleOverlayClick(e) {
        if (e.target === document.getElementById('addModal')) closeAddModal();
    }

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeAddModal();
    });

    async function submitAddClass() {
        const name    = document.getElementById('inputName').value.trim();
        const section = document.getElementById('inputSection').value.trim();
        const url     = document.getElementById('inputUrl').value.trim();
        const errEl   = document.getElementById('modalError');
        const btn     = document.getElementById('modalSubmitBtn');

        errEl.style.display = 'none';
        if (!name) { showModalError('Please enter a class name.'); return; }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Adding...';

        const formData = new FormData();
        formData.append('name', name);
        formData.append('section', section);
        formData.append('url', url);
        formData.append('gradient_index', selectedGradientIndex);

        try {
            const res  = await fetch('/grp_class.php?ajax=add_class', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.status === 'success') {
                closeAddModal();
                // Optimistic: reload page to re-render server-side HTML
                location.reload();
            } else {
                showModalError(data.message || 'Something went wrong. Please try again.');
            }
        } catch {
            showModalError('Network error. Please check your connection.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-plus"></i> Add Class';
        }
    }

    function showModalError(msg) {
        const el = document.getElementById('modalError');
        el.textContent = msg;
        el.style.display = 'block';
    }

    // ── Context menu ─────────────────────────────────────────────────────────
    function openCourseOptions(e, classId, isHidden) {
        e.preventDefault();
        e.stopPropagation();

        activeClassId  = classId;
        activeIsHidden = isHidden;

        const btn = document.getElementById('ctxToggleHide');
        if (isHidden) {
            btn.innerHTML = '<i class="fas fa-eye"></i> Unhide Class';
        } else {
            btn.innerHTML = '<i class="fas fa-eye-slash"></i> Hide Class';
        }

        const menu = document.getElementById('courseContextMenu');
        menu.style.display = 'block';

        let left = e.clientX, top = e.clientY;
        if (left + 180 > window.innerWidth) left = window.innerWidth - 200;
        if (top + 120 > window.innerHeight) top = window.innerHeight - 130;
        menu.style.left = left + 'px';
        menu.style.top  = top + 'px';
    }

    document.addEventListener('click', () => {
        document.getElementById('courseContextMenu').style.display = 'none';
    });

    function ctxToggleHide() {
        if (activeClassId) performToggleHide(activeClassId, activeIsHidden);
    }

    function ctxDelete() {
        if (activeClassId) performDelete(activeClassId);
    }

    // ── Footer icon shortcuts ─────────────────────────────────────────────────
    function toggleHide(e, classId, isHidden) {
        e.preventDefault();
        e.stopPropagation();
        performToggleHide(classId, isHidden);
    }

    function deleteClass(e, classId) {
        e.preventDefault();
        e.stopPropagation();
        performDelete(classId);
    }

    // ── Core actions ──────────────────────────────────────────────────────────
    async function performToggleHide(classId, isHidden) {
        document.getElementById('courseContextMenu').style.display = 'none';
        const fd = new FormData();
        fd.append('class_id', classId);
        try {
            await fetch('/grp_class.php?ajax=toggle_hide', { method: 'POST', body: fd });
        } catch { /* silent */ }
        location.reload();
    }

    async function performDelete(classId) {
        if (!confirm('Delete this class? This cannot be undone.')) return;
        document.getElementById('courseContextMenu').style.display = 'none';
        const fd = new FormData();
        fd.append('class_id', classId);
        try {
            await fetch('/grp_class.php?ajax=delete_class', { method: 'POST', body: fd });
        } catch { /* silent */ }
        // Optimistic remove from DOM
        const card = document.querySelector(`.gc-card[data-id="${classId}"]`);
        if (card) card.style.transition = 'opacity 0.3s, transform 0.3s', card.style.opacity = '0', card.style.transform = 'scale(0.95)';
        setTimeout(() => location.reload(), 350);
    }

    // ── Hidden section toggle ─────────────────────────────────────────────────
    function toggleHiddenSection() {
        const sec = document.getElementById('hiddenCoursesSection');
        const btn = document.getElementById('toggleHiddenBtn');
        if (!sec) return;
        const hiddenCount = <?= count($hidden) ?>;
        if (sec.style.display === 'block') {
            sec.style.display = 'none';
            btn.innerHTML = `<i class="fas fa-eye"></i> Show ${hiddenCount} Hidden Class${hiddenCount !== 1 ? 'es' : ''}`;
        } else {
            sec.style.display = 'block';
            btn.innerHTML = `<i class="fas fa-eye-slash"></i> Hide Archive`;
        }
    }
</script>
</body>
</html>
