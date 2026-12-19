<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../services/MailerService.php';

use App\Services\MailerService;

pyqlab_start_session();
$csrfToken = pyqlab_csrf_token();

$genericNotice = '';
$error = '';
$email = '';
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (pyqlab_is_login_rate_limited($pdo, 'pw_reset:' . $email, $ipAddress, 5, 15)) {
            $error = 'Too many password reset requests. Please try again in 15 minutes.';
        } else {
            // Record attempt to rate-limit abuse while still returning a generic response
            pyqlab_record_login_failure($pdo, 'pw_reset:' . $email, $ipAddress);

            $userStmt = $pdo->prepare(
                'SELECT id, full_name, email, status FROM users WHERE email = ? LIMIT 1'
            );
            $userStmt->execute([$email]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            if ($user && ($user['status'] ?? '') === 'active') {
                // Invalidate any prior unused reset tokens for this email
                $pdo->prepare('UPDATE password_resets SET is_used = 1 WHERE email = ? AND is_used = 0')
                    ->execute([$email]);

                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                $insStmt = $pdo->prepare(
                    'INSERT INTO password_resets (user_id, email, token_hash, expires_at)
                     VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
                );
                $insStmt->execute([(int) $user['id'], $email, $tokenHash]);

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                $resetLink = $scheme . '://' . $host . BASE_URL . '/auth/reset-password.php?token=' . urlencode($rawToken);

                $mailer = new MailerService($pdo);
                $mailer->sendTemplate(
                    $email,
                    'Reset Your Password — PYQLAB',
                    'password-reset',
                    [
                        'USER_NAME' => (string) $user['full_name'],
                        'RESET_LINK' => $resetLink,
                        'EXPIRY_MINUTES' => '15',
                    ],
                    'password_reset'
                );
            }

            // Always show a generic message to prevent email enumeration
            $genericNotice = 'If an account exists, a reset link has been sent.';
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
      <p class="text-xs text-emerald-200 mt-1">Enter your email to receive a 15-minute password reset link</p>
    </div>

    <div class="p-6 space-y-5">
      <?php if ($genericNotice !== ''): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold leading-relaxed">
          <?= htmlspecialchars($genericNotice, ENT_QUOTES, 'UTF-8') ?>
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

        <button type="submit"
                class="w-full py-3 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
          Send Reset Link
        </button>
      </form>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
        <a href="<?= htmlspecialchars(BASE_URL . '/login.php', ENT_QUOTES, 'UTF-8') ?>" class="font-semibold text-slate-600 hover:text-navy">&larr; Back to Login</a>
        <a href="otp-login.php" class="font-semibold text-emerald-700 hover:underline">Login with Email OTP</a>
      </div>
    </div>
  </div>
</body>
</html>
