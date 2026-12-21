```php
<?php
// common.php: shared by register.php, login.php and logout.php.
declare(strict_types=1);

require __DIR__ . '/db.php';

// ---- HTTPS: send every visitor to the secure address (rubric A5) ----
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}
if (PHP_SAPI !== 'cli' && ($DB['force_https'] ?? false) && !is_https()) {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

// ---- Security headers ----
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    header_remove('X-Powered-By');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https(),
    ]);
    session_start();
    // Log out automatically after 30 minutes without activity.
    if (!empty($_SESSION['user_id']) && time() - ($_SESSION['last_seen'] ?? time()) > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
}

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
    // Forms send the token as a hidden field; fetch() may send it in the X-CSRF-Token header.
    $sent = (string) ($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }
}

function page_start(string $title): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . ' | KRAFBORNEO</title>'
        . '<link rel="stylesheet" href="style.css"></head><body data-page="php">'
        . '<div id="site-header"></div><main id="main">';
}

function page_end(): void
{
    echo '</main><div id="site-footer"></div><script src="app.js"></script></body></html>';
}

function show_errors(array $errors): void
{
    foreach ($errors as $error) {
        echo '<p role="alert" style="color:#7a1f2b"><strong>' . h($error) . '</strong></p>';
    }
}

// ---- Access control helpers (always checked on the server) ----
function is_admin(): bool
{
    return !empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin';
}

/** Stop the page unless an administrator is logged in. */
function require_admin_page(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php?need=1&next=' . rawurlencode(basename($_SERVER['SCRIPT_NAME'] ?? 'admin.php')));
        exit;
    }
    if (!is_admin()) {
        http_response_code(403);
        page_start('Not allowed');
        echo '<h1>Not allowed</h1><p>This page is for administrators only.</p>';
        page_end();
        exit;
    }
}

function rm(float $amount): string
{
    return 'RM' . number_format($amount, 2);
}

require __DIR__ . '/rules.php';
require __DIR__ . '/mailer.php';
```


---
