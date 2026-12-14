<?php
// =============================================================
// Dashboard: PLACEHOLDER until the real dashboard is built.
// For now it only proves sign-up and the login session work.
// =============================================================
session_start();
require __DIR__ . '/includes/functions.php';

// Only logged-in users may see this page.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard · SpendWise</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif&family=Hanken+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <main class="auth-main">
        <div class="auth-form">
            <h2>Welcome, <?= e($_SESSION['user_name']) ?></h2>
            <p class="lead">Your account is ready. The dashboard is coming next.</p>
        </div>
    </main>
</body>
</html>
