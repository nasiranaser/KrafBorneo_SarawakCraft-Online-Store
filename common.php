<?php
// common.php: shared by register.php, login.php and logout.php.
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}
require __DIR__ . '/db.php';

$STATES = [
    'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Penang',
    'Perak', 'Perlis', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu',
    'Kuala Lumpur', 'Labuan', 'Putrajaya',
];

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }
}

function page_start(string $title): void
{
    $account = empty($_SESSION['user_id'])
        ? '<a href="login.php">Login</a><a href="register.php">Register</a>'
        : '<a href="logout.php">Logout</a>';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . ' | KRAFBORNEO</title>'
        . '<link rel="stylesheet" href="style.css"></head><body>'
        . '<header><a class="brand" href="index.html">KRAFBORNEO</a><nav>'
        . '<a href="index.html">Shop</a><a href="cart.html">Cart</a>' . $account
        . '</nav></header><div class="stripe"></div><main>';
}

function page_end(): void
{
    echo '</main></body></html>';
}

function show_errors(array $errors): void
{
    foreach ($errors as $error) {
        echo '<p role="alert" style="color:#7a1f2b"><strong>' . h($error) . '</strong></p>';
    }
}