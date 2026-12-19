<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = requireAdminAuth();

$targetId = isset($_GET['id']) ? (int) $_GET['id'] : (int) $adminUser['id'];
if ($targetId <= 0) {
    $targetId = (int) $adminUser['id'];
}
$isOwnProfile = ($targetId === (int) $adminUser['id']);
$canManageStaff = has_permission('rbac.edit') || (($adminUser['role_slug'] ?? '') === 'super_admin');

if (!$isOwnProfile && !has_permission('rbac.view')) {
    renderAdmin403Page('rbac.view');
}

// Fetch target staff member (exclude Student accounts)
$stStmt = $pdo->prepare(
    'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.status, u.last_login_at, u.created_at,
            r.name AS role_name, r.slug AS role_slug
     FROM users u
     JOIN roles r ON r.id = u.role_id
     WHERE u.id = ? AND r.slug != "student"
     LIMIT 1'
);
$stStmt->execute([$targetId]);
$staffUser = $stStmt->fetch();

if (!$staffUser) {
    http_response_code(404);
    $pageTitle = 'Staff Not Found — PYQLAB Admin';
    require_once __DIR__ . '/includes/admin_header.php';
    echo '<div class="rounded-2xl bg-white border border-slate-200 p-8 text-center space-y-3">'
        . '<h2 class="text-lg font-extrabold text-navy">Staff Account Not Found</h2>'
        . '<p class="text-xs text-slate-500">This account does not exist or is a Student account.</p>'
        . '<a href="rbac-staff.php" class="inline-block px-4 py-2 rounded-xl bg-navy text-white text-xs font-bold">&larr; Back to Staff Directory</a>'
        . '</div>';
    require_once __DIR__ . '/includes/admin_footer.php';
    exit;
}

$flashOk = $_SESSION['sp_flash'] ?? null;
$flashErr = $_SESSION['sp_err'] ?? null;
unset($_SESSION['sp_flash'], $_SESSION['sp_err']);

// Handle POST Actions with CSRF verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    if ($postedCsrf === '' || !hash_equals($csrfToken, $postedCsrf)) {
        $_SESSION['sp_err'] = 'Invalid CSRF token.';
        header('Location: staff-profile.php?id=' . $targetId);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'update_own_profile' && $isOwnProfile) {
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            if ($fullName === '') {
                throw new RuntimeException('Full Name is required.');
            }
            $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?')
                ->execute([$fullName, $phone !== '' ? $phone : null, $targetId]);
            $_SESSION['sp_flash'] = 'Your profile details were updated.';
        } elseif ($action === 'change_own_password' && $isOwnProfile) {
            $curr = (string) ($_POST['current_password'] ?? '');
            $next = (string) ($_POST['new_password'] ?? '');
            if (strlen($next) < 6) {
                throw new RuntimeException('New password must be at least 6 characters.');
            }
            $pwStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $pwStmt->execute([$targetId]);
            $hash = (string) $pwStmt->fetchColumn();
            if (!password_verify($curr, $hash)) {
                throw new RuntimeException('Current password is incorrect.');
            }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($next, PASSWORD_DEFAULT), $targetId]);
            $_SESSION['sp_flash'] = 'Password changed successfully.';
        } elseif ($action === 'admin_update_staff' && $canManageStaff) {
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $newRoleId = (int) ($_POST['role_id'] ?? $staffUser['role_id']);
            $newStatus = ($_POST['status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';
            if ($fullName === '') {
                throw new RuntimeException('Full Name is required.');
            }
            // Prevent assigning Student role from Staff Profile
            $rChk = $pdo->prepare('SELECT slug FROM roles WHERE id = ? LIMIT 1');
            $rChk->execute([$newRoleId]);
            $rSlug = (string) $rChk->fetchColumn();
            if ($rSlug === '' || $rSlug === 'student') {
                throw new RuntimeException('Invalid staff role selected.');
            }
            $curRoleStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
            $curRoleStmt->execute([$targetId]);
            $curRoleSlug = (string) $curRoleStmt->fetchColumn();
            if (($rSlug === 'super_admin' || $curRoleSlug === 'super_admin') && ($adminUser['role_slug'] ?? '') !== 'super_admin') {
                throw new RuntimeException('Only Super Admin can assign or modify Super Admin accounts.');
            }
            $pdo->prepare('UPDATE users SET full_name = ?, phone = ?, role_id = ?, status = ? WHERE id = ?')
                ->execute([$fullName, $phone !== '' ? $phone : null, $newRoleId, $newStatus, $targetId]);
            logAudit($pdo, (int) $adminUser['id'], 'staff.updated', 'user', (string) $targetId, ['role_id' => $newRoleId, 'status' => $newStatus]);
            $_SESSION['sp_flash'] = 'Staff details & role updated.';
        } elseif ($action === 'admin_reset_password' && $canManageStaff) {
            $newPwd = trim((string) ($_POST['new_password'] ?? ''));
            if (strlen($newPwd) < 6) {
                $newPwd = 'Password@123';
            }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($newPwd, PASSWORD_DEFAULT), $targetId]);
            logAudit($pdo, (int) $adminUser['id'], 'staff.password_reset', 'user', (string) $targetId, []);
            $_SESSION['sp_flash'] = 'Staff password reset to "' . $newPwd . '".';
        }
    } catch (Throwable $e) {
        $_SESSION['sp_err'] = $e->getMessage();
    }

    header('Location: staff-profile.php?id=' . $targetId);
    exit;
}

// Fetch Role Permissions grouped by module
$permStmt = $pdo->prepare(
    'SELECT p.module, p.action, p.slug, p.description
     FROM permissions p
     JOIN role_permissions rp ON rp.permission_id = p.id
     WHERE rp.role_id = ?
     ORDER BY p.module ASC, p.id ASC'
);
$permStmt->execute([$staffUser['role_id']]);
$permsByModule = [];
$totalPermCount = 0;
foreach ($permStmt->fetchAll() as $pr) {
    $permsByModule[(string) $pr['module']][] = $pr;
    $totalPermCount++;
}

// Fetch Staff Roles list (excluding student) for Super Admin role selector
$staffRoles = $pdo->query('SELECT id, name, slug FROM roles WHERE slug != "student" ORDER BY id ASC')->fetchAll();

// Fetch Activity / Work Summary for this staff account
$auditCount = 0;
$recentActivity = [];
$pyqsCreated = 0;
$disputesReviewed = 0;
try {
    $acStmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE user_id = ?');
    $acStmt->execute([$targetId]);
    $auditCount = (int) $acStmt->fetchColumn();

    $alStmt = $pdo->prepare('SELECT action, entity_type, entity_id, created_at FROM audit_logs WHERE user_id = ? ORDER BY id DESC LIMIT 8');
    $alStmt->execute([$targetId]);
    $recentActivity = $alStmt->fetchAll();

    $pqStmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE created_by = ?');
    $pqStmt->execute([$targetId]);
    $pyqsCreated = (int) $pqStmt->fetchColumn();

    $drStmt = $pdo->prepare('SELECT COUNT(*) FROM question_reports WHERE resolved_by = ?');
    $drStmt->execute([$targetId]);
    $disputesReviewed = (int) $drStmt->fetchColumn();
} catch (Throwable) {}

$nameParts = preg_split('/\s+/', trim((string) $staffUser['full_name'])) ?: ['ST'];
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$isActive = ($staffUser['status'] ?? '') === 'active';

$pageTitle = htmlspecialchars((string) $staffUser['full_name'], ENT_QUOTES, 'UTF-8') . ' — Staff Profile';
$activeNav = $isOwnProfile ? 'my-profile-password.php' : 'rbac-staff.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
  <div>
    <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Staff Profile &amp; Workspace</div>
    <h1 class="text-2xl font-extrabold text-navy"><?= htmlspecialchars((string) $staffUser['full_name'], ENT_QUOTES, 'UTF-8') ?></h1>
  </div>
  <div class="flex items-center gap-2 text-xs">
    <?php if (has_permission('rbac.view')): ?>
      <a href="rbac-staff.php" class="rounded-xl border border-slate-200 bg-white px-4 py-2 font-bold text-navy hover:bg-slate-50">
        &larr; Staff Directory
      </a>
    <?php endif; ?>
    <a href="dashboard.php" class="rounded-xl bg-navy px-4 py-2 font-bold text-white hover:bg-emerald-900">
      Dashboard
    </a>
  </div>
</div>

<?php if ($flashOk): ?>
  <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">
    <?= htmlspecialchars((string) $flashOk, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>
<?php if ($flashErr): ?>
  <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800">
    <?= htmlspecialchars((string) $flashErr, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<div class="space-y-6">
  <!-- 1. Profile Header Card -->
  <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm flex flex-wrap items-center justify-between gap-5">
    <div class="flex items-center gap-4 min-w-0">
      <div class="w-16 h-16 rounded-2xl bg-[#0A3D2E] text-white font-extrabold text-xl flex items-center justify-center shrink-0">
        <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
      </div>
      <div class="space-y-1 min-w-0">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-lg sm:text-xl font-extrabold text-navy"><?= htmlspecialchars((string) $staffUser['full_name'], ENT_QUOTES, 'UTF-8') ?></h2>
          <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-navy text-[11px] font-extrabold">
            <?= htmlspecialchars((string) $staffUser['role_name'], ENT_QUOTES, 'UTF-8') ?>
          </span>
          <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold <?= $isActive ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700' ?>">
            <?= $isActive ? 'Active' : 'Inactive' ?>
          </span>
        </div>
        <div class="text-xs text-slate-600 flex flex-wrap gap-x-4 gap-y-1">
          <span>Email: <strong><?= htmlspecialchars((string) $staffUser['email'], ENT_QUOTES, 'UTF-8') ?></strong></span>
          <span>Phone: <strong><?= htmlspecialchars((string) ($staffUser['phone'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></strong></span>
          <span>Last Login: <strong><?= !empty($staffUser['last_login_at']) ? htmlspecialchars((string) $staffUser['last_login_at'], ENT_QUOTES, 'UTF-8') : 'Never' ?></strong></span>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap gap-3 text-center text-xs">
      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-2.5">
        <div class="text-[10px] font-bold uppercase text-slate-400">Permissions</div>
        <div class="text-lg font-black text-navy"><?= $totalPermCount ?></div>
      </div>
      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-2.5">
        <div class="text-[10px] font-bold uppercase text-slate-400">Audit Actions</div>
        <div class="text-lg font-black text-saffron"><?= $auditCount ?></div>
      </div>
    </div>
  </section>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- 2. Assigned Permissions Matrix -->
    <section class="lg:col-span-7 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
      <div class="border-b border-slate-100 pb-3 flex items-center justify-between">
        <div>
          <h3 class="text-base font-extrabold text-navy">Assigned Permissions Matrix</h3>
          <p class="text-xs text-slate-500">Modules and actions granted to <strong><?= htmlspecialchars((string) $staffUser['role_name'], ENT_QUOTES, 'UTF-8') ?></strong></p>
        </div>
        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold"><?= count($permsByModule) ?> Module(s)</span>
      </div>

      <?php if (empty($permsByModule)): ?>
        <div class="py-8 text-center text-xs text-slate-400">No permissions assigned to this role.</div>
      <?php else: ?>
        <div class="grid sm:grid-cols-2 gap-3 text-xs">
          <?php foreach ($permsByModule as $mod => $pList): ?>
            <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 space-y-2">
              <div class="font-extrabold uppercase tracking-wider text-[11px] text-navy">
                <?= htmlspecialchars(str_replace('_', ' ', $mod), ENT_QUOTES, 'UTF-8') ?>
              </div>
              <div class="flex flex-wrap gap-1.5">
                <?php foreach ($pList as $pItem): ?>
                  <span class="px-2 py-0.5 rounded-md bg-white border border-emerald-200 text-emerald-800 text-[10px] font-bold uppercase">
                    <?= htmlspecialchars((string) $pItem['action'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- 3. Quick Actions & Work Summary -->
    <div class="lg:col-span-5 space-y-6">
      <!-- Quick Actions -->
      <?php if ($canManageStaff && !$isOwnProfile): ?>
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
          <h3 class="text-base font-extrabold text-navy border-b border-slate-100 pb-3">Super Admin Quick Actions</h3>
          <form method="POST" data-lock-form="true" data-lock-label="✎ Edit Staff Details" class="space-y-3 text-xs">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="admin_update_staff">
            <div>
              <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Full Name</label>
              <input name="full_name" required value="<?= htmlspecialchars((string) $staffUser['full_name'], ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Phone</label>
              <input name="phone" value="<?= htmlspecialchars((string) ($staffUser['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2">
            </div>
            <div class="grid grid-cols-2 gap-2.5">
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Assigned Role</label>
                <select name="role_id" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 bg-white font-bold">
                  <?php foreach ($staffRoles as $sr): ?>
                    <option value="<?= (int) $sr['id'] ?>" <?= (int) $sr['id'] === (int) $staffUser['role_id'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars((string) $sr['name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Account Status</label>
                <select name="status" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 bg-white font-bold">
                  <option value="active" <?= $isActive ? 'selected' : '' ?>>Active</option>
                  <option value="suspended" <?= !$isActive ? 'selected' : '' ?>>Inactive / Suspended</option>
                </select>
              </div>
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold">Save Changes</button>
          </form>

          <form method="POST" onsubmit="return confirm('Reset this staff member password?');" class="pt-3 border-t border-slate-100 flex gap-2 text-xs">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="admin_reset_password">
            <input name="new_password" placeholder="New password (default: Password@123)" class="flex-1 rounded-xl border border-slate-200 px-3 py-2">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold shrink-0">Reset Pass</button>
          </form>
        </section>
      <?php elseif ($isOwnProfile): ?>
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
          <h3 class="text-base font-extrabold text-navy border-b border-slate-100 pb-3">Update My Profile &amp; Password</h3>
          <form method="POST" data-lock-form="true" data-lock-label="✎ Edit My Profile" class="space-y-3 text-xs">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="update_own_profile">
            <div>
              <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Full Name *</label>
              <input name="full_name" required value="<?= htmlspecialchars((string) $staffUser['full_name'], ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Phone</label>
              <input name="phone" value="<?= htmlspecialchars((string) ($staffUser['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold">Update Profile Info</button>
          </form>

          <form method="POST" class="pt-3 border-t border-slate-100 space-y-2.5 text-xs">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="change_own_password">
            <div class="font-bold text-slate-700">Change Password</div>
            <input type="password" name="current_password" required placeholder="Current Password" class="w-full rounded-xl border border-slate-200 px-3 py-2">
            <input type="password" name="new_password" required minlength="6" placeholder="New Password (min 6 chars)" class="w-full rounded-xl border border-slate-200 px-3 py-2">
            <button type="submit" class="w-full py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold">Change Password</button>
          </form>
        </section>
      <?php endif; ?>

      <!-- Role Activity Summary -->
      <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-3">
        <h3 class="text-base font-extrabold text-navy border-b border-slate-100 pb-2">Activity &amp; Work Summary</h3>
        <div class="grid grid-cols-2 gap-2.5 text-xs">
          <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
            <div class="text-[10px] font-bold uppercase text-slate-400">PYQs Created</div>
            <div class="text-lg font-black text-navy"><?= $pyqsCreated ?></div>
          </div>
          <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
            <div class="text-[10px] font-bold uppercase text-slate-400">Disputes Resolved</div>
            <div class="text-lg font-black text-emerald-700"><?= $disputesReviewed ?></div>
          </div>
        </div>
        <div class="space-y-1.5 pt-2 text-xs">
          <div class="text-[11px] font-bold uppercase text-slate-400">Recent Audit Activity</div>
          <?php if (empty($recentActivity)): ?>
            <div class="text-slate-400 py-2">No recent activity logged yet.</div>
          <?php else: ?>
            <?php foreach ($recentActivity as $act): ?>
              <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                <span class="font-bold text-navy"><?= htmlspecialchars((string) $act['action'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $act['created_at'], ENT_QUOTES, 'UTF-8') ?></span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
