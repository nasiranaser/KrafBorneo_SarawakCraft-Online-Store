<?php
// api/admin.php: admin management actions for members, catalog, and orders.
declare(strict_types=1);
require __DIR__ . '/../common.php';
require __DIR__ . '/../admin_lib.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Administrators only']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string) ($_GET['member_q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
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
            if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
                http_response_code(422);
                echo json_encode(['error' => 'Category name must be 3 to 100 characters.']);
                exit;
            }
            $pdo->prepare('INSERT INTO categories (category_name) VALUES (?)')->execute([$name]);
            audit($pdo, 'ADD_CATEGORY', $name);
            echo json_encode(['ok' => true, 'message' => 'Category saved']);
            exit;
        }

        if ($action === 'save_product') {
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $in = [
                'product_name' => trim((string) ($_POST['product_name'] ?? '')),
                'category_id' => (string) ($_POST['category_id'] ?? ''),
                'description' => trim((string) ($_POST['description'] ?? '')),
                'price' => trim((string) ($_POST['price'] ?? '')),
                'stock' => trim((string) ($_POST['stock'] ?? '')),
                'availability' => !empty($_POST['availability']) ? 1 : 0,
            ];
            $errors = validate_product($pdo, $in, $productId);
            $image = null;
            if (!$errors && ($productId === 0 || !empty($_FILES['image']['name']))) {
                [$image, $imgError] = store_product_image($_FILES['image'] ?? []);
                if ($imgError) {
                    $errors[] = $imgError;
                }
            }
            if ($errors) {
                http_response_code(422);
                echo json_encode(['error' => implode(' ', $errors)]);
                exit;
            }
            save_product($pdo, $productId, $in, $image);
            echo json_encode(['ok' => true, 'message' => 'Product saved']);
            exit;
        }

        if ($action === 'update_order_status') {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $status = trim((string) ($_POST['status'] ?? ''));
            try {
                // Only valid transitions; stock returned on cancel; audit log; member email (rules.php).
                change_order_status($pdo, $orderId, $status, (int) $_SESSION['user_id'], 'admin');
            } catch (OrderRuleError $e) {
                http_response_code(422);
                echo json_encode(['error' => $e->getMessage()]);
                exit;
            }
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
