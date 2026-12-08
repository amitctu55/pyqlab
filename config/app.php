<?php
declare(strict_types=1);

return [
    'app_name' => 'PYQLAB',
    'base_url' => '/pyq_ai',
    'jwt_secret' => getenv('PYQ_JWT_SECRET') ?: 'sankalp_pyq_super_secret_key_change_in_prod_2026',
    'jwt_ttl_seconds' => 86400 * 7, // 7 days for mobile/web token
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'pyq_ai',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
];
