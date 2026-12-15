<?php
// api/stats.php: live dashboard analytics + admin management data & updates.
declare(strict_types=1);
require __DIR__ . '/../common.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Administrators only']);
    exit;
}

// Handle POST admin updates (price/stock or order status) with audit_logs
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $adminId = (int) $_SESSION['user_id'];

    try {
        if ($action === 'update_product') {
            $pid = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
            if (!$pid || $price === false || $price <= 0 || $price > 99999.99 || $stock === false || $stock < 0 || $stock > 9999) {
                http_response_code(422);
                echo json_encode(['error' => 'Invalid price or stock value.']);
                exit;
            }
            $pdo->beginTransaction();
            $old = $pdo->prepare('SELECT product_name, price, stock FROM products WHERE product_id = ? FOR UPDATE');
            $old->execute([$pid]);
            $p = $old->fetch();
            if (!$p) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['error' => 'Product not found.']);
                exit;
            }
            $pdo->prepare('UPDATE products SET price = ?, stock = ? WHERE product_id = ?')
                ->execute([round($price, 2), $stock, $pid]);
            $pdo->prepare('INSERT INTO audit_logs (admin_id, action, details) VALUES (?, ?, ?)')
                ->execute([
                    $adminId,
                    'UPDATE_PRODUCT',
                    sprintf('%s (#%d): price RM%s -> RM%.2f, stock %d -> %d', $p['product_name'], $pid, $p['price'], $price, $p['stock'], $stock),
                ]);
            $pdo->commit();
            echo json_encode(['message' => 'Product updated and logged.']);
            exit;
        }

        if ($action === 'update_order') {
            $oid = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
            $newStatus = (string) ($_POST['status'] ?? '');
            $transitions = [
                'Pending Payment' => ['Confirmed', 'Cancelled', 'Failed'],
                'Confirmed' => ['Processing', 'Cancelled'],
                'Processing' => ['Completed', 'Cancelled'],
                'Completed' => [],
                'Cancelled' => [],
                'Failed' => [],
            ];
            if (!$oid || !isset($transitions[$newStatus])) {
                http_response_code(422);
                echo json_encode(['error' => 'Invalid order or status.']);
                exit;
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = ? FOR UPDATE');
            $stmt->execute([$oid]);
            $cur = $stmt->fetchColumn();
            if (!$cur) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['error' => 'Order not found.']);
                exit;
            }
            if (!in_array($newStatus, $transitions[$cur], true)) {
                $pdo->rollBack();
                http_response_code(422);
                echo json_encode(['error' => "Invalid transition from $cur to $newStatus."]);
                exit;
            }
            $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?')->execute([$newStatus, $oid]);
            $pdo->prepare('INSERT INTO audit_logs (admin_id, action, details) VALUES (?, ?, ?)')
                ->execute([$adminId, 'UPDATE_ORDER_STATUS', "Order #$oid: $cur -> $newStatus"]);
            $pdo->commit();
            echo json_encode(['message' => "Order #$oid updated to $newStatus."]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Unknown action']);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('stats POST: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Server error']);
        exit;
    }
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
    $overTime = $run("SELECT DATE_FORMAT(o.order_date,'%Y-%m') AS k, SUM(oi.subtotal) AS v" . $J . $PAID . ' GROUP BY k ORDER BY k', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    $byCategory = $run('SELECT c.category_name AS k, SUM(oi.subtotal) AS v' . $J . $PAID . ' GROUP BY c.category_name ORDER BY v DESC', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    $byStatus = $run('SELECT o.status AS k, COUNT(DISTINCT o.order_id) AS v' . $J . ' GROUP BY o.status', $a)->fetchAll(PDO::FETCH_KEY_PAIR);

    $pf = $cat !== '' ? ' AND c.category_name = ?' : '';
    $pa = $cat !== '' ? [$cat] : [];
    $PJ = ' FROM products p JOIN categories c ON c.category_id = p.category_id WHERE 1 = 1' . $pf;
    $low = $run('SELECT p.product_name AS name, p.stock' . $PJ . ' AND p.stock <= 8 ORDER BY p.stock, p.product_name', $pa)->fetchAll();

    $ordersList = $pdo->query(
        'SELECT o.order_id, u.full_name, o.total_amount, o.status, o.order_date
         FROM orders o JOIN users u ON u.user_id = o.user_id
         ORDER BY o.order_date DESC LIMIT 20'
    )->fetchAll();

    $productsList = $pdo->query(
        'SELECT p.product_id, p.product_name, c.category_name, p.price, p.stock
         FROM products p JOIN categories c ON c.category_id = p.category_id
         ORDER BY c.category_id, p.product_id'
    )->fetchAll();

    $auditList = $pdo->query(
        'SELECT a.action, a.details, a.created_at, u.full_name
         FROM audit_logs a JOIN users u ON u.user_id = a.admin_id
         ORDER BY a.created_at DESC LIMIT 15'
    )->fetchAll();

    echo json_encode([
        'sales' => (float) $t['sales'],
        'transactions' => (int) $t['tx'],
        'members' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn(),
        'products' => (int) $run('SELECT COUNT(*)' . $PJ, $pa)->fetchColumn(),
        'lowStock' => array_map(fn($r) => ['name' => $r['name'], 'stock' => (int) $r['stock']], $low),
        'overTime' => array_map('floatval', $overTime),
        'byCategory' => array_map('floatval', $byCategory),
        'byStatus' => array_map('intval', $byStatus),
        'ordersList' => $ordersList,
        'productsList' => $productsList,
        'auditList' => $auditList,
    ]);
} catch (Throwable $e) {
    error_log('stats.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
