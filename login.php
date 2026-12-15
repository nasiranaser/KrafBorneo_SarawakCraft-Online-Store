<?php
// login.php: member and administrator login.
declare(strict_types=1);
require __DIR__ . '/common.php';

// Only these pages may be used as the "next" page, so the redirect cannot be abused.
$allowedNext = ['checkout.php', 'cart.html', 'index.html'];
$next = (string) ($_POST['next'] ?? $_GET['next'] ?? '');
if (!in_array($next, $allowedNext, true)) {
    $next = '';
}

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . ($next ?: 'index.html'));
    exit;
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    // Slow down repeated guesses: 5 failures lock this session for 60 seconds
    if (($_SESSION['lock_until'] ?? 0) > time()) {
        $errors[] = 'Too many attempts. Please wait a minute and try again.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id, full_name, password_hash, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Always run a hash check, so the response time does not reveal whether the email exists
        $hash = $user['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $valid = password_verify($password, $hash) && $user;

        if ($valid) {
            session_regenerate_id(true); // new session id after login
            $_SESSION = [
                'user_id' => (int) $user['user_id'],
                'role' => $user['role'],
                'full_name' => $user['full_name'],
                'csrf' => bin2hex(random_bytes(32)),
            ];
            header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : ($next ?: 'index.html')));
            exit;
        }

        $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
        if ($_SESSION['fails'] >= 5) {
            $_SESSION['fails'] = 0;
            $_SESSION['lock_until'] = time() + 60;
        }
        $errors[] = 'Incorrect email or password.'; // the same message for both cases
    }
}

page_start('Login');
?>
<h1>Log in</h1>
<?php if (isset($_GET['registered'])): ?>
  <p role="status"><strong>Account created. Please log in.</strong></p>
<?php endif; ?>
<?php if ($next === 'checkout.php'): ?>
  <p>Please log in or register to check out.</p>
<?php endif; ?>
<?php if (isset($_GET['need'])): ?>
  <p role="status"><strong>Please log in or register before adding items to your cart or ordering.</strong></p>
<?php endif; ?>
<?php show_errors($errors); ?>
<form method="post" action="login.php" style="display:grid;gap:12px;max-width:420px">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="next" value="<?= h($next) ?>">
  <label>Email
    <input type="email" name="email" required maxlength="100" autocomplete="email" value="<?= h($email) ?>" style="width:100%">
  </label>
  <label>Password
    <input type="password" name="password" required maxlength="64" autocomplete="current-password" style="width:100%">
  </label>
  <button class="primary">Log in</button>
</form>
<p>New here? <a href="register.php">Create an account</a></p>
<?php page_end();
