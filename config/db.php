<?php
declare(strict_types=1);

$hostHeader = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$isLocalHost = ($hostHeader === '' || str_starts_with($hostHeader, 'localhost') || str_starts_with($hostHeader, '127.0.0.1'));
$isProdEnv = (getenv('APP_ENV') === 'production') || !$isLocalHost;

if ($isProdEnv) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}
ini_set('log_errors', '1');
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_strict_mode', '1');
}

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

if (!function_exists('pyqlab_start_session')) {
    function pyqlab_start_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

if (!function_exists('pyqlab_csrf_token')) {
    function pyqlab_csrf_token(): string
    {
        pyqlab_start_session();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('pyqlab_verify_csrf')) {
    function pyqlab_verify_csrf(?string $submitted = null): bool
    {
        pyqlab_start_session();
        $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
        if ($sessionToken === '') {
            return false;
        }
        if ($submitted === null) {
            $submitted = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        }
        return $submitted !== '' && hash_equals($sessionToken, $submitted);
    }
}

if (!function_exists('pyqlab_ensure_rate_limit_table')) {
    function pyqlab_ensure_rate_limit_table(PDO $pdo): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS login_attempts (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                identifier VARCHAR(190) NOT NULL,
                ip_address VARCHAR(64) NOT NULL,
                attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_la_ident_time (identifier, attempted_at),
                INDEX idx_la_ip_time (ip_address, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $ready = true;
    }
}

if (!function_exists('pyqlab_is_login_rate_limited')) {
    function pyqlab_is_login_rate_limited(PDO $pdo, string $identifier, string $ip, int $maxAttempts = 5, int $windowMinutes = 15): bool
    {
        try {
            pyqlab_ensure_rate_limit_table($pdo);
            $ident = strtolower(trim($identifier));
            $cutoff = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM login_attempts WHERE (identifier = ? OR ip_address = ?) AND attempted_at >= ?'
            );
            $stmt->execute([$ident, $ip, $cutoff]);
            return ((int) $stmt->fetchColumn()) >= $maxAttempts;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('pyqlab_record_login_failure')) {
    function pyqlab_record_login_failure(PDO $pdo, string $identifier, string $ip): void
    {
        try {
            pyqlab_ensure_rate_limit_table($pdo);
            $stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip_address) VALUES (?, ?)');
            $stmt->execute([strtolower(trim($identifier)), $ip]);
        } catch (Throwable $e) {
            error_log('Rate limit record failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('pyqlab_clear_login_failures')) {
    function pyqlab_clear_login_failures(PDO $pdo, string $identifier, string $ip): void
    {
        try {
            pyqlab_ensure_rate_limit_table($pdo);
            $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ? OR ip_address = ?');
            $stmt->execute([strtolower(trim($identifier)), $ip]);
        } catch (Throwable $e) {
            error_log('Rate limit clear failed: ' . $e->getMessage());
        }
    }
}

$appConfig = require __DIR__ . '/app.php';
$baseUrl = rtrim((string) ($appConfig['base_url'] ?? '/pyq_ai'), '/');

if (!defined('BASE_URL')) {
    define('BASE_URL', $baseUrl);
}
if (!defined('ADMIN_URL')) {
    define('ADMIN_URL', $baseUrl . '/admin');
}

require_once __DIR__ . '/database.php';

$pdo = Database::getConnection();
