<?php
// =============================================================
// Small helper functions used by many pages.
// =============================================================

// "Today" must be Kenyan today. XAMPP's PHP is set to Europe/Berlin by
// default, which is 2 hours behind, so late at night date() would still
// give yesterday and a real transaction would be rejected as "future".
date_default_timezone_set('Africa/Nairobi');

// e() = "escape": make text safe to print inside HTML.
// Turns characters like < > " into harmless codes (&lt; &gt; &quot;),
// so a name like <script>...</script> is shown as text, never run.
// This prevents XSS (cross-site scripting). Use it on ALL user data we print.
function e($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// Link to a CSS or JS file with its last-changed time added, e.g.
// asset('assets/js/app.js') -> 'assets/js/app.js?v=1765900000'.
// Browsers keep (cache) these files to load pages faster. When the file
// changes, the number changes, so the browser fetches the new version
// instead of running an old copy.
function asset($path)
{
    $file = __DIR__ . '/../' . $path;
    return e($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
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

// ---------- Checking form input ----------

// Turns typed text like "1,240.50" into a number, or returns null if it
// is not a valid amount (must be above 0, at most 2 decimal places).
function parse_amount($text)
{
    $text = str_replace(',', '', trim((string) $text));   // allow "1,240"
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $text)) {   // up to 99,999,999.99
        return null;
    }
    $amount = (float) $text;
    return $amount > 0 ? $amount : null;
}

// True if the text is a real date written as YYYY-MM-DD (what <input type="date"> sends).
function valid_date($text)
{
    $date = DateTime::createFromFormat('Y-m-d', (string) $text);
    // Formatting it back must give the same text, so "2026-02-31" is rejected.
    return $date !== false && $date->format('Y-m-d') === $text;
}

// True if the date ('YYYY-MM-DD') is after today. Dates written this way
// compare correctly as plain text: '2026-12-18' > '2026-12-17'.
function is_future($date)
{
    return $date > date('Y-m-d');
}

// The message box under a form field, filled with the PHP error if there is one.
// $id is the input's id; JavaScript reuses the same box for its own messages.
function field_error($errors, $key, $id)
{
    return '<p class="error" id="' . e($id) . '-error">' . e($errors[$key] ?? '') . '</p>';
}

// Marks an input as invalid (rose border) when PHP found a problem with it.
function invalid_attr($errors, $key)
{
    return isset($errors[$key]) ? 'aria-invalid="true"' : '';
}

// ---------- Months ----------

// The month in the address bar (?month=2026-12), or this month if it is missing or invalid.
function month_from_url()
{
    $month = $_GET['month'] ?? '';
    if (preg_match('/^(\d{4})-(\d{2})$/', $month, $parts) && checkdate((int) $parts[2], 1, (int) $parts[1])) {
        return $month;
    }
    return date('Y-m');
}

// "2026-12" -> "December 2026"
function month_label($month)
{
    return date('F Y', strtotime($month . '-01'));
}

// The month before or after: shift_month('2026-12', 1) -> '2027-01'
function shift_month($month, $by)
{
    return date('Y-m', strtotime($month . '-01 ' . ($by >= 0 ? '+' : '') . $by . ' month'));
}

// ---------- Progress ring ----------

// A circle that fills up to $percent (0–100), used for savings goals.
// pathLength="100" lets us treat the circle's edge as 100 units long,
// so "how much to leave empty" is simply 100 minus the percentage.
function progress_ring($percent, $size = 88)
{
    $percent = max(0, min(100, $percent));
    return '<svg class="ring" width="' . $size . '" height="' . $size . '" viewBox="0 0 88 88" aria-hidden="true">'
         . '<circle class="ring-track" cx="44" cy="44" r="36" />'
         . '<circle class="ring-fill" cx="44" cy="44" r="36" pathLength="100" stroke-dasharray="100" stroke-dashoffset="' . round(100 - $percent, 2) . '" />'
         . '<text x="44" y="49" text-anchor="middle">' . floor($percent) . '%</text>'
         . '</svg>';
}

// Short money for chart labels: 950 -> "950", 13650 -> "13.7k", 20000 -> "20k".
function short_money($amount)
{
    if ($amount < 1000) {
        return (string) round($amount);
    }
    return rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.') . 'k';
}

// A round number just above $value, for the top of a chart's scale:
// 18000 -> 20000, 4500 -> 5000, 730 -> 800.
function nice_max($value)
{
    if ($value <= 0) {
        return 1000;
    }
    $step = pow(10, floor(log10($value)));   // 10000 for 18000
    return ceil($value / $step) * $step;
}

// ---------- Recurring payments ----------

// The next day a recurring payment is due after $date ('YYYY-MM-DD').
// $dayOfMonth is the day it was set up for, so the 31st goes
// 31 Jan -> 28 Feb -> 31 Mar instead of drifting to the 28th for ever.
function next_due_date($date, $frequency, $dayOfMonth)
{
    if ($frequency === 'weekly') {
        return date('Y-m-d', strtotime($date . ' +7 days'));
    }
    $months = ($frequency === 'yearly') ? 12 : 1;
    // Jump from the 1st of the month: "31 Jan + 1 month" would land in March.
    $firstOfMonth = strtotime(substr($date, 0, 7) . '-01 +' . $months . ' month');
    $day = min($dayOfMonth, (int) date('t', $firstOfMonth));   // 't' = days in that month
    return date('Y-m-', $firstOfMonth) . sprintf('%02d', $day);
}
