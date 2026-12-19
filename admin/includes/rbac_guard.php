<?php
declare(strict_types=1);

/**
 * Reusable RBAC Permission Guard for PYQLAB Admin pages.
 * Renders a clean 403 Access Restricted page when a staff member lacks the required permission.
 */
require_once __DIR__ . '/../../includes/auth_guard.php';

if (!function_exists('has_permission')) {
    function has_permission(string $permission): bool
    {
        global $sessionUser;
        return hasAdminPerm($sessionUser, $permission);
    }
}

if (!function_exists('require_permission')) {
    function require_permission(string $permission): array
    {
        return require_admin_page($permission);
    }
}
