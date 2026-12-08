<?php
declare(strict_types=1);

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
