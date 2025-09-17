<?php
// Start the session
session_start();

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// If session cookies are used, destroy them too
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Clear any other cookies if needed
setcookie('user_id', '', time() - 3600, '/');
setcookie('role', '', time() - 3600, '/');

// Redirect to login page with a logout message
header("Location: login.php?logout=success");
exit();
?>