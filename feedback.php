<?php
session_start();
// Start output buffering to catch any stray warnings that could break the JSON
ob_start(); 
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

// Security: Check login & strict integer cast
if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']); 

// 1. Fetch user FIRST so we have their name and email ready for the database insert
$stmt_user = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }

// --- AJAX SECURE FEEDBACK HANDLER ---
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');

    // Security: Origin check (CSRF guard)
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        ob_clean();
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden: invalid request origin.']);
        exit();
    }

    // Security: Only allow POST requests
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $category = trim($_POST['category'] ?? 'General');
        $subject = trim($_POST['subject'] ?? ''); // Maps to 'title' in DB
        $message = trim($_POST['message'] ?? '');
        
        if (empty($subject) || empty($message)) {
            ob_clean();
            echo json_encode(['success' => false, 'error' => 'Please fill in all required fields.']);
            exit();
        }

        // Security: Prepared statement prevents SQL Injection. 
        // Matches your exact schema: user_id, name, email, category, title, message
        $stmt = $conn->prepare("INSERT INTO feedback (user_id, name, email, category, title, message) VALUES (?, ?, ?, ?, ?, ?)");
        
        if ($stmt) {
            $stmt->bind_param("isssss", $uid, $user['name'], $user['email'], $category, $subject, $message);
            if ($stmt->execute()) {
                ob_clean(); // Ensure pristine JSON output
                echo json_encode(['success' => true]);
                exit();
            } else {
                ob_clean();
                echo json_encode(['success' => false, 'error' => 'Failed to save to database.']);
                exit();
            }
        } else {
            ob_clean();
            echo json_encode(['success' => false, 'error' => 'Database preparation failed. Check table schema.']);
            exit();
        }
    }
    
    ob_clean();
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit();
}

// End Output Buffering for the normal HTML page load
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Feedback & Support - ZPortal</title>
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
        /* --- Feedback page layout --- */
        .feedback-grid { display: grid; grid-template-columns: 1fr 1.5fr; gap: 3rem; align-items: start; }

        .info-column { animation: fadeIn 0.8s ease-out forwards; opacity: 0; animation-delay: 0.1s; }

        .info-card {
            background: var(--white);
            border-radius: 10px; border: 1px solid var(--card-border); padding: 2.5rem;
            box-shadow: var(--shadow-premium); margin-bottom: 2rem;
            transition: transform 0.4s, box-shadow 0.4s;
        }
        .info-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-hover); }

        .info-icon {
            width: 50px; height: 50px; background: linear-gradient(135deg, rgba(5,150,105,0.1), rgba(5,150,105,0.2));
            color: var(--primary); border-radius: 1rem; display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem; margin-bottom: 1.5rem; border: 1px solid rgba(5,150,105,0.2);
        }

        .info-title { font-size: 1.3rem; font-weight: 800; margin: 0 0 1rem 0; color: var(--text); }
        .info-text { font-size: 1.05rem; color: var(--text-light); line-height: 1.7; margin: 0; }
        .info-list { list-style: none; padding: 0; margin: 1.5rem 0 0 0; }
        .info-list li { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 1rem; color: var(--text); font-size: 1.05rem; font-weight: 500; }
        .info-list li i { color: var(--primary); margin-top: 4px; }

        .form-card {
            background: var(--white);
            border-radius: 10px; border: 1px solid var(--card-border); padding: 3rem;
            box-shadow: var(--shadow-premium); position: relative; overflow: hidden;
            animation: fadeIn 0.8s ease-out forwards; opacity: 0; animation-delay: 0.2s;
        }
        .form-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 6px; background: linear-gradient(90deg, var(--primary), var(--accent)); }

        .form-group { margin-bottom: 1.75rem; }
        .form-group label { display: block; font-size: 0.95rem; font-weight: 800; color: var(--text); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 0.75rem; }

        .premium-input {
            width: 100%; padding: 1.25rem 1.5rem; border: 2px solid var(--card-border);
            border-radius: 1rem; font-size: 1.05rem; font-weight: 500; box-sizing: border-box;
            background-color: var(--empty-bg);
            color: var(--text); font-family: inherit;
            transition: border-color 0.3s, box-shadow 0.3s, background-color 0.3s;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);
        }

        .premium-input:focus {
            outline: none; border-color: var(--primary);
            background-color: var(--white);
            box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.1);
        }

        /* Native-feeling Select Arrow */
        .premium-select {
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='%23718096' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round' xmlns='http://www.w3.org/2000/svg'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat !important;
            background-position: right 1.5rem center !important;
            background-size: 1.2rem !important;
            padding-right: 3.5rem !important;
        }

        html.dark .premium-select {
            background-image: url("data:image/svg+xml,%3Csvg width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round' xmlns='http://www.w3.org/2000/svg'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
        }

        .premium-textarea { resize: vertical; min-height: 160px; line-height: 1.6; }

        .btn-submit {
            width: 100%; background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white; border: none; padding: 1.25rem; border-radius: 50px;
            font-size: 1.1rem; font-weight: 800; cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 15px rgba(5, 150, 105, 0.3); display: flex; align-items: center; justify-content: center; gap: 10px;
        }
        .btn-submit:hover { transform: translateY(-3px); box-shadow: 0 10px 25px rgba(5, 150, 105, 0.4); }
        .btn-submit:disabled { opacity: 0.7; cursor: not-allowed; transform: none; box-shadow: none; }

        .success-overlay {
            position: absolute; inset: 0; background: var(--white);
            z-index: 10; display: flex; flex-direction: column;
            align-items: center; justify-content: center; text-align: center; padding: 3rem;
            opacity: 0; pointer-events: none; transition: opacity 0.5s ease; border-radius: 10px;
        }
        .success-overlay.active { opacity: 1; pointer-events: auto; }

        .success-icon-wrapper {
            width: 80px; height: 80px; background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            color: white; font-size: 2.5rem; margin-bottom: 1.5rem;
            box-shadow: 0 10px 25px rgba(16, 185, 129, 0.4);
            opacity: 0; transform: scale(0.94); transition: opacity 180ms ease, transform 220ms var(--ease-out);
        }
        .success-overlay.active .success-icon-wrapper { opacity: 1; transform: scale(1); }

        .success-overlay h3 { font-size: 2rem; font-weight: 900; color: var(--text); margin: 0 0 0.5rem 0; }
        .success-overlay p { font-size: 1.1rem; color: var(--text-light); line-height: 1.6; margin-bottom: 2rem; }

        .btn-return {
            background-color: var(--empty-bg); border: 2px solid var(--card-border); color: var(--text);
            padding: 1rem 2rem; border-radius: 50px; font-weight: 800; cursor: pointer; transition: all 0.3s;
        }
        .btn-return:hover { background-color: var(--white); border-color: var(--primary); color: var(--primary); transform: translateY(-2px); }

        @media (max-width: 900px) {
            .feedback-grid { grid-template-columns: 1fr; gap: 2rem; }
        }

        @media (max-width: 768px) {
            .form-card { padding: 2rem 1.5rem; }
            .info-card { padding: 1.75rem; }
        }
    </style>
</head>
<body>

<div class="app-container">

    <?php 
    $active_tab = 'feedback';
    include 'lefttab.php'; 
    ?>

    <main class="main-content">
        <div class="content-wrapper">
            
            <div class="header-area">
                <h1><i class="fas fa-comment-dots" style="color: var(--primary);"></i> Feedback & Support</h1>
                <p>Have an idea to improve ZPortal? Found a bug? We are listening. Your feedback directly shapes the future of this platform.</p>
            </div>

            <div class="feedback-grid">
                
                <div class="info-column">
                    <div class="info-card">
                        <div class="info-icon"><i class="fas fa-lightbulb"></i></div>
                        <h3 class="info-title">What we are looking for</h3>
                        <ul class="info-list">
                            <li><i class="fas fa-check-circle"></i> Feature requests and brilliant ideas</li>
                            <li><i class="fas fa-bug"></i> Bug reports or visual glitches</li>
                            <li><i class="fas fa-paint-brush"></i> UI/UX improvement suggestions</li>
                            <li><i class="fas fa-heart"></i> General thoughts on your experience</li>
                        </ul>
                    </div>
                    
                    <div class="info-card">
                        <div class="info-icon" style="background: linear-gradient(135deg, rgba(212,175,55,0.1), rgba(212,175,55,0.2)); color: var(--accent); border-color: rgba(212,175,55,0.2);"><i class="fas fa-shield-alt"></i></div>
                        <h3 class="info-title">Secure & Confidential</h3>
                        <p class="info-text">All submissions are securely transmitted and stored. While your account is linked to prevent spam, your input is treated with strict confidentiality by the development team.</p>
                    </div>
                </div>

                <div class="form-card">
                    <form id="feedbackForm" onsubmit="submitFeedback(event)">
                        
                        <div class="form-group">
                            <label for="category">Category</label>
                            <select id="category" name="category" class="premium-input premium-select">
                                <option value="Bug Report">🐛 Bug / Glitch Report</option>
                                <option value="Feature Request">✨ Feature Request</option>
                                <option value="UI/UX Feedback">🎨 UI / UX Suggestion</option>
                                <option value="General">💬 General Feedback</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="subject">Subject</label>
                            <input type="text" id="subject" name="subject" class="premium-input" placeholder="e.g. Cannot view calendar on mobile" required maxlength="150">
                        </div>
                        
                        <div class="form-group">
                            <label for="message">Detailed Message</label>
                            <textarea id="message" name="message" class="premium-input premium-textarea" placeholder="Describe your issue or suggestion in detail here..." required></textarea>
                        </div>
                        
                        <button type="submit" id="submitBtn" class="btn-submit">
                            <span>Submit Feedback</span> <i class="fas fa-paper-plane"></i>
                        </button>
                    </form>

                    <div id="successOverlay" class="success-overlay">
                        <div class="success-icon-wrapper">
                            <i class="fas fa-check"></i>
                        </div>
                        <h3>Received!</h3>
                        <p>Thank you, <?php echo htmlspecialchars(explode(' ', trim($user['name']))[0], ENT_QUOTES, 'UTF-8'); ?>. Your feedback has been securely transmitted to our development team.</p>
                        <button class="btn-return" onclick="resetForm()">Submit Another</button>
                    </div>

                </div>

            </div>

            <?php include 'footer.php'; ?>
        </div>
    </main>

</div>

<script>
    async function submitFeedback(e) {
        e.preventDefault();
        
        const form = document.getElementById('feedbackForm');
        const submitBtn = document.getElementById('submitBtn');
        const category = document.getElementById('category').value;
        const subject = document.getElementById('subject').value.trim();
        const message = document.getElementById('message').value.trim();
        
        if(!subject || !message) return;

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Sending securely...</span>';

        const formData = new FormData();
        formData.append('category', category);
        formData.append('subject', subject);
        formData.append('message', message);

        try {
            const response = await fetch('/feedback.php?ajax=1', {
                method: 'POST',
                body: formData
            });
            
            const rawText = await response.text();
            
            try {
                const data = JSON.parse(rawText);
                if (data.success) {
                    document.getElementById('successOverlay').classList.add('active');
                } else {
                    alert("Error: " + (data.error || "Failed to submit."));
                    resetBtnState();
                }
            } catch (jsonErr) {
                console.error("Failed to parse JSON response. Raw output:", rawText);
                alert("A server error occurred. Please try again.");
                resetBtnState();
            }
            
        } catch (error) {
            console.error(error);
            alert("A network error occurred. Please check your connection and try again.");
            resetBtnState();
        }
    }

    function resetBtnState() {
        const submitBtn = document.getElementById('submitBtn');
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<span>Submit Feedback</span> <i class="fas fa-paper-plane"></i>';
    }

    function resetForm() {
        document.getElementById('feedbackForm').reset();
        resetBtnState();
        document.getElementById('successOverlay').classList.remove('active');
    }
</script>
</body>
</html>
