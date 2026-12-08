<?php
/*
 * Payroll SMTP mailer.
 * SMTP credentials are loaded from Mailer/EmailConfig.php, never from the
 * payroll database or Database Settings.
 */

require_once dirname(__FILE__) . '/PHPMailerAutoload.php';

class MyMailer
{
    public $lastError = '';
    private $config = array();

    public function __construct()
    {
        $configFile = dirname(__FILE__) . '/EmailConfig.php';

        if (!is_file($configFile) || !is_readable($configFile)) {
            $this->lastError = 'SMTP configuration file is missing. Create Mailer/EmailConfig.php from Mailer/EmailConfig.example.php.';
            return;
        }

        if (!defined('PAYROLL_MAILER_CONFIG')) {
            define('PAYROLL_MAILER_CONFIG', true);
        }
        $config = require $configFile;

        if (!is_array($config)) {
            $this->lastError = 'SMTP configuration file must return a PHP array.';
            return;
        }

        $required = array('host', 'port', 'username', 'password', 'from_email');
        foreach ($required as $key) {
            if (!isset($config[$key]) || trim((string)$config[$key]) === '') {
                $this->lastError = 'SMTP configuration is incomplete: ' . $key . ' is required.';
                return;
            }
        }

        $this->config = $config;
        $this->config['port'] = (int)$config['port'];
        $this->config['auth'] = isset($config['auth']) ? (bool)$config['auth'] : true;
        $this->config['encryption'] = isset($config['encryption'])
            ? strtolower(trim($config['encryption']))
            : 'tls';
        $this->config['from_name'] = isset($config['from_name']) && trim($config['from_name']) !== ''
            ? $config['from_name'] : 'Payroll';
        $this->config['timeout'] = isset($config['timeout']) ? (int)$config['timeout'] : 30;

        if (!in_array($this->config['encryption'], array('', 'tls', 'ssl'), true)) {
            $this->lastError = 'SMTP encryption must be tls, ssl, or an empty string.';
            $this->config = array();
            return;
        }

        if ($this->config['port'] < 1 || $this->config['port'] > 65535) {
            $this->lastError = 'SMTP port is invalid.';
            $this->config = array();
        }
    }

    /*
     * Sends one message.
     * Returns true only when PHPMailer confirms SMTP acceptance; otherwise
     * returns false and places a diagnostic message in $lastError.
     */
    public function sendmail($recipientEmail, $subject, $body, $attachmentPath = '')
    {
        if ($this->lastError !== '' || empty($this->config)) {
            if ($this->lastError === '') {
                $this->lastError = 'SMTP configuration is unavailable.';
            }
            return false;
        }
        $this->lastError = '';

        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            $this->lastError = 'The recipient email address is invalid.';
            return false;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->CharSet = 'UTF-8';
            $mail->isSMTP();
            $mail->Host = $this->config['host'];
            $mail->Port = $this->config['port'];
            $mail->SMTPAuth = $this->config['auth'];
            $mail->Timeout = $this->config['timeout'];

            if ($this->config['encryption'] !== '') {
                $mail->SMTPSecure = $this->config['encryption'];
            }

            if ($this->config['auth']) {
                $mail->Username = $this->config['username'];
                $mail->Password = $this->config['password'];
            }

            $mail->setFrom($this->config['from_email'], $this->config['from_name']);
            $mail->addAddress($recipientEmail);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $body;
            $mail->AltBody = trim(strip_tags(str_ireplace(
                array('<br>', '<br/>', '<br />', '</p>'),
                "\n",
                $body
            )));

            if ($attachmentPath !== '') {
                if (!is_file($attachmentPath) || !is_readable($attachmentPath)) {
                    throw new RuntimeException('The requested email attachment is not readable.');
                }
                $mail->addAttachment($attachmentPath, basename($attachmentPath));
            }

            return $mail->send();
        } catch (Exception $e) {
            $this->lastError = $e->getMessage();
            if (isset($mail) && $mail->ErrorInfo !== '') {
                $this->lastError = $mail->ErrorInfo;
            }
            return false;
        }
    }
}
