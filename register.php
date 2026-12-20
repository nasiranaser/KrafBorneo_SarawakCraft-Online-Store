<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

if (!empty($_SESSION['user_id'])) {
    $role = (string) ($_SESSION['role'] ?? 'member');
    header('Location: ' . ($role === 'admin' ? 'admin.php' : 'index.html'));
    exit;
}

$errors = [];
$fullName = '';
$email = '';
$phone = '';
$deliveryAddress = '';
$postcode = '';
$city = '';
$state = 'Sarawak';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $deliveryAddress = trim((string) ($_POST['delivery_address'] ?? ''));
    $postcode = trim((string) ($_POST['postcode'] ?? ''));
    $city = trim((string) ($_POST['city'] ?? ''));
    $state = trim((string) ($_POST['state'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $nameLen = mb_strlen($fullName);
    if ($nameLen < 3 || $nameLen > 100 || !preg_match("/^[A-Za-z .'@\/-]+$/u", $fullName)) {
        $errors[] = "Full name must be 3–100 characters and contain only letters, spaces, and . ' @ / -";
    }

    if ($email === '' || mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address (up to 100 characters).';
    }

    $normalizedPhone = preg_replace('/[\s-]/', '', $phone) ?? '';
    if (preg_match('/^\+60/', $normalizedPhone)) {
        $normalizedPhone = '0' . substr($normalizedPhone, 3);
    }
    if (!preg_match('/^01\d{8,9}$/', $normalizedPhone)) {
        $errors[] = 'Please enter a valid Malaysian contact number (e.g. 0123456789 or +60123456789).';
    } else {
        $phone = $normalizedPhone;
    }

    $addrLen = mb_strlen($deliveryAddress);
    if ($addrLen < 10 || $addrLen > 200) {
        $errors[] = 'Delivery address must be 10–200 characters.';
    }

    if (!preg_match('/^\d{5}$/', $postcode)) {
        $errors[] = 'Postcode must be 5 digits.';
    }

    $cityLen = mb_strlen($city);
    if ($cityLen < 2 || $cityLen > 80) {
        $errors[] = 'City must be 2–80 characters.';
    }

    if (!in_array($state, $STATES, true)) {
        $errors[] = 'Please select a valid state or federal territory.';
    }

    $hasUpper = preg_match('/[A-Z]/', $password);
    $hasLower = preg_match('/[a-z]/', $password);
    $hasNumber = preg_match('/[0-9]/', $password);
    $hasSpecial = preg_match('/[^A-Za-z0-9]/', $password);

    if (strlen($password) < 10 || strlen($password) > 64 || !$hasUpper || !$hasLower || !$hasNumber || !$hasSpecial) {
        $errors[] = 'Password must be 10–64 characters and include uppercase, lowercase, a number, and a special character.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        try {
            $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE LOWER(email) = :email LIMIT 1');
            $checkStmt->execute([':email' => $email]);

            if ($checkStmt->fetch()) {
                $errors[] = 'An account with that email address already exists.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $insertStmt = $pdo->prepare(
                    'INSERT INTO users (
                        full_name, email, password_hash, phone,
                        delivery_address, postcode, city, state, role
                     ) VALUES (
                        :full_name, :email, :password_hash, :phone,
                        :delivery_address, :postcode, :city, :state, :role
                     )'
                );
                $insertStmt->execute([
                    ':full_name' => $fullName,
                    ':email' => $email,
                    ':password_hash' => $passwordHash,
                    ':phone' => $phone,
                    ':delivery_address' => $deliveryAddress,
                    ':postcode' => $postcode,
                    ':city' => $city,
                    ':state' => $state,
                    ':role' => 'member',
                ]);

                header('Location: login.php?registered=1');
                exit;
            }
        } catch (Throwable $e) {
            error_log('Registration error: ' . $e->getMessage());
            $errors[] = 'Unable to create your account right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Account — KrafBorneo</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .auth-wrap {
      max-width: 500px;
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
    .hint {
      font-size: 0.875rem;
      font-weight: 400;
      color: #55535e;
    }
    .auth-error {
      background: #fdecec;
      border: 1px solid #7a1f2b;
      color: #7a1f2b;
      padding: 10px 14px;
      border-radius: 8px;
      margin-bottom: 14px;
    }
    .auth-error ul {
      margin: 0;
      padding-left: 18px;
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
      <a href="register.php" aria-current="page">Register</a>
      <a href="login.php">Log In</a>
    </nav>
  </header>
  <div class="stripe" aria-hidden="true"></div>

  <section class="hero">
    <div class="tag">Join KrafBorneo</div>
    <p>Create a member account to browse crafts and manage your activity.</p>
  </section>

  <main id="main">
    <div class="auth-wrap">
      <h2>Create an Account</h2>

      <?php if (!empty($errors)): ?>
        <div class="auth-error" role="alert">
          <ul>
            <?php foreach ($errors as $err): ?>
              <li><?= h($err) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form class="auth-form" method="POST" action="register.php" novalidate>
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">

        <label for="full_name">
          Full Name
          <input
            id="full_name"
            name="full_name"
            type="text"
            required
            maxlength="100"
            autocomplete="name"
            value="<?= h($fullName) ?>"
          >
        </label>

        <label for="email">
          Email Address
          <input
            id="email"
            name="email"
            type="email"
            required
            maxlength="100"
            autocomplete="email"
            value="<?= h($email) ?>"
          >
        </label>

        <label for="phone">
          Contact Number
          <span class="hint">Malaysian mobile number, e.g. 0123456789 or +60123456789.</span>
          <input
            id="phone"
            name="phone"
            type="tel"
            required
            maxlength="13"
            autocomplete="tel"
            value="<?= h($phone) ?>"
          >
        </label>

        <label for="delivery_address">
          Delivery Address
          <span class="hint">10–200 characters.</span>
          <input
            id="delivery_address"
            name="delivery_address"
            type="text"
            required
            minlength="10"
            maxlength="200"
            autocomplete="street-address"
            value="<?= h($deliveryAddress) ?>"
          >
        </label>

        <label for="postcode">
          Postcode
          <span class="hint">5 digits, e.g. 93350.</span>
          <input
            id="postcode"
            name="postcode"
            type="text"
            required
            pattern="\d{5}"
            maxlength="5"
            inputmode="numeric"
            autocomplete="postal-code"
            value="<?= h($postcode) ?>"
          >
        </label>

        <label for="city">
          City
          <input
            id="city"
            name="city"
            type="text"
            required
            minlength="2"
            maxlength="80"
            autocomplete="address-level2"
            value="<?= h($city) ?>"
          >
        </label>

        <label for="state">
          State / Federal Territory
          <select id="state" name="state" required autocomplete="address-level1">
            <?php foreach ($STATES as $st): ?>
              <option value="<?= h($st) ?>"<?= $st === $state ? ' selected' : '' ?>><?= h($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label for="password">
          Password
          <span class="hint">10–64 characters with uppercase, lowercase, a number, and a special character.</span>
          <input
            id="password"
            name="password"
            type="password"
            required
            minlength="10"
            maxlength="64"
            autocomplete="new-password"
          >
        </label>

        <label for="confirm_password">
          Confirm Password
          <input
            id="confirm_password"
            name="confirm_password"
            type="password"
            required
            minlength="10"
            maxlength="64"
            autocomplete="new-password"
          >
        </label>

        <button class="primary" type="submit">Create Account</button>
      </form>

      <div class="auth-footer">
        Already have an account? <a href="login.php">Log in here</a>.
      </div>
    </div>
  </main>

  <footer>
    <div class="copy">&copy; <?= date('Y') ?> KrafBorneo</div>
  </footer>
</body>
</html>
