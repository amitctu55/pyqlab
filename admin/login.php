<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

$authErrParam = trim((string) ($_GET['auth_error'] ?? ''));
if ($authErrParam !== 'session_expired' && $sessionUser && ($sessionUser['status'] ?? '') === 'active' && ($sessionUser['role_slug'] ?? '') !== 'student') {
    header('Location: ' . getDashboardUrlByRole((string) $sessionUser['role_slug']));
    exit;
}

$authNotice = '';
$authNoticeType = 'info';
if ($authErrParam === 'session_expired') {
    $authNotice = 'Your admin session expired or requires sign-in. Please log in to continue.';
    $authNoticeType = 'warn';
} elseif (!empty($_GET['logged_out'])) {
    $authNotice = 'You have been signed out of the Admin Panel.';
    $authNoticeType = 'ok';
} elseif (!empty($_SESSION['student_id'])) {
    $authNotice = 'You are currently signed in as a Student. Please use a Staff / Admin account to access the Admin Panel.';
    $authNoticeType = 'warn';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>PYQLAB Admin — Staff &amp; Super Admin Sign In</title>
  <link rel="icon" type="image/png" href="../assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
  </style>
</head>
<body class="min-h-screen bg-[#081833] flex items-center justify-center p-4">
  <div class="w-full max-w-md bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl overflow-hidden">
    <div class="p-6 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between">
      <div class="flex items-center gap-3">
        <img src="../assets/images/favicon.png" alt="PYQLAB" class="w-9 h-9 rounded-lg bg-white border border-[#E2E8F0] p-1 object-contain">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-wider text-[#0095E8]">STAFF &amp; RBAC PORTAL</div>
          <h1 class="text-lg font-extrabold text-[#0F172A]">PYQLAB Admin Sign In</h1>
        </div>
      </div>
      <a href="<?= htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') ?>" class="text-xs font-bold text-[#475569] hover:text-[#0F172A]">&larr; Public Site</a>
    </div>

    <?php if ($authNotice !== ''): ?>
      <div class="mx-6 mt-5 rounded-xl px-4 py-2.5 text-xs font-bold <?= $authNoticeType === 'ok' ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-amber-50 border border-amber-200 text-amber-800' ?>">
        <?= htmlspecialchars($authNotice, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <form id="adminLoginForm" class="p-6 space-y-4">
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1.5">Staff Email or Mobile</label>
        <input type="text" id="staffIdentifier" required placeholder="admin@pyqlab.in"
          class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0095E8] outline-none text-sm text-[#0F172A]">
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1.5">Password</label>
        <input type="password" id="staffPassword" required placeholder="••••••••"
          class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0095E8] outline-none text-sm text-[#0F172A]">
      </div>
      <button type="submit" id="adminLoginBtn"
        class="w-full py-3 rounded-xl bg-[#0095E8] hover:bg-[#0284C7] text-white font-bold text-sm transition">
        Sign In to Admin Panel
      </button>
    </form>
  </div>

  <script>window.PYQLAB_BASE_PREFIX = '../';</script>
  <script src="../assets/js/api.js"></script>
  <script>
    // If PHP rendered login.php, there is no active server session; clear any stale client token to prevent redirect loops.
    if (window.Auth) {
      Auth.clear();
    }

    document.getElementById('adminLoginForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('adminLoginBtn');
      btn.disabled = true;
      btn.textContent = 'Signing in...';
      try {
        const res = await apiFetch('auth/login', {
          method: 'POST',
          body: {
            identifier: document.getElementById('staffIdentifier').value.trim(),
            password: document.getElementById('staffPassword').value,
            login_type: 'staff',
          }
        });
        if (!res.user || res.user.role_slug === 'student') {
          throw new Error('Student accounts cannot access the Admin Panel. Please use the Student Login.');
        }
        Auth.setSession(res.token, res.user);
        showToast(`Welcome, ${res.user.full_name}!`);
        setTimeout(() => { window.location.href = res.redirect || <?= json_encode(ADMIN_URL . '/dashboard.php') ?>; }, 350);
      } catch (err) {
        showToast(err.message || 'Login failed', 'error');
        btn.disabled = false;
        btn.textContent = 'Sign In to Admin Panel';
      }
    });
  </script>
</body>
</html>
