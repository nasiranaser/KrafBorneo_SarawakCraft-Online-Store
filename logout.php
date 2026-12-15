<?php
// logout.php: ends the session securely via CSRF-protected POST.
declare(strict_types=1);
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: index.html');
    exit;
}

if (empty($_SESSION['user_id'])) {
    header('Location: index.html');
    exit;
}

page_start('Logout');
?>
<div class="auth-box">
  <h1>Log out of Kraf Borneo?</h1>
  <form method="post" action="logout.php" class="actions">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <button class="primary">Log out</button>
    <a class="button secondary-outline" href="index.html">Stay logged in</a>
  </form>
</div>
<?php page_end();
