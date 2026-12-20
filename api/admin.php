<?php
// api/admin.php: admin management actions for members, catalog, and orders.
declare(strict_types=1);
require __DIR__ . '/../common.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Administrators only']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string) ($_GET['member_q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $mStmt = $pdo->prepare(
            "SELECT user_id, full_name, email, phone, city, state, role
             FROM users
             WHERE role = 'member' AND (full_name LIKE ? OR email LIKE ? OR city LIKE ?)
             ORDER BY user_id DESC"
        );
        $mStmt->execute([$like, $like, $like]);
    } else {
        $mStmt = $pdo->query(
            "SELECT user_id, full_name, email, phone, city, state, role
             FROM users WHERE role = 'member' ORDER BY user_id DESC"
        );
    }

    $categories = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
    $products = $pdo->query(
        'SELECT p.product_id, p.product_name, p.category_id, c.category_name, p.price, p.stock, p.availability
         FROM products p LEFT JOIN categories c ON c.category_id = p.category_id
         ORDER BY p.product_id DESC'
    )->fetchAll();
    $orders = $pdo->query(
        'SELECT o.order_id, o.user_id, u.full_name, o.total_amount, o.status, o.order_date
         FROM orders o LEFT JOIN users u ON u.user_id = o.user_id
         ORDER BY o.order_date DESC, o.order_id DESC LIMIT 50'
    )->fetchAll();

    echo json_encode([
        'members' => $mStmt->fetchAll(),
        'categories' => $categories,
        'products' => $products,
        'orders' => $orders,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'add_category') {
            $name = trim((string) ($_POST['category_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 80) {
                http_response_code(422);
                echo json_encode(['error' => 'Invalid category name']);
                exit;
            }
            $pdo->prepare('INSERT INTO categories (category_name) VALUES (?)')->execute([$name]);
            echo json_encode(['ok' => true, 'message' => 'Category saved']);
            exit;
        }

        if ($action === 'save_product') {
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $name = trim((string) ($_POST['product_name'] ?? ''));
            $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
            $avail = !empty($_POST['availability']) ? 1 : 0;

            if ($name === '' || $categoryId < 1 || $price === false || $price < 0 || $stock === false || $stock < 0) {
                http_response_code(422);
                echo json_encode(['error' => 'Check product name, category, price, and stock']);
                exit;
            }

            if ($productId > 0) {
                $pdo->prepare(
                    'UPDATE products SET product_name = ?, category_id = ?, price = ?, stock = ?, availability = ?
                     WHERE product_id = ?'
                )->execute([$name, $categoryId, $price, $stock, $avail, $productId]);
            } else {
                $pdo->prepare(
                    'INSERT INTO products (product_name, category_id, price, stock, availability)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$name, $categoryId, $price, $stock, $avail]);
            }
            echo json_encode(['ok' => true, 'message' => 'Product saved']);
            exit;
        }

        if ($action === 'update_order_status') {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $status = trim((string) ($_POST['status'] ?? ''));
            $allowed = ['Pending Payment', 'Confirmed', 'Processing', 'Completed', 'Cancelled'];
            if ($orderId < 1 || !in_array($status, $allowed, true)) {
                http_response_code(422);
                echo json_encode(['error' => 'Invalid order or status']);
                exit;
            }
            $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?')->execute([$status, $orderId]);
            echo json_encode(['ok' => true, 'message' => 'Order status updated']);
            exit;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Unknown action']);
    } catch (Throwable $e) {
        error_log('api/admin.php: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Could not save changes']);
    }
}
