<?php
// checkout.php: server-verified atomic checkout, mock payment processing, and receipt view.
declare(strict_types=1);
require __DIR__ . '/common.php';

class CheckoutError extends RuntimeException {}

function money(int $cents): string
{
    return 'RM' . number_format($cents / 100, 2);
}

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

$methods = ['Online Banking', 'Credit Card', 'E-Wallet', 'Test: failed payment'];

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// ---------- Receipt view ----------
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

    page_start('Order Receipt');
    echo '<div class="panel-card">';
    echo '<span class="hero-kicker">Official Receipt</span>';
    echo '<h1>Thank you for your order, ' . h($user['full_name']) . '!</h1>';
    echo '<p><strong>Order #' . $orderId . '</strong> &middot; Status: <span class="badge-cat">' . h($order['status']) . '</span> &middot; '
        . h($order['order_date']) . '</p>';
    echo '<p>Payment Method: <strong>' . h((string) $order['payment_method']) . '</strong> (Ref: <code>'
        . h((string) $order['transaction_reference']) . '</code>)</p>';
    foreach ($stmt as $line) {
        echo '<div class="row"><b>' . h($line['product_name']) . '</b><span>'
            . (int) $line['quantity'] . ' x RM' . h($line['unit_price'])
            . '</span><span><strong>RM' . h($line['subtotal']) . '</strong></span></div>';
    }
    echo '<p class="total">Total Paid <strong>RM' . h($order['total_amount']) . '</strong></p>';
    echo '<p><strong>Buyer:</strong> ' . h($user['full_name']) . ' (' . h($user['phone']) . ', ' . h($user['email']) . ')</p>';
    echo '<p><strong>Delivery Address:</strong> ' . h($order['delivery_address']) . ', ' . h($order['postcode'])
        . ' ' . h($order['city']) . ', ' . h($order['state']) . '</p>';
    echo '<div class="actions"><a class="button" href="index.html">Continue Shopping</a><a class="button secondary-outline" href="orders.php">All Orders</a></div>';
    echo '</div>';
    echo '<script>try { localStorage.removeItem("cart"); } catch (e) {}</script>';
    page_end();
    exit;
}

// ---------- Form values ----------
$values = [
    'address' => $user['delivery_address'],
    'postcode' => $user['postcode'],
    'city' => $user['city'],
    'state' => $user['state'],
    'method' => $methods[0],
];
$errors = [];

// ---------- Process order ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }

    foreach (['address', 'postcode', 'city', 'state', 'method'] as $field) {
        $values[$field] = trim((string) ($_POST[$field] ?? ''));
    }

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
    if (!in_array($values['state'], $STATES, true)) {
        $errors[] = 'Choose a state from the list.';
    }
    if (!in_array($values['method'], $methods, true)) {
        $errors[] = 'Choose a payment method.';
    }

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
    ksort($wanted);
    if (!$wanted) {
        $errors[] = 'Your cart is empty.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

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
            error_log('Checkout failed: ' . $e->getMessage());
            $errors[] = 'Something went wrong. Please try again.';
        }
    }

    if (!$errors) {
        @mail(
            $user['email'],
            'Your KRAF BORNEO receipt, order #' . $orderId,
            'Hi ' . $user['full_name'] . ", thank you for your order.
"
                . 'Order #' . $orderId . ' total: ' . money($totalCents) . "
"
                . 'View your receipt after logging in.',
            'From: no-reply@krafborneo.local'
        );
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: checkout.php?receipt=' . $orderId);
        exit;
    }
}

page_start('Checkout');
echo '<div class="auth-box"><h1>Checkout</h1>';
show_errors($errors);
?>
<div id="summary"></div>
<p class="total">Total <strong id="total">RM0.00</strong></p>
<p class="muted-text">Prices are checked again on the server when you pay.</p>

<form method="post" action="checkout.php" class="form-stack">
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
  <input type="hidden" name="cart" id="cart-data">

  <label>Buyer Name
    <input value="<?= h($user['full_name']) ?>" readonly>
  </label>
  <label>Contact Phone
    <input value="<?= h($user['phone']) ?>" readonly>
  </label>
  <label>Delivery address
    <input name="address" required minlength="10" maxlength="200" value="<?= h($values['address']) ?>">
  </label>
  <div class="two-col">
    <label>Postcode
      <input name="postcode" required pattern="\d{5}" maxlength="5" value="<?= h($values['postcode']) ?>">
    </label>
    <label>City
      <input name="city" required minlength="2" maxlength="80" value="<?= h($values['city']) ?>">
    </label>
  </div>
  <label>State
    <select name="state" required>
      <?php foreach ($STATES as $state): ?>
        <option<?= $state === $values['state'] ? ' selected' : '' ?>><?= h($state) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Payment method (mock payment)
    <select name="method">
      <?php foreach ($methods as $method): ?>
        <option<?= $method === $values['method'] ? ' selected' : '' ?>><?= h($method) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button class="primary" id="pay">Pay now</button>
</form>
</div>

<script>(function () {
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
})();
</script>
<?php page_end();
