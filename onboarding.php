<?php
session_start();
include 'db_connect.php';

// 1. Security: Check if logged in
if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }

$uid = intval($_SESSION['user_id']);
$stmt_check = $conn->prepare("SELECT email, class_name FROM students WHERE id = ?");
$stmt_check->bind_param("i", $uid);
$stmt_check->execute();
$user_check = $stmt_check->get_result()->fetch_assoc();

$user_email = $user_check['email'];
$is_step_2 = isset($_GET['step']) && $_GET['step'] == '2';

// 2. Security: Check if ALREADY onboarded (prevent accessing step 1 if class is set)
if (!empty($user_check['class_name']) && !$is_step_2) {
    header("Location: /403");
    exit();
}

// 3. Handle Form Submission for Step 1
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['class_name'])) {

    // Security: Origin check (CSRF guard)
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($referer) || strpos($referer, $host) === false) {
        http_response_code(403);
        die("Security Error: Invalid Request Origin. Action Blocked.");
    }

    $class = strip_tags(trim($_POST['class_name'] ?? ''));
    $cca   = strip_tags(trim($_POST['cca_name']   ?? ''));

    // Save to DB
    $stmt = $conn->prepare("UPDATE students SET class_name = ?, cca_name = ? WHERE id = ?");
    $stmt->bind_param("ssi", $class, $cca, $uid);
    $stmt->execute();

    // Proceed to Step 2
    header("Location: /onboarding?step=2");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Profile - ZPortal</title>
    <!-- Official Favicon -->
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <!-- Google Identity Library for Step 2 -->
    <?php if ($is_step_2): ?>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <?php endif; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/zportal.css">

    <!-- Anti-FOUC for Dark Mode (Mirrors standard integration) -->
    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>

    <style>
        /* --- Onboarding: Main content centering override --- */
        .main-content {
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .setup-card {
            background: var(--white);
            padding: 3rem 2.5rem;
            border-radius: 10px;
            width: 100%;
            max-width: 480px;
            box-shadow: var(--shadow-premium);
            border: 1px solid var(--card-border);
            position: relative;
            text-align: center;
            z-index: 10;
        }

        .setup-card::before {
            content: '';
            position: absolute;
            top: 0; left: 10%; width: 80%; height: 2px;
            background: linear-gradient(90deg, transparent, var(--primary), transparent);
            opacity: 0.3;
        }

        .step-indicator {
            font-size: 0.8rem;
            font-weight: 800;
            color: var(--primary);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
            display: block;
        }

        h1 { color: var(--text); margin: 0 0 0.5rem 0; font-size: 2rem; font-weight: 800; letter-spacing: -0.5px; }
        p.subtitle { color: var(--text-light); margin-bottom: 2rem; line-height: 1.6; }

        .form-group { margin-bottom: 1.5rem; text-align: left; }
        label { display: block; font-weight: 600; margin-bottom: 0.5rem; color: var(--text); font-size: 0.95rem; }

        select {
            width: 100%;
            padding: 0.85rem;
            border: 2px solid var(--card-border);
            border-radius: 0.75rem;
            font-size: 1rem;
            background-color: var(--empty-bg);
            color: var(--text);
            transition: border-color 0.2s, box-shadow 0.2s;
            cursor: pointer;
            box-sizing: border-box;
        }
        select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
        }

        .btn-submit {
            width: 100%;
            background: var(--primary);
            color: white;
            padding: 1rem;
            border: none;
            border-radius: 0.75rem;
            font-weight: bold;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 1rem;
            box-shadow: 0 4px 10px rgba(5, 150, 105, 0.2);
        }
        .btn-submit:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 6px 15px rgba(5, 150, 105, 0.3); }

        .btn-skip {
            display: inline-block;
            margin-top: 1.5rem;
            color: var(--text-light);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 600;
            transition: color 0.2s;
        }
        .btn-skip:hover { color: var(--text); text-decoration: underline; }

        .info-box {
            background: var(--hover-bg);
            border-left: 4px solid var(--primary);
            padding: 1rem;
            border-radius: 0 0.5rem 0.5rem 0;
            text-align: left;
            font-size: 0.85rem;
            color: var(--text-light);
            margin-bottom: 2rem;
            line-height: 1.5;
        }
        .info-box strong { color: var(--text); }

        .gc-icon { width: 48px; height: 48px; margin: 0 auto 1rem auto; display: block; }

    </style>
</head>
<body>

<div class="app-container">
    
    <?php 
    // Inform the sidebar that we are in onboarding mode
    $is_onboarding = true; 
    include 'lefttab.php'; 
    ?>

    <!-- Main Content properly formatted alongside sidebar -->
    <main class="main-content">
        <div class="setup-card">
            
            <?php if (!$is_step_2): ?>
                <!-- STEP 1: CLASS & CCA -->
                <span class="step-indicator">Step 1 of 2</span>
                <h1>Welcome! 👋</h1>
                <p class="subtitle">Let's complete your profile to personalize your dashboard.</p>
                
                <form method="POST">
                    <div class="form-group">
                        <label>Select Your Class (2026)</label>
                        <select name="class_name" required>
                            <option value="" disabled selected>Choose Class...</option>
                            <?php
                            $structure = [
                                1 => ['prefix' => 'C', 'count' => 8],
                                2 => ['prefix' => 'I', 'count' => 8],
                                3 => ['prefix' => 'R', 'count' => 8],
                                4 => ['prefix' => 'E', 'count' => 8],
                                5 => ['prefix' => 'E', 'count' => 1]
                            ];

                            foreach($structure as $level => $conf) {
                                for($i = 1; $i <= $conf['count']; $i++) {
                                    $class_code = $level . $conf['prefix'] . $i;
                                    echo "<option value='$class_code'>$class_code</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Select Your CCA</label>
                        <select name="cca_name" required>
                            <option value="" disabled selected>Choose CCA...</option>
                            
                            <optgroup label="Sports">
                                <option>Basketball (Girls)</option>
                                <option>Badminton (Girls)</option>
                                <option>Table Tennis (Boys)</option>
                                <option>Volleyball (Boys)</option>
                            </optgroup>

                            <optgroup label="Performing Arts">
                                <option>Band</option>
                                <option>Chinese Dance</option>
                                <option>Chinese Orchestra</option>
                                <option>Choir</option>
                                <option>Guzheng</option>
                            </optgroup>

                            <optgroup label="Clubs & Societies">
                                <option>Art Club</option>
                                <option>Chinese Society</option>
                                <option>ELDDS</option>
                                <option>Infocomm</option>
                                <option>Library Club</option>
                            </optgroup>

                            <optgroup label="Uniformed Groups">
                                <option>Boys’ Brigade</option>
                                <option>Girls’ Brigade</option>
                                <option>National Cadet Corps</option>
                                <option>National Civil Defence Cadet Corps</option>
                                <option>National Police Cadet Corps</option>
                                <option>Scouts</option>
                            </optgroup>
                        </select>
                    </div>

                    <button type="submit" class="btn-submit">
                        Next <i class="fas fa-arrow-right"></i>
                    </button>
                </form>

            <?php else: ?>
                <!-- STEP 2: GOOGLE CLASSROOM SYNC -->
                <span class="step-indicator">Step 2 of 2</span>
                
                <svg class="gc-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48">
                    <path fill="#FFC107" d="M43.611,20.083H42V20H24v8h11.303c-1.649,4.657-6.08,8-11.303,8c-6.627,0-12-5.373-12-12c0-6.627,5.373-12,12-12c3.059,0,5.842,1.154,7.961,3.039l5.657-5.657C34.046,6.053,29.268,4,24,4C12.955,4,4,12.955,4,24c0,11.045,8.955,20,20,20c11.045,0,20-8.955,20-20C44,22.659,43.862,21.35,43.611,20.083z"/>
                    <path fill="#FF3D00" d="M6.306,14.691l6.571,4.819C14.655,15.108,18.961,12,24,12c3.059,0,5.842,1.154,7.961,3.039l5.657-5.657C34.046,6.053,29.268,4,24,4C16.318,4,9.656,8.337,6.306,14.691z"/>
                    <path fill="#4CAF50" d="M24,44c5.166,0,9.86-1.977,13.409-5.192l-6.19-5.238C29.211,35.091,26.715,36,24,36c-5.202,0-9.619-3.317-11.283-7.946l-6.522,5.025C9.505,39.556,16.227,44,24,44z"/>
                    <path fill="#1976D2" d="M43.611,20.083H42V20H24v8h11.303c-0.792,2.237-2.231,4.166-4.087,5.571c0.001-0.001,0.002-0.001,0.003-0.002l6.19,5.238C36.971,39.205,44,34,44,24C44,22.659,43.862,21.35,43.611,20.083z"/>
                </svg>

                <h1>Almost there! 🎉</h1>
                <p class="subtitle">Connect your Google Classroom to unlock ZPortal's full capabilities.</p>
                
                <div class="info-box">
                    <strong>Why sync?</strong> ZPortal will automatically pull your pending assignments and teacher announcements directly into your dashboard.<br><br>
                    <i class="fas fa-lock" style="color: var(--primary);"></i> <strong>Privacy First:</strong> We only request read-only access. Your assignments are never stored in our database.
                </div>

                <button type="button" class="btn-submit" style="background: var(--empty-bg); color: var(--text); border: 1px solid var(--card-border);" onclick="requestClassroomAccess()">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="20px" height="20px">
                        <path fill="#FFC107" d="M43.611,20.083H42V20H24v8h11.303c-1.649,4.657-6.08,8-11.303,8c-6.627,0-12-5.373-12-12c0-6.627,5.373-12,12-12c3.059,0,5.842,1.154,7.961,3.039l5.657-5.657C34.046,6.053,29.268,4,24,4C12.955,4,4,12.955,4,24c0,11.045,8.955,20,20,20c11.045,0,20-8.955,20-20C44,22.659,43.862,21.35,43.611,20.083z"/>
                        <path fill="#FF3D00" d="M6.306,14.691l6.571,4.819C14.655,15.108,18.961,12,24,12c3.059,0,5.842,1.154,7.961,3.039l5.657-5.657C34.046,6.053,29.268,4,24,4C16.318,4,9.656,8.337,6.306,14.691z"/>
                        <path fill="#4CAF50" d="M24,44c5.166,0,9.86-1.977,13.409-5.192l-6.19-5.238C29.211,35.091,26.715,36,24,36c-5.202,0-9.619-3.317-11.283-7.946l-6.522,5.025C9.505,39.556,16.227,44,24,44z"/>
                        <path fill="#1976D2" d="M43.611,20.083H42V20H24v8h11.303c-0.792,2.237-2.231,4.166-4.087,5.571c0.001-0.001,0.002-0.001,0.003-0.002l6.19,5.238C36.971,39.205,44,34,44,24C44,22.659,43.862,21.35,43.611,20.083z"/>
                    </svg>
                    Sync Google Classroom
                </button>

                <a href="/index" class="btn-skip">Skip and proceed to dashboard</a>

                <script>
                    const CLIENT_ID = '<?php echo htmlspecialchars($GOOGLE_CLIENT_ID); ?>';
                    const USER_EMAIL = '<?php echo htmlspecialchars($user_email); ?>'; 
                    const SCOPES = 'https://www.googleapis.com/auth/classroom.courses.readonly https://www.googleapis.com/auth/classroom.announcements.readonly';
                    const BASE_URL = '<?php echo isset($BASE_URL) ? rtrim($BASE_URL, '/') : "https://".$_SERVER["HTTP_HOST"]; ?>';
                    let tokenClient;

                    function requestClassroomAccess() { 
                        if (typeof google === 'undefined' || !google.accounts) {
                            alert("Google Auth Library is still loading. Please try again in a few seconds.");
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
                </script>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>