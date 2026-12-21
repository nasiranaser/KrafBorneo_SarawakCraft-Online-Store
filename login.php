```php
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['csrf']) && !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
```

Replace with:

```php
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // The CSRF token is REQUIRED (before, a request without any token was accepted).
    csrf_check();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } elseif ($mins = lockout_minutes_left($pdo, $email)) {
        // BR4: too many wrong passwords recently.
        $error = "Too many failed attempts. This account is locked for $mins more minute(s).";
    } else {
        try {
            $stmt = $pdo->prepare(
```

**Step 2** (around line 48). Find this:

```php
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['full_name'] = (string) $user['full_name'];
                $_SESSION['email'] = (string) $user['email'];
```

Replace with:

```php
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                record_login($pdo, $email, true);
                if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
                }
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['full_name'] = (string) $user['full_name'];
                $_SESSION['email'] = (string) $user['email'];
```

**Step 3** (around line 58). Find this:

```php
                exit;
            }

            $error = 'Invalid email or password.';
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
```

Replace with:

```php
                exit;
            }

            record_login($pdo, $email, false);
            $error = 'Invalid email or password.';
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
```

**Step 4** (around line 115). Find this:

```php
  <a class="skip-link" href="#main">Skip to main content</a>

  <header>
    <a class="brand" href="https://nasiranaser.github.io/KrafBorneo_SarawakCraft-Online-Store/">KrafBorneo</a>
    <nav aria-label="Primary navigation">
      <a href="https://nasiranaser.github.io/KrafBorneo_SarawakCraft-Online-Store/">Home</a>
      <a href="register.php">Register</a>
      <a href="login.php" aria-current="page">Log In</a>
    </nav>
```

Replace with:

```php
  <a class="skip-link" href="#main">Skip to main content</a>

  <header>
    <a class="brand" href="index.html">KrafBorneo</a>
    <nav aria-label="Primary navigation">
      <a href="index.html">Home</a>
      <a href="register.php">Register</a>
      <a href="login.php" aria-current="page">Log In</a>
    </nav>
```

**Step 5** (around line 133). Find this:

```php
    <div class="auth-wrap">
      <h2>Account Login</h2>

      <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
```

Replace with:

```php
    <div class="auth-wrap">
      <h2>Account Login</h2>

      <?php if (!empty($_GET['need'])): ?>
        <p class="notice" role="status">Please log in or create an account to continue to checkout.</p>
      <?php endif; ?>
      <?php if (!empty($_GET['registered'])): ?>
        <p class="notice" role="status">Your account was created. Please log in.</p>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
```

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['csrf']) && !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT user_id, full_name, email, password_hash, role
                 FROM users
                 WHERE LOWER(email) = :email
                 LIMIT 1'
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['full_name'] = (string) $user['full_name'];
                $_SESSION['email'] = (string) $user['email'];
                $_SESSION['role'] = (string) ($user['role'] ?? 'member');

                header('Location: ' . resolve_login_target($nextParam, $_SESSION['role']));
                exit;
            }

            $error = 'Invalid email or password.';
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'Unable to sign in right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Log In — KrafBorneo</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .auth-wrap {
      max-width: 460px;
      margin: 12px auto;
      background: #fff;
      border: 1px solid #ddd;
      border-radius: 12px;
      padding: 24px;
    }
    .auth-form {
      display: grid;
      gap: 14px;
    }
    .auth-form label {
      display: grid;
      gap: 6px;
      font-weight: 600;
    }
    .auth-error {
      background: #fdecec;
      border: 1px solid #7a1f2b;
      color: #7a1f2b;
      padding: 10px 14px;
      border-radius: 8px;
      margin-bottom: 14px;
    }
    .auth-footer {
      margin-top: 16px;
      padding-top: 14px;
      border-top: 1px solid #e6e5ec;
      color: #55535e;
    }
    .auth-footer a {
      color: #7a1f2b;
      font-weight: 600;
    }
  </style>
</head>
<body>
  <a class="skip-link" href="#main">Skip to main content</a>

  <header>
    <a class="brand" href="https://nasiranaser.github.io/KrafBorneo_SarawakCraft-Online-Store/">KrafBorneo</a>
    <nav aria-label="Primary navigation">
      <a href="https://nasiranaser.github.io/KrafBorneo_SarawakCraft-Online-Store/">Home</a>
      <a href="register.php">Register</a>
      <a href="login.php" aria-current="page">Log In</a>
    </nav>
  </header>
  <div class="stripe" aria-hidden="true"></div>

  <section class="hero">
    <div class="tag">Welcome Back</div>
    <p>Sign in to access your KrafBorneo account, orders, and member features.</p>
  </section>

  <main id="main">
    <div class="auth-wrap">
      <h2>Account Login</h2>

      <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form class="auth-form" method="POST" action="login.php" novalidate>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="next" value="<?= htmlspecialchars($nextParam, ENT_QUOTES, 'UTF-8') ?>">

        <label for="email">
          Email Address
          <input
            id="email"
            name="email"
            type="email"
            required
            autocomplete="email"
            value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
          >
        </label>

        <label for="password">
          Password
          <input
            id="password"
            name="password"
            type="password"
            required
            autocomplete="current-password"
          >
        </label>

        <button class="primary" type="submit">Log In</button>
      </form>

      <div class="auth-footer">
        Don't have an account yet? <a href="register.php">Create one here</a>.
      </div>
    </div>
  </main>

  <footer>
    <div class="copy">&copy; <?= date('Y') ?> KrafBorneo</div>
  </footer>
</body>
</html>
