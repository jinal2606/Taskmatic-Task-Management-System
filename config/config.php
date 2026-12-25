<?php
declare(strict_types=1);

define('TASKMATIC_ROOT', dirname(__DIR__));

$envFile = TASKMATIC_ROOT . DIRECTORY_SEPARATOR . '.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key === '' || getenv($key) !== false) {
            continue;
        }
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
}

function env_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : (string) $value;
}

date_default_timezone_set(env_value('APP_TIMEZONE', 'Asia/Kolkata'));

define('APP_NAME', env_value('APP_NAME', 'Taskmatic'));
define('DB_HOST', env_value('DB_HOST', '127.0.0.1'));
define('DB_PORT', env_value('DB_PORT', '3306'));
define('DB_NAME', env_value('DB_NAME', 'taskmatic_rebuilt'));
define('DB_USER', env_value('DB_USER', 'root'));
define('DB_PASS', env_value('DB_PASS', ''));
define('SMTP_HOST', env_value('SMTP_HOST'));
define('SMTP_PORT', (int) env_value('SMTP_PORT', '587'));
define('SMTP_SECURE', strtolower(env_value('SMTP_SECURE', 'tls')));
define('SMTP_USER', env_value('SMTP_USER'));
define('SMTP_PASS', env_value('SMTP_PASS'));
define('SMTP_FROM_EMAIL', env_value('SMTP_FROM_EMAIL'));
define('SMTP_FROM_NAME', env_value('SMTP_FROM_NAME', APP_NAME));
define('OTP_EXPIRY_MINUTES', max(1, (int) env_value('OTP_EXPIRY_MINUTES', '10')));
define('OTP_MAX_ATTEMPTS', max(1, (int) env_value('OTP_MAX_ATTEMPTS', '5')));
define('OTP_REQUEST_LIMIT', max(1, (int) env_value('OTP_REQUEST_LIMIT', '5')));
define('OTP_RATE_LIMIT_WINDOW_MINUTES', max(1, (int) env_value('OTP_RATE_LIMIT_WINDOW_MINUTES', '15')));
define('OTP_RESEND_COOLDOWN_SECONDS', max(15, (int) env_value('OTP_RESEND_COOLDOWN_SECONDS', '60')));

