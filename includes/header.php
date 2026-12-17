<?php
// =============================================================
// Top of every logged-in page: <head>, the sidebar and the page
// title. Before including this, the page sets:
//   $pageTitle   e.g. 'Transactions'
//   $activePage  which sidebar link to highlight, e.g. 'transactions'
// The page's own content follows, then includes/footer.php.
// =============================================================

// Sidebar links: page key => [file, label, icon]
$navLinks = [
    'dashboard'    => ['dashboard.php',    'Dashboard',     '📊'],
    'transactions' => ['transactions.php', 'Transactions',  '🧾'],
    'recurring'    => ['recurring.php',    'Recurring',     '🔁'],
    'accounts'     => ['accounts.php',     'Accounts',      '👛'],
    'budgets'      => ['budgets.php',      'Budgets',       '🎯'],
    'goals'        => ['goals.php',        'Savings goals', '🌱'],
    'categories'   => ['categories.php',   'Categories',    '🏷️'],
];

$flashMessage = take_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · SpendWise</title>
    <!-- Mark the page as "JavaScript is on" before anything is drawn, so on phones
         the menu starts closed without flashing open first. Without JavaScript the
         class is never added and the links simply stay visible. -->
    <script>document.documentElement.classList.add('js');</script>
    <link rel="stylesheet" href="<?= asset('assets/css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
    <script src="<?= asset('assets/js/forms.js') ?>" defer></script>
    <script src="<?= asset('assets/js/app.js') ?>" defer></script>
</head>
<body>
<div class="app">

    <aside class="side">
        <a class="logo" href="dashboard.php">Spend<span>Wise</span></a>

        <!-- Hamburger button: only shown on phones (see style.css); app.js opens and closes the menu. -->
        <button type="button" class="menu-btn" aria-expanded="false" aria-controls="main-nav user-box" aria-label="Open menu">
            <span></span><span></span><span></span>
        </button>

        <nav class="nav" id="main-nav" aria-label="Main">
            <?php foreach ($navLinks as $key => [$file, $label, $icon]): ?>
                <a href="<?= $file ?>" class="<?= $key === $activePage ? 'on' : '' ?>"
                   <?= $key === $activePage ? 'aria-current="page"' : '' ?>>
                    <span aria-hidden="true"><?= $icon ?></span> <?= $label ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="me" id="user-box">
            <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($_SESSION['user_name'], 0, 1))) ?></span>
            <span class="me-name"><?= e($_SESSION['user_name']) ?></span>
            <!-- Logging out changes something, so it is a POST form, not a plain link. -->
            <form action="logout.php" method="post">
                <?= csrf_field() ?>
                <button type="submit" class="btn-ghost">Log out</button>
            </form>
        </div>
    </aside>

    <main class="main">
        <?php if ($flashMessage !== null): ?>
            <!-- One-time message after a save; app.js fades it out. -->
            <div class="flash" role="status"><?= e($flashMessage) ?></div>
        <?php endif; ?>
