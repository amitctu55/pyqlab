<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../services/OtpService.php';

use App\Services\OtpService;

pyqlab_start_session();
$csrfToken = pyqlab_csrf_token();
$otpService = new OtpService($pdo);

$step = 1;
$email = (string) ($_SESSION['student_forgot_email'] ?? '');
$notice = '';
$error = '';
$cooldownRemaining = 0;
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'request_otp');
        $email = strtolower(trim((string) ($_POST['email'] ?? $email)));

        if ($action === 'request_otp' || $action === 'resend_otp') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            } elseif (pyqlab_is_login_rate_limited($pdo, 'stu_fp:' . $email, $ipAddress, 8, 15)) {
                $error = 'Too many password reset requests. Please try again in 15 minutes.';
            } else {
                $res = $otpService->requestOtp(
                    $email,
                    'student_password_reset',
                    'student-password-reset-otp',
                    'Your Password Reset Verification Code',
                    [],
                    true
                );

                $_SESSION['student_forgot_email'] = $email;
                $cooldownRemaining = (int) ($res['cooldown_remaining'] ?? 60);

                if ($res['success']) {
                    $step = 2;
                    $notice = 'If an account exists for this email, a verification code has been sent.';
                } else {
                    $step = 2;
                    $error = $res['message'];
                }
            }
        } elseif ($action === 'verify_otp') {
            $step = 2;
            $code = trim((string) ($_POST['otp_code'] ?? ''));
            $cooldownRemaining = $otpService->getCooldownRemaining($email, 'student_password_reset');

            if (pyqlab_is_login_rate_limited($pdo, 'stu_fp_verify:' . $email, $ipAddress, 10, 15)) {
                $error = 'Too many failed verification attempts. Please try again later.';
            } else {
                $res = $otpService->verifyOtp($email, $code, 'student_password_reset', false);
                if ($res['success'] && !empty($res['user'])) {
                    $u = $res['user'];
                    pyqlab_clear_login_failures($pdo, 'stu_fp:' . $email, $ipAddress);
                    pyqlab_clear_login_failures($pdo, 'stu_fp_verify:' . $email, $ipAddress);

                    // Issue a one-time 15-minute reset token in password_resets
                    $pdo->prepare('UPDATE password_resets SET is_used = 1 WHERE user_id = ? AND is_used = 0')
                        ->execute([(int) $u['id']]);

                    $rawToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $rawToken);
                    $pdo->prepare(
                        'INSERT INTO password_resets (user_id, email, token_hash, expires_at)
                         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
                    )->execute([(int) $u['id'], $email, $tokenHash]);

                    $_SESSION['student_pw_reset_token'] = $rawToken;
                    unset($_SESSION['student_forgot_email']);

                    header('Location: reset-password.php');
                    exit;
                }

                pyqlab_record_login_failure($pdo, 'stu_fp_verify:' . $email, $ipAddress);
                $error = $res['message'];
            }
        }
    }
} elseif (isset($_GET['change_email'])) {
    unset($_SESSION['student_forgot_email']);
    $email = '';
    $step = 1;
} elseif ($email !== '' && isset($_GET['step']) && $_GET['step'] === '2') {
    $step = 2;
    $cooldownRemaining = $otpService->getCooldownRemaining($email, 'student_password_reset');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password — PYQLAB Student Portal</title>
  <link rel="icon" type="image/png" href="../assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans antialiased">
  <div class="w-full max-w-lg bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-navy px-6 py-6 text-center text-white">
      <h1 class="text-xl font-extrabold tracking-tight">Reset Student Password</h1>
      <p class="text-xs text-emerald-200 mt-1">Follow the 3 steps below to securely recover your account</p>

      <!-- 3-Step Progress Indicator -->
      <div class="mt-5 flex items-center justify-center gap-2 text-[11px] font-bold">
        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= $step === 1 ? 'bg-saffron text-white' : 'bg-emerald-800 text-emerald-100' ?>">
          <span><?= $step > 1 ? '&#10003;' : '1' ?></span>
          <span>Enter Email</span>
        </div>
        <span class="text-emerald-400">&rarr;</span>
        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= $step === 2 ? 'bg-saffron text-white' : 'bg-emerald-900/60 text-emerald-300' ?>">
          <span>2</span>
          <span>Verify OTP</span>
        </div>
        <span class="text-emerald-400">&rarr;</span>
        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-900/60 text-emerald-300">
          <span>3</span>
          <span>New Password</span>
        </div>
      </div>
    </div>

    <div class="p-6 sm:p-8 space-y-5">
      <?php if ($notice !== ''): ?>
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold leading-relaxed">
          <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
          <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($step === 1): ?>
        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="request_otp">

          <div>
            <label for="email" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Registered Email Address</label>
            <input type="email" id="email" name="email" required autofocus
                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="student@example.com"
                   class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 transition">
          </div>

          <button type="submit"
                  class="w-full py-3.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm shadow-sm transition">
            Send Verification Code
          </button>
        </form>
      <?php else: ?>
        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex items-center justify-between">
          <span>Email: <strong class="text-slate-900"><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></strong></span>
          <a href="forgot-password.php?change_email=1" class="text-emerald-700 font-bold hover:underline">Change</a>
        </div>

        <form method="POST" id="otpVerifyForm" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="verify_otp">
          <input type="hidden" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="otp_code" id="otpCodeHidden" value="">

          <div>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-2">Enter 6-Digit Verification Code</label>
            <div class="grid grid-cols-6 gap-2" id="otpDigitGroup">
              <?php for ($i = 0; $i < 6; $i++): ?>
                <input type="text" inputmode="numeric" maxlength="1" pattern="\d"
                       <?= $i === 0 ? 'autofocus' : '' ?>
                       aria-label="OTP digit <?= $i + 1 ?>"
                       class="otp-digit w-full h-12 text-center text-xl font-mono font-extrabold rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <?php endfor; ?>
            </div>
            <p class="text-[11px] text-slate-500 mt-2">Code expires in 5 minutes. Maximum 5 attempts allowed.</p>
          </div>

          <button type="submit"
                  class="w-full py-3.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
            Verify Code &amp; Continue
          </button>
        </form>

        <form method="POST" class="pt-2 border-t border-slate-100 flex items-center justify-between">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="resend_otp">
          <input type="hidden" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">

          <span class="text-xs text-slate-500">Didn't receive the code?</span>
          <button type="submit" id="resendBtn"
                  <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>
                  class="text-xs font-bold text-emerald-700 hover:underline disabled:text-slate-400 disabled:no-underline">
            <?= $cooldownRemaining > 0 ? "Resend in {$cooldownRemaining}s" : 'Resend OTP' ?>
          </button>
        </form>
      <?php endif; ?>

      <div class="pt-3 border-t border-slate-100 text-center text-xs">
        <a href="login.php" class="font-semibold text-slate-600 hover:text-navy">&larr; Back to Student Login</a>
      </div>
    </div>
  </div>

  <?php if ($step === 2): ?>
  <script>
    (function () {
      const digits = Array.from(document.querySelectorAll('.otp-digit'));
      const hidden = document.getElementById('otpCodeHidden');
      const form = document.getElementById('otpVerifyForm');

      function syncHidden() {
        hidden.value = digits.map(d => d.value).join('');
      }

      digits.forEach((input, idx) => {
        input.addEventListener('input', (e) => {
          const val = e.target.value.replace(/\D/g, '');
          e.target.value = val.slice(-1);
          syncHidden();
          if (val && idx < digits.length - 1) digits[idx + 1].focus();
        });
        input.addEventListener('keydown', (e) => {
          if (e.key === 'Backspace' && !e.target.value && idx > 0) {
            digits[idx - 1].focus();
          }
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
  <?php endif; ?>
</body>
</html>
