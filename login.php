<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/ReferralService.php';
ReferralService::captureReferralFromRequest();
$capturedRefCode = ReferralService::getCapturedReferralCode();

if ($sessionUser && ($sessionUser['status'] ?? '') === 'active' && ($sessionUser['role_slug'] ?? '') !== 'student') {
    header('Location: ' . getDashboardUrlByRole((string) $sessionUser['role_slug']));
    exit;
}

if (!empty($_SESSION['student']) || !empty($_SESSION['student_id'])) {
    header('Location: ' . getDashboardUrlByRole('student'));
    exit;
}

$authError = '';
$authSuccess = '';
$activeTab = (($_GET['tab'] ?? '') === 'register' || (!empty($_GET['ref']) && ($_GET['tab'] ?? '') !== 'login')) ? 'register' : 'login';

// Native PHP POST fallback handler (works even if JS/fetch is interrupted)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = trim((string) ($_POST['action'] ?? ''));
    if ($postAction === 'register') {
        $activeTab = 'register';
        $fullName = trim((string) ($_POST['register_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['register_email'] ?? '')));
        $password = (string) ($_POST['register_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $authError = 'Valid full name, email address, and password (min 6 characters) are required.';
        } elseif ($confirmPassword !== '' && $password !== $confirmPassword) {
            $authError = 'Passwords do not match.';
        } else {
            try {
                $pdo->beginTransaction();
                $exists = $pdo->prepare('SELECT id, status FROM users WHERE LOWER(email) = ? LIMIT 1 FOR UPDATE');
                $exists->execute([$email]);
                $existingRow = $exists->fetch();
                if ($existingRow && ($existingRow['status'] ?? '') !== 'pending') {
                    $pdo->rollBack();
                    $authError = 'Email already registered. Please sign in instead.';
                } else {
                    $studentRoleId = (int) ($pdo->query('SELECT id FROM roles WHERE slug = "student" LIMIT 1')->fetchColumn() ?: 6);
                    $pwdHash = password_hash($password, PASSWORD_DEFAULT);
                    if ($existingRow) {
                        $userId = (int) $existingRow['id'];
                        $pdo->prepare('UPDATE users SET role_id = ?, full_name = ?, password_hash = ?, status = "active" WHERE id = ?')
                            ->execute([$studentRoleId, $fullName, $pwdHash, $userId]);
                    } else {
                        $ins = $pdo->prepare(
                            'INSERT INTO users (role_id, full_name, email, password_hash, preferred_exam, preferred_lang, status)
                             VALUES (?, ?, ?, ?, "UPSC", "en", "active")'
                        );
                        $ins->execute([$studentRoleId, $fullName, $email, $pwdHash]);
                        $userId = (int) $pdo->lastInsertId();
                    }
                    $pdo->commit();
                    ReferralService::applySignupReferral($pdo, $userId, $email, null, trim((string) ($_POST['referral_code'] ?? '')));

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['role_slug'] = 'student';
                    $_SESSION['student_id'] = $userId;
                    $_SESSION['student'] = [
                        'id' => $userId,
                        'full_name' => $fullName,
                        'email' => $email,
                        'phone' => '',
                        'role_slug' => 'student',
                        'role_name' => 'Student',
                    ];
                    header('Location: ' . getDashboardUrlByRole('student'));
                    exit;
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Student register error: ' . $e->getMessage());
                $authError = 'Unable to create account right now. Please try again.';
            }
        }
    } elseif ($postAction === 'login') {
        $activeTab = 'login';
        $identifier = trim((string) ($_POST['login_identifier'] ?? ''));
        $password = (string) ($_POST['login_password'] ?? '');
        $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if ($identifier === '' || $password === '') {
            $authError = 'Email/Mobile and password are required.';
        } elseif (pyqlab_is_login_rate_limited($pdo, $identifier, $clientIp)) {
            $authError = 'Too many failed login attempts. Please wait 15 minutes and try again.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'SELECT u.id, u.full_name, u.email, u.phone, u.password_hash, u.status, r.slug AS role_slug, r.name AS role_name
                     FROM users u JOIN roles r ON r.id = u.role_id
                     WHERE (u.email = ? OR u.phone = ?) LIMIT 1'
                );
                $stmt->execute([$identifier, $identifier]);
                $u = $stmt->fetch();
                if (!$u || !password_verify($password, (string) $u['password_hash'])) {
                    pyqlab_record_login_failure($pdo, $identifier, $clientIp);
                    $authError = 'Invalid email/mobile or password.';
                } elseif (($u['status'] ?? 'active') !== 'active') {
                    $authError = 'Your account is currently inactive.';
                } elseif (($u['role_slug'] ?? '') !== 'student') {
                    $authError = 'Staff & Admin accounts must sign in through the Admin Login (admin/login.php).';
                } else {
                    pyqlab_clear_login_failures($pdo, $identifier, $clientIp);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $u['id'];
                    $_SESSION['role_slug'] = 'student';
                    $_SESSION['student_id'] = (int) $u['id'];
                    $_SESSION['student'] = [
                        'id' => (int) $u['id'],
                        'full_name' => $u['full_name'],
                        'email' => $u['email'],
                        'phone' => $u['phone'] ?? '',
                        'role_slug' => 'student',
                        'role_name' => $u['role_name'] ?? 'Student',
                    ];
                    header('Location: ' . getDashboardUrlByRole('student'));
                    exit;
                }
            } catch (Throwable $e) {
                error_log('Student login error: ' . $e->getMessage());
                $authError = 'Unable to sign in right now. Please try again.';
            }
        }
    }
}

$pageTitle = 'Student Sign In & Registration — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';
?>

<main class="flex-1 flex items-center justify-center px-4 py-12 sm:py-16">
  <div class="w-full max-w-md bg-white rounded-3xl border border-[#E2E8F0] card-elevation overflow-hidden">
    <div class="p-6 bg-[#F8FAFC] border-b border-[#E2E8F0]">
      <span class="inline-block px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[11px] font-bold uppercase tracking-[0.06em]">
        STUDENT PORTAL
      </span>
      <h1 class="text-2xl font-extrabold text-[#0F172A] mt-2" id="authHeading">
        <?= $activeTab === 'register' ? 'Create Student Account' : 'Sign In to PYQLAB' ?>
      </h1>
      <p class="text-xs text-[#475569] mt-1">Access your mock tests, 2011–2026 PYQs, and All-India Rank analytics.</p>
    </div>

    <div class="p-6 space-y-4">
      <div class="grid grid-cols-2 bg-[#F1F5F9] p-1 rounded-xl border border-[#E2E8F0]">
        <button type="button" onclick="switchAuthMode('login')" id="btnModeLogin"
          class="py-2 rounded-lg text-xs font-bold <?= $activeTab === 'login' ? 'bg-white text-[#0F172A] border border-[#E2E8F0]' : 'text-[#475569] hover:text-[#0F172A]' ?> smooth-200">
          Student Login
        </button>
        <button type="button" onclick="switchAuthMode('register')" id="btnModeRegister"
          class="py-2 rounded-lg text-xs font-bold <?= $activeTab === 'register' ? 'bg-white text-[#0F172A] border border-[#E2E8F0]' : 'text-[#475569] hover:text-[#0F172A]' ?> smooth-200">
          Create Account
        </button>
      </div>

      <!-- Inline Error / Success Banner -->
      <div id="authAlertBanner" class="<?= ($authError || $authSuccess) ? '' : 'hidden' ?> rounded-xl p-3 text-xs font-bold <?= $authError ? 'bg-red-50 border border-red-200 text-red-700' : 'bg-emerald-50 border border-emerald-200 text-emerald-800' ?>">
        <?= htmlspecialchars($authError ?: $authSuccess, ENT_QUOTES, 'UTF-8') ?>
      </div>

      <form id="studentLoginForm" method="POST" action="" class="space-y-3.5 <?= $activeTab === 'register' ? 'hidden' : '' ?>">
        <input type="hidden" name="action" value="login">
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Email or Mobile</label>
          <input type="text" id="loginIdentifier" name="login_identifier" required placeholder="student@pyqlab.in"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Password</label>
          <input type="password" id="loginPassword" name="login_password" required placeholder="••••••••"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
        </div>
        <button type="submit" id="loginSubmitBtn" class="w-full py-3 rounded-xl accent-bg accent-cta-shadow text-white font-bold text-sm">
          Sign In &amp; Continue
        </button>
      </form>

      <form id="studentRegisterForm" method="POST" action="" class="space-y-3.5 <?= $activeTab === 'register' ? '' : 'hidden' ?>">
        <input type="hidden" name="action" value="register">
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Full Name</label>
          <input type="text" id="regName" name="register_name" required placeholder="Your Full Name"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Email Address</label>
          <input type="email" id="regEmail" name="register_email" required placeholder="you@example.com"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Password</label>
          <input type="password" id="regPassword" name="register_password" required minlength="6" placeholder="Min 6 characters"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Confirm Password</label>
          <input type="password" id="regConfirmPassword" name="confirm_password" required minlength="6" placeholder="Re-enter password"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Referral Code <span class="text-slate-400 font-semibold">(Optional)</span></label>
          <input type="text" id="regReferralCode" name="referral_code" maxlength="24"
            value="<?= htmlspecialchars($capturedRefCode, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Enter friend's referral code"
            class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm font-mono uppercase text-[#0F172A]">
        </div>
        <p class="text-[11px] text-[#64748B] leading-relaxed">
          By proceeding, you agree to our
          <a href="terms-and-conditions.php" class="font-bold text-[#0F172A] underline">Terms &amp; Conditions</a>
          and
          <a href="refund-policy.php" class="font-bold text-[#0F172A] underline">Refund Policy</a>.
        </p>
        <button type="submit" id="regSubmitBtn" class="w-full py-3 rounded-xl accent-bg accent-cta-shadow text-white font-bold text-sm">
          Create Free Account
        </button>
      </form>

      <div class="pt-3 border-t border-[#E2E8F0] flex items-center justify-between text-xs text-[#475569]">
        <span>Are you an Admin or Staff member?</span>
        <a href="admin/login.php" class="accent-text font-bold hover:underline">Admin Login &rarr;</a>
      </div>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
<script>
  function showAuthAlert(msg, isError = true) {
    const el = document.getElementById('authAlertBanner');
    el.textContent = msg;
    el.className = `rounded-xl p-3 text-xs font-bold ${isError ? 'bg-red-50 border border-red-200 text-red-700' : 'bg-emerald-50 border border-emerald-200 text-emerald-800'}`;
  }

  function switchAuthMode(mode) {
    const isReg = mode === 'register';
    document.getElementById('authAlertBanner').classList.add('hidden');
    document.getElementById('studentLoginForm').classList.toggle('hidden', isReg);
    document.getElementById('studentRegisterForm').classList.toggle('hidden', !isReg);
    document.getElementById('authHeading').textContent = isReg ? 'Create Student Account' : 'Sign In to PYQLAB';
    document.getElementById('btnModeLogin').className = !isReg
      ? 'py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200'
      : 'py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200';
    document.getElementById('btnModeRegister').className = isReg
      ? 'py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200'
      : 'py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200';
  }

  document.getElementById('studentLoginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('loginSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Signing In...';
    try {
      const res = await apiFetch('auth/login', {
        method: 'POST',
        body: {
          identifier: document.getElementById('loginIdentifier').value.trim(),
          password: document.getElementById('loginPassword').value,
          login_type: 'student',
        }
      });
      Auth.setSession(res.token, res.user);
      showAuthAlert(`Welcome back, ${res.user.full_name}! Redirecting...`, false);
      if (typeof showToast === 'function') showToast(`Welcome back, ${res.user.full_name}!`);
      setTimeout(() => { window.location.href = res.redirect || 'student.php'; }, 350);
    } catch (err) {
      showAuthAlert(err.message || 'Login failed', true);
      if (typeof showToast === 'function') showToast(err.message || 'Login failed', 'error');
      btn.disabled = false;
      btn.textContent = 'Sign In & Continue';
    }
  });

  let isRegisterSubmitting = false;
  document.getElementById('studentRegisterForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (isRegisterSubmitting) return;
    const pwd = document.getElementById('regPassword').value;
    const cpwd = document.getElementById('regConfirmPassword').value;
    if (pwd !== cpwd) {
      showAuthAlert('Passwords do not match. Please check and try again.', true);
      return;
    }
    isRegisterSubmitting = true;
    const btn = document.getElementById('regSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Creating Account...';
    try {
      const response = await fetch(`${API_BASE}${encodeURIComponent('auth/register')}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({
          full_name: document.getElementById('regName').value.trim(),
          email: document.getElementById('regEmail').value.trim(),
          password: pwd,
          confirm_password: cpwd,
          referral_code: document.getElementById('regReferralCode').value.trim(),
        })
      });
      const rawText = await response.text();
      let res;
      try {
        res = JSON.parse(rawText);
      } catch (parseErr) {
        console.error('Registration non-JSON response:', rawText);
        throw new Error('Unable to complete registration right now. Please try again.');
      }
      if (!response.ok || res.success === false) {
        throw new Error(res.error || res.message || `Registration failed (${response.status})`);
      }
      Auth.setSession(res.token, res.user);
      showAuthAlert('Account created successfully! Redirecting...', false);
      if (typeof showToast === 'function') showToast('Account created!');
      setTimeout(() => { window.location.href = res.redirect || 'student.php'; }, 400);
    } catch (err) {
      showAuthAlert(err.message || 'Registration failed', true);
      if (typeof showToast === 'function') showToast(err.message || 'Registration failed', 'error');
      isRegisterSubmitting = false;
      btn.disabled = false;
      btn.textContent = 'Create Free Account';
    }
  });
</script>
