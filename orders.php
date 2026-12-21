<?php
// orders.php: member order history, order status tracking, and receipt links.
declare(strict_types=1);
require __DIR__ . '/common.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php?need=1&next=orders.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$notice = '';
$errors = [];

// BR3: a member may cancel their own Confirmed order (checked again in change_order_status()).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_check();
    try {
        change_order_status($pdo, (int) ($_POST['order_id'] ?? 0), 'Cancelled', $userId, (string) ($_SESSION['role'] ?? 'member'));
        $notice = 'Order cancelled. The items were returned to stock and your payment will be refunded.';
    } catch (OrderRuleError $e) {
        $errors[] = $e->getMessage();
    }
}

$statusFilter = (string) ($_GET['status'] ?? '');
$statusSql = isset(ORDER_TRANSITIONS[$statusFilter]) ? ' AND o.status = ?' : '';
$stmt = $pdo->prepare(
    'SELECT o.order_id, o.order_date, o.subtotal, o.shipping_fee, o.total_amount, o.status,
            o.delivery_address, o.postcode, o.city, o.state,
            p.payment_method, p.payment_status, p.transaction_reference
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.order_id
     WHERE o.user_id = ?' . $statusSql . '
     ORDER BY o.order_date DESC'
);
$stmt->execute($statusSql ? [$userId, $statusFilter] : [$userId]);
$orders = $stmt->fetchAll();

$mails = $pdo->prepare('SELECT order_id, subject, body, status, created_at FROM email_log WHERE user_id = ? ORDER BY created_at DESC, email_id DESC LIMIT 10');
$mails->execute([$userId]);
$mails = $mails->fetchAll();

page_start('My Orders');
?>
<h1>My Orders</h1>
<p class="muted-text">Track your Sarawak craft orders and open official payment receipts.</p>
<?php if ($notice): ?><p class="notice" role="status"><strong><?= h($notice) ?></strong></p><?php endif; ?>
<?php show_errors($errors); ?>
<form method="get" class="filters">
  <label>Status
    <select name="status" onchange="this.form.submit()">
      <option value="">All orders</option>
      <?php foreach (array_keys(ORDER_TRANSITIONS) as $st): ?>
        <option<?= $st === $statusFilter ? ' selected' : '' ?>><?= h($st) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <noscript><button>Filter</button></noscript>
</form>
<?php if (!$orders): ?>
  <div class="panel-card">
    <p>You have not placed any orders yet.</p>
    <a class="button" href="index.html">Explore Sarawak Crafts</a>
  </div>
<?php else: ?>
  <div class="form-stack">
    <?php foreach ($orders as $o): ?>
      <section class="panel-card" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:14px;">
        <div>
          <strong>Order #<?= (int) $o['order_id'] ?> &mdash; <span class="badge-cat"><?= h($o['status']) ?></span></strong>
          <p style="margin:6px 0 2px;color:var(--muted);">
            Date: <?= h($o['order_date']) ?> &middot; Total: <strong>RM<?= h($o['total_amount']) ?></strong>
          </p>
          <p style="margin:0;color:var(--muted);font-size:0.9rem;">
            Payment: <?= h((string) ($o['payment_method'] ?? 'Pending')) ?>
            <?php if (!empty($o['transaction_reference'])): ?>
              &middot; Ref: <code><?= h($o['transaction_reference']) ?></code>
            <?php endif; ?>
            &middot; Deliver to: <?= h($o['city']) ?>, <?= h($o['state']) ?>
          </p>
        </div>
        <div class="actions">
          <a class="button" href="checkout.php?receipt=<?= (int) $o['order_id'] ?>">View Receipt</a>
          <?php if ($o['status'] === 'Confirmed'): ?>
            <form method="post" action="orders.php" onsubmit="return confirm('Cancel order #<?= (int) $o['order_id'] ?>? The items go back to stock.');">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="cancel">
              <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>">
              <button class="secondary-outline">Cancel order</button>
            </form>
          <?php endif; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<h2>Email notifications</h2>
<p class="muted-text">Copies of the receipts and order updates we emailed to you.</p>
<?php if (!$mails): ?><p>No emails yet.</p><?php endif; ?>
<?php foreach ($mails as $m): ?>
  <details class="panel-card">
    <summary><strong><?= h($m['subject']) ?></strong> &middot; <?= h($m['created_at']) ?></summary>
    <pre style="white-space:pre-wrap"><?= h($m['body']) ?></pre>
  </details>
<?php endforeach; ?>
<?php page_end();
