<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../services/OtpService.php';
require_once __DIR__ . '/../services/MailerService.php';

use App\Services\MailerService;
use App\Services\OtpService;

pyqlab_start_session();
$csrfToken = pyqlab_csrf_token();

$rawToken = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$isTokenMode = $rawToken !== '';
$email = strtolower(trim((string) ($_POST['email'] ?? $_GET['email'] ?? $_SESSION['auth_reset_email'] ?? '')));

$error = '';
$success = '';
$tokenValid = false;
$resetRecord = null;
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if ($isTokenMode && preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
    $tokenHash = hash('sha256', $rawToken);
    $stmt = $pdo->prepare(
        'SELECT pr.id, pr.user_id, pr.email, u.full_name, u.status
         FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ? AND pr.is_used = 0 AND pr.expires_at >= NOW()
         LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $resetRecord = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($resetRecord && ($resetRecord['status'] ?? '') === 'active') {
        $tokenValid = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($password !== $confirmPassword) {
            $error = 'Passwords do not match.';
        } elseif (
            strlen($password) < 8
            || !preg_match('/[A-Z]/', $password)
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/\d/', $password)
        ) {
            $error = 'Password must be at least 8 characters and include uppercase, lowercase, and a number.';
        } elseif ($isTokenMode) {
            if (!$tokenValid || !$resetRecord) {
                $error = 'This password reset link is invalid or has expired.';
            } else {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                        ->execute([$newHash, (int) $resetRecord['user_id']]);
                    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')
                        ->execute([(int) $resetRecord['user_id']]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    throw $e;
                }

                $mailer = new MailerService($pdo);
                $mailer->sendTemplate(
                    (string) $resetRecord['email'],
                    'Your Password Was Changed — PYQLAB',
                    'password-changed',
                    [
                        'USER_NAME' => (string) $resetRecord['full_name'],
                        'CHANGED_AT' => date('Y-m-d H:i:s T'),
                        'IP_ADDRESS' => $ipAddress,
                    ],
                    'notification'
                );
                $success = 'Your password has been updated successfully. You may now sign in with your new password.';
                $tokenValid = false;
            }
        } else {
            // OTP Verification & Password Reset
            $otpCode = trim((string) ($_POST['otp_code'] ?? ''));

            if (pyqlab_is_login_rate_limited($pdo, 'auth_reset_verify:' . $email, $ipAddress, 10, 15)) {
                $error = 'Too many failed verification attempts. Please try again later.';
            } else {
                $otpService = new OtpService($pdo);
                $verifyRes = $otpService->verifyOtp($email, $otpCode, 'password_reset', false);

                if (!$verifyRes['success'] || empty($verifyRes['user'])) {
                    pyqlab_record_login_failure($pdo, 'auth_reset_verify:' . $email, $ipAddress);
                    $error = $verifyRes['message'];
                } else {
                    $u = $verifyRes['user'];
                    $newHash = password_hash($password, PASSWORD_DEFAULT);

                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                        ->execute([$newHash, (int) $u['id']]);
                    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')
                        ->execute([(int) $u['id']]);

                    pyqlab_clear_login_failures($pdo, 'pw_reset:' . $email, $ipAddress);
                    pyqlab_clear_login_failures($pdo, 'auth_reset_verify:' . $email, $ipAddress);
                    unset($_SESSION['auth_reset_email']);

                    $mailer = new MailerService($pdo);
                    $mailer->sendTemplate(
                        (string) $u['email'],
                        'Your Password Was Changed — PYQLAB',
                        'password-changed',
                        [
                            'USER_NAME' => (string) $u['full_name'],
                            'CHANGED_AT' => date('Y-m-d H:i:s T'),
                            'IP_ADDRESS' => $ipAddress,
                        ],
                        'notification'
                    );

                    $success = 'Your password has been updated successfully. You may now sign in with your new password.';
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
  <title>Reset Password — PYQLAB</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans">
  <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
    <div class="bg-navy px-6 py-6 text-center text-white">
      <h1 class="text-xl font-extrabold tracking-tight">Verify OTP &amp; Reset Password</h1>
      <p class="text-xs text-emerald-200 mt-1">Enter your 6-digit OTP and choose a new password</p>
    </div>

    <div class="p-6 space-y-5">
      <?php if ($success !== ''): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold leading-relaxed">
          <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <a href="<?= htmlspecialchars(BASE_URL . '/login.php', ENT_QUOTES, 'UTF-8') ?>"
           class="block w-full text-center py-3 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm transition">
          Go to Login &rarr;
        </a>
      <?php elseif ($isTokenMode && !$tokenValid): ?>
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
          This password reset link is invalid, already used, or has expired.
        </div>
        <a href="forgot-password.php"
           class="block w-full text-center py-3 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm transition">
          Request a New Reset OTP
        </a>
      <?php else: ?>
        <?php if ($error !== ''): ?>
          <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <?php if ($isTokenMode): ?>
            <input type="hidden" name="token" value="<?= htmlspecialchars($rawToken, ENT_QUOTES, 'UTF-8') ?>">
          <?php else: ?>
            <div>
              <label for="email" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Email Address</label>
              <input type="email" id="email" name="email" required
                     value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                     placeholder="you@example.com"
                     class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
            </div>

            <div>
              <label for="otp_code" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">6-Digit OTP Code</label>
              <input type="text" id="otp_code" name="otp_code" required autofocus
                     inputmode="numeric" pattern="\d{6}" maxlength="6"
                     placeholder="123456"
                     class="w-full px-4 py-3 rounded-xl border border-slate-300 text-center text-xl font-mono font-extrabold tracking-[0.35em] focus:outline-none focus:ring-2 focus:ring-emerald-600">
            </div>
          <?php endif; ?>

          <div>
            <label for="password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">New Password</label>
            <input type="password" id="password" name="password" required minlength="8"
                   placeholder="Min 8 chars, A-Z, a-z, 0-9"
                   class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>

          <div>
            <label for="confirm_password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="8"
                   placeholder="Re-enter your new password"
                   class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>

          <button type="submit"
                  class="w-full py-3 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
            Verify OTP &amp; Update Password
          </button>
        </form>

        <div class="pt-3 border-t border-slate-100 text-center text-xs">
          <a href="forgot-password.php" class="font-semibold text-emerald-700 hover:underline">&larr; Request a New OTP</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
