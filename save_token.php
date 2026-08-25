<?php
session_start();
include 'db_connect.php';

// Security: Must be logged in
if (!isset($_SESSION['user_id'])) { header("Location: login"); exit(); }

// 1. Detect if the user denied/cancelled the Google OAuth permissions
if (isset($_GET['error'])) {
    // Redirect back to dashboard with a reauth flag to trigger the loop
    header("Location: index.php?gc_reauth=1");
    exit();
}

// 2. Process successful token grant
if (isset($_GET['code'])) {
    $code = $_GET['code'];
    
    // Use PHP cURL to securely exchange the code for a permanent Refresh Token
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://oauth2.googleapis.com/token");
    curl_setopt($ch, CURLOPT_POST, TRUE);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'client_id' => $GOOGLE_CLIENT_ID,
        'client_secret' => $GOOGLE_CLIENT_SECRET,
        'code' => $code,
        'grant_type' => 'authorization_code',
        'redirect_uri' => $BASE_URL . '/save_token.php'
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($ch);
    $data = json_decode($response, true);

    // If Google gave us a refresh token, save it to the user's database row
    if (isset($data['refresh_token'])) {
        $rt = $data['refresh_token'];
        $uid = $_SESSION['user_id'];
        
        $stmt = $conn->prepare("UPDATE students SET refresh_token = ? WHERE id = ?");
        $stmt->bind_param("si", $rt, $uid);
        $stmt->execute();
    }
}

// Redirect back to the dashboard seamlessly
header("Location: index");
exit();
?>