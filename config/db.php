<?php
/*
 * config/db.php — database connection
 * ------------------------------------
 * XAMPP default MySQL login is user "root" with an empty password.
 * If your MySQL uses a different user, password or port, change it here.
 */
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3307');
define('DB_NAME', 'smart_waste');
define('DB_USER', 'root');
define('DB_PASS', '');

/**
 * Returns one shared PDO connection.
 * PDO with prepared statements keeps user input out of the SQL text,
 * which protects every query from SQL injection.
 */
function db()
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw an exception on any SQL error
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as ['column' => value]
            PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
        ]);
    }
    return $pdo;
}
