<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$sessionUser = null;
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare(
        'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.status, r.name AS role_name, r.slug AS role_slug
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $sessionUser = $stmt->fetch() ?: null;

    if ($sessionUser) {
        $pStmt = $pdo->prepare(
            'SELECT p.slug FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = ?'
        );
        $pStmt->execute([$sessionUser['role_id']]);
        $sessionUser['permissions'] = $pStmt->fetchAll(PDO::FETCH_COLUMN);
        $_SESSION['role_slug'] = $sessionUser['role_slug'];
    }
}

function requireAdminAuth(): array
{
    global $sessionUser;
    if (!$sessionUser || ($sessionUser['status'] ?? '') !== 'active') {
        header('Location: ' . ADMIN_URL . '/login.php');
        exit;
    }
    if (($sessionUser['role_slug'] ?? '') === 'student') {
        header('Location: ' . BASE_URL . '/student.php');
        exit;
    }
    return $sessionUser;
}

function require_admin_page(?string $permission = null): array
{
    $user = requireAdminAuth();
    if ($permission !== null && ($user['role_slug'] ?? '') !== 'super_admin') {
        $perms = $user['permissions'] ?? [];
        if (!in_array($permission, $perms, true)) {
            http_response_code(403);
            exit('Forbidden: missing permission ' . htmlspecialchars($permission, ENT_QUOTES, 'UTF-8'));
        }
    }
    return $user;
}

function requireStudentAuth(): array
{
    if (!empty($_SESSION['student'])) {
        return $_SESSION['student'];
    }
    global $sessionUser;
    if ($sessionUser && ($sessionUser['status'] ?? '') === 'active') {
        $_SESSION['student'] = [
            'id' => (int) $sessionUser['id'],
            'full_name' => $sessionUser['full_name'],
            'email' => $sessionUser['email'],
            'phone' => $sessionUser['phone'] ?? '',
            'role_slug' => $sessionUser['role_slug'] ?? 'student',
            'role_name' => $sessionUser['role_name'] ?? 'Student',
        ];
        return $_SESSION['student'];
    }
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

function hasAdminPerm(?array $user, string $perm): bool
{
    if (!$user) {
        return false;
    }
    if (($user['role_slug'] ?? '') === 'super_admin') {
        return true;
    }
    return in_array($perm, $user['permissions'] ?? [], true);
}
