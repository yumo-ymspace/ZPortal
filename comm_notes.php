<?php
session_start();
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']);

$stmt_user = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }

session_write_close();

$public_notes = [];
$search_query = trim($_GET['search'] ?? '');
if (mb_strlen($search_query) > 100) $search_query = mb_substr($search_query, 0, 100);

$check = $conn->query("SHOW COLUMNS FROM notes LIKE 'is_public'");
if ($check && $check->num_rows > 0) {
    $sql = "SELECT n.id, n.notes_id, n.title, n.content, n.color_tag, n.attachment_url, n.last_updated, s.name AS author_name
            FROM notes n
            JOIN students s ON n.user_id = s.id
            WHERE n.is_public = 2";
    if (!empty($search_query)) { $sql .= " AND (n.title LIKE ? OR s.name LIKE ?)"; }
    $sql .= " ORDER BY n.last_updated DESC LIMIT 100";
    $stmt = $conn->prepare($sql);
    if (!empty($search_query)) {
        $like = "%" . $search_query . "%";
        $stmt->bind_param("ss", $like, $like);
    }
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while($row = $res->fetch_assoc()) $public_notes[] = $row;
    }
}

// Prepare JS data for preview switching
$notes_for_js = [];
foreach ($public_notes as $n) {
    $notes_for_js[] = [
        'id'      => $n['notes_id'],
        'title'   => empty($n['title']) ? 'Untitled Note' : strip_tags($n['title']),
        'content' => strip_tags($n['content']),
        'color'   => preg_match('/^#[a-fA-F0-9]{6}$/', $n['color_tag']) ? $n['color_tag'] : '#059669',
        'author'  => strip_tags($n['author_name']),
        'date'    => date('d M Y, h:i A', strtotime($n['last_updated'])),
        'has_attach' => !empty($n['attachment_url']),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Community Notes - ZPortal</title>
    <base href="/">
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
        /* ── Community Notes: Split Pane ── */
        .pg-title-row {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 1.1rem;
        }
        .pg-title { font-size: 1.2rem; font-weight: 700; margin: 0; color: var(--text); letter-spacing: -0.3px; }
        .pg-count { font-size: 0.78rem; color: var(--text-light); font-weight: 600; margin-left: 8px; }

        .split-pane {
            display: grid;
            grid-template-columns: 300px 1fr;
            border: 1px solid var(--card-border);
            border-radius: 10px; overflow: hidden;
            background: var(--white);
            min-height: 500px;
            height: calc(100vh - 230px);
            max-height: 800px;
            flex: 1;
        }

        /* Sidebar */
        .split-sidebar {
            border-right: 1px solid var(--card-border);
            display: flex; flex-direction: column; overflow: hidden;
            background: var(--empty-bg);
        }
        .sidebar-header {
            padding: 10px 12px; border-bottom: 1px solid var(--card-border); flex-shrink: 0;
        }
        .sidebar-search {
            width: 100%; padding: 7px 10px; border: 1px solid var(--card-border);
            border-radius: 7px; font-size: 0.8rem; font-family: inherit;
            background: var(--white); color: var(--text); outline: none;
            box-sizing: border-box; transition: border-color 0.15s;
        }
        .sidebar-search:focus { border-color: var(--primary); }

        .sidebar-list { overflow-y: auto; flex: 1; }
        .sidebar-list::-webkit-scrollbar { width: 4px; }
        .sidebar-list::-webkit-scrollbar-thumb { background: var(--card-border); border-radius: 10px; }

        .sidebar-item {
            display: flex; align-items: center; gap: 9px;
            padding: 11px 12px; border-bottom: 1px solid var(--card-border);
            cursor: pointer; transition: background 0.12s; min-width: 0;
            user-select: none;
        }
        .sidebar-item:last-child { border-bottom: none; }
        .sidebar-item:hover { background: var(--hover-bg); }
        .sidebar-item.active { background: var(--white); border-right: 2px solid var(--primary); }
        .dark .sidebar-item.active { background: var(--hover-bg); }

        .si-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
        .si-body { flex: 1; min-width: 0; }
        .si-title { font-size: 0.82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .si-meta { font-size: 0.68rem; color: var(--text-light); margin-top: 2px; font-weight: 500; display: flex; align-items: center; gap: 6px; }

        .author-badge {
            display: inline-flex; align-items: center; gap: 4px;
            background: rgba(5,150,105,0.06); color: var(--primary);
            padding: 1px 6px; border-radius: 50px;
            font-size: 0.65rem; font-weight: 700;
            border: 1px solid rgba(5,150,105,0.12);
        }
        .dark .author-badge { background: rgba(14,165,233,0.08); color: var(--accent); border-color: rgba(14,165,233,0.15); }

        .sidebar-empty {
            padding: 2.5rem 1rem; text-align: center; color: var(--text-light);
        }
        .sidebar-empty i { font-size: 1.5rem; opacity: 0.2; display: block; margin-bottom: 0.6rem; }
        .sidebar-empty p { margin: 0; font-size: 0.8rem; line-height: 1.5; }

        /* Preview panel */
        .split-preview { display: flex; flex-direction: column; overflow: hidden; background: var(--white); }

        .preview-topbar {
            padding: 13px 1.5rem; border-bottom: 1px solid var(--card-border);
            display: flex; justify-content: space-between; align-items: flex-start;
            flex-shrink: 0; gap: 1rem;
            border-top: 3px solid var(--primary);
            transition: border-top-color 0.2s;
        }
        .preview-note-title {
            font-size: 1rem; font-weight: 700; color: var(--text);
            margin: 0; overflow: hidden; text-overflow: ellipsis;
            white-space: nowrap; flex: 1; min-width: 0;
        }
        .preview-meta {
            font-size: 0.72rem; color: var(--text-light); font-weight: 500;
            display: flex; align-items: center; gap: 8px; flex-shrink: 0; flex-wrap: wrap; justify-content: flex-end;
        }
        .preview-badge {
            font-size: 0.68rem; font-weight: 600; padding: 2px 8px;
            border-radius: 50px; background: var(--empty-bg);
            border: 1px solid var(--card-border); color: var(--text-light);
            display: inline-flex; align-items: center; gap: 4px;
        }

        .preview-body {
            padding: 1.5rem; overflow-y: auto; flex: 1;
            font-size: 0.875rem; line-height: 1.85; color: var(--text);
            white-space: pre-wrap; word-break: break-word;
        }
        .preview-body::-webkit-scrollbar { width: 4px; }
        .preview-body::-webkit-scrollbar-thumb { background: var(--card-border); border-radius: 10px; }

        .preview-empty {
            display: flex; flex-direction: column; align-items: center;
            justify-content: center; flex: 1; color: var(--text-light); gap: 0.75rem;
        }
        .preview-empty i { font-size: 2.5rem; opacity: 0.15; }
        .preview-empty p { margin: 0; font-size: 0.875rem; }

        .preview-actions {
            padding: 10px 1.5rem; border-top: 1px solid var(--card-border);
            background: var(--empty-bg); display: flex; gap: 8px;
            flex-shrink: 0; align-items: center;
        }
        .preview-btn {
            padding: 6px 13px; border: 1px solid var(--card-border);
            border-radius: 6px; background: var(--white); color: var(--text-light);
            font-size: 0.78rem; font-weight: 600; cursor: pointer; font-family: inherit;
            display: inline-flex; align-items: center; gap: 5px;
            text-decoration: none; transition: all 0.15s;
        }
        .preview-btn:hover { border-color: var(--primary); color: var(--primary); }
        .preview-btn.primary { background: var(--primary); color: white; border-color: var(--primary); }
        .preview-btn.primary:hover { background: var(--primary-dark); }

        @media (max-width: 900px) {
            .split-pane { grid-template-columns: 1fr; height: auto; min-height: auto; }
            .split-sidebar { height: 260px; border-right: none; border-bottom: 1px solid var(--card-border); }
            .split-preview { min-height: 320px; }
        }
    </style>
</head>
<body>
<div class="app-container">

    <?php $active_tab = 'community'; include 'lefttab.php'; ?>

    <main class="main-content">
        <div class="content-wrapper" style="display:flex; flex-direction:column;">

            <div class="pg-title-row">
                <h1 class="pg-title">
                    <i class="fas fa-users" style="color:var(--primary); font-size:1rem;"></i>
                    Community Notes
                    <?php if (!empty($public_notes)): ?>
                        <span class="pg-count"><?php echo count($public_notes); ?> shared</span>
                    <?php endif; ?>
                </h1>
            </div>

            <div class="split-pane">
                <!-- Sidebar -->
                <div class="split-sidebar">
                    <div class="sidebar-header">
                        <form action="/comm_notes" method="GET" style="margin:0;">
                            <input type="text" name="search" class="sidebar-search"
                                   placeholder="Search notes or authors..."
                                   value="<?php echo htmlspecialchars($search_query, ENT_QUOTES, 'UTF-8'); ?>"
                                   maxlength="100">
                        </form>
                    </div>

                    <div class="sidebar-list">
                        <?php if (empty($public_notes)): ?>
                            <div class="sidebar-empty">
                                <i class="fas <?php echo !empty($search_query) ? 'fa-search' : 'fa-globe'; ?>"></i>
                                <p><?php echo !empty($search_query) ? 'No results found.' : 'No public notes yet.<br>Be the first to share!'; ?></p>
                            </div>
                        <?php else: ?>
                            <?php foreach($public_notes as $i => $note):
                                $sc = preg_match('/^#[a-fA-F0-9]{6}$/', $note['color_tag']) ? $note['color_tag'] : '#059669';
                                $st = empty($note['title']) ? 'Untitled Note' : htmlspecialchars(strip_tags($note['title']), ENT_QUOTES, 'UTF-8');
                                $sa = htmlspecialchars(strip_tags($note['author_name']), ENT_QUOTES, 'UTF-8');
                                $sd = date('d M Y', strtotime($note['last_updated']));
                            ?>
                            <div class="sidebar-item <?php echo $i === 0 ? 'active' : ''; ?>"
                                 onclick="showPreview(<?php echo $i; ?>)">
                                <div class="si-dot" style="background:<?php echo $sc; ?>;"></div>
                                <div class="si-body">
                                    <div class="si-title"><?php echo $st; ?></div>
                                    <div class="si-meta">
                                        <span class="author-badge"><i class="fas fa-user-circle"></i> <?php echo $sa; ?></span>
                                        <span><?php echo $sd; ?></span>
                                        <?php if (!empty($note['attachment_url'])): ?>
                                            <i class="fas fa-paperclip" style="color:var(--primary);"></i>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Preview panel -->
                <div class="split-preview">
                    <?php if (!empty($public_notes)):
                        $fn = $public_notes[0];
                        $fc = preg_match('/^#[a-fA-F0-9]{6}$/', $fn['color_tag']) ? $fn['color_tag'] : '#059669';
                        $ft = empty($fn['title']) ? 'Untitled Note' : htmlspecialchars(strip_tags($fn['title']), ENT_QUOTES, 'UTF-8');
                        $fa = htmlspecialchars(strip_tags($fn['author_name']), ENT_QUOTES, 'UTF-8');
                        $fd = date('d M Y, h:i A', strtotime($fn['last_updated']));
                    ?>
                    <div id="previewTopbar" class="preview-topbar" style="border-top-color:<?php echo $fc; ?>;">
                        <h2 id="previewTitle" class="preview-note-title"><?php echo $ft; ?></h2>
                        <div class="preview-meta">
                            <span id="previewAuthor" class="preview-badge"><i class="fas fa-user-circle" style="color:var(--primary);"></i> <?php echo $fa; ?></span>
                            <span id="previewDate"><?php echo $fd; ?></span>
                        </div>
                    </div>
                    <div id="previewBody" class="preview-body"><?php echo htmlspecialchars(strip_tags($fn['content']), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="preview-actions">
                        <a id="previewOpenLink" href="/notes/<?php echo htmlspecialchars($fn['notes_id'], ENT_QUOTES, 'UTF-8'); ?>" class="preview-btn primary">
                            <i class="fas fa-arrow-right"></i> Read Full Note
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="preview-empty">
                        <i class="fas fa-globe"></i>
                        <p>No public notes to display yet.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php include 'footer.php'; ?>
        </div>
    </main>

</div>

<script>
    const notesData = <?php echo json_encode($notes_for_js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function showPreview(index) {
        if (!notesData[index]) return;
        const note = notesData[index];

        const topbar = document.getElementById('previewTopbar');
        if (topbar) topbar.style.borderTopColor = note.color;

        const titleEl = document.getElementById('previewTitle');
        if (titleEl) titleEl.textContent = note.title;

        const authorEl = document.getElementById('previewAuthor');
        if (authorEl) authorEl.innerHTML = `<i class="fas fa-user-circle" style="color:var(--primary);"></i> ${note.author}`;

        const dateEl = document.getElementById('previewDate');
        if (dateEl) dateEl.textContent = note.date;

        const bodyEl = document.getElementById('previewBody');
        if (bodyEl) bodyEl.textContent = note.content;

        const linkEl = document.getElementById('previewOpenLink');
        if (linkEl) linkEl.href = '/notes/' + note.id;

        document.querySelectorAll('.sidebar-item').forEach((el, i) => {
            el.classList.toggle('active', i === index);
        });
    }
</script>
</body>
</html>
