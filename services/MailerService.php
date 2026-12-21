<?php
declare(strict_types=1);

namespace App\Services;

use Database;
use EncryptionHelper;
use PDO;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use RuntimeException;
use Throwable;

$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoloadPath)) {
    require_once $autoloadPath;
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/encryption.php';

class MailerService
{
    private PDO $pdo;
    private string $templateDir;

    public function __construct(?PDO $pdo = null, ?string $templateDir = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->templateDir = $templateDir ?? dirname(__DIR__) . '/templates/emails';
        $this->ensureTablesExist();
    }

    /**
     * Ensure required email & auth tables exist on first run (safe for auto-deploys without manual SQL import).
     */
    private function ensureTablesExist(): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }

        try {
            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS `email_settings` (
                  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `smtp_host` VARCHAR(255) NOT NULL,
                  `smtp_port` SMALLINT UNSIGNED NOT NULL DEFAULT 587,
                  `smtp_encryption` ENUM('tls', 'ssl', 'none') NOT NULL DEFAULT 'tls',
                  `smtp_username` VARCHAR(255) NOT NULL DEFAULT '',
                  `smtp_password_encrypted` TEXT NOT NULL,
                  `from_email` VARCHAR(160) NOT NULL,
                  `from_name` VARCHAR(120) NOT NULL,
                  `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
                  `allow_self_signed_ssl` TINYINT(1) NOT NULL DEFAULT 0,
                  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_email_settings_enabled` (`is_enabled`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS `email_logs` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `recipient_email` VARCHAR(160) NOT NULL,
                  `sender_email` VARCHAR(255) NULL DEFAULT NULL,
                  `subject` VARCHAR(255) NOT NULL,
                  `email_type` ENUM('otp', 'password_reset', 'notification', 'test') NOT NULL DEFAULT 'notification',
                  `status` ENUM('sent', 'failed') NOT NULL,
                  `error_message` TEXT NULL,
                  `body_html` LONGTEXT NULL,
                  `body_text` TEXT NULL,
                  `otp_id` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_email_logs_recipient` (`recipient_email`),
                  KEY `idx_email_logs_recipient_sent` (`recipient_email`, `sent_at`),
                  KEY `idx_email_logs_type_status` (`email_type`, `status`),
                  KEY `idx_email_logs_sent_at` (`sent_at`),
                  KEY `idx_email_logs_otp_id` (`otp_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS `otp_codes` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` BIGINT UNSIGNED NOT NULL,
                  `email` VARCHAR(160) NOT NULL,
                  `user_role` VARCHAR(30) NOT NULL DEFAULT 'student',
                  `purpose` VARCHAR(40) NOT NULL DEFAULT 'login',
                  `code_hash` VARCHAR(255) NOT NULL,
                  `otp_encrypted` TEXT NULL,
                  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                  `is_used` TINYINT(1) NOT NULL DEFAULT 0,
                  `expires_at` DATETIME NOT NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_otp_email_active` (`email`, `is_used`, `expires_at`),
                  KEY `idx_otp_email_purpose` (`email`, `purpose`, `is_used`, `expires_at`),
                  KEY `idx_otp_email_purpose_created` (`email`, `purpose`, `created_at`),
                  KEY `idx_otp_user_created` (`user_id`, `created_at`),
                  KEY `idx_otp_expires_at` (`expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS `password_resets` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` BIGINT UNSIGNED NOT NULL,
                  `email` VARCHAR(160) NOT NULL,
                  `token_hash` CHAR(64) NOT NULL,
                  `is_used` TINYINT(1) NOT NULL DEFAULT 0,
                  `expires_at` DATETIME NOT NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_password_resets_token_hash` (`token_hash`),
                  KEY `idx_password_resets_email_active` (`email`, `is_used`, `expires_at`),
                  KEY `idx_password_resets_expires_at` (`expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            // Ensure allow_self_signed_ssl column exists if upgrading an older email_settings table
            $colCheck = $this->pdo->query("SHOW COLUMNS FROM `email_settings` LIKE 'allow_self_signed_ssl'");
            if ($colCheck && !$colCheck->fetch()) {
                $this->pdo->exec("ALTER TABLE `email_settings` ADD COLUMN `allow_self_signed_ssl` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_enabled`");
            }

            // Ensure user_role, otp_encrypted exist on otp_codes
            $otpEncCheck = $this->pdo->query("SHOW COLUMNS FROM `otp_codes` LIKE 'otp_encrypted'");
            if ($otpEncCheck && !$otpEncCheck->fetch()) {
                $this->pdo->exec(
                    "ALTER TABLE `otp_codes`
                     ADD COLUMN `user_role` VARCHAR(30) NOT NULL DEFAULT 'student' AFTER `email`,
                     ADD COLUMN `otp_encrypted` TEXT NULL AFTER `code_hash`,
                     ADD INDEX `idx_otp_email_purpose_created` (`email`, `purpose`, `created_at`)"
                );
            }

            // Ensure otp_id exists on email_logs
            $otpIdCheck = $this->pdo->query("SHOW COLUMNS FROM `email_logs` LIKE 'otp_id'");
            if ($otpIdCheck && !$otpIdCheck->fetch()) {
                $this->pdo->exec(
                    "ALTER TABLE `email_logs`
                     ADD COLUMN `otp_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `body_text`,
                     ADD KEY `idx_email_logs_otp_id` (`otp_id`)"
                );
            }
            $purposeCheck = $this->pdo->query("SHOW COLUMNS FROM `otp_codes` LIKE 'purpose'");
            if ($purposeCheck && !$purposeCheck->fetch()) {
                $this->pdo->exec("ALTER TABLE `otp_codes` ADD COLUMN `purpose` VARCHAR(40) NOT NULL DEFAULT 'login' AFTER `email`, ADD INDEX `idx_otp_email_purpose` (`email`, `purpose`, `is_used`, `expires_at`)");
            }

            // Ensure sender_email, body_html, body_text exist on email_logs
            $logBodyCheck = $this->pdo->query("SHOW COLUMNS FROM `email_logs` LIKE 'body_html'");
            if ($logBodyCheck && !$logBodyCheck->fetch()) {
                $this->pdo->exec(
                    "ALTER TABLE `email_logs`
                     ADD COLUMN `sender_email` VARCHAR(255) NULL DEFAULT NULL AFTER `recipient_email`,
                     ADD COLUMN `body_html` LONGTEXT NULL AFTER `error_message`,
                     ADD COLUMN `body_text` TEXT NULL AFTER `body_html`,
                     ADD INDEX `idx_email_logs_recipient_sent` (`recipient_email`, `sent_at`)"
                );
            }
        } catch (Throwable $e) {
            error_log('MailerService::ensureTablesExist failed: ' . $e->getMessage());
        }

        $ready = true;
    }

    /**
     * Fetch the latest saved SMTP configuration from MySQL.
     */
    public function getSettings(): ?array
    {
        $stmt = $this->pdo->query('SELECT * FROM email_settings ORDER BY id DESC LIMIT 1');
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Pre-flight TCP connectivity check to distinguish firewall/port blocks from SSL or auth errors.
     *
     * @return array{reachable: bool, error: string}
     */
    public function checkConnectivity(string $host, int $port, int $timeout = 5): array
    {
        $host = trim($host);
        if ($host === '' || $port < 1 || $port > 65535) {
            return ['reachable' => false, 'error' => 'Invalid SMTP host or port.'];
        }

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            "tcp://{$host}:{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT
        );

        if ($socket === false) {
            $detail = $errstr !== '' ? $errstr : "Error code {$errno}";
            return [
                'reachable' => false,
                'error' => "Pre-flight TCP check failed for {$host}:{$port} ({$detail}).",
            ];
        }

        fclose($socket);
        return ['reachable' => true, 'error' => ''];
    }

    /**
     * Send an email using the active SMTP settings (or an explicit override config)
     * and log the attempt into `email_logs`.
     *
     * @return array{success: bool, error: string, debug_log?: string, hint?: string}
     */
    public function sendEmail(
        string $to,
        string $subject,
        string $htmlBody,
        string $type = 'notification',
        ?string $altBody = null,
        ?array $overrideConfig = null,
        bool $ignoreDisabled = false,
        bool $captureDebug = false,
        ?int $otpId = null
    ): array {
        $plainBody = $altBody ?? $this->htmlToPlainText($htmlBody);
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $err = 'Invalid recipient email address.';
            $this->logAttempt($to, null, $subject, $type, 'failed', $err, $htmlBody, $plainBody, $otpId);
            return ['success' => false, 'error' => $err, 'hint' => 'Verify the recipient email format.'];
        }

        $allowedTypes = ['otp', 'password_reset', 'notification', 'test'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'notification';
        }

        $config = $overrideConfig ?? $this->getSettings();
        if (!$config) {
            $err = 'SMTP settings are not configured yet.';
            $this->logAttempt($to, null, $subject, $type, 'failed', $err, $htmlBody, $plainBody, $otpId);
            return ['success' => false, 'error' => $err, 'hint' => 'Save your SMTP host, port, and credentials first.'];
        }

        $fromEmail = (string) ($config['from_email'] ?? '');

        if (!$ignoreDisabled && (int) ($config['is_enabled'] ?? 0) !== 1) {
            $err = 'Email service is currently disabled in Admin Email Settings.';
            $this->logAttempt($to, $fromEmail, $subject, $type, 'failed', $err, $htmlBody, $plainBody, $otpId);
            return ['success' => false, 'error' => $err, 'hint' => 'Enable the Email Service toggle in Admin Email Settings.'];
        }

        $mail = new PHPMailer(true);
        $debugLines = [];
        $errorMessage = '';

        try {
            $this->configureMailer($mail, $config, $captureDebug, static function (string $str) use (&$debugLines): void {
                $debugLines[] = rtrim($str, "\r\n");
            });

            $fromName = (string) ($config['from_name'] ?? 'System');
            if (str_contains($fromEmail, '@')) {
                $fromDomain = strtolower(substr(strrchr($fromEmail, '@') ?: '', 1));
                if ($fromDomain !== '' && $fromDomain !== 'localhost') {
                    $mail->Hostname = $fromDomain;
                    $mail->Helo = $fromDomain;
                }
            }
            $mail->Sender = $fromEmail;
            $mail->setFrom($fromEmail, $fromName);
            $mail->addReplyTo($fromEmail, $fromName);
            $mail->addAddress($to);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $plainBody;

            $mail->send();
            $this->logAttempt($to, $fromEmail, $subject, $type, 'sent', null, $htmlBody, $plainBody, $otpId);

            return [
                'success' => true,
                'error' => '',
                'debug_log' => $captureDebug ? $this->maskSmtpTranscript($debugLines) : '',
                'hint' => '',
            ];
        } catch (PHPMailerException $e) {
            $errorMessage = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        } catch (Throwable $e) {
            $errorMessage = $e->getMessage();
        }

        $this->logAttempt($to, $fromEmail, $subject, $type, 'failed', $errorMessage, $htmlBody, $plainBody, $otpId);

        return [
            'success' => false,
            'error' => $errorMessage,
            'hint' => $this->diagnoseSmtpError($errorMessage),
            'debug_log' => $captureDebug ? $this->maskSmtpTranscript($debugLines) : '',
        ];
    }

    /**
     * Load an HTML template from /templates/emails, replace {{PLACEHOLDERS}},
     * and send with an automatic plain-text AltBody.
     *
     * @param array<string, string|int> $placeholders
     * @return array{success: bool, error: string, debug_log?: string, hint?: string}
     */
    public function sendTemplate(
        string $to,
        string $subject,
        string $templateName,
        array $placeholders = [],
        string $type = 'notification',
        bool $ignoreDisabled = false,
        bool $captureDebug = false,
        ?int $otpId = null
    ): array {
        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '', $templateName);
        $templatePath = $this->templateDir . '/' . $safeName . '.html';

        if (!is_file($templatePath)) {
            $err = "Email template '{$safeName}.html' not found.";
            $this->logAttempt($to, null, $subject, $type, 'failed', $err, null, null, $otpId);
            return ['success' => false, 'error' => $err];
        }

        $html = file_get_contents($templatePath);
        if ($html === false) {
            throw new RuntimeException("Unable to read email template '{$safeName}.html'.");
        }

        $defaults = [
            'APP_NAME' => 'PYQLAB',
            'YEAR' => date('Y'),
        ];
        $merged = array_merge($defaults, $placeholders);

        foreach ($merged as $key => $value) {
            $safeValue = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            $html = str_replace('{{' . $key . '}}', $safeValue, $html);
        }

        return $this->sendEmail($to, $subject, $html, $type, null, null, $ignoreDisabled, $captureDebug, $otpId);
    }

    /**
     * Run pre-flight TCP check + send a test email with live SMTP transcript capture.
     *
     * @return array{success: bool, error: string, hint: string, debug_log: string}
     */
    public function sendTestEmail(string $to): array
    {
        $settings = $this->getSettings();
        $subject = 'SMTP Test Email — Email Gateway Verification';

        if (!$settings) {
            $err = 'SMTP settings are not configured yet.';
            $this->logAttempt($to, $subject, 'test', 'failed', $err);
            return [
                'success' => false,
                'error' => $err,
                'hint' => 'Save your SMTP configuration before running a connection test.',
                'debug_log' => '',
            ];
        }

        $host = (string) ($settings['smtp_host'] ?? '');
        $port = (int) ($settings['smtp_port'] ?? 587);

        // Pre-flight TCP reachability check
        $preflight = $this->checkConnectivity($host, $port, 5);
        if (!$preflight['reachable']) {
            $this->logAttempt($to, $subject, 'test', 'failed', $preflight['error']);
            return [
                'success' => false,
                'error' => $preflight['error'],
                'hint' => $this->diagnoseSmtpError($preflight['error']),
                'debug_log' => "[PRE-FLIGHT] {$preflight['error']}",
            ];
        }

        $result = $this->sendTemplate(
            $to,
            $subject,
            'test-email',
            [
                'SMTP_HOST' => $host,
                'SENT_AT' => date('Y-m-d H:i:s T'),
            ],
            'test',
            true,
            true
        );

        return [
            'success' => (bool) ($result['success'] ?? false),
            'error' => (string) ($result['error'] ?? ''),
            'hint' => (string) ($result['hint'] ?? ''),
            'debug_log' => (string) ($result['debug_log'] ?? ''),
        ];
    }

    /**
     * Apply SMTP host, port, encryption, SSL options, and optional debug callback to PHPMailer.
     */
    private function configureMailer(
        PHPMailer $mail,
        array $config,
        bool $enableDebug = false,
        ?callable $debugCallback = null
    ): void {
        $smtpPassword = '';
        if (!empty($config['smtp_password_plain'])) {
            $smtpPassword = (string) $config['smtp_password_plain'];
        } elseif (!empty($config['smtp_password_encrypted'])) {
            $smtpPassword = EncryptionHelper::decrypt((string) $config['smtp_password_encrypted']);
        }

        $mail->isSMTP();
        $mail->Host = (string) $config['smtp_host'];
        $mail->Port = (int) $config['smtp_port'];
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';

        if ($enableDebug && $debugCallback !== null) {
            $mail->SMTPDebug = SMTP::DEBUG_SERVER;
            $mail->Debugoutput = $debugCallback;
        }

        $encryption = strtolower((string) ($config['smtp_encryption'] ?? 'tls'));
        if ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $allowSelfSigned = (int) ($config['allow_self_signed_ssl'] ?? $config['allow_self_signed'] ?? 0) === 1;
        if ($allowSelfSigned) {
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                ],
            ];
        } else {
            $caFile = $this->resolveCaBundlePath();
            if ($caFile !== null) {
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer' => true,
                        'verify_peer_name' => true,
                        'cafile' => $caFile,
                    ],
                ];
            }
        }

        $username = (string) ($config['smtp_username'] ?? '');
        if ($username !== '' || $smtpPassword !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $smtpPassword;
        } else {
            $mail->SMTPAuth = false;
        }
    }

    /**
     * Resolve a local CA bundle path for strict SSL verification on XAMPP/WAMP/Laragon.
     */
    private function resolveCaBundlePath(): ?string
    {
        $candidates = [];

        $envCa = getenv('SMTP_CA_BUNDLE');
        if ($envCa !== false && $envCa !== '') {
            $candidates[] = $envCa;
        }

        $appConfigPath = dirname(__DIR__) . '/config/app.php';
        if (is_file($appConfigPath)) {
            $appConfig = require $appConfigPath;
            if (!empty($appConfig['smtp_ca_bundle'])) {
                $candidates[] = (string) $appConfig['smtp_ca_bundle'];
            }
        }

        $iniCa = ini_get('openssl.cafile');
        if ($iniCa !== false && $iniCa !== '') {
            $candidates[] = $iniCa;
        }

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Mask base64-encoded credentials in captured SMTP debug transcripts.
     *
     * @param string[] $lines
     */
    private function maskSmtpTranscript(array $lines): string
    {
        $masked = [];
        $maskNextClientLine = false;

        foreach ($lines as $line) {
            if (preg_match('/^CLIENT\s*->\s*SERVER:\s*AUTH\s+PLAIN\s+\S+/i', $line)) {
                $masked[] = 'CLIENT -> SERVER: AUTH PLAIN [REDACTED]';
                continue;
            }

            if ($maskNextClientLine && stripos($line, 'CLIENT -> SERVER:') !== false) {
                $masked[] = 'CLIENT -> SERVER: [CREDENTIALS REDACTED]';
                $maskNextClientLine = false;
                continue;
            }

            // SMTP 334 VXNlcm5hbWU6 ("Username:") and 334 UGFzc3dvcmQ6 ("Password:")
            if (preg_match('/^SERVER\s*->\s*CLIENT:\s*334\s+(VXNlcm5hbWU6|UGFzc3dvcmQ6)/i', $line)) {
                $maskNextClientLine = true;
            }

            $masked[] = $line;
        }

        return implode("\n", $masked);
    }

    /**
     * Map common SMTP / OpenSSL errors to actionable troubleshooting hints.
     */
    private function diagnoseSmtpError(string $error): string
    {
        $lower = strtolower($error);

        if (str_contains($lower, 'certificate verify failed')) {
            return 'SSL certificate verification failed. On localhost or shared hosting with a self-signed/mismatched certificate, enable "Allow Self-Signed SSL" and save, or verify that your SMTP host matches the certificate CN/SAN.';
        }

        if (str_contains($lower, '535') || str_contains($lower, 'authentication failed') || str_contains($lower, 'could not authenticate')) {
            return 'SMTP authentication was rejected (535). Double-check your SMTP Username and Password (re-enter the password if needed).';
        }

        if (str_contains($lower, 'timed out') || str_contains($lower, '10060') || str_contains($lower, 'connection refused') || str_contains($lower, 'pre-flight tcp check failed')) {
            return 'The SMTP host/port could not be reached. Verify the hostname and try switching between Port 587 (TLS / STARTTLS) and Port 465 (SSL / SMTPS), or check your firewall.';
        }

        if (str_contains($lower, 'from address failed') || str_contains($lower, 'sender address rejected')) {
            return 'The From Email address was rejected by the mail server. Ensure From Email matches your authenticated SMTP account.';
        }

        return 'Check your SMTP Host, Port, Encryption mode, and credentials, then inspect the raw SMTP transcript below.';
    }

    /**
     * Convert HTML email body into a readable plain-text AltBody fallback.
     */
    private function htmlToPlainText(string $html): string
    {
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\/(p|div|h1|h2|h3|h4|li|tr)>/i', "\n", (string) $text);
        $text = strip_tags((string) $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", (string) $text);

        return trim((string) $text);
    }

    /**
     * Mask sensitive OTP codes and reset tokens before persisting log bodies.
     */
    private function maskSensitiveLogContent(string $content, string $type): string
    {
        if ($content === '' || !in_array($type, ['otp', 'password_reset'], true)) {
            return $content;
        }

        // Mask reset tokens in URLs (?token=... or &token=...)
        $masked = preg_replace('/([?&]token=)([a-f0-9]{16,})/i', '$1******', $content) ?? $content;

        // Mask standalone 6-digit OTPs (between tags, whitespace, or punctuation)
        $masked = preg_replace('/(?<![\d#a-fA-F])(\d{6})(?!\d)/', '******', $masked) ?? $masked;

        return $masked;
    }

    /**
     * Persist every email send attempt to `email_logs` with full (masked) body content.
     */
    private function logAttempt(
        string $recipient,
        ?string $senderEmail,
        string $subject,
        string $type,
        string $status,
        ?string $errorMessage,
        ?string $bodyHtml = null,
        ?string $bodyText = null,
        ?int $otpId = null
    ): void {
        try {
            $safeHtml = $bodyHtml !== null ? $this->maskSensitiveLogContent($bodyHtml, $type) : null;
            $safeText = $bodyText !== null ? $this->maskSensitiveLogContent($bodyText, $type) : null;

            $stmt = $this->pdo->prepare(
                'INSERT INTO email_logs (recipient_email, sender_email, subject, email_type, status, error_message, body_html, body_text, otp_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                substr($recipient, 0, 160),
                $senderEmail !== null && $senderEmail !== '' ? substr($senderEmail, 0, 255) : null,
                substr($subject, 0, 255),
                $type,
                $status,
                $errorMessage !== null ? substr($errorMessage, 0, 2000) : null,
                $safeHtml,
                $safeText !== null ? substr($safeText, 0, 65000) : null,
                $otpId,
            ]);

            if (!function_exists('createNotification')) {
                require_once __DIR__ . '/../includes/notification_helper.php';
            }
            $isFailed = strtolower($status) !== 'sent';
            createNotification($this->pdo, [
                'recipient_user_id' => null,
                'recipient' => $recipient,
                'recipient_role' => 'admin',
                'type' => 'email',
                'channel' => 'email',
                'title' => $isFailed ? ('Email Delivery Failed: ' . $subject) : $subject,
                'message' => $safeText !== null && trim($safeText) !== '' ? $safeText : ("To: {$recipient} | Subject: {$subject}"),
                'html_body' => $safeHtml,
                'status' => $isFailed ? 'failed' : 'sent',
                'error_log' => $errorMessage,
                'action_url' => (defined('ADMIN_URL') ? ADMIN_URL : '/pyq_ai/admin') . '/email-logs.php',
                'channel_status' => ['email' => $status],
            ]);
        } catch (Throwable $e) {
            error_log('Failed to write email_logs: ' . $e->getMessage());
        }
    }
}
