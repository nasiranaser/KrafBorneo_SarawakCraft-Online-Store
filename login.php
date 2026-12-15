<?php
// login.php: member and administrator login.
declare(strict_types=1);
require __DIR__ . '/common.php';

$allowedNext = ['checkout.php', 'cart.html', 'index.html', 'profile.php', 'orders.php'];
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

    if (($_SESSION['lock_until'] ?? 0) > time()) {
        $errors[] = 'Too many attempts. Please wait a minute and try again.';
    } else {
        $stmt = $pdo->prepare('SELECT user_id, full_name, password_hash, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        $hash = $user['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $valid = password_verify($password, $hash) && $user;

        if ($valid) {
            session_regenerate_id(true);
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
        $errors[] = 'Incorrect email or password.';
    }
}

page_start('Login');
?>
<div class="auth-box">
  <h1>Log in to Kraf Borneo</h1>
  <?php if (isset($_GET['registered'])): ?>
    <p role="status" class="notice"><strong>Account created! Please log in with your email and password.</strong></p>
  <?php endif; ?>
  <?php if ($next === 'checkout.php'): ?>
    <p class="notice">Please log in or register to check out.</p>
  <?php endif; ?>
  <?php if (isset($_GET['need'])): ?>
    <p role="status" class="notice"><strong>Please log in or register before adding items to your cart or ordering.</strong></p>
  <?php endif; ?>
  <?php show_errors($errors); ?>
  <form method="post" action="login.php" class="form-stack">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label>Email
      <input type="email" name="email" required maxlength="100" autocomplete="email" value="<?= h($email) ?>">
    </label>
    <label>Password
      <input type="password" name="password" required maxlength="64" autocomplete="current-password">
    </label>
    <button class="primary">Log in</button>
  </form>
  <p>New to Kraf Borneo? <a href="register.php"><strong>Create an account</strong></a></p>
</div>
<?php page_end();
