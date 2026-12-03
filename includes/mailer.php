<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Load environment variables from project .env if not already loaded.
 */
function loadMailerEnv(): void {
    if (($_ENV['SMTP_USER'] ?? $_SERVER['SMTP_USER'] ?? '') !== '') {
        return;
    }

    $rootDir = dirname(__DIR__);
    $envPath = $rootDir . '/.env';
    if (!file_exists($envPath)) {
        return;
    }

    if (class_exists('Dotenv\Dotenv')) {
        try {
            $dotenv = Dotenv\Dotenv::createImmutable($rootDir);
            $dotenv->load();
            return;
        } catch (\Throwable $e) {
            error_log('Dotenv load warning in mailer: ' . $e->getMessage());
        }
    }

    // Fallback for unquoted whitespace in .env values (e.g. spaced Gmail App Password)
    $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value);
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '' && !isset($_ENV[$key])) {
            $_ENV[$key] = $value;
        }
    }
}

/**
 * Read normalized Google/SMTP mailer settings from environment.
 */
function getMailerConfig(): array {
    loadMailerEnv();

    $host = trim((string) ($_ENV['SMTP_HOST'] ?? $_SERVER['SMTP_HOST'] ?? 'smtp.gmail.com')) ?: 'smtp.gmail.com';
    $port = (int) (trim((string) ($_ENV['SMTP_PORT'] ?? $_SERVER['SMTP_PORT'] ?? '587')) ?: 587);
    $user = trim((string) ($_ENV['SMTP_USER'] ?? $_SERVER['SMTP_USER'] ?? ''));
    $pass = preg_replace('/\s+/', '', trim((string) ($_ENV['SMTP_PASS'] ?? $_SERVER['SMTP_PASS'] ?? '')));
    $fromEmail = trim((string) ($_ENV['SMTP_FROM_EMAIL'] ?? $_SERVER['SMTP_FROM_EMAIL'] ?? ''));
    $fromName = trim((string) ($_ENV['SMTP_FROM_NAME'] ?? $_SERVER['SMTP_FROM_NAME'] ?? '')) ?: 'CPT League';

    return [
        'host' => $host,
        'port' => $port,
        'user' => $user,
        'pass' => $pass,
        'from_email' => $fromEmail,
        'from_name' => $fromName,
    ];
}

/**
 * Record non-secret mailer error details to PHP error_log and protected storage log.
 */
function logMailerError(string $context, string $message): void {
    $line = sprintf("[%s] [%s] %s", date('Y-m-d H:i:s'), $context, $message);
    error_log($line);

    $logDir = __DIR__ . '/../storage/live_commentary';
    if (is_dir($logDir) && is_writable($logDir)) {
        @file_put_contents($logDir . '/mailer_error.log', $line . PHP_EOL, FILE_APPEND);
    }
}

/**
 * Create a configured PHPMailer instance using .env SMTP settings.
 */
function createGoogleSmtpMailer(string $fromNameOverride = ''): PHPMailer {
    $cfg = getMailerConfig();
    if ($cfg['user'] === '' || $cfg['pass'] === '') {
        throw new \RuntimeException('SMTP credentials (SMTP_USER / SMTP_PASS) are not configured in .env');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $cfg['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $cfg['user'];
    $mail->Password = $cfg['pass'];
    $mail->SMTPSecure = ($cfg['port'] === 465)
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $cfg['port'];
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 15;

    // Gmail SMTP requires the From address to match the authenticated Gmail account
    $isGmail = str_ends_with(strtolower($cfg['host']), 'gmail.com')
        || str_ends_with(strtolower($cfg['host']), 'googlemail.com');
    $senderEmail = (!$isGmail && filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL))
        ? $cfg['from_email']
        : $cfg['user'];
    $senderName = $fromNameOverride !== '' ? $fromNameOverride : $cfg['from_name'];

    $mail->setFrom($senderEmail, $senderName);
    return $mail;
}

/**
 * Send an email through the shared Google SMTP mailer.
 *
 * Options: to (required), toName, subject (required), htmlBody (required),
 * altBody, replyToEmail, replyToName, fromName, context.
 */
function sendSmtpEmail(array $options): bool {
    $context = $options['context'] ?? 'mailer';
    $mail = null;

    try {
        $mail = createGoogleSmtpMailer($options['fromName'] ?? '');

        if (!empty($options['toName'])) {
            $mail->addAddress($options['to'], $options['toName']);
        } else {
            $mail->addAddress($options['to']);
        }

        if (!empty($options['replyToEmail']) && filter_var($options['replyToEmail'], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($options['replyToEmail'], $options['replyToName'] ?? '');
        }

        $mail->isHTML(true);
        $mail->Subject = $options['subject'];
        $mail->Body = $options['htmlBody'];
        $mail->AltBody = $options['altBody'] ?? strip_tags($options['htmlBody']);

        return $mail->send();
    } catch (\Throwable $e) {
        $errorDetail = ($mail && $mail->ErrorInfo !== '')
            ? "{$mail->ErrorInfo} | Exception: {$e->getMessage()}"
            : $e->getMessage();
        logMailerError($context, $errorDetail);
        return false;
    }
}

function sendPasswordResetEmail($email, $token) {
    $resetLink = "https://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "/CPT_LEAGUE/login/forgot_password.php?token=" . urlencode($token);
    $safeResetLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');

    $htmlBody = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
            <h2 style="color: #2c3e50;">CPT League Password Reset</h2>
            <p>Hello,</p>
            <p>You have requested to reset your password for your CPT League account.</p>
            <p>Click the button below to reset your password:</p>
            <div style="text-align: center; margin: 30px 0;">
                <a href="' . $safeResetLink . '"
                   style="background-color: #e74c3c; color: white; padding: 12px 24px;
                          text-decoration: none; border-radius: 5px; display: inline-block;">
                    Reset Password
                </a>
            </div>
            <p>If the button doesn\'t work, copy and paste this link:</p>
            <p><code>' . $safeResetLink . '</code></p>
            <p>This link will expire in 1 hour.</p>
            <p>If you didn\'t request this, please ignore this email.</p>
            <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
            <p style="color: #7f8c8d; font-size: 12px;">
                CPT League - Cricket Premier Tournament<br>
                © ' . date('Y') . ' All rights reserved
            </p>
        </div>
    ';

    return sendSmtpEmail([
        'to' => $email,
        'subject' => 'Password Reset Request - CPT League',
        'htmlBody' => $htmlBody,
        'altBody' => "Reset your password using this link: " . $resetLink,
        'context' => 'password_reset_link',
    ]);
}

function sendPasswordChangedEmail($email, $name) {
    $safeName = htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8');

    $htmlBody = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
            <h2 style="color: #27ae60;">Password Changed Successfully</h2>
            <p>Hello ' . $safeName . ',</p>
            <p>Your CPT League account password has been changed successfully.</p>
            <p>If you did not make this change, please contact our support team immediately.</p>
            <div style="background-color: #f8f9fa; padding: 15px; border-left: 4px solid #27ae60; margin: 20px 0;">
                <p style="margin: 0;"><strong>Security Tip:</strong> Always use a strong, unique password for your account.</p>
            </div>
            <p>Thank you for being part of CPT League!</p>
            <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
            <p style="color: #7f8c8d; font-size: 12px;">
                CPT League - Cricket Premier Tournament<br>
                © ' . date('Y') . ' All rights reserved
            </p>
        </div>
    ';

    return sendSmtpEmail([
        'to' => $email,
        'subject' => 'Password Changed Successfully - CPT League',
        'htmlBody' => $htmlBody,
        'altBody' => "Your CPT League password has been changed successfully.",
        'context' => 'password_changed',
    ]);
}
?>