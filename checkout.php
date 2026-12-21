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

if (!$user) {
    http_response_code(403);
    page_start('Not allowed');
    echo '<h1>Not allowed</h1><p>Account not found.</p>';
    page_end();
    exit;
}

$methods = ['FPX Online Banking', 'Credit/Debit Card', 'E-Wallet', 'DuitNow QR', 'Test: failed payment'];
$banks = ['Maybank2u', 'CIMB Clicks', 'Public Bank', 'RHB Now', 'Bank Islam'];
$wallets = ["Touch 'n Go eWallet", 'GrabPay', 'Boost', 'ShopeePay'];
$token = csrf_token();

// ---------- Receipt view ----------
if (isset($_GET['receipt'])) {
    $orderId = (int) $_GET['receipt'];
    // Members see only their own receipts; administrators may open any receipt.
    $stmt = $pdo->prepare(
        'SELECT o.*, p.payment_method, p.transaction_reference
         FROM orders o LEFT JOIN payments p ON p.order_id = o.order_id
         WHERE o.order_id = ?' . (is_admin() ? '' : ' AND o.user_id = ?')
    );
    $stmt->execute(is_admin() ? [$orderId] : [$orderId, $userId]);
    $order = $stmt->fetch();
    if ($order && (int) $order['user_id'] !== $userId) {
        // Admin viewing a member's receipt: show the buyer's details, not the admin's.
        $buyer = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
        $buyer->execute([(int) $order['user_id']]);
        $user = $buyer->fetch();
    }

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
    echo '<p class="row"><span>Subtotal</span><span>RM' . h($order['subtotal']) . '</span></p>';
    echo '<p class="row"><span>Shipping</span><span>RM' . h($order['shipping_fee']) . '</span></p>';
    echo '<p class="total">Total Paid <strong>RM' . h($order['total_amount']) . '</strong></p>';
    echo '<p class="muted-text">A copy of this receipt was emailed to ' . h($user['email']) . '. <button type="button" class="button" onclick="window.print()">Print receipt</button></p>';
    echo '<p><strong>Buyer:</strong> ' . h($user['full_name']) . ' (' . h($user['phone']) . ', ' . h($user['email']) . ')</p>';
    echo '<p><strong>Delivery Address:</strong> ' . h($order['delivery_address']) . ', ' . h($order['postcode'])
        . ' ' . h($order['city']) . ', ' . h($order['state']) . '</p>';
    echo is_admin()
        ? '<div class="actions"><a class="button" href="admin-manage.php?tab=orders">Back to orders</a></div>'
        : '<div class="actions"><a class="button" href="index.html">Continue Shopping</a><a class="button secondary-outline" href="orders.php">All Orders</a></div>';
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
    'bank' => $banks[0],
    'card_number' => '',
    'card_expiry' => '',
    'card_cvv' => '',
    'ewallet' => $wallets[0],
];
$errors = [];

// ---------- Process order ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    foreach (['address', 'postcode', 'city', 'state', 'method', 'bank', 'card_number', 'card_expiry', 'card_cvv', 'ewallet'] as $field) {
        if (isset($_POST[$field])) {
            $values[$field] = trim((string) $_POST[$field]);
        }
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

    if ($values['method'] === 'FPX Online Banking') {
        if (!in_array($values['bank'], $banks, true)) {
            $errors[] = 'Choose a bank for FPX Online Banking.';
        }
    } elseif ($values['method'] === 'Credit/Debit Card') {
        $digitsOnly = preg_replace('/\D+/', '', $values['card_number']);
        if (!preg_match('/^\d{13,19}$/', (string) $digitsOnly)) {
            $errors[] = 'Enter a valid card number.';
        }
        if (!preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $values['card_expiry'])) {
            $errors[] = 'Enter card expiry in MM/YY format.';
        }
        if (!preg_match('/^\d{3,4}$/', $values['card_cvv'])) {
            $errors[] = 'Enter a valid 3 or 4 digit CVV.';
        }
    } elseif ($values['method'] === 'E-Wallet') {
        if (!in_array($values['ewallet'], $wallets, true)) {
            $errors[] = 'Choose an e-wallet option.';
        }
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
    ksort($wanted);   // lock products in id order, so two checkouts never deadlock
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

            // BR1: minimum order value (checked with the prices read from the database).
            if ($totalCents < (int) round(BR1_MIN_ORDER * 100)) {
                throw new CheckoutError('The minimum order is ' . money((int) round(BR1_MIN_ORDER * 100)) . ' before shipping.');
            }
            // BR2: shipping fee by state, free from RM300.
            $shippingCents = (int) round(shipping_fee($values['state'], $totalCents / 100) * 100);
            $subtotalCents = $totalCents;
            $totalCents = $subtotalCents + $shippingCents;

            $pdo->prepare(
                'INSERT INTO orders (user_id, subtotal, shipping_fee, total_amount, status, delivery_address, postcode, city, state)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $userId, $subtotalCents / 100, $shippingCents / 100, $totalCents / 100, 'Pending Payment',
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
            // A declined payment is still recorded as a Failed order (stock is NOT used),
            // so the member and the admin can see the failed attempt.
            if ($values['method'] === 'Test: failed payment' && !empty($lines)) {
                try {
                    $pdo->beginTransaction();
                    $sub = array_sum(array_map(fn($l) => $l['cents'] * $l['qty'], $lines));
                    $ship = (int) round(shipping_fee($values['state'], $sub / 100) * 100);
                    $pdo->prepare(
                        'INSERT INTO orders (user_id, subtotal, shipping_fee, total_amount, status, delivery_address, postcode, city, state)
                         VALUES (?, ?, ?, ?, \'Failed\', ?, ?, ?, ?)'
                    )->execute([$userId, $sub / 100, $ship / 100, ($sub + $ship) / 100,
                        $values['address'], $values['postcode'], $values['city'], $values['state']]);
                    $failedId = (int) $pdo->lastInsertId();
                    $item = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)');
                    foreach ($lines as $l) {
                        $item->execute([$failedId, $l['id'], $l['qty'], $l['cents'] / 100, $l['cents'] * $l['qty'] / 100]);
                    }
                    $pdo->prepare('INSERT INTO payments (order_id, amount, payment_method, payment_status, transaction_reference) VALUES (?, ?, ?, \'Failed\', ?)')
                        ->execute([$failedId, ($sub + $ship) / 100, $values['method'], 'KB-' . strtoupper(bin2hex(random_bytes(6)))]);
                    $pdo->commit();
                } catch (Throwable $ignored) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Could not record failed order: ' . $ignored->getMessage());
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Checkout failed: ' . $e->getMessage());
            $errors[] = 'Something went wrong. Please try again.';
        }
    }

    if (!$errors) {
        // Receipt email (saved in email_log and sent if the host allows email).
        $lineText = '';
        foreach ($lines as $l) {
            $nm = $pdo->prepare('SELECT product_name FROM products WHERE product_id = ?');
            $nm->execute([$l['id']]);
            $lineText .= '  ' . $nm->fetchColumn() . ' x ' . $l['qty'] . ' = ' . money($l['cents'] * $l['qty']) . "\n";
        }
        send_email(
            $pdo, $userId, $orderId, (string) $user['email'],
            'Your KRAFBORNEO receipt, order #' . $orderId,
            'Hi ' . $user['full_name'] . ", thank you for your order.\n\n"
                . 'Order #' . $orderId . ' (' . $values['method'] . ")\n" . $lineText
                . 'Subtotal: ' . money($subtotalCents) . "\n"
                . 'Shipping: ' . money($shippingCents) . "\n"
                . 'Total paid: ' . money($totalCents) . "\n\n"
                . 'Deliver to: ' . $values['address'] . ', ' . $values['postcode'] . ' ' . $values['city'] . ', ' . $values['state'] . "\n\n"
                . "View your receipt any time under My Orders.\n\nKRAFBORNEO"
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
<p class="muted-text">Prices and stock are checked again on the server when you pay.
  Shipping: RM8 Sarawak, RM12 Sabah/Labuan, RM15 other states; free from RM300. Minimum order RM20.</p>

<form method="post" action="checkout.php" class="form-stack">
  <input type="hidden" name="csrf" value="<?= h($token) ?>">
  <input type="hidden" name="cart" id="cart-data">

  <div class="two-col">
    <label>Buyer Name
      <input value="<?= h($user['full_name']) ?>" readonly>
    </label>
    <label>Contact Phone
      <input value="<?= h($user['phone']) ?>" readonly>
    </label>
  </div>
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
  <div class="two-col">
    <label>State
      <select name="state" required>
        <?php foreach ($STATES as $state): ?>
          <option<?= $state === $values['state'] ? ' selected' : '' ?>><?= h($state) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Payment method (mock payment)
      <select name="method" id="payment-method">
        <?php foreach ($methods as $method): ?>
          <option<?= $method === $values['method'] ? ' selected' : '' ?>><?= h($method) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <div id="fpx-fields" class="form-stack" style="display: none;">
    <label>Bank
      <select name="bank" id="fpx-bank-select">
        <?php foreach ($banks as $bank): ?>
          <option<?= $bank === $values['bank'] ? ' selected' : '' ?>><?= h($bank) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <div id="card-fields" class="form-stack" style="display: none;">
    <label>Card Number
      <input name="card_number" id="card-number" maxlength="19" placeholder="4111 1111 1111 1111" value="<?= h($values['card_number']) ?>">
    </label>
    <div class="two-col">
      <label>Expiry (MM/YY)
        <input name="card_expiry" id="card-expiry" maxlength="5" placeholder="08/28" value="<?= h($values['card_expiry']) ?>">
      </label>
      <label>CVV
        <input name="card_cvv" id="card-cvv" maxlength="4" placeholder="123" value="<?= h($values['card_cvv']) ?>">
      </label>
    </div>
  </div>

  <div id="ewallet-fields" class="form-stack" style="display: none;">
    <label>E-Wallet
      <select name="ewallet" id="ewallet-select">
        <?php foreach ($wallets as $wallet): ?>
          <option<?= $wallet === $values['ewallet'] ? ' selected' : '' ?>><?= h($wallet) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <div id="qr-fields" class="form-stack" style="display: none; text-align: center;">
    <p class="muted-text">Scan the QR code below to complete your payment.</p>
    <img src="assets/duitnow-qr.png" alt="DuitNow QR Payment" style="max-width: 180px; margin: 0 auto; border-radius: 8px;">
  </div>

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

const methodSelect = document.getElementById("payment-method");
const fpxFields = document.getElementById("fpx-fields");
const cardFields = document.getElementById("card-fields");
const ewalletFields = document.getElementById("ewallet-fields");
const qrFields = document.getElementById("qr-fields");

function toggleSection(el, show, requiredFields = []) {
  el.style.display = show ? "" : "none";
  requiredFields.forEach(input => {
    input.disabled = !show;
    input.required = show;
  });
}

function updateMethodUI() {
  const method = methodSelect.value;
  toggleSection(fpxFields, method === "FPX Online Banking", [
    document.getElementById("fpx-bank-select"),
  ]);
  toggleSection(cardFields, method === "Credit/Debit Card", [
    document.getElementById("card-number"),
    document.getElementById("card-expiry"),
    document.getElementById("card-cvv"),
  ]);
  toggleSection(ewalletFields, method === "E-Wallet", [
    document.getElementById("ewallet-select"),
  ]);
  toggleSection(qrFields, method === "DuitNow QR");
}

methodSelect.addEventListener("change", updateMethodUI);
updateMethodUI();
})();
</script>
<?php page_end();