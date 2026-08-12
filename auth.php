<?php
// auth.php — include at the top of protected pages. Redirects to login if not signed in.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
