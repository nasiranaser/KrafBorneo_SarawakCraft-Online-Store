<?php
// product.php: product details page (public). Opened from a product card in the shop.
declare(strict_types=1);
require __DIR__ . '/common.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$stmt = $pdo->prepare(
    'SELECT p.product_id, p.product_name, p.description, p.price, p.stock, p.image, p.availability,
            c.category_name,
            (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN orders o ON o.order_id = oi.order_id
              WHERE oi.product_id = p.product_id AND o.status IN (\'Confirmed\',\'Processing\',\'Completed\')) AS sold
       FROM products p JOIN categories c ON c.category_id = p.category_id
      WHERE p.product_id = ?'
);
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p || (!$p['availability'] && !is_admin())) {
    http_response_code(404);
    page_start('Product not found');
    echo '<h1>Product not found</h1><p>This product does not exist or is no longer available.</p><p><a class="button" href="index.html">Back to the shop</a></p>';
    page_end();
    exit;
}

$img = str_starts_with((string) $p['image'], 'up_') ? 'uploads/products/' . $p['image'] : 'images/' . $p['image'];
$stock = (int) $p['stock'];
page_start($p['product_name']);
?>
<p><a href="index.html">&larr; Back to the shop</a></p>
<article class="panel-card product-detail">
  <div class="photo"><img src="<?= h($img) ?>" alt="<?= h($p['product_name']) ?>"></div>
  <div>
    <span class="badge-cat"><?= h($p['category_name']) ?></span>
    <h1><?= h($p['product_name']) ?></h1>
    <p class="total"><strong><?= h(rm((float) $p['price'])) ?></strong></p>
    <p><?= nl2br(h($p['description'])) ?></p>
    <ul>
      <li><strong>Stock:</strong> <?= $stock > 0 ? $stock . ' available' : 'Out of stock' ?></li>
      <li><strong>Sold:</strong> <?= (int) $p['sold'] ?> unit(s)</li>
    </ul>
    <?php if (!$p['availability']): ?><p class="notice">Hidden from the shop (only administrators can see this page).</p><?php endif; ?>
    <p id="status" role="status"></p>
    <div class="actions">
      <button class="primary" type="button" <?= $stock < 1 || !$p['availability'] ? 'disabled' : '' ?>
        data-add='<?= h(json_encode(['id' => (int) $p['product_id'], 'name' => $p['product_name'], 'price' => (float) $p['price'], 'stock' => $stock])) ?>'>
        <?= $stock > 0 ? 'Add to cart' : 'Out of stock' ?></button>
      <a class="button secondary-outline" href="cart.html">View cart</a>
    </div>
  </div>
</article>
<?php page_end();
