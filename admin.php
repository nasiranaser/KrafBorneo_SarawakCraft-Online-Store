<?php
// admin.php: administrator dashboard. Access is enforced on the server.
declare(strict_types=1);
require __DIR__ . '/common.php';

require_admin_page();   // role checked on the server (see common.php)
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin dashboard | KRAFBORNEO</title>
<link rel="stylesheet" href="style.css">
</head>
<body data-page="admin">
<div id="site-header"></div>
<main id="main">
  <h1>Dashboard</h1>
  <p><a class="button" href="admin-manage.php">Manage products, orders, members &amp; reports</a></p>
  <p id="status" role="status"></p>
  <div class="filters" id="filters">
    <label>From <input id="from" type="date"></label>
    <label>To <input id="to" type="date"></label>
    <select id="category" aria-label="Category"><option value="">All categories</option>
<?php foreach ($pdo->query('SELECT category_name FROM categories ORDER BY category_name') as $c): ?><option><?= h($c['category_name']) ?></option><?php endforeach; ?></select>
    <select id="order-status" aria-label="Order status"><option value="">Paid orders</option>
<?php foreach (array_keys(ORDER_TRANSITIONS) as $st): ?><option><?= h($st) ?></option><?php endforeach; ?></select>
  </div>
  <div class="stats" id="stats"></div>
  <div class="panels">
    <section><h2>Sales over time</h2><canvas id="overTime"></canvas></section>
    <section><h2>Sales by category</h2><canvas id="byCategory"></canvas></section>
    <section><h2>Orders by status</h2><canvas id="byStatus"></canvas></section>
    <section><h2>Low-stock products</h2><ul id="low"></ul></section>
  </div>
</main>
<div id="site-footer"></div>
<script src="assets/chart.umd.min.js"></script>
<script src="app.js"></script>
</body>
</html>
