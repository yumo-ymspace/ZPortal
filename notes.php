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

function generate_notes_id($length = 16) {
    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ-_';
    $str = '';
    for ($i = 0; $i < $length; $i++) {
        $str .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $str;
}

$allowed_exts  = ['jpg','jpeg','png','gif','webp','pdf','docx','doc','txt','ppt','pptx','xlsx','xls','csv'];
$allowed_mimes = [
    'image/jpeg','image/png','image/gif','image/webp',
    'application/pdf',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/msword','text/plain',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/csv',
];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die("Security Error: Invalid Request Origin.");
    }

    $action = $_POST['action'];

    if ($action === 'add') {
        $title      = trim($_POST['title'] ?? '');
        $content    = trim($_POST['content'] ?? '');
        $is_public  = intval($_POST['is_public'] ?? 0);
        $notes_id   = generate_notes_id();
        $attachment_url = NULL;

        if (mb_strlen($title) > 200) $title = mb_substr($title, 0, 200);

        $raw_color = $_POST['color_tag'] ?? '#059669';
        $color = preg_match('/^#[a-fA-F0-9]{6}$/', $raw_color) ? $raw_color : '#059669';

        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
            $tmp_name  = $_FILES['attachment']['tmp_name'];
            $file_size = $_FILES['attachment']['size'];
            $ext       = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
            if ($file_size > 10 * 1024 * 1024) { http_response_code(400); die('File exceeds 10 MB limit.'); }
            if (!in_array($ext, $allowed_exts)) { http_response_code(400); die('File type not permitted.'); }
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $tmp_name);
            finfo_close($finfo);
            if (!in_array($mime, $allowed_mimes)) { http_response_code(400); die('File content mismatch.'); }
            $upload_dir = 'uploads/notes/';
            if (!is_dir($upload_dir)) { mkdir($upload_dir, 0755, true); }
            $file_path = $upload_dir . bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmp_name, $file_path)) { $attachment_url = $file_path; }
        }

        if (!empty($title) || !empty($content)) {
            $stmt = $conn->prepare("INSERT INTO notes (user_id, notes_id, title, content, color_tag, is_public, attachment_url) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issssis", $uid, $notes_id, $title, $content, $color, $is_public, $attachment_url);
            $stmt->execute();
        }
        header("Location: /notes"); exit();

    } elseif ($action === 'edit' && isset($_POST['note_id'])) {
        $note_id_str = preg_replace("/[^a-zA-Z0-9-_]/", "", $_POST['note_id']);
        $title      = trim($_POST['title'] ?? '');
        $content    = trim($_POST['content'] ?? '');
        $is_public  = intval($_POST['is_public'] ?? 0);
        if (mb_strlen($title) > 200) $title = mb_substr($title, 0, 200);
        $raw_color = $_POST['color_tag'] ?? '#059669';
        $color = preg_match('/^#[a-fA-F0-9]{6}$/', $raw_color) ? $raw_color : '#059669';

        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
            $tmp_name  = $_FILES['attachment']['tmp_name'];
            $file_size = $_FILES['attachment']['size'];
            $ext       = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
            if ($file_size > 10 * 1024 * 1024) { http_response_code(400); die('File exceeds 10 MB limit.'); }
            if (!in_array($ext, $allowed_exts)) { http_response_code(400); die('File type not permitted.'); }
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $tmp_name);
            finfo_close($finfo);
            if (!in_array($mime, $allowed_mimes)) { http_response_code(400); die('File content mismatch.'); }
            $upload_dir = 'uploads/notes/';
            if (!is_dir($upload_dir)) { mkdir($upload_dir, 0755, true); }
            $file_path = $upload_dir . bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmp_name, $file_path)) {
                $stmt = $conn->prepare("UPDATE notes SET title=?, content=?, color_tag=?, is_public=?, attachment_url=?, last_updated=CURRENT_TIMESTAMP WHERE notes_id=? AND user_id=?");
                $stmt->bind_param("sssisss", $title, $content, $color, $is_public, $file_path, $note_id_str, $uid);
                $stmt->execute();
            }
        } else {
            $stmt = $conn->prepare("UPDATE notes SET title=?, content=?, color_tag=?, is_public=?, last_updated=CURRENT_TIMESTAMP WHERE notes_id=? AND user_id=?");
            $stmt->bind_param("sssisi", $title, $content, $color, $is_public, $note_id_str, $uid);
            $stmt->execute();
        }
        $safe_note_id = preg_replace("/[^a-zA-Z0-9-_]/", "", $note_id_str);
        header("Location: /notes/" . $safe_note_id); exit();

    } elseif ($action === 'delete' && isset($_POST['note_id'])) {
        $note_id_str = preg_replace("/[^a-zA-Z0-9-_]/", "", $_POST['note_id']);
        $stmt = $conn->prepare("DELETE FROM notes WHERE notes_id=? AND user_id=?");
        $stmt->bind_param("si", $note_id_str, $uid);
        $stmt->execute();
        header("Location: /notes"); exit();
    }
}

session_write_close();

$view_mode   = 'list';
$single_note = null;
$is_owner    = false;
$notes       = [];
$is_image = $is_pdf = $has_attachment = false;

if (isset($_GET['id']) && !empty($_GET['id'])) {
    $note_id_str = $_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM notes WHERE notes_id = ?");
    $stmt->bind_param("s", $note_id_str);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) {
        $fetched_note = $res->fetch_assoc();
        $is_owner = ($fetched_note['user_id'] == $uid);
        if ($is_owner || $fetched_note['is_public'] >= 1) {
            $view_mode   = 'single';
            $single_note = $fetched_note;
            $has_attachment = !empty($single_note['attachment_url']);
            if ($has_attachment) {
                $ext = strtolower(pathinfo($single_note['attachment_url'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) $is_image = true;
                elseif ($ext === 'pdf') $is_pdf = true;
            }
        } else {
            die("<div style='padding:50px;text-align:center;font-family:sans-serif;'><h2>🔒 Access Denied</h2><p>This note is private.</p><a href='/notes'>Back to Notes</a></div>");
        }
    } else {
        die("<div style='padding:50px;text-align:center;font-family:sans-serif;'><h2>📄 Not Found</h2><p>This note does not exist.</p><a href='/notes'>Back to Notes</a></div>");
    }
}

if ($view_mode === 'list') {
    $search_query = trim($_GET['search'] ?? '');
    $check = $conn->query("SHOW COLUMNS FROM notes LIKE 'notes_id'");
    if ($check && $check->num_rows > 0) {
        $sql = "SELECT id, notes_id, title, content, color_tag, is_public, attachment_url, last_updated FROM notes WHERE user_id = ?";
        if (!empty($search_query)) { $sql .= " AND (title LIKE ? OR content LIKE ?)"; }
        $sql .= " ORDER BY last_updated DESC";
        $stmt = $conn->prepare($sql);
        if (!empty($search_query)) {
            $like = "%" . $search_query . "%";
            $stmt->bind_param("iss", $uid, $like, $like);
        } else {
            $stmt->bind_param("i", $uid);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while($row = $res->fetch_assoc()) $notes[] = $row;
    }
}

// Prepare note data for JS preview switching
$notes_for_js = [];
foreach ($notes as $n) {
    $pi = $n['is_public'] == 0 ? 'fa-lock' : ($n['is_public'] == 1 ? 'fa-link' : 'fa-globe');
    $pl = $n['is_public'] == 0 ? 'Private' : ($n['is_public'] == 1 ? 'Link Only' : 'Public');
    $notes_for_js[] = [
        'id'      => $n['notes_id'],
        'title'   => empty($n['title']) ? 'Untitled Note' : strip_tags($n['title']),
        'content' => strip_tags($n['content']),
        'color'   => preg_match('/^#[a-fA-F0-9]{6}$/', $n['color_tag']) ? $n['color_tag'] : '#059669',
        'p_icon'  => $pi,
        'p_label' => $pl,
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
    <title><?php echo $view_mode === 'single' ? htmlspecialchars($single_note['title'] ?: 'Untitled Note', ENT_QUOTES, 'UTF-8') : 'My Notes'; ?> - ZPortal</title>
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
        /* ── LIST VIEW: Split Pane ── */
        .notes-pane-wrapper {
            display: flex; flex-direction: column; flex: 1; min-height: 0;
        }
        .pg-title-row {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 1.1rem;
        }
        .pg-title { font-size: 1.2rem; font-weight: 700; margin: 0; color: var(--text); letter-spacing: -0.3px; }
        .pg-count { font-size: 0.78rem; color: var(--text-light); font-weight: 600; margin-left: 8px; }

        .split-pane {
            display: grid;
            grid-template-columns: 290px 1fr;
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
            padding: 10px 12px; border-bottom: 1px solid var(--card-border);
            flex-shrink: 0;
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
        .sidebar-item.active {
            background: var(--white);
            border-right: 2px solid var(--primary);
        }
        .dark .sidebar-item.active { background: var(--hover-bg); }

        .si-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
        .si-body { flex: 1; min-width: 0; }
        .si-title { font-size: 0.82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .si-meta { font-size: 0.68rem; color: var(--text-light); margin-top: 2px; font-weight: 500; display: flex; align-items: center; gap: 6px; }
        .si-badge { display: inline-flex; align-items: center; gap: 3px; }

        .sidebar-empty {
            padding: 2.5rem 1rem; text-align: center; color: var(--text-light);
        }
        .sidebar-empty i { font-size: 1.5rem; opacity: 0.2; display: block; margin-bottom: 0.6rem; }
        .sidebar-empty p { margin: 0; font-size: 0.8rem; line-height: 1.5; }

        /* Preview panel */
        .split-preview {
            display: flex; flex-direction: column; overflow: hidden; background: var(--white);
        }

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
        .preview-btn.danger { color: #ef4444; border-color: rgba(239,68,68,0.2); }
        .preview-btn.danger:hover { background: #ef4444; color: white; border-color: #ef4444; }

        /* ── SINGLE VIEW ── */
        .sv-wrapper { max-width: 860px; margin: 0 auto; }

        .sv-topbar {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 1.5rem;
            animation: slideDown 0.4s cubic-bezier(0.2,0.8,0.2,1) forwards; opacity: 0;
        }
        .btn-back {
            display: inline-flex; align-items: center; gap: 7px;
            color: var(--text-light); text-decoration: none; font-weight: 600;
            font-size: 0.85rem; padding: 7px 13px; border-radius: 7px;
            background: var(--white); border: 1px solid var(--card-border);
            box-shadow: var(--shadow-premium); transition: all 0.2s;
        }
        .btn-back:hover { color: var(--primary); border-color: var(--primary); transform: translateX(-2px); }
        .sv-actions { display: flex; gap: 8px; }
        .sv-btn {
            padding: 7px 14px; border-radius: 7px; font-weight: 600; cursor: pointer;
            font-size: 0.82rem; border: none; display: inline-flex; align-items: center;
            gap: 6px; transition: all 0.2s; font-family: inherit;
        }
        .sv-btn-share { background: var(--white); color: var(--text); border: 1px solid var(--card-border); box-shadow: var(--shadow-premium); }
        .sv-btn-share:hover { border-color: var(--primary); color: var(--primary); }
        .sv-btn-edit { background: var(--primary); color: white; box-shadow: 0 2px 8px rgba(5,150,105,0.2); }
        .sv-btn-edit:hover { background: var(--primary-dark); }
        .sv-btn-delete { background: var(--white); color: #ef4444; border: 1px solid rgba(239,68,68,0.2); box-shadow: var(--shadow-premium); }
        .sv-btn-delete:hover { background: #ef4444; color: white; border-color: #ef4444; }

        .sv-panel {
            background: var(--white); border: 1px solid var(--card-border);
            border-radius: 10px; overflow: hidden;
            box-shadow: var(--shadow-hover);
            animation: fadeIn 0.5s cubic-bezier(0.2,0.8,0.2,1) forwards; opacity: 0;
        }
        .sv-note-topbar {
            padding: 1.5rem 2rem; border-bottom: 1px solid var(--card-border);
            background: var(--empty-bg);
            border-top: 4px solid var(--note-color, var(--primary));
        }
        .sv-note-title { font-size: 1.9rem; font-weight: 800; color: var(--text); margin: 0 0 0.6rem; letter-spacing: -0.5px; line-height: 1.15; word-break: break-word; }
        .sv-note-meta { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 0.8rem; color: var(--text-light); font-weight: 500; }
        .sv-note-meta .preview-badge { font-size: 0.72rem; }

        .sv-note-body { padding: 1.75rem 2rem; font-size: 0.95rem; line-height: 1.85; color: var(--text); white-space: pre-wrap; word-break: break-word; }

        .attachment-section { margin: 0 2rem 1.75rem; padding-top: 1.25rem; border-top: 1px solid var(--card-border); }
        .attachment-header { font-weight: 700; color: var(--text); text-transform: uppercase; letter-spacing: 0.8px; font-size: 0.75rem; margin-bottom: 1rem; display: flex; align-items: center; gap: 7px; }
        .attachment-header i { color: var(--primary); }
        .attachment-image { max-width: 100%; border-radius: 8px; box-shadow: var(--shadow-premium); border: 1px solid var(--card-border); }
        .attachment-pdf { width: 100%; height: 560px; border: 1px solid var(--card-border); border-radius: 8px; }
        .btn-download { display: inline-flex; align-items: center; gap: 8px; background: var(--white); color: var(--primary); padding: 9px 18px; border-radius: 7px; text-decoration: none; font-weight: 700; border: 1px solid var(--card-border); transition: all 0.2s; font-size: 0.875rem; }
        .btn-download:hover { background: var(--primary); color: white; border-color: var(--primary); }

        /* ── MODAL ── */
        .note-modal-overlay {
            display: none; position: fixed !important; inset: 0;
            background: var(--modal-overlay); z-index: 9999;
            align-items: center; justify-content: center;
        }
        .note-modal {
            background: var(--white); border-radius: 10px; width: 95%; max-width: 640px;
            max-height: 90vh; display: flex; flex-direction: column;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15); border: 1px solid var(--card-border);
            overflow: hidden; animation: slideDown 0.3s cubic-bezier(0.2,0.8,0.2,1);
        }
        .note-modal form { display: flex; flex-direction: column; flex-grow: 1; min-height: 0; overflow: hidden; }
        .modal-header { padding: 1.1rem 1.4rem; border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; background: var(--empty-bg); flex-shrink: 0; }
        .modal-header h2 { margin: 0; font-size: 1rem; color: var(--text); font-weight: 700; }
        .modal-close { background: var(--white); border: 1px solid var(--card-border); width: 28px; height: 28px; border-radius: 6px; font-size: 0.85rem; color: var(--text-light); cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.15s; }
        .modal-close:hover { background: #ef4444; color: white; border-color: #ef4444; }
        .modal-body { padding: 1.4rem; overflow-y: auto; flex-grow: 1; flex-shrink: 1; min-height: 0; }
        .modal-body::-webkit-scrollbar { width: 4px; }
        .modal-body::-webkit-scrollbar-thumb { background: var(--card-border); border-radius: 10px; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { font-size: 0.72rem; color: var(--text-light); font-weight: 700; text-transform: uppercase; margin-bottom: 0.35rem; display: block; letter-spacing: 0.5px; }
        .note-input-title { width: 100%; padding: 0.8rem 1rem; border: 1px solid var(--card-border); border-radius: 7px; font-size: 1rem; font-weight: 700; box-sizing: border-box; background: var(--empty-bg); color: var(--text); transition: all 0.15s; font-family: inherit; }
        .note-input-title:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(5,150,105,0.08); background: var(--white); }
        .note-input-content { width: 100%; padding: 0.9rem 1rem; border: 1px solid var(--card-border); border-radius: 7px; font-size: 0.9rem; font-family: inherit; line-height: 1.6; box-sizing: border-box; background: var(--empty-bg); color: var(--text); resize: none; overflow-y: hidden; min-height: 160px; transition: border-color 0.15s, box-shadow 0.15s; }
        .note-input-content:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(5,150,105,0.08); background: var(--white); }
        .form-select { width: 100%; padding: 0.7rem 1rem; border: 1px solid var(--card-border); border-radius: 7px; font-size: 0.875rem; font-weight: 600; font-family: inherit; box-sizing: border-box; background: var(--empty-bg); color: var(--text); cursor: pointer; transition: all 0.15s; }
        .form-select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(5,150,105,0.08); }
        .color-picker-container { display: flex; gap: 8px; margin-top: 0.25rem; flex-wrap: wrap; }
        .color-option { width: 26px; height: 26px; border-radius: 50%; cursor: pointer; border: 3px solid transparent; transition: transform 0.15s, box-shadow 0.15s; }
        .color-option:hover { transform: scale(1.15); }
        .color-option.selected { border-color: var(--text); transform: scale(1.15); box-shadow: 0 2px 6px rgba(0,0,0,0.2); }
        .modal-footer { padding: 1.1rem 1.4rem; border-top: 1px solid var(--card-border); display: flex; justify-content: flex-end; align-items: center; background: var(--empty-bg); flex-shrink: 0; }
        .btn-save { background: var(--primary); color: white; padding: 0.7rem 1.4rem; border: none; border-radius: 7px; font-weight: 700; font-size: 0.875rem; cursor: pointer; transition: all 0.2s; box-shadow: 0 2px 8px rgba(5,150,105,0.2); display: flex; align-items: center; gap: 6px; }
        .btn-save:hover { background: var(--primary-dark); }

        @media (max-width: 900px) {
            .split-pane { grid-template-columns: 1fr; height: auto; min-height: auto; }
            .split-sidebar { height: 260px; border-right: none; border-bottom: 1px solid var(--card-border); }
            .split-preview { min-height: 320px; }
            .sv-note-topbar { padding: 1.25rem; }
            .sv-note-title { font-size: 1.5rem; }
            .sv-note-body { padding: 1.25rem; }
            .attachment-section { margin: 0 1.25rem 1.25rem; }
            .sv-topbar { flex-direction: column; align-items: stretch; gap: 0.75rem; }
            .sv-actions { justify-content: flex-end; }
            .note-modal { width: 100%; height: 100%; max-height: 100%; border-radius: 0; border: none; }
        }
    </style>
</head>
<body>
<div class="app-container">

    <?php $active_tab = 'notes'; include 'lefttab.php'; ?>

    <main class="main-content">
        <div class="content-wrapper <?php echo $view_mode === 'single' ? 'sv-wrapper' : ''; ?>" style="<?php echo $view_mode === 'list' ? 'display:flex; flex-direction:column;' : ''; ?>">

            <?php if ($view_mode === 'list'): ?>

                <div class="pg-title-row">
                    <h1 class="pg-title">
                        <i class="fas fa-book" style="color:var(--primary); font-size:1rem;"></i>
                        My Notes
                        <?php if (!empty($notes)): ?>
                            <span class="pg-count"><?php echo count($notes); ?></span>
                        <?php endif; ?>
                    </h1>
                </div>

                <div class="split-pane">
                    <!-- Sidebar -->
                    <div class="split-sidebar">
                        <div class="sidebar-header">
                            <form action="/notes" method="GET" style="margin:0;">
                                <input type="text" name="search" class="sidebar-search"
                                       placeholder="Search notes..."
                                       value="<?php echo htmlspecialchars($search_query ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                       maxlength="100">
                            </form>
                        </div>

                        <div class="sidebar-list">
                            <?php if (empty($notes)): ?>
                                <div class="sidebar-empty">
                                    <i class="fas <?php echo !empty($search_query) ? 'fa-search' : 'fa-pen-nib'; ?>"></i>
                                    <p><?php echo !empty($search_query) ? 'No matches found.' : 'No notes yet.<br>Hit + to create one.'; ?></p>
                                </div>
                            <?php else: ?>
                                <?php foreach($notes as $i => $note):
                                    $sc = preg_match('/^#[a-fA-F0-9]{6}$/', $note['color_tag']) ? $note['color_tag'] : '#059669';
                                    $st = empty($note['title']) ? 'Untitled Note' : htmlspecialchars(strip_tags($note['title']), ENT_QUOTES, 'UTF-8');
                                    $sd = date('d M Y', strtotime($note['last_updated']));
                                    $pi = $note['is_public'] == 0 ? 'fa-lock' : ($note['is_public'] == 1 ? 'fa-link' : 'fa-globe');
                                ?>
                                <div class="sidebar-item <?php echo $i === 0 ? 'active' : ''; ?>"
                                     onclick="showPreview(<?php echo $i; ?>)">
                                    <div class="si-dot" style="background:<?php echo $sc; ?>;"></div>
                                    <div class="si-body">
                                        <div class="si-title"><?php echo $st; ?></div>
                                        <div class="si-meta">
                                            <span><?php echo $sd; ?></span>
                                            <span class="si-badge"><i class="fas <?php echo $pi; ?>"></i></span>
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
                        <?php if (!empty($notes)):
                            $fn = $notes[0];
                            $fc = preg_match('/^#[a-fA-F0-9]{6}$/', $fn['color_tag']) ? $fn['color_tag'] : '#059669';
                            $ft = empty($fn['title']) ? 'Untitled Note' : htmlspecialchars(strip_tags($fn['title']), ENT_QUOTES, 'UTF-8');
                            $fd = date('d M Y, h:i A', strtotime($fn['last_updated']));
                            $fp = $fn['is_public'] == 0 ? 'fa-lock' : ($fn['is_public'] == 1 ? 'fa-link' : 'fa-globe');
                            $fpl = $fn['is_public'] == 0 ? 'Private' : ($fn['is_public'] == 1 ? 'Link Only' : 'Public');
                        ?>
                        <div id="previewTopbar" class="preview-topbar" style="border-top-color:<?php echo $fc; ?>;">
                            <h2 id="previewTitle" class="preview-note-title"><?php echo $ft; ?></h2>
                            <div class="preview-meta">
                                <span id="previewDate"><?php echo $fd; ?></span>
                                <span id="previewPrivacy" class="preview-badge">
                                    <i id="previewPrivacyIcon" class="fas <?php echo $fp; ?>"></i>
                                    <span id="previewPrivacyLabel"><?php echo $fpl; ?></span>
                                </span>
                            </div>
                        </div>
                        <div id="previewBody" class="preview-body"><?php echo htmlspecialchars(strip_tags($fn['content']), ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="preview-actions">
                            <a id="previewOpenLink" href="/notes/<?php echo htmlspecialchars($fn['notes_id'], ENT_QUOTES, 'UTF-8'); ?>" class="preview-btn primary">
                                <i class="fas fa-arrow-right"></i> Open Note
                            </a>
                        </div>
                        <?php else: ?>
                        <div class="preview-empty">
                            <i class="fas fa-file-alt"></i>
                            <p>Create a note to get started.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php include 'footer.php'; ?>

            <?php else: ?>
                <?php
                    $raw_color = $single_note['color_tag'] ?? '#059669';
                    $safe_color = preg_match('/^#[a-fA-F0-9]{6}$/', $raw_color) ? $raw_color : '#059669';
                    $p_icon = 'fa-lock'; $p_text = 'Private';
                    if($single_note['is_public'] == 1) { $p_icon = 'fa-link'; $p_text = 'Link Only'; }
                    if($single_note['is_public'] == 2) { $p_icon = 'fa-globe'; $p_text = 'Public'; }
                ?>
                <div class="sv-topbar">
                    <a href="/notes" class="btn-back"><i class="fas fa-arrow-left"></i> My Notes</a>
                    <div class="sv-actions">
                        <?php if ($single_note['is_public'] >= 1): ?>
                            <button class="sv-btn sv-btn-share" onclick="copyNoteLink()"><i class="fas fa-share-alt"></i> Share</button>
                        <?php endif; ?>
                        <?php if ($is_owner): ?>
                            <button class="sv-btn sv-btn-edit" onclick="openEditModal()"><i class="fas fa-edit"></i> Edit</button>
                            <button class="sv-btn sv-btn-delete" onclick="document.getElementById('deleteConfirmModal').style.display='flex'"><i class="fas fa-trash"></i></button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="sv-panel">
                    <div class="sv-note-topbar" style="--note-color:<?php echo $safe_color; ?>;">
                        <h1 class="sv-note-title"><?php echo htmlspecialchars(strip_tags($single_note['title'] ?: 'Untitled Note'), ENT_QUOTES, 'UTF-8'); ?></h1>
                        <div class="sv-note-meta">
                            <span><i class="far fa-clock" style="color:var(--primary);"></i> <?php echo date('d M Y, h:i A', strtotime($single_note['last_updated'])); ?></span>
                            <span class="preview-badge"><i class="fas <?php echo $p_icon; ?>"></i> <?php echo $p_text; ?></span>
                            <?php if (!$is_owner): ?>
                                <span class="preview-badge" style="background:rgba(59,130,246,0.08);color:#3b82f6;border-color:rgba(59,130,246,0.2);"><i class="fas fa-eye"></i> View Only</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="sv-note-body"><?php echo htmlspecialchars($single_note['content'], ENT_QUOTES, 'UTF-8'); ?></div>

                    <?php if ($has_attachment): ?>
                        <div class="attachment-section">
                            <div class="attachment-header"><i class="fas fa-paperclip"></i> Attached File</div>
                            <?php if ($is_image): ?>
                                <img src="/<?php echo filter_var($single_note['attachment_url'], FILTER_SANITIZE_URL); ?>" alt="Attachment" class="attachment-image">
                            <?php elseif ($is_pdf): ?>
                                <iframe src="/<?php echo filter_var($single_note['attachment_url'], FILTER_SANITIZE_URL); ?>" class="attachment-pdf"></iframe>
                            <?php else: ?>
                                <a href="/<?php echo filter_var($single_note['attachment_url'], FILTER_SANITIZE_URL); ?>" target="_blank" class="btn-download"><i class="fas fa-cloud-download-alt"></i> Download File</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php include 'footer.php'; ?>
            <?php endif; ?>

        </div>
    </main>

    <?php if ($view_mode === 'list'): ?>
        <button class="fab-btn" onclick="openNewNote()" title="New Note"><i class="fas fa-plus"></i></button>

        <div id="noteModal" class="note-modal-overlay">
            <div class="note-modal" onclick="event.stopPropagation()">
                <div class="modal-header">
                    <h2>New Note</h2>
                    <button type="button" class="modal-close" onclick="attemptCloseModal('noteModal')"><i class="fas fa-times"></i></button>
                </div>
                <form action="/notes" method="POST" enctype="multipart/form-data" id="newNoteForm">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body">
                        <div class="form-group">
                            <input type="text" name="title" id="noteTitleInput" class="note-input-title dirty-tracker" placeholder="Note title..." maxlength="200">
                        </div>
                        <div class="form-group">
                            <textarea name="content" id="noteContentInput" class="note-input-content dirty-tracker" placeholder="Start writing..." oninput="autoResizeContent(this)"></textarea>
                        </div>
                        <div style="display:flex; gap:16px; flex-wrap:wrap;">
                            <div class="form-group" style="flex:1; min-width:180px;">
                                <label>Visibility</label>
                                <select name="is_public" class="form-select dirty-tracker">
                                    <option value="0">🔒 Private</option>
                                    <option value="1">🔗 Link Only</option>
                                    <option value="2">🌍 Public</option>
                                </select>
                            </div>
                            <div class="form-group" style="flex:1; min-width:180px;">
                                <label>Attachment</label>
                                <label style="cursor:pointer;color:var(--primary);font-size:0.875rem;display:flex;align-items:center;justify-content:center;gap:8px;font-weight:700;background:var(--white);padding:0.75rem;border-radius:0.75rem;border:2px dashed var(--card-border);width:100%;box-sizing:border-box;">
                                    <i class="fas fa-cloud-upload-alt"></i> Select File
                                    <input type="file" name="attachment" style="display:none;" onchange="document.getElementById('file-label-new').innerText=this.files[0]?.name||''; isFormDirty=true;">
                                </label>
                                <div id="file-label-new" style="font-size:0.75rem;margin-top:6px;color:var(--primary);text-align:center;font-weight:600;"></div>
                            </div>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Color</label>
                            <input type="hidden" name="color_tag" id="selectedColorNew" value="#059669">
                            <div class="color-picker-container">
                                <div class="color-option selected" data-color="#059669" style="background:#059669;" onclick="selectColor(this,'#059669','selectedColorNew')"></div>
                                <div class="color-option" data-color="#1d4ed8" style="background:#1d4ed8;" onclick="selectColor(this,'#1d4ed8','selectedColorNew')"></div>
                                <div class="color-option" data-color="#d4af37" style="background:#d4af37;" onclick="selectColor(this,'#d4af37','selectedColorNew')"></div>
                                <div class="color-option" data-color="#e53e3e" style="background:#e53e3e;" onclick="selectColor(this,'#e53e3e','selectedColorNew')"></div>
                                <div class="color-option" data-color="#8b5cf6" style="background:#8b5cf6;" onclick="selectColor(this,'#8b5cf6','selectedColorNew')"></div>
                                <div class="color-option" data-color="#f97316" style="background:#f97316;" onclick="selectColor(this,'#f97316','selectedColorNew')"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn-save" onclick="isFormDirty=false;"><i class="fas fa-check-circle"></i> Save Note</button>
                    </div>
                </form>
            </div>
        </div>

    <?php elseif ($is_owner): ?>

        <div id="deleteConfirmModal" class="note-modal-overlay" onclick="this.style.display='none'">
            <div class="note-modal" onclick="event.stopPropagation()" style="max-width:420px; height:auto;">
                <div class="modal-header">
                    <h2 style="color:#ef4444;display:flex;align-items:center;gap:8px;"><i class="fas fa-exclamation-triangle"></i> Delete Note?</h2>
                </div>
                <div class="modal-body" style="padding:1.5rem;">
                    <p style="color:var(--text);font-size:0.95rem;line-height:1.6;margin:0;">This will permanently delete this note. This action cannot be undone.</p>
                </div>
                <div class="modal-footer" style="justify-content:space-between;">
                    <button type="button" onclick="document.getElementById('deleteConfirmModal').style.display='none'" style="padding:0.75rem 1.25rem;border-radius:50px;border:1px solid var(--card-border);background:var(--white);color:var(--text);font-weight:700;cursor:pointer;font-family:inherit;">Cancel</button>
                    <form action="/notes" method="POST">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="note_id" value="<?php echo htmlspecialchars($single_note['notes_id'], ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" style="padding:0.75rem 1.75rem;border-radius:50px;border:none;background:#ef4444;color:white;font-weight:700;cursor:pointer;font-family:inherit;">Delete</button>
                    </form>
                </div>
            </div>
        </div>

        <div id="editModal" class="note-modal-overlay">
            <div class="note-modal" onclick="event.stopPropagation()">
                <div class="modal-header">
                    <h2>Edit Note</h2>
                    <button type="button" class="modal-close" onclick="attemptCloseModal('editModal')"><i class="fas fa-times"></i></button>
                </div>
                <form action="/notes" method="POST" enctype="multipart/form-data" id="editNoteForm">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="note_id" value="<?php echo htmlspecialchars($single_note['notes_id'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="modal-body">
                        <div class="form-group">
                            <input type="text" name="title" id="editTitleInput" class="note-input-title dirty-tracker" value="<?php echo htmlspecialchars($single_note['title'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Note title..." maxlength="200">
                        </div>
                        <div class="form-group">
                            <textarea name="content" id="editContentInput" class="note-input-content dirty-tracker" placeholder="Start writing..." oninput="autoResizeContent(this)"><?php echo htmlspecialchars($single_note['content'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div style="display:flex; gap:16px; flex-wrap:wrap;">
                            <div class="form-group" style="flex:1; min-width:180px;">
                                <label>Visibility</label>
                                <select name="is_public" class="form-select dirty-tracker">
                                    <option value="0" <?php if($single_note['is_public']==0) echo 'selected'; ?>>🔒 Private</option>
                                    <option value="1" <?php if($single_note['is_public']==1) echo 'selected'; ?>>🔗 Link Only</option>
                                    <option value="2" <?php if($single_note['is_public']==2) echo 'selected'; ?>>🌍 Public</option>
                                </select>
                            </div>
                            <div class="form-group" style="flex:1; min-width:180px;">
                                <label>Attachment</label>
                                <label style="cursor:pointer;color:var(--primary);font-size:0.875rem;display:flex;align-items:center;justify-content:center;gap:8px;font-weight:700;background:var(--white);padding:0.75rem;border-radius:0.75rem;border:2px dashed var(--card-border);width:100%;box-sizing:border-box;">
                                    <i class="fas fa-cloud-upload-alt"></i> <?php echo $has_attachment ? 'Replace File' : 'Upload File'; ?>
                                    <input type="file" name="attachment" style="display:none;" onchange="document.getElementById('file-label-edit').innerText=this.files[0]?.name||''; isFormDirty=true;">
                                </label>
                                <div id="file-label-edit" style="font-size:0.75rem;margin-top:6px;color:var(--primary);text-align:center;font-weight:600;"></div>
                            </div>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Color</label>
                            <input type="hidden" name="color_tag" id="selectedColorEdit" value="<?php echo htmlspecialchars($single_note['color_tag'], ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="color-picker-container">
                                <div class="color-option" data-color="#059669" style="background:#059669;" onclick="selectColor(this,'#059669','selectedColorEdit')"></div>
                                <div class="color-option" data-color="#1d4ed8" style="background:#1d4ed8;" onclick="selectColor(this,'#1d4ed8','selectedColorEdit')"></div>
                                <div class="color-option" data-color="#d4af37" style="background:#d4af37;" onclick="selectColor(this,'#d4af37','selectedColorEdit')"></div>
                                <div class="color-option" data-color="#ef4444" style="background:#ef4444;" onclick="selectColor(this,'#ef4444','selectedColorEdit')"></div>
                                <div class="color-option" data-color="#8b5cf6" style="background:#8b5cf6;" onclick="selectColor(this,'#8b5cf6','selectedColorEdit')"></div>
                                <div class="color-option" data-color="#f97316" style="background:#f97316;" onclick="selectColor(this,'#f97316','selectedColorEdit')"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn-save" onclick="isFormDirty=false;"><i class="fas fa-check-circle"></i> Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<script>
    // Embed notes data for JS preview switching
    const notesData = <?php echo json_encode($notes_for_js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function showPreview(index) {
        if (!notesData[index]) return;
        const note = notesData[index];

        // Update topbar
        const topbar = document.getElementById('previewTopbar');
        if (topbar) topbar.style.borderTopColor = note.color;

        const titleEl = document.getElementById('previewTitle');
        if (titleEl) titleEl.textContent = note.title;

        const dateEl = document.getElementById('previewDate');
        if (dateEl) dateEl.textContent = note.date;

        const iconEl = document.getElementById('previewPrivacyIcon');
        if (iconEl) { iconEl.className = 'fas ' + note.p_icon; }

        const labelEl = document.getElementById('previewPrivacyLabel');
        if (labelEl) labelEl.textContent = note.p_label;

        const bodyEl = document.getElementById('previewBody');
        if (bodyEl) bodyEl.textContent = note.content;

        const linkEl = document.getElementById('previewOpenLink');
        if (linkEl) linkEl.href = '/notes/' + note.id;

        // Update sidebar active state
        document.querySelectorAll('.sidebar-item').forEach((el, i) => {
            el.classList.toggle('active', i === index);
        });
    }

    // ── Dirty state tracking ──
    let isFormDirty = false;
    let activeModalId = null;

    document.querySelectorAll('.dirty-tracker').forEach(input => {
        input.addEventListener('input', () => { isFormDirty = true; });
        input.addEventListener('change', () => { isFormDirty = true; });
    });

    function attemptCloseModal(modalId) {
        if (isFormDirty) {
            if (confirm("Close without saving? Changes will be lost.")) forceCloseModal(modalId);
        } else {
            forceCloseModal(modalId);
        }
    }
    function forceCloseModal(modalId) {
        document.getElementById(modalId).style.display = "none";
        isFormDirty = false;
        activeModalId = null;
    }
    function handleModalOverlayClick(e, modalId) {
        if (e.target.classList.contains('note-modal-overlay')) attemptCloseModal(modalId);
    }
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && activeModalId) attemptCloseModal(activeModalId);
    });

    function autoResizeContent(el) {
        el.style.height = 'auto';
        el.style.height = el.scrollHeight + 'px';
    }

    function selectColor(element, hex, targetInputId) {
        element.parentElement.querySelectorAll('.color-option').forEach(el => el.classList.remove('selected'));
        element.classList.add('selected');
        document.getElementById(targetInputId).value = hex;
        isFormDirty = true;
    }

    function openNewNote() {
        const ti = document.getElementById('noteTitleInput');
        if (ti) ti.value = "";
        const lbl = document.getElementById('file-label-new');
        if (lbl) lbl.innerText = "";
        isFormDirty = false;
        activeModalId = 'noteModal';
        document.getElementById('noteModal').style.display = "flex";
        if (ti) ti.focus();
        const ca = document.querySelector('#noteModal .note-input-content');
        if (ca) { ca.value = ""; setTimeout(() => autoResizeContent(ca), 10); }
    }

    function openEditModal() {
        isFormDirty = false;
        activeModalId = 'editModal';
        document.getElementById('editModal').style.display = "flex";
        const ca = document.getElementById('editContentInput');
        if (ca) setTimeout(() => autoResizeContent(ca), 10);
    }

    function copyNoteLink() {
        navigator.clipboard?.writeText(window.location.href).then(() => {
            alert("Link copied to clipboard!");
        }).catch(() => {
            const t = document.createElement("input");
            document.body.appendChild(t);
            t.value = window.location.href;
            t.select();
            document.execCommand("copy");
            document.body.removeChild(t);
            alert("Link copied to clipboard!");
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const editColorInput = document.getElementById('selectedColorEdit');
        if (editColorInput) {
            const opt = document.querySelector(`.color-option[data-color="${editColorInput.value}"]`);
            if (opt) opt.classList.add('selected');
        }
    });
</script>
</body>
</html>
