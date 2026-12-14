<?php
// =============================================================
// Small helper functions used by many pages.
// =============================================================

// e() = "escape": make text safe to print inside HTML.
// Turns characters like < > " into harmless codes (&lt; &gt; &quot;),
// so a name like <script>...</script> is shown as text, never run.
// This prevents XSS (cross-site scripting). Use it on ALL user data we print.
function e($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// Send the browser to another page and stop this script.
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

// Pages that need a logged-in user call this first.
// Returns the logged-in user's id.
function require_login()
{
    if (!isset($_SESSION['user_id'])) {
        redirect('login.php');
    }
    return (int) $_SESSION['user_id'];
}

// Format money the way people write it: 1,240 or 1,240.50
function money($amount)
{
    $amount = (float) $amount;
    $decimals = (floor($amount) == $amount) ? 0 : 2;
    return number_format($amount, $decimals);
}

// ---------- CSRF protection ----------
// CSRF = cross-site request forgery: another website tricking your
// browser into submitting one of OUR forms while you are logged in.
// Fix: every form carries a secret random token that only our pages
// know, and every POST must send it back.

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));  // 64 random hex characters
    }
    return $_SESSION['csrf_token'];
}

// Prints the hidden input that goes inside every <form method="post">.
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// Call at the start of every POST handler. Stops the request if the token is wrong.
function check_csrf()
{
    $sent = $_POST['csrf_token'] ?? '';
    // hash_equals compares in constant time, so the token can't be guessed by timing.
    if (!hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('This form has expired. Go back, refresh the page and try again.');
    }
}

// ---------- Flash messages ----------
// A one-time message shown on the NEXT page, e.g. "Transaction saved."
// Stored in the session because we redirect after every save.

function flash($message)
{
    $_SESSION['flash'] = $message;
}

// Returns the waiting message (or null) and removes it, so it shows once.
function take_flash()
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}
