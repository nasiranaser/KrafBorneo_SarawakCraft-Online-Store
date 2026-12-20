<?php
// api/inquiry.php: saves a footer inquiry. CSRF-protected and validated on the server.
declare(strict_types=1);
require __DIR__ . '/../common.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST only']);
    exit;
}
csrf_check();

$name = trim((string) ($_POST['name'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$msg = trim((string) ($_POST['message'] ?? ''));
$err = null;
if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
    $err = 'Name must be 2 to 100 characters.';
} elseif (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $err = 'Enter a valid email address.';
} elseif (mb_strlen($msg) < 10 || mb_strlen($msg) > 1000) {
    $err = 'Message must be 10 to 1000 characters.';
}
if ($err) {
    http_response_code(422);
    echo json_encode(['error' => $err]);
    exit;
}
try {
    $pdo->prepare('INSERT INTO inquiries (user_id, name, email, message) VALUES (?, ?, ?, ?)')
        ->execute([$_SESSION['user_id'] ?? null, $name, $email, $msg]);
    echo json_encode(['message' => 'Thank you. We will reply by email soon.']);
} catch (Throwable $e) {
    error_log('inquiry.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not save your inquiry. Please try again.']);
}
