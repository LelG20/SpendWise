<?php
// =============================================================
// Log out. Only accepts POST (from the sidebar's "Log out" button)
// with a valid CSRF token, so another site can't log you out.
// =============================================================
session_start();
require __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
check_csrf();

// Empty the session, delete its cookie, then destroy it on the server.
$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();

redirect('login.php');
