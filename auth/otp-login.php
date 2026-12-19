<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../services/OtpService.php';

use App\Services\OtpService;

pyqlab_start_session();

if (!empty($_SESSION['student'])) {
    header('Location: ' . BASE_URL . '/student.php');
    exit;
}
if (!empty($_SESSION['staff_id'])) {
    header('Location: ' . ADMIN_URL . '/dashboard.php');
    exit;
}

$csrfToken = pyqlab_csrf_token();
$otpService = new OtpService($pdo);

$step = 'request';
$email = '';
$error = '';
$success = '';
$cooldownRemaining = 0;
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'request_otp');
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));

        if ($action === 'request_otp' || $action === 'resend_otp') {
            if (pyqlab_is_login_rate_limited($pdo, 'otp:' . $email, $ipAddress, 10, 15)) {
                $error = 'Too many OTP requests. Please try again in 15 minutes.';
            } else {
                $res = $otpService->requestOtp($email);
                $cooldownRemaining = (int) ($res['cooldown_remaining'] ?? 0);

                if ($res['success']) {
                    $step = 'verify';
                    $success = $res['message'];
                    $_SESSION['otp_login_email'] = $email;
                } else {
                    pyqlab_record_login_failure($pdo, 'otp:' . $email, $ipAddress);
                    $error = $res['message'];
                    if ($cooldownRemaining > 0 && $email !== '') {
                        $step = 'verify';
                    }
                }
            }
        } elseif ($action === 'verify_otp') {
            $step = 'verify';
            $code = trim((string) ($_POST['otp_code'] ?? ''));

            if (pyqlab_is_login_rate_limited($pdo, 'otp_verify:' . $email, $ipAddress, 10, 15)) {
                $error = 'Too many failed verification attempts. Please try again later.';
            } else {
                $res = $otpService->verifyOtp($email, $code);
                if ($res['success'] && !empty($res['user'])) {
                    $u = $res['user'];
                    pyqlab_clear_login_failures($pdo, 'otp:' . $email, $ipAddress);
                    pyqlab_clear_login_failures($pdo, 'otp_verify:' . $email, $ipAddress);
                    unset($_SESSION['otp_login_email']);

                    session_regenerate_id(true);
                    $roleSlug = (string) ($u['role_slug'] ?? 'student');

                    if ($roleSlug === 'student') {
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
                        header('Location: ' . BASE_URL . '/student.php');
                        exit;
                    }

                    $_SESSION['staff_id'] = (int) $u['id'];
                    $_SESSION['staff_role'] = $roleSlug;
                    $_SESSION['role_slug'] = $roleSlug;
                    header('Location: ' . ADMIN_URL . '/dashboard.php');
                    exit;
                }

                pyqlab_record_login_failure($pdo, 'otp_verify:' . $email, $ipAddress);
                $error = $res['message'];
                $cooldownRemaining = $otpService->getCooldownRemaining($email);
            }
        }
    }
} elseif (!empty($_SESSION['otp_login_email']) && isset($_GET['step']) && $_GET['step'] === 'verify') {
    $email = (string) $_SESSION['otp_login_email'];
    $step = 'verify';
    $cooldownRemaining = $otpService->getCooldownRemaining($email);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Email OTP Login — PYQLAB</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans">
  <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
    <div class="bg-navy px-6 py-6 text-center text-white">
      <h1 class="text-xl font-extrabold tracking-tight">Passwordless Email OTP Login</h1>
      <p class="text-xs text-emerald-200 mt-1">Sign in securely with a one-time 6-digit verification code</p>
    </div>

    <div class="p-6 space-y-5">
      <?php if ($success !== ''): ?>
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
          <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
          <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if ($step === 'request'): ?>
        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="request_otp">

          <div>
            <label for="email" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Email Address</label>
            <input type="email" id="email" name="email" required autofocus
                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="you@example.com"
                   class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>

          <button type="submit"
                  class="w-full py-3 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm shadow-sm transition">
            Send 6-Digit OTP
          </button>
        </form>
      <?php else: ?>
        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="verify_otp">
          <input type="hidden" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">

          <div class="text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-xl p-3">
            Verifying for <strong class="text-slate-900"><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></strong>
            <a href="otp-login.php" class="ml-2 text-emerald-700 font-bold hover:underline">Change</a>
          </div>

          <div>
            <label for="otp_code" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">6-Digit OTP Code</label>
            <input type="text" id="otp_code" name="otp_code" required autofocus
                   inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code"
                   placeholder="123456"
                   class="w-full px-4 py-3 rounded-xl border border-slate-300 text-center text-2xl font-mono font-extrabold tracking-[0.4em] focus:outline-none focus:ring-2 focus:ring-emerald-600">
            <p class="text-[11px] text-slate-500 mt-1.5">Code expires in 5 minutes. Maximum 5 attempts allowed.</p>
          </div>

          <button type="submit"
                  class="w-full py-3 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
            Verify &amp; Sign In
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

      <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
        <a href="<?= htmlspecialchars(BASE_URL . '/login.php', ENT_QUOTES, 'UTF-8') ?>" class="font-semibold text-slate-600 hover:text-navy">&larr; Password Login</a>
        <a href="forgot-password.php" class="font-semibold text-emerald-700 hover:underline">Forgot Password?</a>
      </div>
    </div>
  </div>

  <?php if ($step === 'verify' && $cooldownRemaining > 0): ?>
  <script>
    (function () {
      let remaining = <?= (int) $cooldownRemaining ?>;
      const btn = document.getElementById('resendBtn');
      if (!btn) return;
      const timer = setInterval(() => {
        remaining -= 1;
        if (remaining <= 0) {
          clearInterval(timer);
          btn.disabled = false;
          btn.textContent = 'Resend OTP';
        } else {
          btn.textContent = `Resend in ${remaining}s`;
        }
      }, 1000);
    })();
  </script>
  <?php endif; ?>
</body>
</html>
