<?php
declare(strict_types=1);

if (!defined('BASE_URL')) {
    define('BASE_URL', '/pyq_ai');
}
if (!defined('ADMIN_URL')) {
    define('ADMIN_URL', '/pyq_ai/admin');
}

require_once __DIR__ . '/database.php';

$pdo = Database::getConnection();
