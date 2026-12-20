<?php
declare(strict_types=1);

if (!defined('ENABLE_PASS_PLANS')) {
    define('ENABLE_PASS_PLANS', false);
}

// Lightweight .env loader (prefers file outside public web root, falls back to project .env)
$envCandidates = [
    dirname(__DIR__, 2) . '/.env',
    dirname(__DIR__) . '/.env',
];
foreach ($envCandidates as $envFile) {
    if (is_file($envFile) && is_readable($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v);
                if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                    $v = substr($v, 1, -1);
                }
                if ($k !== '' && getenv($k) === false) {
                    putenv("$k=$v");
                    $_ENV[$k] = $v;
                }
            }
        }
        break;
    }
}

$prodEnv = __DIR__ . '/env.prod.php';
$overrides = is_file($prodEnv) ? (require $prodEnv) : [];

$hostHeader = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$isLocalHost = ($hostHeader === '' || str_starts_with($hostHeader, 'localhost') || str_starts_with($hostHeader, '127.0.0.1'));
$isProdEnv = (getenv('APP_ENV') === 'production') || !$isLocalHost;

$jwtSecret = (string) ($overrides['jwt_secret'] ?? (getenv('PYQ_JWT_SECRET') ?: ''));
$encryptionKey = (string) ($overrides['encryption_key'] ?? (getenv('MAIL_ENCRYPTION_KEY') ?: ''));

if ($jwtSecret === '') {
    if ($isProdEnv) {
        error_log('PYQLAB SECURITY WARNING: PYQ_JWT_SECRET is not set in .env or config/env.prod.php.');
    }
    $jwtSecret = 'sankalp_pyq_super_secret_key_change_in_prod_2026';
}
if ($encryptionKey === '') {
    if ($isProdEnv) {
        error_log('PYQLAB SECURITY WARNING: MAIL_ENCRYPTION_KEY is not set in .env or config/env.prod.php.');
    }
    $encryptionKey = 'pyqlab_aes256_mail_secret_key_change_in_prod_2026';
}

return [
    'app_name' => 'PYQLAB',
    'enable_pass_plans' => ENABLE_PASS_PLANS,
    'base_url' => $overrides['base_url'] ?? (getenv('APP_BASE_URL') !== false ? getenv('APP_BASE_URL') : '/pyq_ai'),
    'jwt_secret' => $jwtSecret,
    'encryption_key' => $encryptionKey,
    'jwt_ttl_seconds' => 86400 * 7, // 7 days for mobile/web token
    'db' => [
        'host' => $overrides['db']['host'] ?? (getenv('DB_HOST') ?: '127.0.0.1'),
        'port' => $overrides['db']['port'] ?? (getenv('DB_PORT') ?: '3306'),
        'name' => $overrides['db']['name'] ?? (getenv('DB_NAME') ?: 'pyq_ai'),
        'user' => $overrides['db']['user'] ?? (getenv('DB_USER') ?: 'root'),
        'pass' => $overrides['db']['pass'] ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''),
        'charset' => 'utf8mb4',
    ],
];
