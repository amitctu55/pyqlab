<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../services/MailerService.php';

use App\Services\MailerService;

pyqlab_start_session();
$csrfToken = pyqlab_csrf_token();

$rawToken = trim((string) ($_GET['token'] ?? $_POST['token'] ?? $_SESSION['student_pw_reset_token'] ?? ''));
$error = '';
$success = '';
$tokenValid = false;
$resetRecord = null;

if (preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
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
    } elseif (!$tokenValid || !$resetRecord) {
        $error = 'Your reset session has expired. Please restart the password reset process.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($password !== $confirmPassword) {
            $error = 'Passwords do not match.';
        } elseif (
            strlen($password) < 8
            || !preg_match('/[A-Z]/', $password)
            || !preg_match('/\d/', $password)
            || !preg_match('/[^A-Za-z0-9]/', $password)
        ) {
            $error = 'Password must be at least 8 characters and include an uppercase letter, a number, and a symbol.';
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

            unset($_SESSION['student_pw_reset_token']);

            $mailer = new MailerService($pdo);
            $mailer->sendTemplate(
                (string) $resetRecord['email'],
                'Your Password Was Changed — PYQLAB',
                'password-changed',
                [
                    'USER_NAME' => (string) $resetRecord['full_name'],
                    'CHANGED_AT' => date('Y-m-d H:i:s T'),
                    'IP_ADDRESS' => (string) ($_SERVER['REMOTE_ADDR'] ?? 'Unknown'),
                ],
                'notification'
            );

            $success = 'Your password has been updated successfully! You can now sign in with your new password.';
            $tokenValid = false;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Set New Password — PYQLAB Student Portal</title>
  <link rel="icon" type="image/png" href="../assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 font-sans antialiased">
  <div class="w-full max-w-lg bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden">
    <div class="bg-navy px-6 py-6 text-center text-white">
      <h1 class="text-xl font-extrabold tracking-tight">Set New Password</h1>
      <p class="text-xs text-emerald-200 mt-1">Create a strong password to protect your account</p>

      <!-- 3-Step Progress Indicator -->
      <div class="mt-5 flex items-center justify-center gap-2 text-[11px] font-bold">
        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-800 text-emerald-100">
          <span>&#10003;</span>
          <span>Enter Email</span>
        </div>
        <span class="text-emerald-400">&rarr;</span>
        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-800 text-emerald-100">
          <span>&#10003;</span>
          <span>Verify OTP</span>
        </div>
        <span class="text-emerald-400">&rarr;</span>
        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= $success !== '' ? 'bg-emerald-600 text-white' : 'bg-saffron text-white' ?>">
          <span><?= $success !== '' ? '&#10003;' : '3' ?></span>
          <span>New Password</span>
        </div>
      </div>
    </div>

    <div class="p-6 sm:p-8 space-y-5">
      <?php if ($success !== ''): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold leading-relaxed">
          <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <a href="login.php"
           class="block w-full text-center py-3.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm transition">
          Sign In to Student Portal &rarr;
        </a>
      <?php elseif (!$tokenValid): ?>
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
          Your verification session is invalid or has expired. Please request a new verification code.
        </div>
        <a href="forgot-password.php?change_email=1"
           class="block w-full text-center py-3.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm transition">
          Restart Password Reset
        </a>
      <?php else: ?>
        <?php if ($error !== ''): ?>
          <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="token" value="<?= htmlspecialchars($rawToken, ENT_QUOTES, 'UTF-8') ?>">

          <div>
            <label for="password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">New Password</label>
            <div class="relative">
              <input type="password" id="password" name="password" required minlength="8" autofocus
                     placeholder="Create a strong password"
                     class="w-full pl-4 pr-11 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <button type="button" data-toggle="password"
                      class="toggle-pw absolute inset-y-0 right-0 px-3.5 text-xs font-bold text-slate-500 hover:text-slate-800">Show</button>
            </div>

            <!-- Live Strength Meter -->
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
            <label for="confirm_password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Confirm Password</label>
            <div class="relative">
              <input type="password" id="confirm_password" name="confirm_password" required minlength="8"
                     placeholder="Re-enter your new password"
                     class="w-full pl-4 pr-11 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <button type="button" data-toggle="confirm_password"
                      class="toggle-pw absolute inset-y-0 right-0 px-3.5 text-xs font-bold text-slate-500 hover:text-slate-800">Show</button>
            </div>
            <p id="matchMsg" class="hidden text-[11px] font-semibold mt-1"></p>
          </div>

          <button type="submit"
                  class="w-full py-3.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
            Update Password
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

  const pw = document.getElementById('password');
  const confirmPw = document.getElementById('confirm_password');
  if (!pw) return;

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
})();
</script>
</body>
</html>
