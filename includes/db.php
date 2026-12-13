<?php
// =============================================================
// Database connection.
// Every page that needs the database starts with:
//     require __DIR__ . '/includes/db.php';
// and then uses the $db variable this file creates.
// =============================================================

// XAMPP's default MySQL login: user "root" with no password.
$dbHost = 'localhost';
$dbName = 'spendwise';
$dbUser = 'root';
$dbPass = '';

try {
    // PDO = PHP Data Objects, PHP's built-in way to talk to databases.
    // utf8mb4 lets us store any text, including emoji icons.
    $db = new PDO(
        "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            // Throw an exception when a query fails, instead of failing silently.
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Return rows as ['name' => 'Food', ...] arrays.
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Use MySQL's real prepared statements (the main defence against SQL injection).
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // Write the real error to the PHP error log for us, and show the user
    // a friendly message (the real error can reveal server details).
    error_log('SpendWise database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Sorry, SpendWise cannot reach its database right now. Is MySQL running in XAMPP?');
}
