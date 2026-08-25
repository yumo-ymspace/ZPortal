<?php
// db_connect.php

// --- SESSION COOKIE HARDENING ---
// Must be set before session_start() is called by the including file.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 1);
    ini_set('session.cookie_samesite', 'Strict');
}

// --- LOAD SECRETS FROM .env ---
$candidates = [__DIR__ . '/.env', '/www/private/zportal/.env'];
$env_path = null;
foreach ($candidates as $p) {
    if (@file_exists($p)) { $env_path = $p; break; }
}
if ($env_path === null || !@file_exists($env_path)) {
    error_log('CRITICAL: .env file missing; checked ' . implode(', ', $candidates) . ' cwd=' . getcwd());
    http_response_code(503);
    die('Service temporarily unavailable.');
}
$lines = @file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if ($lines === false) {
    error_log('CRITICAL: .env unreadable at ' . $env_path);
    http_response_code(503);
    die('Service temporarily unavailable.');
}
foreach ($lines as $line) {
    $t = trim($line);
    if ($t === '' || $t[0] === '#' || strpos($line, '=') === false) continue;
    [$key, $val] = explode('=', $line, 2);
    $key = trim($key);
    $val = trim($val);
    if (strlen($val) >= 2 && (($val[0] === '"' && substr($val, -1) === '"') || ($val[0] === "'" && substr($val, -1) === "'"))) {
        $val = substr($val, 1, -1);
    }
    $_ENV[$key] = $val;
    $_SERVER[$key] = $val;
}

// --- DATABASE CONFIGURATION ---
$servername = 'localhost';
$username   = 'sql_zportal';
$password   = $_ENV['DB_PASS'] ?? '';
$dbname     = 'sql_zportal';

// --- GOOGLE API CONFIGURATION ---
$GOOGLE_CLIENT_ID     = '608421191303-ha32sta5trn98cobsinq26q229jubrh1.apps.googleusercontent.com';
$GOOGLE_CLIENT_SECRET = $_ENV['GOOGLE_CLIENT_SECRET'] ?? '';
$BASE_URL             = 'https://zportal.zhonghuasec.school';

// --- CLOUD AI CONFIGURATION ---
$GROQ_API_KEY = $_ENV['GROQ_API_KEY'] ?? '';

// --- CONNECTION LOGIC ---
// Security: Suppress mysqli errors from exposing stack trace to users
mysqli_report(MYSQLI_REPORT_OFF);

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    http_response_code(500);
    die('Database connection failed. Please try again later.');
}
$conn->set_charset('utf8mb4');

// --- CSRF TOKEN ---
// Generated once per session; all POST handlers validate against this value.
if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
