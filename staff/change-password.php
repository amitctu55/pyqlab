<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../services/OtpService.php';
require_once __DIR__ . '/../services/MailerService.php';

use App\Services\MailerService;
use App\Services\OtpService;

$sessionUser = requireAdminAuth();
$csrfToken = pyqlab_csrf_token();

$staffId = (int) $sessionUser['id'];
$staffEmail = strtolower(trim((string) $sessionUser['email']));
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

/**
 * Mask an email address for display (e.g., s***@domain.com).
 */
function maskEmail(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return '***';
    }
    [$local, $domain] = $parts;
    $first = substr($local, 0, 1);
    return $first . '***@' . $domain;
}

$maskedEmail = maskEmail($staffEmail);
$otpService = new OtpService($pdo);

$step = 1;
$error = '';
$notice = '';
$success = '';
$cooldownRemaining = $otpService->getCooldownRemaining($staffEmail, 'staff_password_change');

$verifiedGate = $_SESSION['staff_pw_change_gate'] ?? null;
if (
    is_array($verifiedGate)
    && (int) ($verifiedGate['user_id'] ?? 0) === $staffId
    && (int) ($verifiedGate['expires_at'] ?? 0) >= time()
) {
    $step = 2;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'request_otp');

        if ($action === 'request_otp') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');

            if (pyqlab_is_login_rate_limited($pdo, 'staff_pwc:' . $staffId, $ipAddress, 8, 15)) {
                $error = 'Too many password change attempts. Please try again in 15 minutes.';
            } elseif ($currentPassword === '') {
                $error = 'Please enter your current password.';
            } else {
                $uStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? AND status = "active" LIMIT 1');
                $uStmt->execute([$staffId]);
                $currentHash = (string) $uStmt->fetchColumn();

                if ($currentHash === '' || !password_verify($currentPassword, $currentHash)) {
                    pyqlab_record_login_failure($pdo, 'staff_pwc:' . $staffId, $ipAddress);
                    $error = 'Current password is incorrect.';
                } else {
                    $res = $otpService->requestOtp(
                        $staffEmail,
                        'staff_password_change',
                        'staff-password-change-otp',
                        'Staff Password Change Verification Code',
                        ['IP_ADDRESS' => $ipAddress],
                        false
                    );

                    $cooldownRemaining = (int) ($res['cooldown_remaining'] ?? 60);
                    if ($res['success']) {
                        $_SESSION['staff_pw_change_gate'] = [
                            'user_id' => $staffId,
                            'expires_at' => time() + 600,
                        ];
                        $step = 2;
                        $notice = 'Verification OTP sent to ' . $maskedEmail . '.';
                    } else {
                        $error = $res['message'];
                    }
                }
            }
        } elseif ($action === 'resend_otp') {
            if ($step !== 2) {
                $error = 'Please verify your current password first.';
            } elseif (pyqlab_is_login_rate_limited($pdo, 'staff_pwc:' . $staffId, $ipAddress, 10, 15)) {
                $error = 'Too many OTP requests. Please try again later.';
            } else {
                $res = $otpService->requestOtp(
                    $staffEmail,
                    'staff_password_change',
                    'staff-password-change-otp',
                    'Staff Password Change Verification Code',
                    ['IP_ADDRESS' => $ipAddress],
                    false
                );
                $cooldownRemaining = (int) ($res['cooldown_remaining'] ?? 60);
                if ($res['success']) {
                    $notice = 'A new verification OTP has been sent to ' . $maskedEmail . '.';
                } else {
                    $error = $res['message'];
                }
            }
        } elseif ($action === 'update_password') {
            if ($step !== 2) {
                $error = 'Your verification session expired. Please confirm your current password again.';
                $step = 1;
            } else {
                $code = trim((string) ($_POST['otp_code'] ?? ''));
                $newPassword = (string) ($_POST['new_password'] ?? '');
                $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

                if (pyqlab_is_login_rate_limited($pdo, 'staff_pwc_verify:' . $staffId, $ipAddress, 10, 15)) {
                    $error = 'Too many failed verification attempts. Please try again later.';
                } elseif ($newPassword !== $confirmPassword) {
                    $error = 'New password and confirmation do not match.';
                } elseif (
                    strlen($newPassword) < 8
                    || !preg_match('/[A-Z]/', $newPassword)
                    || !preg_match('/\d/', $newPassword)
                    || !preg_match('/[^A-Za-z0-9]/', $newPassword)
                ) {
                    $error = 'New password must be at least 8 characters and include an uppercase letter, a number, and a symbol.';
                } else {
                    $uStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
                    $uStmt->execute([$staffId]);
                    $currentHash = (string) $uStmt->fetchColumn();

                    if ($currentHash !== '' && password_verify($newPassword, $currentHash)) {
                        $error = 'New password cannot be the same as your current password.';
                    } else {
                        $verifyRes = $otpService->verifyOtp($staffEmail, $code, 'staff_password_change', false);
                        if (!$verifyRes['success']) {
                            pyqlab_record_login_failure($pdo, 'staff_pwc_verify:' . $staffId, $ipAddress);
                            $error = $verifyRes['message'];
                        } else {
                            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                                ->execute([$newHash, $staffId]);

                            // Audit log (safe if table exists)
                            try {
                                $pdo->prepare(
                                    'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, ip_address)
                                     VALUES (?, ?, ?, ?, ?)'
                                )->execute([$staffId, 'staff.password_changed_via_otp', 'users', $staffId, $ipAddress]);
                            } catch (Throwable $e) {
                                error_log('Audit log skipped: ' . $e->getMessage());
                            }

                            $mailer = new MailerService($pdo);
                            $mailer->sendTemplate(
                                $staffEmail,
                                'Security Alert: Your Staff Password Was Changed',
                                'password-changed',
                                [
                                    'USER_NAME' => (string) ($sessionUser['full_name'] ?? 'Staff Member'),
                                    'CHANGED_AT' => date('Y-m-d H:i:s T'),
                                    'IP_ADDRESS' => $ipAddress,
                                ],
                                'notification'
                            );

                            pyqlab_clear_login_failures($pdo, 'staff_pwc:' . $staffId, $ipAddress);
                            pyqlab_clear_login_failures($pdo, 'staff_pwc_verify:' . $staffId, $ipAddress);
                            unset($_SESSION['staff_pw_change_gate']);
                            session_regenerate_id(true);

                            $success = 'Your staff password has been updated and a security alert was sent to ' . $maskedEmail . '.';
                            $step = 3;
                        }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Change Password (OTP) — PYQLAB Staff Portal</title>
  <link rel="icon" type="image/png" href="../assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans antialiased">
  <div class="w-full max-w-lg bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-navy px-6 py-6 text-white flex items-center justify-between gap-4">
      <div>
        <div class="text-[11px] uppercase tracking-wider text-amber-300 font-bold">
          <?= htmlspecialchars((string) ($sessionUser['role_name'] ?? 'Staff'), ENT_QUOTES, 'UTF-8') ?> Security
        </div>
        <h1 class="text-xl font-extrabold mt-0.5">Change Staff Password</h1>
      </div>
      <a href="<?= htmlspecialchars(ADMIN_URL . '/dashboard.php', ENT_QUOTES, 'UTF-8') ?>"
         class="px-3 py-1.5 rounded-lg bg-emerald-900 hover:bg-emerald-800 text-xs font-bold text-white transition shrink-0">
        &larr; Dashboard
      </a>
    </div>

    <div class="p-6 sm:p-8 space-y-5">
      <!-- Registered Email Badge -->
      <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
        <span class="text-slate-600 font-semibold">Registered Email</span>
        <span class="font-mono font-bold text-navy"><?= htmlspecialchars($maskedEmail, ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <?php if ($notice !== ''): ?>
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
          <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
          <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($step === 3 && $success !== ''): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold leading-relaxed">
          <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <a href="<?= htmlspecialchars(ADMIN_URL . '/dashboard.php', ENT_QUOTES, 'UTF-8') ?>"
           class="block w-full text-center py-3.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm transition">
          Return to Staff Dashboard
        </a>
      <?php elseif ($step === 1): ?>
        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="request_otp">

          <div>
            <label for="current_password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Current Password</label>
            <div class="relative">
              <input type="password" id="current_password" name="current_password" required autofocus
                     placeholder="Enter your current password"
                     class="w-full pl-4 pr-14 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <button type="button" data-toggle="current_password"
                      class="toggle-pw absolute inset-y-0 right-0 px-3.5 text-xs font-bold text-slate-500 hover:text-slate-800">Show</button>
            </div>
            <p class="text-[11px] text-slate-500 mt-1.5">We will send a 6-digit verification code to <?= htmlspecialchars($maskedEmail, ENT_QUOTES, 'UTF-8') ?>.</p>
          </div>

          <button type="submit"
                  class="w-full py-3.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm shadow-sm transition">
            Send Verification OTP
          </button>
        </form>
      <?php else: ?>
        <form method="POST" id="staffUpdateForm" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="update_password">
          <input type="hidden" name="otp_code" id="otpCodeHidden" value="">

          <div>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-2">6-Digit Email OTP</label>
            <div class="grid grid-cols-6 gap-2">
              <?php for ($i = 0; $i < 6; $i++): ?>
                <input type="text" inputmode="numeric" maxlength="1" pattern="\d"
                       <?= $i === 0 ? 'autofocus' : '' ?>
                       aria-label="OTP digit <?= $i + 1 ?>"
                       class="otp-digit w-full h-12 text-center text-xl font-mono font-extrabold rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <?php endfor; ?>
            </div>
          </div>

          <div>
            <label for="new_password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">New Password</label>
            <div class="relative">
              <input type="password" id="new_password" name="new_password" required minlength="8"
                     placeholder="Create a strong new password"
                     class="w-full pl-4 pr-14 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <button type="button" data-toggle="new_password"
                      class="toggle-pw absolute inset-y-0 right-0 px-3.5 text-xs font-bold text-slate-500 hover:text-slate-800">Show</button>
            </div>

            <div class="mt-2.5 space-y-2">
              <div class="flex items-center justify-between text-[11px] font-bold">
                <span class="text-slate-500">Password Strength</span>
                <span id="strengthLabel" class="text-slate-400">—</span>
              </div>
              <div class="h-2 w-full bg-slate-200 rounded-full overflow-hidden">
                <div id="strengthBar" class="h-full w-0 bg-slate-400 transition-all duration-300"></div>
              </div>
              <ul class="grid grid-cols-2 gap-1.5 text-[11px] text-slate-500 pt-1">
                <li id="reqLen">&#9675; Min 8 characters</li>
                <li id="reqUpper">&#9675; 1 uppercase letter</li>
                <li id="reqNum">&#9675; 1 number</li>
                <li id="reqSym">&#9675; 1 symbol (!@#$...)</li>
              </ul>
            </div>
          </div>

          <div>
            <label for="confirm_password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Confirm New Password</label>
            <div class="relative">
              <input type="password" id="confirm_password" name="confirm_password" required minlength="8"
                     placeholder="Re-enter new password"
                     class="w-full pl-4 pr-14 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <button type="button" data-toggle="confirm_password"
                      class="toggle-pw absolute inset-y-0 right-0 px-3.5 text-xs font-bold text-slate-500 hover:text-slate-800">Show</button>
            </div>
            <p id="matchMsg" class="hidden text-[11px] font-semibold mt-1"></p>
          </div>

          <button type="submit"
                  class="w-full py-3.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
            Verify OTP &amp; Change Password
          </button>
        </form>

        <form method="POST" class="pt-2 border-t border-slate-100 flex items-center justify-between">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="resend_otp">
          <span class="text-xs text-slate-500">Didn't receive the OTP?</span>
          <button type="submit" id="resendBtn"
                  <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>
                  class="text-xs font-bold text-emerald-700 hover:underline disabled:text-slate-400 disabled:no-underline">
            <?= $cooldownRemaining > 0 ? "Resend in {$cooldownRemaining}s" : 'Resend OTP' ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

<script>
(function () {
  document.querySelectorAll('.toggle-pw').forEach(btn => {
    btn.addEventListener('click', () => {
      const target = document.getElementById(btn.getAttribute('data-toggle'));
      if (!target) return;
      const show = target.type === 'password';
      target.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
    });
  });

  const digits = Array.from(document.querySelectorAll('.otp-digit'));
  const hidden = document.getElementById('otpCodeHidden');
  const form = document.getElementById('staffUpdateForm');
  function syncHidden() {
    if (hidden) hidden.value = digits.map(d => d.value).join('');
  }
  digits.forEach((input, idx) => {
    input.addEventListener('input', (e) => {
      const val = e.target.value.replace(/\D/g, '');
      e.target.value = val.slice(-1);
      syncHidden();
      if (val && idx < digits.length - 1) digits[idx + 1].focus();
    });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !e.target.value && idx > 0) digits[idx - 1].focus();
    });
    input.addEventListener('paste', (e) => {
      const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
      if (!pasted) return;
      e.preventDefault();
      pasted.split('').forEach((ch, i) => { if (digits[i]) digits[i].value = ch; });
      syncHidden();
      digits[Math.min(pasted.length, digits.length - 1)].focus();
    });
  });
  form?.addEventListener('submit', syncHidden);

  const pw = document.getElementById('new_password');
  const confirmPw = document.getElementById('confirm_password');
  if (pw) {
    const reqs = {
      len: { el: document.getElementById('reqLen'), test: v => v.length >= 8, label: 'Min 8 characters' },
      upper: { el: document.getElementById('reqUpper'), test: v => /[A-Z]/.test(v), label: '1 uppercase letter' },
      num: { el: document.getElementById('reqNum'), test: v => /\d/.test(v), label: '1 number' },
      sym: { el: document.getElementById('reqSym'), test: v => /[^A-Za-z0-9]/.test(v), label: '1 symbol (!@#$...)' },
    };
    const bar = document.getElementById('strengthBar');
    const label = document.getElementById('strengthLabel');
    const matchMsg = document.getElementById('matchMsg');

    function updateStrength() {
      const val = pw.value;
      let score = 0;
      Object.values(reqs).forEach(r => {
        const ok = r.test(val);
        if (ok) score++;
        r.el.textContent = (ok ? '\u2713 ' : '\u25CB ') + r.label;
        r.el.className = ok ? 'text-emerald-700 font-semibold' : 'text-slate-500';
      });
      if (!val) {
        bar.style.width = '0%';
        bar.className = 'h-full w-0 bg-slate-400 transition-all duration-300';
        label.textContent = '—';
        label.className = 'text-slate-400';
      } else if (score <= 2) {
        bar.style.width = '33%';
        bar.className = 'h-full bg-rose-500 transition-all duration-300';
        label.textContent = 'Weak';
        label.className = 'text-rose-600';
      } else if (score === 3) {
        bar.style.width = '66%';
        bar.className = 'h-full bg-amber-500 transition-all duration-300';
        label.textContent = 'Medium';
        label.className = 'text-amber-600';
      } else {
        bar.style.width = '100%';
        bar.className = 'h-full bg-emerald-600 transition-all duration-300';
        label.textContent = 'Strong';
        label.className = 'text-emerald-700';
      }
      updateMatch();
    }

    function updateMatch() {
      if (!confirmPw.value) {
        matchMsg.classList.add('hidden');
        return;
      }
      matchMsg.classList.remove('hidden');
      if (pw.value === confirmPw.value) {
        matchMsg.textContent = '\u2713 Passwords match';
        matchMsg.className = 'text-[11px] font-semibold mt-1 text-emerald-700';
      } else {
        matchMsg.textContent = 'Passwords do not match';
        matchMsg.className = 'text-[11px] font-semibold mt-1 text-rose-600';
      }
    }

    pw.addEventListener('input', updateStrength);
    confirmPw.addEventListener('input', updateMatch);
  }

  let left = <?= (int) $cooldownRemaining ?>;
  const resendBtn = document.getElementById('resendBtn');
  if (resendBtn && left > 0) {
    const timer = setInterval(() => {
      left -= 1;
      if (left <= 0) {
        clearInterval(timer);
        resendBtn.disabled = false;
        resendBtn.textContent = 'Resend OTP';
      } else {
        resendBtn.textContent = `Resend in ${left}s`;
      }
    }, 1000);
  }
})();
</script>
</body>
</html>
