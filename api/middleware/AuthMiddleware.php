<?php
declare(strict_types=1);

class AuthMiddleware
{
    public static function authenticate(PDO $pdo, array $config, bool $preferStaff = false): array
    {
        $token = self::extractBearerToken();
        $userId = null;

        if ($token) {
            $payload = verifyJwt($token, $config['jwt_secret']);
            if ($payload && isset($payload['sub'])) {
                $userId = (int) $payload['sub'];
            }
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            if ($preferStaff) {
                if (!empty($_SESSION['staff_id'])) {
                    $userId = (int) $_SESSION['staff_id'];
                } elseif (!empty($_SESSION['user_id']) && ($_SESSION['role_slug'] ?? 'student') !== 'student') {
                    $userId = (int) $_SESSION['user_id'];
                }
            } else {
                if (!empty($_SESSION['user_id'])) {
                    $userId = (int) $_SESSION['user_id'];
                } elseif (!empty($_SESSION['staff_id'])) {
                    $userId = (int) $_SESSION['staff_id'];
                } elseif (!empty($_SESSION['student_id'])) {
                    $userId = (int) $_SESSION['student_id'];
                }
            }
        }

        if (!$userId) {
            errorResponse('Authentication required. Please log in.', 401);
        }

        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.preferred_exam, u.preferred_lang, u.status,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = ?'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            errorResponse('User account not found.', 401);
        }
        if ($user['status'] !== 'active') {
            errorResponse('Your account is currently ' . $user['status'] . '. Contact support.', 403);
        }

        $permStmt = $pdo->prepare(
            'SELECT p.slug
             FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?'
        );
        $permStmt->execute([$user['role_id']]);
        $user['permissions'] = $permStmt->fetchAll(PDO::FETCH_COLUMN);

        return $user;
    }

    public static function authenticateStaff(PDO $pdo, array $config): array
    {
        $user = self::authenticate($pdo, $config, true);
        if (($user['role_slug'] ?? 'student') === 'student') {
            errorResponse('Admin or staff authorization required.', 403);
        }
        return $user;
    }

    public static function requirePermission(array $user, string $permissionSlug): void
    {
        if ($user['role_slug'] === 'super_admin') {
            return;
        }
        if (!in_array($permissionSlug, $user['permissions'], true)) {
            errorResponse("Access denied. Missing permission: {$permissionSlug}", 403);
        }
    }

    public static function requireAnyPermission(array $user, array $permissionSlugs): void
    {
        if ($user['role_slug'] === 'super_admin') {
            return;
        }
        foreach ($permissionSlugs as $slug) {
            if (in_array($slug, $user['permissions'], true)) {
                return;
            }
        }
        errorResponse('Access denied. Insufficient RBAC permissions.', 403);
    }

    private static function extractBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if (!$header && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }

        if (preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }
}
