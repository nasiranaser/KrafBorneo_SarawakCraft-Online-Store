```php
<?php
// mailer.php: email notifications (receipt and order-status emails).
// Every email is first saved in the email_log table, so the member can always see it
// under My Orders even when the free host blocks email. Then it is sent with the
// driver set in config.local.php: 'log' (save only), 'mail' (PHP mail()) or 'smtp'.
declare(strict_types=1);

function send_email(PDO $pdo, int $userId, ?int $orderId, string $to, string $subject, string $body): void
{
    global $DB;
    $pdo->prepare('INSERT INTO email_log (user_id, order_id, to_email, subject, body) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $orderId, $to, $subject, $body]);
    $id = (int) $pdo->lastInsertId();

    $driver = $DB['mail_driver'] ?? 'log';
    $from = (string) ($DB['mail_from'] ?? 'no-reply@krafborneo.my');
    $status = 'saved';
    $error = null;
    try {
        if ($driver === 'mail') {
            $ok = @mail($to, $subject, $body, "From: KRAFBORNEO <$from>\r\nContent-Type: text/plain; charset=UTF-8");
            $status = $ok ? 'sent' : 'failed';
            $error = $ok ? null : 'mail() is disabled on this host';
        } elseif ($driver === 'smtp') {
            smtp_send($DB, $from, $to, $subject, $body);
            $status = 'sent';
        }
    } catch (Throwable $e) {
        $status = 'failed';
        $error = mb_substr($e->getMessage(), 0, 250);
        error_log('Email ' . $id . ' failed: ' . $e->getMessage());
    }
    $pdo->prepare('UPDATE email_log SET status = ?, error = ? WHERE email_id = ?')->execute([$status, $error, $id]);
}

/** Small SMTP client (STARTTLS on port 587 or SSL on 465) with AUTH LOGIN. */
function smtp_send(array $cfg, string $from, string $to, string $subject, string $body): void
{
    $port = (int) ($cfg['smtp_port'] ?? 587);
    $fp = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . $cfg['smtp_host'] . ':' . $port, $errno, $errstr, 15);
    if (!$fp) {
        throw new RuntimeException("SMTP connect failed: $errstr");
    }
    stream_set_timeout($fp, 15);
    $cmd = function (string $line, array $ok) use ($fp): void {
        if ($line !== '') {
            fwrite($fp, $line . "\r\n");
        }
        $reply = '';
        while (($l = fgets($fp, 515)) !== false) {
            $reply .= $l;
            if (isset($l[3]) && $l[3] === ' ') {
                break;
            }
        }
        if (!in_array((int) substr($reply, 0, 3), $ok, true)) {
            throw new RuntimeException('SMTP: ' . trim($reply));
        }
    };
    $cmd('', [220]);
    $cmd('EHLO krafborneo', [250]);
    if ($port !== 465) {
        $cmd('STARTTLS', [220]);
        stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $cmd('EHLO krafborneo', [250]);
    }
    $cmd('AUTH LOGIN', [334]);
    $cmd(base64_encode((string) $cfg['smtp_user']), [334]);
    $cmd(base64_encode((string) $cfg['smtp_pass']), [235]);
    $cmd("MAIL FROM:<$from>", [250]);
    $cmd("RCPT TO:<$to>", [250, 251]);
    $cmd('DATA', [354]);
    $msg = "From: KRAFBORNEO <$from>\r\nTo: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
        . "Date: " . date('r') . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
        . preg_replace('/^\./m', '..', str_replace("\n", "\r\n", $body));
    $cmd($msg . "\r\n.", [250]);
    $cmd('QUIT', [221]);
    fclose($fp);
}
```
