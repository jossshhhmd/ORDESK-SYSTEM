<?php
/* V2.954: shared SMTP sender (stock requests, accounting supplier notice). Throws RuntimeException on any failure.
   $files = [[path, display_name], ...]. CLI checks set $GLOBALS['ordesk_mail_double'] = callable($to,$subject,$body,$files). */
if (!function_exists('ordesk_smtp_send')) {
    function ordesk_smtp_send($to, $subject, $body, array $files = []) {
        if (isset($GLOBALS['ordesk_mail_double']) && is_callable($GLOBALS['ordesk_mail_double'])) {
            call_user_func($GLOBALS['ordesk_mail_double'], $to, $subject, $body, $files);
            return true;
        }
        $from = trim((string)ordesk_env('ORDESK_SMTP_FROM', ''));
        $host = trim((string)ordesk_env('ORDESK_SMTP_HOST', 'smtp.gmail.com'));
        $username = (string)ordesk_env('ORDESK_SMTP_USER', '');
        $password = (string)ordesk_env('ORDESK_SMTP_PASS', '');
        $secure = (string)ordesk_env('ORDESK_SMTP_SECURITY', 'tls');
        $port = (int)ordesk_env('ORDESK_SMTP_PORT', '587');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)
            || !preg_match('/^[a-zA-Z0-9.-]+$/D', $host) || $username === '' || $password === ''
            || !in_array($secure, ['tls','ssl'], true) || $port < 1 || $port > 65535) {
            throw new RuntimeException('Invalid mail configuration.');
        }
        require_once __DIR__.'/phpmailer/Exception.php';
        require_once __DIR__.'/phpmailer/SMTP.php';
        require_once __DIR__.'/phpmailer/PHPMailer.php';
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->SMTPSecure = $secure;
        $mail->SMTPDebug = 0;
        $mail->Timeout = 10;
        $mail->getSMTPInstance()->Timelimit = 15;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($from, 'ORDESK');
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $body;
        foreach ($files as $fl) $mail->addAttachment($fl[0], $fl[1]);
        // shortcut: one attempt only; add a durable outbox if automatic retries are required.
        if (!$mail->send()) throw new RuntimeException('Mail send failed.');
        return true;
    }
}
