<?php
// api/session.php: tells the browser who is logged in, and provides a CSRF token.
declare(strict_types=1);
require __DIR__ . '/../common.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$out = ['logged_in' => false, 'csrf' => csrf_token()];
if (!empty($_SESSION['user_id'])) {
    $s = $pdo->prepare('SELECT full_name, email, phone, delivery_address, postcode, city, state, role FROM users WHERE user_id = ?');
    $s->execute([$_SESSION['user_id']]);
    if ($u = $s->fetch()) {
        $out = array_merge($out, ['logged_in' => true, 'user' => $u]);
    }
}
echo json_encode($out);
