<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

if ($sessionUser && ($sessionUser['status'] ?? '') === 'active' && ($sessionUser['role_slug'] ?? '') !== 'student') {
    header('Location: ' . getDashboardUrlByRole((string) $sessionUser['role_slug']));
    exit;
}

header('Location: ' . ADMIN_URL . '/login.php');
exit;
