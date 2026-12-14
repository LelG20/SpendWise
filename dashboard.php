<?php
// =============================================================
// Dashboard: PLACEHOLDER until the real dashboard is built.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
$userId = require_login();

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Dashboard</h1>
</div>
<div class="tile">
    <p>Welcome, <?= e($_SESSION['user_name']) ?>. The dashboard is coming next.</p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
