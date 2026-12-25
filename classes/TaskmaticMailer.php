<?php
declare(strict_types=1);

final class TaskmaticMailer
{
    public function isConfigured(): bool
    {
        return SMTP_HOST !== ''
            && SMTP_USER !== ''
            && SMTP_PASS !== ''
            && filter_var(SMTP_FROM_EMAIL, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function send(string $to, string $name, string $subject, string $html, string $text = ''): array
    {
        if (!$this->isConfigured()) {
            return ['sent' => false, 'configured' => false, 'message' => 'SMTP is not configured. Set SMTP values in the local .env file.'];
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'configured' => true, 'message' => 'The recipient email address is invalid.'];
        }

        $mailPath = TASKMATIC_ROOT . DIRECTORY_SEPARATOR . 'mail' . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'src';
        foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
            $path = $mailPath . DIRECTORY_SEPARATOR . $file;
            if (!is_file($path)) {
                return ['sent' => false, 'configured' => false, 'message' => 'PHPMailer is missing. Restore the bundled mail/PHPMailer library.'];
            }
            require_once $path;
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            $mail->Port = SMTP_PORT;
            $mail->Timeout = 15;
            $mail->CharSet = 'UTF-8';
            if (SMTP_SECURE === 'ssl' || SMTP_SECURE === 'smtps') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $html;
            $mail->AltBody = $text !== '' ? $text : trim(strip_tags($html));
            $mail->send();
            return ['sent' => true, 'configured' => true, 'message' => 'Email delivered.'];
        } catch (\PHPMailer\PHPMailer\Exception $exception) {
            error_log('Taskmatic SMTP delivery failed: ' . $mail->ErrorInfo);
            return ['sent' => false, 'configured' => true, 'message' => 'SMTP delivery failed. Check the SMTP settings and server log.'];
        }
    }

    public function sendTaskNotice(array $employee, string $taskTitle, string $message): array
    {
        $safeName = e($employee['full_name'] ?? 'Employee');
        $safeTitle = e($taskTitle);
        $safeMessage = nl2br(e($message));
        return $this->send(
            (string) ($employee['email'] ?? ''),
            (string) ($employee['full_name'] ?? 'Employee'),
            APP_NAME . ': ' . $taskTitle,
            '<p>Hello ' . $safeName . ',</p><p>' . $safeMessage . '</p><p><strong>' . $safeTitle . '</strong></p>',
            "Hello " . (string) ($employee['full_name'] ?? 'Employee') . ",\n\n" . $message . "\nTask: " . $taskTitle
        );
    }

    public function sendOtp(array $user, string $otp): array
    {
        $safeName = e($user['full_name'] ?? 'there');
        $safeOtp = e($otp);
        $html = '<p>Hello ' . $safeName . ',</p><p>Your Taskmatic password reset code is:</p>'
            . '<p style="font-size:28px;font-weight:700;letter-spacing:8px">' . $safeOtp . '</p>'
            . '<p>This code expires in ' . OTP_EXPIRY_MINUTES . ' minutes and can only be used once.</p>';
        return $this->send(
            (string) $user['email'],
            (string) $user['full_name'],
            APP_NAME . ' password reset code',
            $html,
            'Your Taskmatic password reset code is ' . $otp . '. It expires in ' . OTP_EXPIRY_MINUTES . ' minutes.'
        );
    }
}
