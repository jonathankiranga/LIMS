<?php
/*
 * Copy this file to EmailConfig.php and replace the example values.
 * Keep EmailConfig.php private; do not commit real SMTP credentials.
 */
if (!defined('PAYROLL_MAILER_CONFIG')) {
    exit;
}

return array(
    'host' => 'smtp.example.com',
    'port' => 587,
    'encryption' => 'tls', // tls, ssl, or empty string
    'auth' => true,
    'username' => 'payroll@example.com',
    'password' => 'CHANGE_THIS_PASSWORD',
    'from_email' => 'payroll@example.com',
    'from_name' => 'Payroll',
    'timeout' => 30
);
