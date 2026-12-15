<?php
// api/products.php: search, filter, sort and paginate available products (JSON).
declare(strict_types=1);
require __DIR__ . '/../common.php';
header('Content-Type: application/json; charset=utf-8');

$per = 8;
$page = max(1, (int) ($_GET['page'] ?? 1));
$where = ['p.availability = 1'];
$args = [];

$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
if ($q !== '') {
    $where[] = '(p.product_name LIKE ? OR p.description LIKE ?)';
    $like = '%' . addcslashes($q, '%_\') . '%';
    array_push($args, $like, $like);
}
$category = (string) ($_GET['category'] ?? '');
if ($category !== '') {
    $where[] = 'c.category_name = ?';
    $args[] = $category;
}
if (preg_match('/^(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$/', (string) ($_GET['price'] ?? ''), $m)) {
    $where[] = 'p.price BETWEEN ? AND ?';
    array_push($args, $m[1], $m[2]);
}
$dir = ($_GET['sort'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$from = ' FROM products p JOIN categories c ON c.category_id = p.category_id WHERE ' . implode(' AND ', $where);

try {
    $c = $pdo->prepare('SELECT COUNT(*)' . $from);
    $c->execute($args);
    $pages = max(1, (int) ceil(((int) $c->fetchColumn()) / $per));
    $page = min($page, $pages);

    $s = $pdo->prepare(
        'SELECT p.product_id AS id, p.product_name AS name, p.description, c.category_name AS category, p.price, p.stock, p.image'
        . $from . " ORDER BY p.price $dir, p.product_id LIMIT $per OFFSET " . (($page - 1) * $per)
    );
    $s->execute($args);
    $items = array_map(fn($r) => [
        'id' => (int) $r['id'],
        'name' => $r['name'],
        'description' => $r['description'],
        'category' => $r['category'],
        'price' => (float) $r['price'],
        'stock' => (int) $r['stock'],
        'image' => $r['image'],
    ], $s->fetchAll());
    echo json_encode(['items' => $items, 'pages' => $pages]);
} catch (Throwable $e) {
    error_log('products.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
