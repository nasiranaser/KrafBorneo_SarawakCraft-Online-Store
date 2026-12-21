<?php
// admin-manage.php: administrator management pages (one file, several tabs).
//   ?tab=products      add / edit products (price, stock, image, availability), hide, delete
//   ?tab=categories    add / rename categories
//   ?tab=orders        filter orders and change status (valid transitions only)
//   ?tab=members       view and filter members
//   ?tab=transactions  payments with filters and totals
//   ?tab=reports       sales by product (JOIN, SUM, GROUP BY, share %), CSV export
//   ?tab=audit         audit log of admin actions
// Every action checks the admin role on the server and the CSRF token.
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/admin_lib.php';

require_admin_page();
$adminId = (int) $_SESSION['user_id'];
$tabs = ['products' => 'Products', 'categories' => 'Categories', 'orders' => 'Orders', 'members' => 'Members',
         'transactions' => 'Transactions', 'reports' => 'Reports', 'audit' => 'Audit log'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'products';
$errors = [];
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

/** Read a GET text filter safely. */
function g(string $key, int $max = 100): string
{
    return mb_substr(trim((string) ($_GET[$key] ?? '')), 0, $max);
}
function valid_date(string $d): bool
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && strtotime($d) !== false;
}
/** Simple pagination: returns [page, pages, offset]. */
function pager(int $total, int $per): array
{
    $pages = max(1, (int) ceil($total / $per));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    return [$page, $pages, ($page - 1) * $per];
}
function page_links(int $page, int $pages): string
{
    if ($pages <= 1) {
        return '';
    }
    $q = $_GET;
    $out = '<nav class="pager" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        $q['page'] = $i;
        $out .= $i === $page ? '<strong aria-current="page">' . $i . '</strong> '
            : '<a class="button" href="?' . h(http_build_query($q)) . '">' . $i . '</a> ';
    }
    return $out . '</nav>';
}
function done(string $msg, string $tab, string $extra = ''): never
{
    $_SESSION['notice'] = $msg;
    header('Location: admin-manage.php?tab=' . $tab . $extra);
    exit;
}

/** Sales by product for the Reports tab (paid orders only). */
function sales_report(PDO $pdo): array
{
    $from = g('from', 10);
    $to = g('to', 10);
    $cat = (int) ($_GET['category'] ?? 0);
    $where = ["o.status IN ('Confirmed','Processing','Completed')"];
    $args = [];
    if (valid_date($from)) { $where[] = 'o.order_date >= ?'; $args[] = $from; }
    if (valid_date($to)) { $where[] = 'o.order_date < DATE_ADD(?, INTERVAL 1 DAY)'; $args[] = $to; }
    if ($cat) { $where[] = 'p.category_id = ?'; $args[] = $cat; }
    $s = $pdo->prepare('SELECT p.product_name, c.category_name, p.stock, SUM(oi.quantity) AS units, COUNT(DISTINCT o.order_id) AS orders,
                               SUM(oi.subtotal) AS revenue, ROUND(SUM(oi.subtotal) / SUM(oi.quantity), 2) AS avg_price
                          FROM order_items oi JOIN orders o ON o.order_id = oi.order_id
                          JOIN products p ON p.product_id = oi.product_id JOIN categories c ON c.category_id = p.category_id
                         WHERE ' . implode(' AND ', $where) . '
                      GROUP BY p.product_id, p.product_name, c.category_name, p.stock ORDER BY revenue DESC');
    $s->execute($args);
    $rows = $s->fetchAll();
    $grand = array_sum(array_column($rows, 'revenue'));
    return [$from, $to, $cat, $rows, $grand];
}

// CSV export must run before any HTML is printed.
if ($tab === 'reports' && ($_GET['export'] ?? '') === 'csv') {
    [, , , $rows, $grand] = sales_report($pdo);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="krafborneo_sales_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Product', 'Category', 'Units sold', 'Orders', 'Revenue (RM)', 'Average price (RM)', 'Share %', 'Stock left']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['product_name'], $r['category_name'], $r['units'], $r['orders'], $r['revenue'], $r['avg_price'],
            $grand ? round($r['revenue'] / $grand * 100, 1) : 0, $r['stock']]);
    }
    exit;
}

// ======================= POST actions =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save_product') {
            $pid = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $in = [
                'product_name' => trim((string) ($_POST['product_name'] ?? '')),
                'category_id' => (string) ($_POST['category_id'] ?? ''),
                'description' => trim((string) ($_POST['description'] ?? '')),
                'price' => trim((string) ($_POST['price'] ?? '')),
                'stock' => trim((string) ($_POST['stock'] ?? '')),
                'availability' => !empty($_POST['availability']) ? 1 : 0,
            ];
            $errors = validate_product($pdo, $in, $pid);
            $image = null;
            if (!$errors && ($pid === 0 || !empty($_FILES['image']['name']))) {
                [$image, $imgError] = store_product_image($_FILES['image'] ?? []);
                if ($imgError) {
                    $errors[] = $imgError;
                }
            }
            if (!$errors) {
                save_product($pdo, $pid, $in, $image);
                done('Product saved. Price/stock changes were written to the audit log.', 'products');
            }
            $_GET['edit'] = (string) $pid;   // show the form again with the errors
            $tab = 'products';
            $formValues = $in;
        } elseif ($action === 'toggle_product') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $s = $pdo->prepare('SELECT product_name, availability FROM products WHERE product_id = ?');
            $s->execute([$pid]);
            if ($p = $s->fetch()) {
                $pdo->prepare('UPDATE products SET availability = ? WHERE product_id = ?')->execute([$p['availability'] ? 0 : 1, $pid]);
                audit($pdo, 'UPDATE_PRODUCT', $p['product_name'] . " (#$pid): availability " . ($p['availability'] ? 'on -> off' : 'off -> on'));
                done($p['product_name'] . ($p['availability'] ? ' is now hidden from the shop.' : ' is visible again.'), 'products');
            }
        } elseif ($action === 'delete_product') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $used = $pdo->prepare('SELECT 1 FROM order_items WHERE product_id = ? LIMIT 1');
            $used->execute([$pid]);
            if ($used->fetchColumn()) {
                // BR6: keep products that appear in orders, so order history stays complete.
                $errors[] = 'This product appears in past orders, so it cannot be deleted. Hide it instead.';
                $tab = 'products';
            } else {
                $s = $pdo->prepare('SELECT product_name FROM products WHERE product_id = ?');
                $s->execute([$pid]);
                $name = (string) $s->fetchColumn();
                $pdo->prepare('DELETE FROM cart_items WHERE product_id = ?')->execute([$pid]);
                $pdo->prepare('DELETE FROM products WHERE product_id = ?')->execute([$pid]);
                audit($pdo, 'DELETE_PRODUCT', "$name (#$pid)");
                done("$name deleted.", 'products');
            }
        } elseif ($action === 'save_category') {
            $cid = (int) ($_POST['category_id'] ?? 0);
            $name = trim((string) ($_POST['category_name'] ?? ''));
            $desc = trim((string) ($_POST['description'] ?? ''));
            if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
                $errors[] = 'Category name must be 3 to 100 characters.';
            } elseif (mb_strlen($desc) > 500) {
                $errors[] = 'Description can be at most 500 characters.';
            } else {
                $dup = $pdo->prepare('SELECT 1 FROM categories WHERE category_name = ? AND category_id <> ?');
                $dup->execute([$name, $cid]);
                if ($dup->fetchColumn()) {
                    $errors[] = 'A category with this name already exists.';
                } elseif ($cid) {
                    $pdo->prepare('UPDATE categories SET category_name = ?, description = ? WHERE category_id = ?')->execute([$name, $desc ?: null, $cid]);
                    audit($pdo, 'UPDATE_CATEGORY', "Category #$cid renamed/updated: $name");
                    done('Category updated.', 'categories');
                } else {
                    $pdo->prepare('INSERT INTO categories (category_name, description) VALUES (?, ?)')->execute([$name, $desc ?: null]);
                    audit($pdo, 'ADD_CATEGORY', $name);
                    done("Category \"$name\" added.", 'categories');
                }
            }
            $tab = 'categories';
        } elseif ($action === 'order_status') {
            $oid = (int) ($_POST['order_id'] ?? 0);
            $to = (string) ($_POST['status'] ?? '');
            change_order_status($pdo, $oid, $to, $adminId, 'admin');
            done("Order #$oid is now $to. The member was emailed and the change was logged.", 'orders', '&' . http_build_query(array_intersect_key($_POST, ['f_status' => 1])));
        }
    } catch (OrderRuleError $e) {
        $errors[] = $e->getMessage();
        $tab = 'orders';
    }
}

page_start('Manage store');
?>
<h1>Manage store</h1>
<nav class="tabs" aria-label="Management sections">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="button<?= $k === $tab ? ' primary' : ' secondary-outline' ?>" href="admin-manage.php?tab=<?= $k ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
  <?php endforeach; ?>
  <a class="button secondary-outline" href="admin.php">Dashboard</a>
</nav>
<?php if ($notice): ?><p class="notice" role="status"><strong><?= h($notice) ?></strong></p><?php endif; ?>
<?php show_errors($errors); ?>
<?php

// ======================= PRODUCTS =======================
if ($tab === 'products'):
    $cats = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
    if (isset($_GET['edit'])):
        $pid = (int) $_GET['edit'];
        $p = ['product_id' => 0, 'product_name' => '', 'category_id' => '', 'description' => '', 'price' => '', 'stock' => '0', 'availability' => 1, 'image' => ''];
        if ($pid) {
            $s = $pdo->prepare('SELECT * FROM products WHERE product_id = ?');
            $s->execute([$pid]);
            $p = $s->fetch() ?: $p;
        }
        if (isset($formValues)) {
            $p = array_merge($p, $formValues);
        }
        ?>
        <section class="panel-card">
          <h2><?= $pid ? 'Edit ' . h($p['product_name']) : 'Add product' ?></h2>
          <form method="post" action="admin-manage.php?tab=products" enctype="multipart/form-data" class="form-stack" data-validate novalidate>
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_product">
            <input type="hidden" name="product_id" value="<?= $pid ?>">
            <label>Product name <input name="product_name" required minlength="3" maxlength="100" value="<?= h($p['product_name']) ?>"></label>
            <label>Category
              <select name="category_id" required>
                <?php foreach ($cats as $c): ?>
                  <option value="<?= (int) $c['category_id'] ?>"<?= (string) $c['category_id'] === (string) $p['category_id'] ? ' selected' : '' ?>><?= h($c['category_name']) ?></option>
                <?php endforeach; ?>
              </select></label>
            <label>Description (20–1000 characters) <textarea name="description" rows="4" required minlength="20" maxlength="1000"><?= h($p['description']) ?></textarea></label>
            <div class="two-col">
              <label>Price (RM) <input name="price" required inputmode="decimal" placeholder="189.90" value="<?= h((string) $p['price']) ?>"></label>
              <label>Stock <input name="stock" type="number" min="0" max="9999" step="1" required value="<?= h((string) $p['stock']) ?>"></label>
            </div>
            <label>Image (JPG, PNG or WebP, max 2 MB<?= $pid ? '; leave empty to keep the current image' : '' ?>)
              <input name="image" type="file" accept="image/jpeg,image/png,image/webp"<?= $pid ? '' : ' required' ?>></label>
            <label class="check"><input type="checkbox" name="availability" value="1"<?= $p['availability'] ? ' checked' : '' ?>> Available in the shop</label>
            <div class="actions"><button class="primary">Save product</button><a class="button secondary-outline" href="admin-manage.php?tab=products">Cancel</a></div>
          </form>
        </section>
        <script src="validate.js"></script>
    <?php else:
        $q = g('q');
        $cat = (int) ($_GET['category'] ?? 0);
        $vis = g('visibility', 10);
        $where = ['1 = 1'];
        $args = [];
        if ($q !== '') { $where[] = 'p.product_name LIKE ?'; $args[] = '%' . addcslashes($q, '%_\\') . '%'; }
        if ($cat) { $where[] = 'p.category_id = ?'; $args[] = $cat; }
        if ($vis === 'shown') { $where[] = 'p.availability = 1'; }
        if ($vis === 'hidden') { $where[] = 'p.availability = 0'; }
        if ($vis === 'low') { $where[] = 'p.stock <= 8'; }
        $w = implode(' AND ', $where);
        $c = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $w");
        $c->execute($args);
        [$page, $pages, $off] = pager((int) $c->fetchColumn(), 10);
        $s = $pdo->prepare("SELECT p.*, c.category_name,
                   (SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi JOIN orders o ON o.order_id = oi.order_id
                     WHERE oi.product_id = p.product_id AND o.status IN ('Confirmed','Processing','Completed')) AS sold
              FROM products p JOIN categories c ON c.category_id = p.category_id
             WHERE $w ORDER BY c.category_name, p.product_name LIMIT 10 OFFSET $off");
        $s->execute($args);
        ?>
        <form method="get" class="filters">
          <input type="hidden" name="tab" value="products">
          <label>Search <input name="q" value="<?= h($q) ?>" placeholder="Product name"></label>
          <label>Category <select name="category"><option value="">All</option>
            <?php foreach ($cats as $ct): ?><option value="<?= (int) $ct['category_id'] ?>"<?= $cat === (int) $ct['category_id'] ? ' selected' : '' ?>><?= h($ct['category_name']) ?></option><?php endforeach; ?></select></label>
          <label>Show <select name="visibility"><option value="">All</option>
            <?php foreach (['shown' => 'Available', 'hidden' => 'Hidden', 'low' => 'Low stock (8 or fewer)'] as $k => $l): ?><option value="<?= $k ?>"<?= $vis === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
          <button class="primary">Filter</button>
          <a class="button" href="admin-manage.php?tab=products&amp;edit=0">+ Add product</a>
        </form>
        <div class="table-wrap"><table class="data">
          <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Sold</th><th>Shop</th><th>Actions</th></tr></thead>
          <tbody>
          <?php foreach ($s as $p): ?>
            <tr>
              <td><?= h($p['product_name']) ?></td><td><?= h($p['category_name']) ?></td><td><?= h(rm((float) $p['price'])) ?></td>
              <td><?= (int) $p['stock'] ?></td><td><?= (int) $p['sold'] ?></td><td><?= $p['availability'] ? 'Available' : 'Hidden' ?></td>
              <td class="row-actions">
                <a class="button" href="admin-manage.php?tab=products&amp;edit=<?= (int) $p['product_id'] ?>">Edit</a>
                <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_product"><input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                  <button class="secondary-outline"><?= $p['availability'] ? 'Hide' : 'Show' ?></button></form>
                <form method="post" onsubmit="return confirm('Delete this product?');"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                  <button class="secondary-outline">Delete</button></form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <?= page_links($page, $pages) ?>
    <?php endif;

// ======================= CATEGORIES =======================
elseif ($tab === 'categories'):
    $rows = $pdo->query('SELECT c.category_id, c.category_name, c.description, COUNT(p.product_id) AS products,
                                COALESCE(SUM(p.stock), 0) AS units, COALESCE(SUM(p.price * p.stock), 0) AS stock_value
                           FROM categories c LEFT JOIN products p ON p.category_id = c.category_id
                       GROUP BY c.category_id, c.category_name, c.description ORDER BY c.category_name')->fetchAll();
    ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Category (click to rename)</th><th>Products</th><th>Units in stock</th><th>Stock value</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): ?>
        <tr><td><details><summary><?= h($c['category_name']) ?></summary>
              <form method="post" class="form-stack"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="save_category"><input type="hidden" name="category_id" value="<?= (int) $c['category_id'] ?>">
                <input name="category_name" aria-label="Category name" required minlength="3" maxlength="100" value="<?= h($c['category_name']) ?>">
                <input name="description" aria-label="Description" maxlength="500" value="<?= h((string) $c['description']) ?>">
                <button class="primary">Save</button></form></details></td>
          <td><?= (int) $c['products'] ?></td><td><?= (int) $c['units'] ?></td><td><?= h(rm((float) $c['stock_value'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <section class="panel-card"><h2>Add category</h2>
      <form method="post" class="form-stack"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="save_category"><input type="hidden" name="category_id" value="0">
        <label>Name <input name="category_name" required minlength="3" maxlength="100"></label>
        <label>Description <input name="description" maxlength="500"></label>
        <button class="primary">Add category</button></form></section>
<?php

// ======================= ORDERS =======================
elseif ($tab === 'orders'):
    $st = g('f_status', 20);
    $q = g('q');
    $from = g('from', 10);
    $to = g('to', 10);
    $where = ['1 = 1'];
    $args = [];
    if (isset(ORDER_TRANSITIONS[$st])) { $where[] = 'o.status = ?'; $args[] = $st; }
    if ($q !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR o.order_id = ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($args, $like, $like, (int) $q); }
    if (valid_date($from)) { $where[] = 'o.order_date >= ?'; $args[] = $from; }
    if (valid_date($to)) { $where[] = 'o.order_date < DATE_ADD(?, INTERVAL 1 DAY)'; $args[] = $to; }
    $w = implode(' AND ', $where);
    $c = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(o.total_amount),0) FROM orders o JOIN users u ON u.user_id = o.user_id WHERE $w");
    $c->execute($args);
    [$count, $value] = $c->fetch(PDO::FETCH_NUM);
    [$page, $pages, $off] = pager((int) $count, 15);
    $s = $pdo->prepare("SELECT o.order_id, o.order_date, o.total_amount, o.status, o.city, o.state, u.full_name, u.email,
                               (SELECT SUM(quantity) FROM order_items WHERE order_id = o.order_id) AS units
                          FROM orders o JOIN users u ON u.user_id = o.user_id
                         WHERE $w ORDER BY o.order_date DESC LIMIT 15 OFFSET $off");
    $s->execute($args);
    ?>
    <form method="get" class="filters">
      <input type="hidden" name="tab" value="orders">
      <label>Search <input name="q" value="<?= h($q) ?>" placeholder="Member, email or order no."></label>
      <label>Status <select name="f_status"><option value="">All</option><?php foreach (array_keys(ORDER_TRANSITIONS) as $x): ?><option<?= $x === $st ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></select></label>
      <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
      <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
      <button class="primary">Filter</button>
    </form>
    <p class="muted-text"><?= (int) $count ?> order(s), total value <?= h(rm((float) $value)) ?></p>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Order</th><th>Date</th><th>Member</th><th>Units</th><th>Total</th><th>Status</th><th>Change status</th></tr></thead>
      <tbody>
      <?php foreach ($s as $o): $next = ORDER_TRANSITIONS[$o['status']]; ?>
        <tr><td><a href="checkout.php?receipt=<?= (int) $o['order_id'] ?>">#<?= (int) $o['order_id'] ?></a></td><td><?= h($o['order_date']) ?></td>
          <td><?= h($o['full_name']) ?><br><small><?= h($o['email']) ?></small></td><td><?= (int) $o['units'] ?></td>
          <td><?= h(rm((float) $o['total_amount'])) ?></td><td><span class="badge-cat"><?= h($o['status']) ?></span></td>
          <td><?php if ($next): ?>
            <form method="post" class="row-actions"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="order_status">
              <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>"><input type="hidden" name="f_status" value="<?= h($st) ?>">
              <select name="status" aria-label="New status for order <?= (int) $o['order_id'] ?>"><?php foreach ($next as $n): ?><option><?= h($n) ?></option><?php endforeach; ?></select>
              <button class="primary">Update</button></form>
            <?php else: ?>Final<?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= page_links($page, $pages) ?>
<?php

// ======================= MEMBERS =======================
elseif ($tab === 'members'):
    $q = g('q');
    $state = g('state', 50);
    $sort = g('sort', 10);
    $orderBy = ['spent' => 'spent DESC', 'orders' => 'orders DESC', 'name' => 'u.full_name'][$sort] ?? 'u.created_at DESC';
    $where = ["u.role = 'member'"];
    $args = [];
    if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.city LIKE ?)'; array_push($args, $like, $like, $like, $like); }
    if (in_array($state, $STATES, true)) { $where[] = 'u.state = ?'; $args[] = $state; }
    $w = implode(' AND ', $where);
    $c = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $w");
    $c->execute($args);
    [$page, $pages, $off] = pager((int) $c->fetchColumn(), 15);
    $s = $pdo->prepare("SELECT u.user_id, u.full_name, u.email, u.phone, u.city, u.state, u.created_at,
                               COUNT(o.order_id) AS orders,
                               COALESCE(SUM(CASE WHEN o.status IN ('Confirmed','Processing','Completed') THEN o.total_amount END), 0) AS spent
                          FROM users u LEFT JOIN orders o ON o.user_id = u.user_id
                         WHERE $w GROUP BY u.user_id, u.full_name, u.email, u.phone, u.city, u.state, u.created_at
                      ORDER BY $orderBy LIMIT 15 OFFSET $off");
    $s->execute($args);
    ?>
    <form method="get" class="filters">
      <input type="hidden" name="tab" value="members">
      <label>Search <input name="q" value="<?= h($q) ?>" placeholder="Name, email, phone or city"></label>
      <label>State <select name="state"><option value="">All</option><?php foreach ($STATES as $x): ?><option<?= $x === $state ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></select></label>
      <label>Sort <select name="sort"><?php foreach (['' => 'Newest', 'name' => 'Name', 'spent' => 'Most spent', 'orders' => 'Most orders'] as $k => $l): ?><option value="<?= $k ?>"<?= $sort === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <button class="primary">Filter</button>
    </form>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Member</th><th>Contact</th><th>Location</th><th>Orders</th><th>Spent</th><th>Joined</th></tr></thead>
      <tbody>
      <?php foreach ($s as $m): ?>
        <tr><td><?= h($m['full_name']) ?></td><td><?= h($m['email']) ?><br><small><?= h($m['phone']) ?></small></td>
          <td><?= h($m['city'] . ', ' . $m['state']) ?></td><td><?= (int) $m['orders'] ?></td><td><?= h(rm((float) $m['spent'])) ?></td><td><?= h(substr($m['created_at'], 0, 10)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= page_links($page, $pages) ?>
<?php

// ======================= TRANSACTIONS =======================
elseif ($tab === 'transactions'):
    $method = g('method', 30);
    $pst = g('pstatus', 12);
    $from = g('from', 10);
    $to = g('to', 10);
    $where = ['1 = 1'];
    $args = [];
    if ($method !== '') { $where[] = 'p.payment_method = ?'; $args[] = $method; }
    if (in_array($pst, ['Pending', 'Successful', 'Failed', 'Refunded'], true)) { $where[] = 'p.payment_status = ?'; $args[] = $pst; }
    if (valid_date($from)) { $where[] = 'p.payment_date >= ?'; $args[] = $from; }
    if (valid_date($to)) { $where[] = 'p.payment_date < DATE_ADD(?, INTERVAL 1 DAY)'; $args[] = $to; }
    $w = implode(' AND ', $where);
    $base = "FROM payments p JOIN orders o ON o.order_id = p.order_id JOIN users u ON u.user_id = o.user_id WHERE $w";
    $t = $pdo->prepare("SELECT COUNT(*) AS n,
                               COALESCE(SUM(CASE WHEN p.payment_status = 'Successful' THEN p.amount END), 0) AS collected,
                               COALESCE(SUM(CASE WHEN p.payment_status = 'Refunded' THEN p.amount END), 0) AS refunded,
                               COALESCE(SUM(p.payment_status = 'Failed'), 0) AS failed $base");
    $t->execute($args);
    $tot = $t->fetch();
    [$page, $pages, $off] = pager((int) $tot['n'], 20);
    $s = $pdo->prepare("SELECT p.payment_date, p.transaction_reference, p.payment_method, p.payment_status, p.amount, o.order_id, u.full_name $base
                        ORDER BY p.payment_date DESC LIMIT 20 OFFSET $off");
    $s->execute($args);
    $methods = $pdo->query('SELECT DISTINCT payment_method FROM payments ORDER BY payment_method')->fetchAll(PDO::FETCH_COLUMN);
    ?>
    <form method="get" class="filters">
      <input type="hidden" name="tab" value="transactions">
      <label>Method <select name="method"><option value="">All</option><?php foreach ($methods as $x): ?><option<?= $x === $method ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></select></label>
      <label>Status <select name="pstatus"><option value="">All</option><?php foreach (['Successful', 'Failed', 'Refunded'] as $x): ?><option<?= $x === $pst ? ' selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></label>
      <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
      <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
      <button class="primary">Filter</button>
    </form>
    <div class="stats">
      <div>Payments<strong><?= (int) $tot['n'] ?></strong></div>
      <div>Collected<strong><?= h(rm((float) $tot['collected'])) ?></strong></div>
      <div>Refunded<strong><?= h(rm((float) $tot['refunded'])) ?></strong></div>
      <div>Failed<strong><?= (int) $tot['failed'] ?></strong></div>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Date</th><th>Reference</th><th>Order</th><th>Member</th><th>Method</th><th>Status</th><th>Amount</th></tr></thead>
      <tbody>
      <?php foreach ($s as $r): ?>
        <tr><td><?= h($r['payment_date']) ?></td><td><code><?= h((string) $r['transaction_reference']) ?></code></td><td>#<?= (int) $r['order_id'] ?></td>
          <td><?= h($r['full_name']) ?></td><td><?= h($r['payment_method']) ?></td><td><?= h($r['payment_status']) ?></td><td><?= h(rm((float) $r['amount'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= page_links($page, $pages) ?>
<?php

// ======================= REPORTS =======================
elseif ($tab === 'reports'):
    [$from, $to, $cat, $rows, $grand] = sales_report($pdo);
    $cats = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
    ?>
    <form method="get" class="filters">
      <input type="hidden" name="tab" value="reports">
      <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
      <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
      <label>Category <select name="category"><option value="">All</option><?php foreach ($cats as $ct): ?><option value="<?= (int) $ct['category_id'] ?>"<?= $cat === (int) $ct['category_id'] ? ' selected' : '' ?>><?= h($ct['category_name']) ?></option><?php endforeach; ?></select></label>
      <button class="primary">Apply</button>
      <a class="button" href="?<?= h(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>">Export CSV</a>
    </form>
    <p class="muted-text">Sales by product, paid orders only. Total revenue: <strong><?= h(rm((float) $grand)) ?></strong></p>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Product</th><th>Category</th><th>Units</th><th>Orders</th><th>Revenue</th><th>Avg price</th><th>Share</th><th>Stock left</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= h($r['product_name']) ?></td><td><?= h($r['category_name']) ?></td><td><?= (int) $r['units'] ?></td><td><?= (int) $r['orders'] ?></td>
          <td><?= h(rm((float) $r['revenue'])) ?></td><td><?= h(rm((float) $r['avg_price'])) ?></td>
          <td><?= $grand ? number_format($r['revenue'] / $grand * 100, 1) : '0.0' ?>%</td><td><?= (int) $r['stock'] ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="8">No sales in this period.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
<?php

// ======================= AUDIT LOG =======================
else:
    $act = g('act', 50);
    $where = $act !== '' ? 'WHERE a.action = ?' : '';
    $args = $act !== '' ? [$act] : [];
    $c = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a $where");
    $c->execute($args);
    [$page, $pages, $off] = pager((int) $c->fetchColumn(), 20);
    $s = $pdo->prepare("SELECT a.created_at, a.action, a.details, u.full_name FROM audit_logs a JOIN users u ON u.user_id = a.admin_id
                        $where ORDER BY a.created_at DESC, a.log_id DESC LIMIT 20 OFFSET $off");
    $s->execute($args);
    $acts = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    ?>
    <form method="get" class="filters">
      <input type="hidden" name="tab" value="audit">
      <label>Action <select name="act"><option value="">All</option><?php foreach ($acts as $x): ?><option<?= $x === $act ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></select></label>
      <button class="primary">Filter</button>
    </form>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th></tr></thead>
      <tbody>
      <?php foreach ($s as $r): ?>
        <tr><td><?= h($r['created_at']) ?></td><td><?= h($r['full_name']) ?></td><td><code><?= h($r['action']) ?></code></td><td><?= h($r['details']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= page_links($page, $pages) ?>
<?php endif;
page_end();
