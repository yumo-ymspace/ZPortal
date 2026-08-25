<?php
session_start();
include 'db_connect.php';

// 1. Strict Authentication Check
if (!isset($_SESSION['user_id'])) { 
    header("Location: /login"); 
    exit(); 
}

$uid = intval($_SESSION['user_id']);

// 2. Secure Admin Authorization Check (Prepared Statement prevents SQLi)
$stmt_admin = $conn->prepare("SELECT is_admin, name FROM students WHERE id = ?");
$stmt_admin->bind_param("i", $uid);
$stmt_admin->execute();
$user = $stmt_admin->get_result()->fetch_assoc();

if (!$user || $user['is_admin'] != 1) {
    http_response_code(403);
    die("Error: Unauthorized Access. Only admins can post announcements.");
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 3. Strict Origin Check (CSRF Protection)
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die("Security Error: Invalid Request Origin. Action Blocked.");
    }

    // 4. Input Sanitization (Stored XSS Prevention)
    $title = trim(htmlspecialchars(strip_tags($_POST['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
    $content = trim(htmlspecialchars(strip_tags($_POST['content'] ?? ''), ENT_QUOTES, 'UTF-8'));
    $author = $user['name'];
    $attachment_url = NULL;

    if (empty($title) || empty($content)) {
        die("Error: Title and content are required.");
    }

    // 5. Impenetrable File Upload Architecture
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
        $tmp_name = $_FILES['attachment']['tmp_name'];
        
        // A. File Size Limit (10MB max to prevent storage DoS)
        if ($_FILES['attachment']['size'] > 10 * 1024 * 1024) {
            die("Error: File exceeds the maximum limit of 10MB.");
        }

        // B. Strict Binary Signature (MIME) Validation
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $tmp_name);
        finfo_close($finfo);

        $allowed_mimes = [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp',
            'application/pdf',
            'application/msword', 
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'text/plain'
        ];

        if (!in_array($mime_type, $allowed_mimes)) {
            die("Security Error: Invalid file signature. Only images, PDFs, Word docs, and text files are allowed.");
        }

        // C. Strict Extension Whitelist
        $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'txt'];

        if (!in_array($ext, $allowed_exts)) {
            die("Security Error: Invalid file extension.");
        }

        // D. Executable Blacklist (Defense in Depth against Apache/Nginx parsing bypasses)
        $forbidden_exts = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'inc', 'sh', 'cgi', 'pl', 'jsp', 'asp', 'aspx', 'exe', 'bat', 'cmd'];
        if (in_array($ext, $forbidden_exts)) {
            die("Security Error: Executable files are strictly forbidden.");
        }

        $upload_dir = 'uploads/';
        if (!is_dir($upload_dir)) { 
            mkdir($upload_dir, 0755, true); 
        }
        
        // E. Randomize Filename (Prevents Directory Traversal & Overwrites)
        $secure_file_name = bin2hex(random_bytes(16)) . '.' . $ext;
        $file_path = $upload_dir . $secure_file_name;
        
        if (move_uploaded_file($tmp_name, $file_path)) {
            $attachment_url = $file_path;
        } else {
            die("Error: Failed to save uploaded file.");
        }
    }

    // 6. Secure Database Insertion (Prepared Statements)
    $stmt = $conn->prepare("INSERT INTO announcements (title, content, attachment_url, author_name) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $title, $content, $attachment_url, $author);
    $stmt->execute();

    // Seamless redirect utilizing Nginx extensionless routing
    header("Location: /index");
    exit();
} else {
    // Drop GET requests gracefully
    header("Location: /index");
    exit();
}
?>