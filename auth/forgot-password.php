<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../services/OtpService.php';

use App\Services\OtpService;

pyqlab_start_session();
$csrfToken = pyqlab_csrf_token();
$otpService = new OtpService($pdo);

$genericNotice = '';
$error = '';
$email = (string) ($_SESSION['auth_reset_email'] ?? '');
$cooldownRemaining = $email !== '' ? $otpService->getCooldownRemaining($email, 'password_reset') : 0;
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (pyqlab_is_login_rate_limited($pdo, 'pw_reset:' . $email, $ipAddress, 8, 15)) {
            $error = 'Too many password reset requests. Please try again in 15 minutes.';
        } else {
            pyqlab_record_login_failure($pdo, 'pw_reset:' . $email, $ipAddress);

            $res = $otpService->requestOtp(
                $email,
                'password_reset',
                'student-password-reset-otp',
                'Your Password Reset OTP — PYQLAB',
                [],
                true,
                'password_reset'
            );

            $_SESSION['auth_reset_email'] = $email;
            $cooldownRemaining = (int) ($res['cooldown_remaining'] ?? 60);

            if ($res['success']) {
                $genericNotice = 'If an account exists, a verification code has been sent.';
            } else {
                $error = $res['message'];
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
  <title>Forgot Password — PYQLAB</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans">
  <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
    <div class="bg-navy px-6 py-6 text-center text-white">
      <h1 class="text-xl font-extrabold tracking-tight">Forgot Your Password?</h1>
      <p class="text-xs text-emerald-200 mt-1">Request a 6-digit verification code (valid for 5 minutes)</p>
    </div>

    <div class="p-6 space-y-5">
      <?php if ($genericNotice !== ''): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold leading-relaxed space-y-3">
          <div><?= htmlspecialchars($genericNotice, ENT_QUOTES, 'UTF-8') ?></div>
          <a href="reset-password.php"
             class="block w-full text-center py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-xs transition">
            Enter 6-Digit OTP &amp; Reset Password &rarr;
          </a>
        </div>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
          <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <form method="POST" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <div>
          <label for="email" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Email Address</label>
          <input type="email" id="email" name="email" required autofocus
                 value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="you@example.com"
                 class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
        </div>

        <button type="submit" id="sendOtpBtn"
                <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>
                class="w-full py-3 rounded-xl bg-saffron hover:bg-orange-600 disabled:bg-slate-300 text-white font-extrabold text-sm shadow-sm transition">
          <?= $cooldownRemaining > 0 ? "Resend OTP in {$cooldownRemaining}s" : 'Send 6-Digit Reset OTP' ?>
        </button>
      </form>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
        <a href="<?= htmlspecialchars(BASE_URL . '/login.php', ENT_QUOTES, 'UTF-8') ?>" class="font-semibold text-slate-600 hover:text-navy">&larr; Back to Login</a>
        <a href="reset-password.php" class="font-semibold text-emerald-700 hover:underline">Already have an OTP?</a>
      </div>
    </div>
  </div>

  <?php if ($cooldownRemaining > 0): ?>
  <script>
    (function () {
      let left = <?= (int) $cooldownRemaining ?>;
      const btn = document.getElementById('sendOtpBtn');
      if (!btn) return;
      const timer = setInterval(() => {
        left -= 1;
        if (left <= 0) {
          clearInterval(timer);
          btn.disabled = false;
          btn.textContent = 'Send 6-Digit Reset OTP';
        } else {
          btn.textContent = `Resend OTP in ${left}s`;
        }
      }, 1000);
    })();
  </script>
  <?php endif; ?>
</body>
</html>
