<?php
// api/stats.php: live dashboard numbers. Administrators only (checked on the server).
declare(strict_types=1);
require __DIR__ . '/../common.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Administrators only']);
    exit;
}

$validDate = fn(string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && strtotime($d) !== false;
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$cat = (string) ($_GET['category'] ?? '');
$f = '';
$a = [];
if ($validDate($from)) { $f .= ' AND o.order_date >= ?'; $a[] = $from; }
if ($validDate($to)) { $f .= ' AND o.order_date < DATE_ADD(?, INTERVAL 1 DAY)'; $a[] = $to; }
if ($cat !== '') { $f .= ' AND c.category_name = ?'; $a[] = $cat; }

$J = ' FROM order_items oi JOIN orders o ON o.order_id = oi.order_id'
   . ' JOIN products p ON p.product_id = oi.product_id'
   . ' JOIN categories c ON c.category_id = p.category_id WHERE 1 = 1' . $f;
$PAID = " AND o.status IN ('Confirmed','Processing','Completed')";
$run = function (string $sql, array $args) use ($pdo) {
    $s = $pdo->prepare($sql);
    $s->execute($args);
    return $s;
};

try {
    $t = $run('SELECT COALESCE(SUM(oi.subtotal),0) AS sales, COUNT(DISTINCT o.order_id) AS tx' . $J . $PAID, $a)->fetch();
    $overTime = $run("SELECT DATE_FORMAT(o.order_date,'%Y-%m-%d') AS k, SUM(oi.subtotal) AS v" . $J . $PAID . ' GROUP BY k ORDER BY k', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    $byCategory = $run('SELECT c.category_name AS k, SUM(oi.subtotal) AS v' . $J . $PAID . ' GROUP BY c.category_name ORDER BY v DESC', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    $byStatus = $run('SELECT o.status AS k, COUNT(DISTINCT o.order_id) AS v' . $J . ' GROUP BY o.status', $a)->fetchAll(PDO::FETCH_KEY_PAIR);

    $pf = $cat !== '' ? ' AND c.category_name = ?' : '';
    $pa = $cat !== '' ? [$cat] : [];
    $PJ = ' FROM products p JOIN categories c ON c.category_id = p.category_id WHERE 1 = 1' . $pf;
    $low = $run('SELECT p.product_name AS name, p.stock' . $PJ . ' AND p.stock <= 8 ORDER BY p.stock, p.product_name', $pa)->fetchAll();

    echo json_encode([
        'sales' => (float) $t['sales'],
        'transactions' => (int) $t['tx'],
        'members' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn(),
        'products' => (int) $run('SELECT COUNT(*)' . $PJ, $pa)->fetchColumn(),
        'lowStock' => array_map(fn($r) => ['name' => $r['name'], 'stock' => (int) $r['stock']], $low),
        'overTime' => array_map('floatval', $overTime),
        'byCategory' => array_map('floatval', $byCategory),
        'byStatus' => array_map('intval', $byStatus),
    ]);
} catch (Throwable $e) {
    error_log('stats.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}