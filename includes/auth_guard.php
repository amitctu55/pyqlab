<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
pyqlab_start_session();

$csrfToken = pyqlab_csrf_token();

// Resolve Staff/Admin session strictly from `staff_id`
$sessionUser = null;
$staffCandidateId = !empty($_SESSION['staff_id']) ? (int) $_SESSION['staff_id'] : 0;

if ($staffCandidateId > 0) {
    $stmt = $pdo->prepare(
        'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.status, u.last_login_at,
                r.name AS role_name, r.slug AS role_slug
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? LIMIT 1'
    );
    $stmt->execute([$staffCandidateId]);
    $row = $stmt->fetch() ?: null;

    if ($row && ($row['role_slug'] ?? '') !== 'student') {
        $pStmt = $pdo->prepare(
            'SELECT p.slug FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = ?'
        );
        $pStmt->execute([$row['role_id']]);
        $perms = $pStmt->fetchAll(PDO::FETCH_COLUMN);
        $row['permissions'] = $perms;
        $sessionUser = $row;

        $_SESSION['staff_id'] = (int) $row['id'];
        $_SESSION['staff_role'] = (string) $row['role_slug'];
        $_SESSION['staff_permissions'] = $perms;
        $_SESSION['role_slug'] = (string) $row['role_slug'];
    }
}

function getDashboardUrlByRole(string $role): string
{
    $r = strtolower(trim($role));
    return match ($r) {
        'super_admin', 'admin', 'sub_admin', 'sme', 'moderator', 'support' => ADMIN_URL . '/dashboard.php',
        'mentor' => BASE_URL . '/mentor.php',
        'student', 'user' => BASE_URL . '/student.php',
        default => BASE_URL . '/index.php',
    };
}

function requireAdminAuth(): array
{
    global $sessionUser;
    if (!$sessionUser || ($sessionUser['status'] ?? '') !== 'active') {
        header('Location: ' . ADMIN_URL . '/login.php?auth_error=session_expired');
        exit;
    }
    if (($sessionUser['role_slug'] ?? '') === 'student') {
        header('Location: ' . getDashboardUrlByRole('student'));
        exit;
    }
    return $sessionUser;
}

function requireRole(array $allowedRoles, ?string $permission = null): array
{
    $user = requireAdminAuth();
    $normalized = array_map(static fn($r) => strtolower(trim((string) $r)), $allowedRoles);
    $roleSlug = strtolower(trim((string) ($user['role_slug'] ?? '')));
    if (!in_array($roleSlug, $normalized, true)) {
        renderAdmin403Page($permission ?? ('role:' . implode('|', $normalized)));
    }
    if ($permission !== null && $roleSlug !== 'super_admin') {
        $perms = $user['permissions'] ?? [];
        if (!in_array($permission, $perms, true)) {
            renderAdmin403Page($permission);
        }
    }
    return $user;
}

function renderAdmin403Page(string $missingPerm = ''): void
{
    http_response_code(403);
    $safePerm = htmlspecialchars($missingPerm, ENT_QUOTES, 'UTF-8');
    $dashUrl = htmlspecialchars(ADMIN_URL . '/dashboard.php', ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
        . '<title>403 — Access Restricted | PYQLAB Admin</title><script src="https://cdn.tailwindcss.com"></script></head>'
        . '<body class="min-h-screen bg-[#F8FAFC] flex items-center justify-center p-4 font-sans">'
        . '<div class="max-w-md w-full bg-white rounded-2xl border border-slate-200 p-8 text-center shadow-lg space-y-4">'
        . '<div class="w-12 h-12 mx-auto rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center text-xl font-extrabold">403</div>'
        . '<h1 class="text-xl font-extrabold text-[#0A3D2E]">Access Restricted</h1>'
        . '<p class="text-xs sm:text-sm text-slate-600">Your current staff role does not have permission to open this module'
        . ($safePerm !== '' ? ' (<code class="px-1.5 py-0.5 rounded bg-slate-100 text-rose-700 font-mono">' . $safePerm . '</code>)' : '')
        . '.</p>'
        . '<a href="' . $dashUrl . '" class="inline-block px-5 py-2.5 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white text-xs font-extrabold transition">&larr; Back to Dashboard</a>'
        . '</div></body></html>';
    exit;
}

function require_admin_page(?string $permission = null): array
{
    $user = requireAdminAuth();
    if ($permission !== null && ($user['role_slug'] ?? '') !== 'super_admin') {
        $perms = $user['permissions'] ?? [];
        if (!in_array($permission, $perms, true)) {
            renderAdmin403Page($permission);
        }
    }
    return $user;
}

function requireStudentAuth(): array
{
    if (!empty($_SESSION['student'])) {
        return $_SESSION['student'];
    }
    global $pdo;
    $stuId = !empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : 0;
    if ($stuId > 0) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.status, r.name AS role_name, r.slug AS role_slug
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = "active" AND r.slug = "student" LIMIT 1'
        );
        $stmt->execute([$stuId]);
        $stu = $stmt->fetch();
        if ($stu) {
            $_SESSION['student_id'] = (int) $stu['id'];
            $_SESSION['student'] = [
                'id' => (int) $stu['id'],
                'full_name' => $stu['full_name'],
                'email' => $stu['email'],
                'phone' => $stu['phone'] ?? '',
                'role_slug' => 'student',
                'role_name' => $stu['role_name'] ?? 'Student',
            ];
            return $_SESSION['student'];
        }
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
