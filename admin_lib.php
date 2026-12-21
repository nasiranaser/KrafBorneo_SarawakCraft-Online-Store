```php
<?php
// admin_lib.php: shared checks for admin product/category changes.
// Used by admin-manage.php (pages) and api/admin.php (JSON). Every rule is from Section 5.
declare(strict_types=1);

function audit(PDO $pdo, string $action, string $details): void
{
    $pdo->prepare('INSERT INTO audit_logs (admin_id, action, details) VALUES (?, ?, ?)')
        ->execute([(int) $_SESSION['user_id'], $action, mb_substr($details, 0, 1000)]);
}

/** Validate product fields. Returns a list of error messages (empty = valid). */
function validate_product(PDO $pdo, array $in, int $productId): array
{
    $errors = [];
    $len = mb_strlen($in['product_name']);
    if ($len < 3 || $len > 100) {
        $errors[] = 'Product name must be 3 to 100 characters.';
    }
    $len = mb_strlen($in['description']);
    if ($len < 20 || $len > 1000) {
        $errors[] = 'Description must be 20 to 1000 characters.';
    }
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $in['price']) || (float) $in['price'] <= 0 || (float) $in['price'] > 99999.99) {
        $errors[] = 'Price must be above RM0 and up to RM99,999.99, with at most 2 decimal places.';
    }
    if (!preg_match('/^\d{1,4}$/', $in['stock'])) {
        $errors[] = 'Stock must be a whole number from 0 to 9,999.';
    }
    $cat = $pdo->prepare('SELECT 1 FROM categories WHERE category_id = ?');
    $cat->execute([(int) $in['category_id']]);
    if (!$cat->fetchColumn()) {
        $errors[] = 'Choose a category.';
    } else {
        // Name must be unique within its category.
        $dup = $pdo->prepare('SELECT 1 FROM products WHERE category_id = ? AND product_name = ? AND product_id <> ?');
        $dup->execute([(int) $in['category_id'], $in['product_name'], $productId]);
        if ($dup->fetchColumn()) {
            $errors[] = 'A product with this name already exists in this category.';
        }
    }
    return $errors;
}

/**
 * Check an uploaded image (JPG/PNG/WebP, max 2 MB, real image content) and save it
 * under a new random name. Returns [filename, null] or [null, error message].
 */
function store_product_image(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return [null, ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'Image must be 2 MB or smaller.' : 'Choose a product image.'];
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        return [null, 'Image must be 2 MB or smaller.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);   // real content, not the file name
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || @getimagesize($file['tmp_name']) === false) {
        return [null, 'Image must be a JPG, PNG or WebP file.'];
    }
    $name = 'up_' . bin2hex(random_bytes(10)) . '.' . $ext;          // renamed by the server
    if (!is_dir(__DIR__ . '/uploads/products')) {
        mkdir(__DIR__ . '/uploads/products', 0755, true);
    }
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/products/' . $name)) {
        return [null, 'Could not save the image. Please try again.'];
    }
    return [$name, null];
}

/**
 * Insert or update a product inside a transaction and write price/stock/availability
 * changes to the audit log. Returns the product id.
 */
function save_product(PDO $pdo, int $productId, array $in, ?string $image): int
{
    $pdo->beginTransaction();
    try {
        if ($productId > 0) {
            $old = $pdo->prepare('SELECT * FROM products WHERE product_id = ? FOR UPDATE');
            $old->execute([$productId]);
            $o = $old->fetch();
            if (!$o) {
                throw new RuntimeException('Product not found.');
            }
            $pdo->prepare('UPDATE products SET product_name = ?, category_id = ?, description = ?, price = ?, stock = ?,
                                  availability = ?, image = COALESCE(?, image) WHERE product_id = ?')
                ->execute([$in['product_name'], (int) $in['category_id'], $in['description'], $in['price'],
                           (int) $in['stock'], (int) $in['availability'], $image, $productId]);
            $changes = [];
            if ((float) $o['price'] !== (float) $in['price']) {
                $changes[] = 'price RM' . $o['price'] . ' -> RM' . number_format((float) $in['price'], 2, '.', '');
            }
            if ((int) $o['stock'] !== (int) $in['stock']) {
                $changes[] = 'stock ' . $o['stock'] . ' -> ' . (int) $in['stock'];
            }
            if ((int) $o['availability'] !== (int) $in['availability']) {
                $changes[] = 'availability ' . ($o['availability'] ? 'on' : 'off') . ' -> ' . ($in['availability'] ? 'on' : 'off');
            }
            if ($o['product_name'] !== $in['product_name'] || $o['description'] !== $in['description'] || $image) {
                $changes[] = 'details updated';
            }
            if ($changes) {
                audit($pdo, 'UPDATE_PRODUCT', $in['product_name'] . " (#$productId): " . implode(', ', $changes));
            }
        } else {
            $pdo->prepare('INSERT INTO products (category_id, product_name, description, price, stock, image, availability)
                           VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([(int) $in['category_id'], $in['product_name'], $in['description'], $in['price'],
                           (int) $in['stock'], $image, (int) $in['availability']]);
            $productId = (int) $pdo->lastInsertId();
            audit($pdo, 'ADD_PRODUCT', $in['product_name'] . " (#$productId): price RM" . $in['price'] . ', stock ' . (int) $in['stock']);
        }
        $pdo->commit();
        return $productId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
```
