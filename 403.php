<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Forbidden - ZPortal</title>
    <!-- Official Favicon -->
    <link rel="icon" href="https://www.zhonghuasec.moe.edu.sg/images/logo.jpg" type="image/jpeg">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary: #059669;
            --primary-dark: #047857;
            --bg: #f4f6f8;
            --text: #2d3748;
        }
        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--bg);
            color: var(--text);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            text-align: center;
        }
        .error-card {
            background: white;
            padding: 3rem;
            border-radius: 1rem;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            max-width: 400px;
            width: 90%;
        }
        .icon {
            font-size: 4rem;
            color: #e53e3e; /* Red color for error */
            margin-bottom: 1rem;
        }
        h1 { margin: 0 0 0.5rem 0; color: var(--primary); }
        p { color: #718096; margin-bottom: 2rem; }
        .btn-home {
            display: inline-block;
            background: var(--primary);
            color: white;
            padding: 0.75rem 1.5rem;
            text-decoration: none;
            border-radius: 0.5rem;
            font-weight: bold;
            transition: background 0.2s;
        }
        .btn-home:hover { background: var(--primary-dark); }
    </style>
    <link rel="stylesheet" href="/assets/css/public.css">
</head>
<body>
    <div class="error-card">
        <div class="icon"><i class="fas fa-lock"></i></div>
        <h1>Access Denied</h1>
        <p>You have already set up your profile (Class & CCA).<br>You cannot edit this manually.</p>
        <a href="index.php" class="btn-home">Return to Dashboard</a>
    </div>
</body>
</html>
