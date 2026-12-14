<?php
// =============================================================
// Front door: http://localhost/SpendWise/ opens this file.
// Send the visitor to the dashboard; dashboard.php sends them on
// to the log-in page if they aren't logged in yet.
// =============================================================
require __DIR__ . '/includes/functions.php';
redirect('dashboard.php');
