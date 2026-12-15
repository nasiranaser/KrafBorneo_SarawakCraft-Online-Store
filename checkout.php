<?php
// checkout.php: checkout form, order processing and receipt for KRAFBORNEO.
// Needs db.php ($pdo) and a login page that sets $_SESSION['user_id'].
declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
require __DIR__ . '/db.php';

class CheckoutError extends RuntimeException {}

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function money(int $cents): string
{
    return 'RM' . number_format($cents / 100, 2);
}

function page_start(string $title): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . ' | KRAFBORNEO</title>'
        . '<link rel="stylesheet" href="style.css"></head><body>'
        . '<header><a class="brand" href="index.html">KRAFBORNEO</a><nav>'
        . '<a href="index.html">Shop</a><a href="cart.html">Cart</a>'
        . '<a href="logout.php">Logout</a></nav></header><div class="stripe"></div><main>';
}

function page_end(): void
{
    echo '</main></body></html>';
}

// ---------- Access control: only logged-in members may check out ----------
if (empty($_SESSION['user_id'])) {
    header('Location: login.php?next=checkout.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || $user['role'] !== 'member') {
    http_response_code(403);
    page_start('Not allowed');
    echo '<h1>Not allowed</h1><p>Only registered members can check out.</p>';
    page_end();
    exit;
}

$states = [
    'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Penang',
    'Perak', 'Perlis', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu',
    'Kuala Lumpur', 'Labuan', 'Putrajaya',
];
$methods = ['Online Banking', 'Credit Card', 'E-Wallet', 'Test: failed payment'];

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// ---------- Receipt view: only the owner of the order can see it ----------
if (isset($_GET['receipt'])) {
    $orderId = (int) $_GET['receipt'];
    $stmt = $pdo->prepare(
        'SELECT o.*, p.payment_method, p.transaction_reference
         FROM orders o LEFT JOIN payments p ON p.order_id = o.order_id
         WHERE o.order_id = ? AND o.user_id = ?'
    );
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();

    if (!$order) {
        http_response_code(404);
        page_start('Receipt not found');
        echo '<h1>Receipt not found</h1>';
        page_end();
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT p.product_name, oi.quantity, oi.unit_price, oi.subtotal
         FROM order_items oi JOIN products p ON p.product_id = oi.product_id
         WHERE oi.order_id = ?'
    );
    $stmt->execute([$orderId]);

    page_start('Receipt');
    echo '<h1>Thank you for your order</h1>';
    echo '<p>Order #' . $orderId . ' &middot; ' . h($order['status']) . ' &middot; '
        . h($order['order_date']) . '</p>';
    echo '<p>Payment: ' . h((string) $order['payment_method']) . ' (reference '
        . h((string) $order['transaction_reference']) . ')</p>';
    foreach ($stmt as $line) {
        echo '<div class="row"><b>' . h($line['product_name']) . '</b><span>'
            . (int) $line['quantity'] . ' x RM' . h($line['unit_price'])
            . '</span><span>RM' . h($line['subtotal']) . '</span></div>';
    }
    echo '<p class="total">Total <strong>RM' . h($order['total_amount']) . '</strong></p>';
    echo '<p>Delivery to: ' . h($order['delivery_address']) . ', ' . h($order['postcode'])
        . ' ' . h($order['city']) . ', ' . h($order['state']) . '</p>';
    echo '<a class="button" href="index.html">Continue shopping</a>';
    echo '<script>try { localStorage.removeItem("cart"); } catch (e) {}</script>';
    page_end();
    exit;
}

// ---------- Form values (from the member profile, or from a failed attempt) ----------
$values = [
    'address' => $user['delivery_address'],
    'postcode' => $user['postcode'],
    'city' => $user['city'],
    'state' => $user['state'],
    'method' => $methods[0],
];
$errors = [];

// ---------- Process the order ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }

    foreach (['address', 'postcode', 'city', 'state', 'method'] as $field) {
        $values[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    // Server-side validation of the delivery details
    $length = mb_strlen($values['address']);
    if ($length < 10 || $length > 200) {
        $errors[] = 'Address must be 10 to 200 characters.';
    }
    if (!preg_match('/^\d{5}$/', $values['postcode'])) {
        $errors[] = 'Postcode must be 5 digits.';
    }
    $length = mb_strlen($values['city']);
    if ($length < 2 || $length > 80) {
        $errors[] = 'City must be 2 to 80 characters.';
    }
    if (!in_array($values['state'], $states, true)) {
        $errors[] = 'Choose a state from the list.';
    }
    if (!in_array($values['method'], $methods, true)) {
        $errors[] = 'Choose a payment method.';
    }

    // The browser sends only product ids and quantities. Prices come from the database.
    $wanted = [];
    $raw = json_decode((string) ($_POST['cart'] ?? '[]'), true);
    if (is_array($raw)) {
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
            $qty = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);
            if ($id && $qty && $qty > 0) {
                $wanted[$id] = ($wanted[$id] ?? 0) + $qty;
            }
        }
    }
    ksort($wanted); // lock rows in the same order every time to avoid deadlocks
    if (!$wanted) {
        $errors[] = 'Your cart is empty.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // Lock each product row, so two buyers cannot take the last unit
            $select = $pdo->prepare(
                'SELECT product_id, product_name, price, stock, availability
                 FROM products WHERE product_id = ? FOR UPDATE'
            );
            $lines = [];
            $totalCents = 0;
            foreach ($wanted as $productId => $qty) {
                $select->execute([$productId]);
                $product = $select->fetch();
                if (!$product || !$product['availability']) {
                    throw new CheckoutError('A product in your cart is no longer available.');
                }
                if ($qty > (int) $product['stock']) {
                    throw new CheckoutError(
                        'Only ' . (int) $product['stock'] . ' left of ' . $product['product_name'] . '.'
                    );
                }
                $priceCents = (int) round(((float) $product['price']) * 100);
                $lines[] = ['id' => $productId, 'qty' => $qty, 'cents' => $priceCents];
                $totalCents += $priceCents * $qty;
            }

            $pdo->prepare(
                'INSERT INTO orders (user_id, total_amount, status, delivery_address, postcode, city, state)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $userId, $totalCents / 100, 'Pending Payment',
                $values['address'], $values['postcode'], $values['city'], $values['state'],
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $reduceStock = $pdo->prepare(
                'UPDATE products SET stock = stock - ? WHERE product_id = ? AND stock >= ?'
            );
            foreach ($lines as $line) {
                $insertItem->execute([
                    $orderId, $line['id'], $line['qty'],
                    $line['cents'] / 100, $line['cents'] * $line['qty'] / 100,
                ]);
                $reduceStock->execute([$line['qty'], $line['id'], $line['qty']]);
                if ($reduceStock->rowCount() !== 1) {
                    throw new CheckoutError('Stock changed while you were checking out. Please try again.');
                }
            }

            // Dummy payment: the test option fails, which rolls back the whole order
            if ($values['method'] === 'Test: failed payment') {
                throw new CheckoutError('Payment failed. You were not charged and no stock was used.');
            }
            $pdo->prepare(
                'INSERT INTO payments (order_id, amount, payment_method, payment_status, transaction_reference)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $orderId, $totalCents / 100, $values['method'], 'Successful',
                'KB-' . strtoupper(bin2hex(random_bytes(6))),
            ]);
            $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?')
                ->execute(['Confirmed', $orderId]);

            $pdo->commit();
        } catch (CheckoutError $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Checkout failed: ' . $e->getMessage()); // details go to the log, not the page
            $errors[] = 'Something went wrong. Please try again.';
        }
    }

    if (!$errors) {
        // Email after the commit. If mail is not set up, the order is still saved.
        @mail(
            $user['email'],
            'Your KRAFBORNEO receipt, order #' . $orderId,
            'Hi ' . $user['full_name'] . ", thank you for your order.\n"
                . 'Order #' . $orderId . ' total: ' . money($totalCents) . "\n"
                . 'View your receipt after logging in.',
            'From: no-reply@krafborneo.local'
        );
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: checkout.php?receipt=' . $orderId); // avoids a double submit on refresh
        exit;
    }
}

// ---------- Checkout form ----------
page_start('Checkout');
echo '<h1>Checkout</h1>';
foreach ($errors as $error) {
    echo '<p role="alert" style="color:#7a1f2b"><strong>' . h($error) . '</strong></p>';
}
?>
<div id="summary"></div>
<p class="total">Total <strong id="total">RM0.00</strong></p>
<p>Prices are checked again on the server when you pay.</p>

<form method="post" action="checkout.php" style="display:grid;gap:12px;max-width:520px">
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
  <input type="hidden" name="cart" id="cart-data">

  <label>Delivery address
    <input name="address" required minlength="10" maxlength="200" value="<?= h($values['address']) ?>" style="width:100%">
  </label>
  <label>Postcode
    <input name="postcode" required pattern="\d{5}" maxlength="5" value="<?= h($values['postcode']) ?>">
  </label>
  <label>City
    <input name="city" required minlength="2" maxlength="80" value="<?= h($values['city']) ?>">
  </label>
  <label>State
    <select name="state" required>
      <?php foreach ($states as $state): ?>
        <option<?= $state === $values['state'] ? ' selected' : '' ?>><?= h($state) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Payment method (dummy payment)
    <select name="method">
      <?php foreach ($methods as $method): ?>
        <option<?= $method === $values['method'] ? ' selected' : '' ?>><?= h($method) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button class="primary" id="pay">Pay now</button>
</form>

<script>
// Show the cart saved by the shop. The server ignores these prices and uses its own.
let cart = [];
try { cart = JSON.parse(localStorage.getItem("cart")) || []; } catch (e) {}

const summary = document.getElementById("summary");
let total = 0;
cart.forEach(item => {
  total += item.price * item.qty;
  const row = document.createElement("div");
  row.className = "row";
  row.textContent = item.name + "  x " + item.qty;
  summary.append(row);
});
if (!cart.length) {
  summary.textContent = "Your cart is empty. Add something from the shop.";
  document.getElementById("pay").disabled = true;
}
document.getElementById("total").textContent = "RM" + total.toFixed(2);
document.getElementById("cart-data").value =
  JSON.stringify(cart.map(item => ({ id: item.id, qty: item.qty })));
</script>
<?php page_end();