<?php
// register.php: member registration with server-side validation and hashed passwords.
declare(strict_types=1);
require __DIR__ . '/common.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.html');
    exit;
}

$fields = ['full_name', 'email', 'phone', 'address', 'postcode', 'city', 'state'];
$v = array_fill_keys($fields, '');
$v['state'] = 'Sarawak';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($fields as $field) {
        $v[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $v['email'] = strtolower($v['email']);
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    $len = mb_strlen($v['full_name']);
    if ($len < 3 || $len > 100 || !preg_match("/^[\p{L} '\-.@\/]+$/u", $v['full_name'])) {
        $errors[] = "Full name must be 3 to 100 characters: letters, spaces and ' - . @ / only.";
    }
    if (mb_strlen($v['email']) > 100 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address of up to 100 characters.';
    }
    if (!preg_match('/^(?:0|\+60)1\d{8,9}$/', $v['phone'])) {
        $errors[] = 'Enter a Malaysian mobile number, for example 0128765432.';
    }
    $len = mb_strlen($v['address']);
    if ($len < 10 || $len > 200) {
        $errors[] = 'Address must be 10 to 200 characters.';
    }
    if (!preg_match('/^\d{5}$/', $v['postcode'])) {
        $errors[] = 'Postcode must be 5 digits.';
    }
    $len = mb_strlen($v['city']);
    if ($len < 2 || $len > 80) {
        $errors[] = 'City must be 2 to 80 characters.';
    }
    if (!in_array($v['state'], $STATES, true)) {
        $errors[] = 'Choose a state from the list.';
    }

    $len = mb_strlen($password);
    if (
        $len < 10 || $len > 64 || strlen($password) > 72
        || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)
        || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)
    ) {
        $errors[] = 'Password must be 10 to 64 characters with an uppercase letter, a lowercase letter, a number and a special character.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The password confirmation does not match.';
    }

    if (!$errors) {
        try {
            // The role is always 'member'. It is never taken from the form.
            $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, phone, delivery_address, postcode, city, state, role)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $v['full_name'], $v['email'], password_hash($password, PASSWORD_DEFAULT),
                $v['phone'], $v['address'], $v['postcode'], $v['city'], $v['state'], 'member',
            ]);
            header('Location: login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { // the unique email rule
                $errors[] = 'That email is already registered.';
            } else {
                error_log('Registration failed: ' . $e->getMessage());
                $errors[] = 'Something went wrong. Please try again.';
            }
        }
    }
}

page_start('Register');
?>
<h1>Create your account</h1>
<?php show_errors($errors); ?>
<form method="post" action="register.php" style="display:grid;gap:12px;max-width:520px">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <label>Full name
    <input name="full_name" required minlength="3" maxlength="100" pattern="[\p{L} '\-.@\/]+" autocomplete="name" value="<?= h($v['full_name']) ?>" style="width:100%">
  </label>
  <label>Email
    <input type="email" name="email" required maxlength="100" autocomplete="email" value="<?= h($v['email']) ?>" style="width:100%">
  </label>
  <label>Contact number
    <input name="phone" required pattern="(0|\+60)1\d{8,9}" maxlength="13" placeholder="0128765432" autocomplete="tel" value="<?= h($v['phone']) ?>">
  </label>
  <label>Delivery address
    <input name="address" required minlength="10" maxlength="200" autocomplete="street-address" value="<?= h($v['address']) ?>" style="width:100%">
  </label>
  <label>Postcode
    <input name="postcode" required pattern="\d{5}" maxlength="5" autocomplete="postal-code" value="<?= h($v['postcode']) ?>">
  </label>
  <label>City
    <input name="city" required minlength="2" maxlength="80" value="<?= h($v['city']) ?>">
  </label>
  <label>State
    <select name="state" required>
      <?php foreach ($STATES as $state): ?>
        <option<?= $state === $v['state'] ? ' selected' : '' ?>><?= h($state) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Password
    <input type="password" name="password" required minlength="10" maxlength="64" autocomplete="new-password" style="width:100%">
  </label>
  <label>Confirm password
    <input type="password" name="confirm" required minlength="10" maxlength="64" autocomplete="new-password" style="width:100%">
  </label>
  <p>Use 10 to 64 characters with uppercase, lowercase, a number and a special character.</p>
  <button class="primary">Register</button>
</form>
<p>Already a member? <a href="login.php">Log in</a></p>
<?php page_end();
