<?php
// common.php: shared session, CSRF, escaping, and HTML shell helpers.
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

function page_start(string $title, string $pageType = 'php'): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . ' | KRAF BORNEO</title>'
        . '<link rel="stylesheet" href="style.css"></head><body data-page="' . h($pageType) . '">'
        . '<div id="site-header"></div><main id="main">';
}

function page_end(): void
{
    echo '</main><div id="site-footer"></div><script src="app.js"></script></body></html>';
}

function show_errors(array $errors): void
{
    foreach ($errors as $error) {
        echo '<p role="alert" class="alert-error"><strong>' . h($error) . '</strong></p>';
    }
}
