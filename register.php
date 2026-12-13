<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <!-- Makes the page fit phone screens instead of showing a zoomed-out desktop page. -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create your account · SpendWise</title>

    <!-- Fonts from Google Fonts (needs internet). -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif&family=Hanken+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <!-- defer: download now, but run only after the page's HTML is ready. -->
    <script src="assets/js/register.js" defer></script>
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

    <!-- Right: the sign-up form -->
    <main class="auth-main">
        <!-- method="post": send the data in the request body, not the URL,
             so the password never appears in the address bar or history. -->
        <form class="auth-form" id="register-form" action="register.php" method="post">
            <h2>Create your account</h2>
            <p class="lead">It takes less than a minute.</p>

            <div class="field">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" autocomplete="name" required maxlength="100" aria-describedby="full_name-error">
                <p class="error" id="full_name-error"></p>
            </div>

            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email" required maxlength="150" aria-describedby="email-error">
                <p class="error" id="email-error"></p>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="new-password" required minlength="8" aria-describedby="password-hint password-error">
                <p class="hint" id="password-hint">At least 8 characters.</p>
                <p class="error" id="password-error"></p>
            </div>

            <div class="field">
                <label for="confirm_password">Confirm password</label>
                <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required minlength="8" aria-describedby="confirm_password-error">
                <p class="error" id="confirm_password-error"></p>
            </div>

            <button type="submit" class="btn btn-block">Create account</button>

            <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
        </form>
    </main>

</div>
</body>
</html>
