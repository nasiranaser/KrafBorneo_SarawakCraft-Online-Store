<?php
// orders.php: member order history, order status tracking, and receipt links.
declare(strict_types=1);
require __DIR__ . '/common.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php?need=1&next=orders.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT o.order_id, o.order_date, o.total_amount, o.status,
            o.delivery_address, o.postcode, o.city, o.state,
            p.payment_method, p.payment_status, p.transaction_reference
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.order_id
     WHERE o.user_id = ?
     ORDER BY o.order_date DESC'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$orders = $stmt->fetchAll();

page_start('My Orders');
?>
<h1>My Orders</h1>
<p class="muted-text">Track your Sarawak craft orders and open official payment receipts.</p>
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
        <a class="button" href="checkout.php?receipt=<?= (int) $o['order_id'] ?>">View Receipt</a>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php page_end();