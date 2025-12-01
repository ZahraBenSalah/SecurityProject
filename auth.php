<?php
session_start();
include("./config.php");
function isAuthenticated() {
    global $pdo;

    if (isset($_SESSION['user_id'])) {
        return true;
    }
    if (isset($_COOKIE['remember_token'])) {
        $token = $_COOKIE['remember_token'];
        $stmt = $pdo->prepare("SELECT * FROM users WHERE remember_token = :token");
        $stmt->execute(['token' => $token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_name'] = $user['username'];
            return true;
        }
    }
    return false;
}
if (!isAuthenticated()) {
    header("Location: login.php");
    exit();
}
