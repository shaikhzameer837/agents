<?php
// logout.php — destroy session and return to login.
session_start();
$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;
