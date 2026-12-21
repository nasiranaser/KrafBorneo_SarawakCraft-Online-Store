```php
<?php
// Copy this file to config.local.php ON THE SERVER and fill in your own values.
// config.local.php is in .gitignore: never commit real passwords.
return [
    'host' => 'sqlXXX.infinityfree.com',   // InfinityFree: "MySQL Host Name" in the control panel
    'name' => 'if0_XXXXXXX_krafborneo',    // database name
    'user' => 'if0_XXXXXXX',               // database user
    'pass' => 'your-database-password',

    // Email: 'log' = save only (shown to members on My Orders), 'mail' = PHP mail(),
    // 'smtp' = external SMTP such as Brevo (smtp-relay.brevo.com, port 587).
    'mail_driver' => 'log',
    'mail_from'   => 'no-reply@krafborneo.my',
    'smtp_host'   => 'smtp-relay.brevo.com',
    'smtp_port'   => 587,
    'smtp_user'   => '',
    'smtp_pass'   => '',

    // Redirect http:// to https:// (turn off only on localhost).
    'force_https' => true,
];
```
