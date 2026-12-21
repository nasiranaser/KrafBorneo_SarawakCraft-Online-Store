Create **`rules.php`** with this content:

```php
<?php
// rules.php: business rules and order status changes, enforced on the SERVER.
// Loaded by common.php. Change a number here and checkout, admin and tests all follow.
declare(strict_types=1);

// ---------- Group business rules ----------
const BR1_MIN_ORDER = 20.00;          // BR1: subtotal must be at least RM20
const BR2_FREE_SHIPPING_FROM = 300.00; // BR2: free shipping from RM300 ...
const BR2_SHIPPING = [                 //      ... otherwise a fee by region
    'Sarawak' => 8.00,
    'Sabah' => 12.00, 'Labuan' => 12.00,
    'Peninsular' => 15.00,
];
// BR3: a member may cancel only their OWN order, and only while it is Confirmed
//      (not yet Processing). Stock is returned and the payment is marked Refunded.
const BR4_MAX_FAILED_LOGINS = 5;       // BR4: 5 wrong passwords in 15 minutes lock the account
const BR4_LOCK_MINUTES = 15;
// BR5: a product marked unavailable cannot be bought (checked again in checkout.php).
// BR6: a product that appears in any order cannot be deleted, only made unavailable.

// The 2 rules assigned by the lecturer are added during the presentation (live change request).

/** BR2: shipping fee for a state and subtotal. */
function shipping_fee(string $state, float $subtotal): float
{
    if ($subtotal >= BR2_FREE_SHIPPING_FROM) {
        return 0.00;
    }
    return BR2_SHIPPING[$state] ?? BR2_SHIPPING['Peninsular'];
}

/** BR4: minutes the account is still locked (0 = not locked). */
function lockout_minutes_left(PDO $pdo, string $email): int
{
    $s = $pdo->prepare(
        'SELECT COUNT(*) AS fails, MAX(attempted_at) AS last_fail
           FROM login_attempts
          WHERE email = ? AND success = 0
            AND attempted_at > NOW() - INTERVAL ? MINUTE
            AND attempted_at > COALESCE((SELECT MAX(attempted_at) FROM login_attempts
                                         WHERE email = ? AND success = 1), \'1970-01-01\')'
    );
    $s->execute([$email, BR4_LOCK_MINUTES, $email]);
    $row = $s->fetch();
    if ((int) $row['fails'] < BR4_MAX_FAILED_LOGINS) {
        return 0;
    }
    $unlock = strtotime((string) $row['last_fail']) + BR4_LOCK_MINUTES * 60;
    return max(1, (int) ceil(($unlock - time()) / 60));
}

function record_login(PDO $pdo, string $email, bool $success): void
{
    $pdo->prepare('INSERT INTO login_attempts (email, success) VALUES (?, ?)')->execute([$email, $success ? 1 : 0]);
}

// ---------- Order status flow ----------
// Cart -> Pending Payment -> Confirmed -> Processing -> Completed, plus Cancelled / Failed.
const ORDER_TRANSITIONS = [
    'Pending Payment' => ['Confirmed', 'Cancelled', 'Failed'],
    'Confirmed' => ['Processing', 'Cancelled'],
    'Processing' => ['Completed', 'Cancelled'],
    'Completed' => [],
    'Cancelled' => [],
    'Failed' => [],
];

class OrderRuleError extends RuntimeException {}

/**
 * Change an order's status in ONE transaction.
 * - rejects any move not in ORDER_TRANSITIONS
 * - members may only cancel their own Confirmed order (BR3)
 * - Cancelled/Failed give the stock back and refund a successful payment
 * - admin changes are written to audit_logs; the member is emailed
 */
function change_order_status(PDO $pdo, int $orderId, string $to, int $actorId, string $actorRole): void
{
    if (!isset(ORDER_TRANSITIONS[$to])) {
        throw new OrderRuleError('Unknown status.');
    }
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT o.order_id, o.user_id, o.status, u.email, u.full_name
                              FROM orders o JOIN users u ON u.user_id = o.user_id
                             WHERE o.order_id = ? FOR UPDATE');
        $s->execute([$orderId]);
        $order = $s->fetch();
        if (!$order) {
            throw new OrderRuleError('Order not found.');
        }
        $from = $order['status'];
        if ($actorRole !== 'admin') {
            if ((int) $order['user_id'] !== $actorId) {
                throw new OrderRuleError('Order not found.');            // never reveal other members' orders
            }
            if ($to !== 'Cancelled' || $from !== 'Confirmed') {
                throw new OrderRuleError("This order is $from and can no longer be cancelled.");
            }
        }
        if (!in_array($to, ORDER_TRANSITIONS[$from], true)) {
            throw new OrderRuleError("Invalid transition from $from to $to.");
        }

        if (in_array($to, ['Cancelled', 'Failed'], true)) {
            // Give the stock back (stock was taken at checkout).
            $pdo->prepare('UPDATE products p JOIN order_items oi ON oi.product_id = p.product_id
                              SET p.stock = LEAST(9999, p.stock + oi.quantity)
                            WHERE oi.order_id = ?')->execute([$orderId]);
            $pdo->prepare("UPDATE payments SET payment_status = 'Refunded'
                            WHERE order_id = ? AND payment_status = 'Successful'")->execute([$orderId]);
        }
        $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?')->execute([$to, $orderId]);
        if ($actorRole === 'admin') {
            $pdo->prepare('INSERT INTO audit_logs (admin_id, action, details) VALUES (?, ?, ?)')
                ->execute([$actorId, 'UPDATE_ORDER_STATUS', "Order #$orderId: $from -> $to"]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    send_email(
        $pdo,
        (int) $order['user_id'],
        $orderId,
        (string) $order['email'],
        "Your KRAFBORNEO order #$orderId is now $to",
        "Hi {$order['full_name']},\n\nThe status of your order #$orderId changed from $from to $to."
            . (in_array($to, ['Cancelled', 'Failed'], true) ? "\nThe items were returned to stock and any payment will be refunded." : '')
            . "\n\nYou can follow your order under My Orders.\n\nKRAFBORNEO"
    );
}
```
