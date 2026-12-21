```php
<?php
// db.php: one PDO connection for the whole site.
// The real database name, user and password live in config.local.php on the server.
// config.local.php is listed in .gitignore, so passwords are never pushed to GitHub.

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$DB = [
    'host' => 'localhost',
    'name' => 'krafborneo',
    'user' => 'root',
    'pass' => '',
];
if (is_file(__DIR__ . '/config.local.php')) {
    $DB = array_merge($DB, require __DIR__ . '/config.local.php');
}

try {
    $pdo = new PDO(
        'mysql:host=' . $DB['host'] . ';dbname=' . $DB['name'] . ';charset=utf8mb4',
        $DB['user'],
        $DB['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,   // real prepared statements
        ]
    );
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    // Never show connection details to visitors.
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('The store is temporarily unavailable. Please try again later.');
}
```
