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
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
