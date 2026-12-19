<?php
declare(strict_types=1);

if (!defined('ENABLE_PASS_PLANS')) {
    define('ENABLE_PASS_PLANS', false);
}

$prodEnv = __DIR__ . '/env.prod.php';
$overrides = is_file($prodEnv) ? (require $prodEnv) : [];

return [
    'app_name' => 'PYQLAB',
    'enable_pass_plans' => ENABLE_PASS_PLANS,
    'base_url' => $overrides['base_url'] ?? (getenv('APP_BASE_URL') !== false ? getenv('APP_BASE_URL') : '/pyq_ai'),
    'jwt_secret' => $overrides['jwt_secret'] ?? (getenv('PYQ_JWT_SECRET') ?: 'sankalp_pyq_super_secret_key_change_in_prod_2026'),
    'encryption_key' => $overrides['encryption_key'] ?? (getenv('MAIL_ENCRYPTION_KEY') ?: 'pyqlab_aes256_mail_secret_key_change_in_prod_2026'),
    'jwt_ttl_seconds' => 86400 * 7, // 7 days for mobile/web token
    'db' => [
        'host' => $overrides['db']['host'] ?? (getenv('DB_HOST') ?: '127.0.0.1'),
        'port' => $overrides['db']['port'] ?? (getenv('DB_PORT') ?: '3306'),
        'name' => $overrides['db']['name'] ?? (getenv('DB_NAME') ?: 'pyq_ai'),
        'user' => $overrides['db']['user'] ?? (getenv('DB_USER') ?: 'root'),
        'pass' => $overrides['db']['pass'] ?? (getenv('DB_PASS') ?: ''),
        'charset' => 'utf8mb4',
    ],
];
