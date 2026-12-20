<?php
// admin.php: administrator dashboard. Access is enforced on the server.
declare(strict_types=1);
require __DIR__ . '/common.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    page_start('Not allowed');
    echo '<h1>Not allowed</h1><p>This page is for administrators only.</p>';
    page_end();
    exit;
}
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
  <p id="status" role="status"></p>
  <div class="filters" id="filters">
    <label>From <input id="from" type="date"></label>
    <label>To <input id="to" type="date"></label>
    <select id="category" aria-label="Category"><option value="">All categories</option><option>Pua Kumbu</option><option>Beadwork</option><option>Wood Carvings</option><option>Pottery</option></select>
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
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script src="app.js"></script>
</body>
</html>
