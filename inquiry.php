<?php
// api/inquiry.php: saves a footer inquiry without altering existing database tables.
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
    // Also persist to inquiries table if present, otherwise store in inquiries.log without altering schema
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'inquiries'")->fetchColumn();
    if ($tableCheck) {
        $pdo->prepare('INSERT INTO inquiries (user_id, name, email, message) VALUES (?, ?, ?, ?)')
            ->execute([$_SESSION['user_id'] ?? null, $name, $email, $msg]);
    } else {
        $line = sprintf(
            "[%s] user_id=%s | name=%s | email=%s | message=%s
",
            date('Y-m-d H:i:s'),
            $_SESSION['user_id'] ?? 'guest',
            str_replace(["
", "
"], ' ', $name),
            $email,
            str_replace(["
", "
"], ' ', $msg)
        );
        file_put_contents(__DIR__ . '/../inquiries.log', $line, FILE_APPEND | LOCK_EX);
    }
    echo json_encode(['message' => 'Thank you! Kraf Borneo has received your inquiry and will reply by email soon.']);
} catch (Throwable $e) {
    error_log('inquiry.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not save your inquiry. Please try again.']);
}
