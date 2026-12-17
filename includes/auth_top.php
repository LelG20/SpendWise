<?php
// =============================================================
// Top half of the sign-up and log-in pages: <head> and the dark
// brand panel. The page sets $pageTitle before including this.
// The page's form goes after it, then includes/auth_bottom.php.
// =============================================================
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <!-- Makes the page fit phone screens instead of showing a zoomed-out desktop page. -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · SpendWise</title>
    <link rel="stylesheet" href="<?= asset('assets/css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
    <!-- defer: download now, but run only after the page's HTML is ready. -->
    <script src="<?= asset('assets/js/forms.js') ?>" defer></script>
</head>
<body>
<div class="auth">

    <!-- Left: brand panel -->
    <section class="auth-brand">
        <div class="logo">Spend<span>Wise</span></div>

        <div>
            <h1>Know where your money goes.</h1>
            <p>Track M-Pesa, cash and bank in one place, set a limit for each category, and save towards your goals.</p>
        </div>

        <!-- Decoration: money in (up) and out (down) over six months. -->
        <svg class="auth-art" viewBox="0 0 360 140" aria-hidden="true">
            <line x1="0" y1="70" x2="360" y2="70" stroke="#4A3D63"/>
            <g fill="#4A3D63">
                <rect x="10"  y="30" width="34" height="40" rx="3"/><rect x="10"  y="70" width="34" height="30" rx="3"/>
                <rect x="70"  y="28" width="34" height="42" rx="3"/><rect x="70"  y="70" width="34" height="38" rx="3"/>
                <rect x="130" y="18" width="34" height="52" rx="3"/><rect x="130" y="70" width="34" height="34" rx="3"/>
                <rect x="190" y="24" width="34" height="46" rx="3"/><rect x="190" y="70" width="34" height="40" rx="3"/>
                <rect x="250" y="22" width="34" height="48" rx="3"/><rect x="250" y="70" width="34" height="44" rx="3"/>
            </g>
            <rect x="310" y="14" width="34" height="56" rx="3" fill="#CFC3EE"/>
            <rect x="310" y="70" width="34" height="36" rx="3" fill="#6A4BC4"/>
        </svg>
    </section>

    <!-- Right: the page's form -->
    <main class="auth-main">
