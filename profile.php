<?php
// profile.php: view and update member personal & delivery details.
declare(strict_types=1);
require __DIR__ . '/common.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php?need=1&next=profile.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare(
    'SELECT full_name, email, phone, delivery_address, postcode, city, state, role
     FROM users WHERE user_id = ?'
);
$stmt->execute([$userId]);
$current = $stmt->fetch();

if (!$current) {
    header('Location: logout.php');
    exit;
}

$v = [
    'full_name' => $current['full_name'],
    'phone' => $current['phone'],
    'address' => $current['delivery_address'],
    'postcode' => $current['postcode'],
    'city' => $current['city'],
    'state' => $current['state'],
];
$errors = [];
$saved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['full_name', 'phone', 'address', 'postcode', 'city', 'state'] as $field) {
        $v[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    $len = mb_strlen($v['full_name']);
    if ($len < 3 || $len > 100 || !preg_match("/^[\p{L} '\-.@\/]+$/u", $v['full_name'])) {
        $errors[] = "Full name must be 3 to 100 characters: letters, spaces and ' - . @ / only.";
    }
    if (!preg_match('/^(?:0|\+60)1\d{8,9}$/', $v['phone'])) {
        $errors[] = 'Enter a valid Malaysian mobile number, for example 0128765432.';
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

    if (!$errors) {
        $pdo->prepare(
            'UPDATE users
             SET full_name = ?, phone = ?, delivery_address = ?, postcode = ?, city = ?, state = ?
             WHERE user_id = ?'
        )->execute([
            $v['full_name'], $v['phone'], $v['address'],
            $v['postcode'], $v['city'], $v['state'], $userId,
        ]);
        $_SESSION['full_name'] = $v['full_name'];
        $saved = true;
    }
}

page_start('My Profile');
?>
<div class="auth-box">
  <h1>My Profile</h1>
  <p class="muted-text">Account Email: <strong><?= h($current['email']) ?></strong> &middot; Role: <?= h($current['role']) ?></p>
  <?php if ($saved): ?>
    <p role="status" class="notice"><strong>Your profile and default delivery address have been updated.</strong></p>
  <?php endif; ?>
  <?php show_errors($errors); ?>
  <form method="post" action="profile.php" class="form-stack" data-validate novalidate>
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Full name
      <input name="full_name" required minlength="3" maxlength="100" pattern="[\p{L} '\-.@\/]+" value="<?= h($v['full_name']) ?>">
    </label>
    <label>Contact number
      <input name="phone" required pattern="(0|\+60)1\d{8,9}" maxlength="13" value="<?= h($v['phone']) ?>">
    </label>
    <label>Delivery address
      <input name="address" required minlength="10" maxlength="200" value="<?= h($v['address']) ?>">
    </label>
    <div class="two-col">
      <label>Postcode
        <input name="postcode" required pattern="\d{5}" maxlength="5" value="<?= h($v['postcode']) ?>">
      </label>
      <label>City
        <input name="city" required minlength="2" maxlength="80" value="<?= h($v['city']) ?>">
      </label>
    </div>
    <label>State
      <select name="state" required>
        <?php foreach ($STATES as $state): ?>
          <option<?= $state === $v['state'] ? ' selected' : '' ?>><?= h($state) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="primary">Save Profile Changes</button>
  </form>
</div>
<script src="validate.js"></script>
<?php page_end();
