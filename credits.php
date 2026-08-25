<?php
session_start();
include 'db_connect.php';

date_default_timezone_set('Asia/Singapore');

// Security: Check login & strict integer cast
if (!isset($_SESSION['user_id'])) { header("Location: /login"); exit(); }
$uid = intval($_SESSION['user_id']); 

// Security: Use Prepared Statements for user fetch
$stmt_user = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt_user->bind_param("i", $uid);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

if (!$user || empty($user['class_name'])) { header("Location: /onboarding"); exit(); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Credits - ZPortal</title>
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
        /* --- Credits-Specific Variables --- */
        :root {
            --icon-bg: rgba(5, 150, 105, 0.08);
            --icon-border: rgba(5, 150, 105, 0.15);
        }
        .dark {
            --icon-bg: rgba(5, 150, 105, 0.2);
            --icon-border: rgba(5, 150, 105, 0.4);
        }

        /* --- Compact Credits Grid --- */
        .credits-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* --- Sleek Widget Card --- */
        .credit-card {
            background: var(--white);
            border-radius: 10px;
            box-shadow: var(--shadow-premium);
            border: 1px solid var(--card-border);
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            animation: fadeIn 0.6s ease-out forwards;
            opacity: 0;
        }
        .credit-card:nth-child(1) { animation-delay: 0.1s; }
        .credit-card:nth-child(2) { animation-delay: 0.2s; }

        .credit-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-hover); border-color: rgba(5, 150, 105, 0.4); }

        .credit-header {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .credit-icon {
            width: 46px; height: 46px;
            background: var(--icon-bg);
            border: 1px solid var(--icon-border);
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.3rem; color: var(--primary);
            flex-shrink: 0;
            transition: transform 0.3s ease;
        }
        .credit-card:hover .credit-icon { transform: scale(1.05) rotate(-5deg); }

        .credit-role {
            font-size: 0.95rem;
            font-weight: 800;
            color: var(--text);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0;
        }

        .credit-body {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        .credit-name {
            font-size: 1.2rem;
            font-weight: 800;
            color: var(--text);
            margin: 0 0 0.25rem 0;
            letter-spacing: -0.2px;
        }

        .credit-desc {
            font-size: 0.9rem;
            color: var(--text-light);
            margin: 0;
            line-height: 1.5;
            font-weight: 500;
        }

        /* --- Name Badges (Pills) --- */
        .name-badge-container {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 0.5rem;
        }
        .name-badge {
            background: var(--empty-bg);
            border: 1px solid var(--card-border);
            color: var(--text);
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.2s ease;
        }
        .name-badge:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: var(--white);
            transform: translateY(-1px);
        }

        /* --- Full Width Contributor Card --- */
        .credit-wide-card {
            background: var(--white);
            border-radius: 10px;
            box-shadow: var(--shadow-premium);
            border: 1px solid var(--card-border);
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            animation: fadeIn 0.6s ease-out forwards;
            opacity: 0;
            animation-delay: 0.3s;
        }
        .credit-wide-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-hover); border-color: rgba(5, 150, 105, 0.3); }

        .wide-header {
            display: flex; align-items: center; gap: 1rem;
        }

        .wide-content { flex-grow: 1; }
        .wide-names { font-size: 0.9rem; color: var(--text-light); margin: 0; line-height: 1.5; font-weight: 500; }

        /* Mobile Adjustments */
        @media (max-width: 768px) {
            .header-area { margin-bottom: 1.5rem; }
            .header-area h1 { font-size: 1.8rem; }
        }
    </style>
</head>
<body>

<div class="app-container">

    <?php 
    $active_tab = 'credits';
    include 'lefttab.php'; 
    ?>

    <main class="main-content">
        <div class="content-wrapper">
            
            <div class="header-area">
                <h1>The Team Behind <span>ZPortal</span></h1>
                <p>Built for the students, by the students.</p>
            </div>

            <!-- Compact Grid Layout -->
            <div class="credits-grid">
                
                <!-- Main Developer -->
                <div class="credit-card">
                    <div class="credit-header">
                        <div class="credit-icon"><i class="fas fa-code"></i></div>
                        <h3 class="credit-role">Main Developer</h3>
                    </div>
                    <div class="credit-body">
                        <h4 class="credit-name">Yan Yumo</h4>
                        <p class="credit-desc">Architecting the backend, engineering the UI, and bringing ideas to life.</p>
                    </div>
                </div>

                <!-- Alpha Testers -->
                <div class="credit-card">
                    <div class="credit-header">
                        <div class="credit-icon"><i class="fas fa-flask"></i></div>
                        <h3 class="credit-role">Alpha Testers</h3>
                    </div>
                    <div class="credit-body">
                        <div class="name-badge-container">
                            <span class="name-badge">Shi Dinghao</span>
                            <span class="name-badge">Javen Yeo Kai Jie</span>
                            <span class="name-badge">Ang Kah Jun</span>
                            <span class="name-badge">Lai Jing Wei Adrien</span>
                            <span class="name-badge">Leng Kane Choon</span>
                        </div>
                        <p class="credit-desc" style="margin-top: 0.75rem;">For pushing the platform to its limits and providing critical early feedback.</p>
                    </div>
                </div>

            </div>

            <!-- Full Width Bottom Card -->
            <div class="credit-wide-card">
                <div class="wide-header">
                    <div class="credit-icon"><i class="fas fa-users"></i></div>
                    <h3 class="credit-role">Other Contributors</h3>
                </div>
                <div class="wide-content">
                    <div class="name-badge-container" style="margin-top: 0; margin-bottom: 0.75rem;">
                        <span class="name-badge">Yap Yuen Shiin Samuel</span>
                        <span class="name-badge">Liao Yixuan Rayne</span>
                        <span class="name-badge">Christopher Nathan</span>
                        <span class="name-badge">Koh Yu Teng Jaden</span>
                        <span class="name-badge">Foo Kee Yuk</span>
                    </div>
                    <p class="wide-names">
                        <span style="opacity: 0.8; font-size: 0.85rem; display: inline-block;">Special thanks to everyone who submitted bug reports, suggested features, and helped spread the word about ZPortal.</span>
                    </p>
                </div>
            </div>

            <?php include 'footer.php'; ?>

        </div>
    </main>

</div>

</body>
</html>