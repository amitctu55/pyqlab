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

$csrfToken = pyqlab_csrf_token();
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

/**
 * Establish student session after successful authentication.
 */
function completeStudentLogin(array $u, bool $rememberMe = false): void
{
    session_regenerate_id(true);
    if ($rememberMe) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
        setcookie(session_name(), session_id(), [
            'expires' => time() + (86400 * 30),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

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
}

// Handle AJAX requests (Password Login, OTP Request, OTP Verify)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page.']);
        exit;
    }

    $action = (string) $_POST['ajax_action'];
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if ($action === 'password_login') {
        $password = (string) ($_POST['password'] ?? '');
        $rememberMe = !empty($_POST['remember_me']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            echo json_encode(['success' => false, 'message' => 'Please enter a valid email and password.']);
            exit;
        }

        if (pyqlab_is_login_rate_limited($pdo, 'stu_pw:' . $email, $ipAddress, 5, 15)) {
            echo json_encode(['success' => false, 'message' => 'Too many login attempts. Please wait 15 minutes or use Email OTP.']);
            exit;
        }

        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.password_hash, u.status,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? AND r.slug = "student"
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$u || ($u['status'] ?? '') !== 'active' || !password_verify($password, (string) $u['password_hash'])) {
            pyqlab_record_login_failure($pdo, 'stu_pw:' . $email, $ipAddress);
            echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
            exit;
        }

        pyqlab_clear_login_failures($pdo, 'stu_pw:' . $email, $ipAddress);
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int) $u['id']]);
        completeStudentLogin($u, $rememberMe);

        echo json_encode(['success' => true, 'redirect' => BASE_URL . '/student.php']);
        exit;
    }

    if ($action === 'otp_request') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
            exit;
        }

        if (pyqlab_is_login_rate_limited($pdo, 'stu_otp:' . $email, $ipAddress, 10, 15)) {
            echo json_encode(['success' => false, 'message' => 'Too many OTP requests. Please try again later.']);
            exit;
        }

        $otpService = new OtpService($pdo);
        $res = $otpService->requestOtp(
            $email,
            'login',
            'otp-login',
            'Your Student Login OTP Code',
            [],
            true
        );

        if (!$res['success'] && empty($res['cooldown_remaining'])) {
            pyqlab_record_login_failure($pdo, 'stu_otp:' . $email, $ipAddress);
        }

        echo json_encode([
            'success' => $res['success'],
            'message' => $res['success']
                ? 'If an active student account exists for this email, a 6-digit OTP has been sent.'
                : $res['message'],
            'cooldown_remaining' => (int) ($res['cooldown_remaining'] ?? 60),
        ]);
        exit;
    }

    if ($action === 'otp_verify') {
        $code = trim((string) ($_POST['otp_code'] ?? ''));
        $rememberMe = !empty($_POST['remember_me']);

        if (pyqlab_is_login_rate_limited($pdo, 'stu_otp_verify:' . $email, $ipAddress, 10, 15)) {
            echo json_encode(['success' => false, 'message' => 'Too many failed attempts. Please try again later.']);
            exit;
        }

        $otpService = new OtpService($pdo);
        $res = $otpService->verifyOtp($email, $code, 'login');

        if ($res['success'] && !empty($res['user'])) {
            $u = $res['user'];
            if (($u['role_slug'] ?? '') !== 'student') {
                echo json_encode(['success' => false, 'message' => 'Please use the Staff/Admin portal to sign in.']);
                exit;
            }
            pyqlab_clear_login_failures($pdo, 'stu_otp:' . $email, $ipAddress);
            pyqlab_clear_login_failures($pdo, 'stu_otp_verify:' . $email, $ipAddress);
            completeStudentLogin($u, $rememberMe);

            echo json_encode(['success' => true, 'redirect' => BASE_URL . '/student.php']);
            exit;
        }

        pyqlab_record_login_failure($pdo, 'stu_otp_verify:' . $email, $ipAddress);
        echo json_encode(['success' => false, 'message' => $res['message']]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Login — PYQLAB</title>
  <link rel="icon" type="image/png" href="../assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', saffron: '#F97316' } } } }
  </script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4 sm:p-6 font-sans antialiased">
  <div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden grid grid-cols-1 lg:grid-cols-12">
    <!-- Left Branding Panel -->
    <div class="lg:col-span-5 bg-navy text-white p-8 sm:p-10 flex flex-col justify-between relative overflow-hidden">
      <div class="relative z-10">
        <a href="<?= htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') ?>" class="inline-flex items-center gap-3">
          <img src="../assets/images/favicon.png" alt="PYQLAB" class="w-10 h-10 rounded-xl bg-white p-1 object-contain">
          <div>
            <div class="text-xl font-extrabold tracking-tight">PYQLAB</div>
            <div class="text-[11px] text-emerald-200 font-semibold uppercase tracking-wider">Student Portal</div>
          </div>
        </a>

        <h2 class="mt-8 text-2xl sm:text-3xl font-extrabold leading-tight">
          Welcome back to your exam prep hub.
        </h2>
        <p class="mt-3 text-sm text-emerald-100/90 leading-relaxed">
          Sign in with your password or request an instant one-time code to access mock tests, PYQs, and analytics.
        </p>
      </div>

      <div class="relative z-10 mt-8 pt-6 border-t border-emerald-800/80 space-y-2.5 text-xs text-emerald-100">
        <div class="flex items-center gap-2.5">
          <span class="w-5 h-5 rounded-full bg-emerald-800 text-emerald-200 flex items-center justify-center font-bold">&#10003;</span>
          <span>Passwordless 6-digit Email OTP Login</span>
        </div>
        <div class="flex items-center gap-2.5">
          <span class="w-5 h-5 rounded-full bg-emerald-800 text-emerald-200 flex items-center justify-center font-bold">&#10003;</span>
          <span>Encrypted &amp; CSRF-protected sessions</span>
        </div>
        <div class="flex items-center gap-2.5">
          <span class="w-5 h-5 rounded-full bg-emerald-800 text-emerald-200 flex items-center justify-center font-bold">&#10003;</span>
          <span>Instant self-service password recovery</span>
        </div>
      </div>
    </div>

    <!-- Right Login Form Card -->
    <div class="lg:col-span-7 p-6 sm:p-10 flex flex-col justify-center">
      <div class="mb-6">
        <h1 class="text-2xl font-extrabold text-slate-900">Sign in to Student Account</h1>
        <p class="text-sm text-slate-500 mt-1">Choose your preferred sign-in method below.</p>
      </div>

      <!-- Mode Tabs -->
      <div class="grid grid-cols-2 p-1 rounded-xl bg-slate-100 border border-slate-200 mb-6" role="tablist">
        <button type="button" id="tabPassword" role="tab" aria-selected="true"
                class="py-2.5 px-3 rounded-lg text-xs sm:text-sm font-bold bg-white text-navy shadow-sm transition">
          Password Login
        </button>
        <button type="button" id="tabOtp" role="tab" aria-selected="false"
                class="py-2.5 px-3 rounded-lg text-xs sm:text-sm font-bold text-slate-600 hover:text-slate-900 transition">
          Email OTP Login
        </button>
      </div>

      <!-- Alert Banner -->
      <div id="alertBox" class="hidden mb-4 p-3.5 rounded-xl text-xs font-semibold"></div>

      <!-- Panel 1: Password Login -->
      <form id="passwordForm" class="space-y-4" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <div>
          <label for="pwEmail" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Email Address</label>
          <input type="email" id="pwEmail" name="email" required autocomplete="email"
                 placeholder="student@example.com"
                 class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-emerald-600 transition">
          <p id="pwEmailErr" class="hidden text-[11px] text-rose-600 font-semibold mt-1"></p>
        </div>

        <div>
          <label for="pwPassword" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Password</label>
          <div class="relative">
            <input type="password" id="pwPassword" name="password" required autocomplete="current-password"
                   placeholder="Enter your password"
                   class="w-full pl-4 pr-11 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-emerald-600 transition">
            <button type="button" id="togglePwBtn" aria-label="Show or hide password"
                    class="absolute inset-y-0 right-0 px-3.5 flex items-center text-slate-400 hover:text-slate-700">
              <svg id="eyeOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
              <svg id="eyeClosed" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
              </svg>
            </button>
          </div>
          <div class="mt-2 flex items-center justify-between">
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
              <input type="checkbox" id="pwRemember" name="remember_me" value="1"
                     class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
              <span class="text-xs font-semibold text-slate-600">Remember Me</span>
            </label>
            <a href="forgot-password.php" class="text-xs font-bold text-saffron hover:text-orange-600 hover:underline">
              Forgot Password?
            </a>
          </div>
        </div>

        <button type="submit" id="pwSubmitBtn"
                class="w-full py-3.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm shadow-sm transition flex items-center justify-center gap-2">
          <svg id="pwSpinner" class="hidden animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          <span id="pwSubmitText">Sign In</span>
        </button>
      </form>

      <!-- Panel 2: Email OTP Login -->
      <div id="otpPanel" class="hidden space-y-4">
        <!-- Step A: Request OTP -->
        <form id="otpRequestForm" class="space-y-4" novalidate>
          <div>
            <label for="otpEmail" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Registered Email Address</label>
            <input type="email" id="otpEmail" required autocomplete="email"
                   placeholder="student@example.com"
                   class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 transition">
          </div>

          <button type="submit" id="otpReqBtn"
                  class="w-full py-3.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-extrabold text-sm shadow-sm transition flex items-center justify-center gap-2">
            <svg id="otpReqSpinner" class="hidden animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span id="otpReqText">Send 6-Digit Login OTP</span>
          </button>
        </form>

        <!-- Step B: Verify OTP -->
        <form id="otpVerifyForm" class="hidden space-y-4" novalidate>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex items-center justify-between">
            <span>Code sent to <strong id="otpTargetEmail" class="text-slate-900"></strong></span>
            <button type="button" id="otpChangeEmailBtn" class="text-emerald-700 font-bold hover:underline">Change</button>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-2">Enter 6-Digit Code</label>
            <div class="grid grid-cols-6 gap-2" id="otpDigitGroup">
              <?php for ($i = 0; $i < 6; $i++): ?>
                <input type="text" inputmode="numeric" maxlength="1" pattern="\d"
                       aria-label="OTP digit <?= $i + 1 ?>"
                       class="otp-digit w-full h-12 text-center text-xl font-mono font-extrabold rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <?php endfor; ?>
            </div>
          </div>

          <label class="inline-flex items-center gap-2 cursor-pointer select-none">
            <input type="checkbox" id="otpRemember" value="1"
                   class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
            <span class="text-xs font-semibold text-slate-600">Remember Me</span>
          </label>

          <button type="submit" id="otpVerifyBtn"
                  class="w-full py-3.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition flex items-center justify-center gap-2">
            <svg id="otpVerifySpinner" class="hidden animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span id="otpVerifyText">Verify &amp; Sign In</span>
          </button>

          <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="text-slate-500">Didn't receive the code?</span>
            <button type="button" id="otpResendBtn" disabled
                    class="font-bold text-emerald-700 hover:underline disabled:text-slate-400 disabled:no-underline">
              Resend in 60s
            </button>
          </div>
        </form>
      </div>

      <div class="mt-6 pt-5 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
        <a href="<?= htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') ?>" class="hover:text-navy font-semibold">&larr; Back to Home</a>
        <a href="<?= htmlspecialchars(ADMIN_URL . '/login.php', ENT_QUOTES, 'UTF-8') ?>" class="hover:text-navy font-semibold">Staff / Admin Login &rarr;</a>
      </div>
    </div>
  </div>

<script>
(function () {
  const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
  const alertBox = document.getElementById('alertBox');
  const tabPassword = document.getElementById('tabPassword');
  const tabOtp = document.getElementById('tabOtp');
  const passwordForm = document.getElementById('passwordForm');
  const otpPanel = document.getElementById('otpPanel');

  function showAlert(msg, type = 'error') {
    alertBox.textContent = msg;
    alertBox.className = 'mb-4 p-3.5 rounded-xl text-xs font-semibold ' + (
      type === 'success'
        ? 'bg-emerald-50 border border-emerald-200 text-emerald-800'
        : 'bg-rose-50 border border-rose-200 text-rose-800'
    );
    alertBox.classList.remove('hidden');
  }

  function hideAlert() {
    alertBox.classList.add('hidden');
  }

  function switchTab(mode) {
    hideAlert();
    if (mode === 'password') {
      tabPassword.className = 'py-2.5 px-3 rounded-lg text-xs sm:text-sm font-bold bg-white text-navy shadow-sm transition';
      tabOtp.className = 'py-2.5 px-3 rounded-lg text-xs sm:text-sm font-bold text-slate-600 hover:text-slate-900 transition';
      tabPassword.setAttribute('aria-selected', 'true');
      tabOtp.setAttribute('aria-selected', 'false');
      passwordForm.classList.remove('hidden');
      otpPanel.classList.add('hidden');
    } else {
      tabOtp.className = 'py-2.5 px-3 rounded-lg text-xs sm:text-sm font-bold bg-white text-navy shadow-sm transition';
      tabPassword.className = 'py-2.5 px-3 rounded-lg text-xs sm:text-sm font-bold text-slate-600 hover:text-slate-900 transition';
      tabOtp.setAttribute('aria-selected', 'true');
      tabPassword.setAttribute('aria-selected', 'false');
      passwordForm.classList.add('hidden');
      otpPanel.classList.remove('hidden');
    }
  }

  tabPassword.addEventListener('click', () => switchTab('password'));
  tabOtp.addEventListener('click', () => switchTab('otp'));

  // Show/Hide Password Toggle
  const pwInput = document.getElementById('pwPassword');
  const togglePwBtn = document.getElementById('togglePwBtn');
  const eyeOpen = document.getElementById('eyeOpen');
  const eyeClosed = document.getElementById('eyeClosed');
  togglePwBtn.addEventListener('click', () => {
    const isHidden = pwInput.type === 'password';
    pwInput.type = isHidden ? 'text' : 'password';
    eyeOpen.classList.toggle('hidden', isHidden);
    eyeClosed.classList.toggle('hidden', !isHidden);
  });

  // Password Login Submit
  passwordForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    hideAlert();
    const email = document.getElementById('pwEmail').value.trim();
    const password = pwInput.value;
    const remember = document.getElementById('pwRemember').checked ? '1' : '';
    const emailErr = document.getElementById('pwEmailErr');

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      emailErr.textContent = 'Please enter a valid email address.';
      emailErr.classList.remove('hidden');
      return;
    }
    emailErr.classList.add('hidden');

    if (!password) {
      showAlert('Please enter your password.');
      return;
    }

    const btn = document.getElementById('pwSubmitBtn');
    const spinner = document.getElementById('pwSpinner');
    const text = document.getElementById('pwSubmitText');
    btn.disabled = true;
    spinner.classList.remove('hidden');
    text.textContent = 'Signing in...';

    try {
      const res = await fetch('login.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
          ajax_action: 'password_login',
          csrf_token: CSRF_TOKEN,
          email,
          password,
          remember_me: remember
        }).toString()
      });
      const data = await res.json();
      if (data.success) {
        showAlert('Login successful! Redirecting...', 'success');
        window.location.href = data.redirect;
      } else {
        showAlert(data.message || 'Invalid email or password.');
      }
    } catch {
      showAlert('Network error. Please try again.');
    } finally {
      btn.disabled = false;
      spinner.classList.add('hidden');
      text.textContent = 'Sign In';
    }
  });

  // Segmented 6-digit OTP inputs (auto-focus + paste)
  const digitInputs = Array.from(document.querySelectorAll('.otp-digit'));
  function getOtpValue() {
    return digitInputs.map(el => el.value).join('');
  }
  digitInputs.forEach((input, idx) => {
    input.addEventListener('input', (e) => {
      const val = e.target.value.replace(/\D/g, '');
      e.target.value = val.slice(-1);
      if (val && idx < digitInputs.length - 1) {
        digitInputs[idx + 1].focus();
      }
    });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !e.target.value && idx > 0) {
        digitInputs[idx - 1].focus();
      }
    });
    input.addEventListener('paste', (e) => {
      const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
      if (!pasted) return;
      e.preventDefault();
      pasted.split('').forEach((ch, i) => {
        if (digitInputs[i]) digitInputs[i].value = ch;
      });
      const focusIdx = Math.min(pasted.length, digitInputs.length - 1);
      digitInputs[focusIdx].focus();
    });
  });

  // OTP Request & Resend Cooldown
  let cooldownTimer = null;
  function startCooldown(seconds) {
    const btn = document.getElementById('otpResendBtn');
    if (cooldownTimer) clearInterval(cooldownTimer);
    let left = seconds;
    btn.disabled = left > 0;
    btn.textContent = left > 0 ? `Resend in ${left}s` : 'Resend OTP';
    if (left <= 0) return;

    cooldownTimer = setInterval(() => {
      left -= 1;
      if (left <= 0) {
        clearInterval(cooldownTimer);
        btn.disabled = false;
        btn.textContent = 'Resend OTP';
      } else {
        btn.textContent = `Resend in ${left}s`;
      }
    }, 1000);
  }

  async function sendOtp(email) {
    const res = await fetch('login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        ajax_action: 'otp_request',
        csrf_token: CSRF_TOKEN,
        email
      }).toString()
    });
    return res.json();
  }

  document.getElementById('otpRequestForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    hideAlert();
    const email = document.getElementById('otpEmail').value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      showAlert('Please enter a valid email address.');
      return;
    }

    const btn = document.getElementById('otpReqBtn');
    const spinner = document.getElementById('otpReqSpinner');
    const text = document.getElementById('otpReqText');
    btn.disabled = true;
    spinner.classList.remove('hidden');
    text.textContent = 'Sending OTP...';

    try {
      const data = await sendOtp(email);
      if (data.success) {
        document.getElementById('otpTargetEmail').textContent = email;
        document.getElementById('otpRequestForm').classList.add('hidden');
        document.getElementById('otpVerifyForm').classList.remove('hidden');
        digitInputs.forEach(d => d.value = '');
        digitInputs[0].focus();
        showAlert(data.message, 'success');
        startCooldown(data.cooldown_remaining || 60);
      } else {
        showAlert(data.message);
        if (data.cooldown_remaining > 0) startCooldown(data.cooldown_remaining);
      }
    } catch {
      showAlert('Network error while sending OTP.');
    } finally {
      btn.disabled = false;
      spinner.classList.add('hidden');
      text.textContent = 'Send 6-Digit Login OTP';
    }
  });

  document.getElementById('otpResendBtn').addEventListener('click', async () => {
    hideAlert();
    const email = document.getElementById('otpTargetEmail').textContent.trim();
    const data = await sendOtp(email);
    showAlert(data.message, data.success ? 'success' : 'error');
    startCooldown(data.cooldown_remaining || 60);
  });

  document.getElementById('otpChangeEmailBtn').addEventListener('click', () => {
    hideAlert();
    document.getElementById('otpVerifyForm').classList.add('hidden');
    document.getElementById('otpRequestForm').classList.remove('hidden');
  });

  document.getElementById('otpVerifyForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    hideAlert();
    const email = document.getElementById('otpTargetEmail').textContent.trim();
    const code = getOtpValue();
    const remember = document.getElementById('otpRemember').checked ? '1' : '';

    if (!/^\d{6}$/.test(code)) {
      showAlert('Please enter all 6 digits of your OTP code.');
      return;
    }

    const btn = document.getElementById('otpVerifyBtn');
    const spinner = document.getElementById('otpVerifySpinner');
    const text = document.getElementById('otpVerifyText');
    btn.disabled = true;
    spinner.classList.remove('hidden');
    text.textContent = 'Verifying...';

    try {
      const res = await fetch('login.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
          ajax_action: 'otp_verify',
          csrf_token: CSRF_TOKEN,
          email,
          otp_code: code,
          remember_me: remember
        }).toString()
      });
      const data = await res.json();
      if (data.success) {
        showAlert('Verified! Redirecting...', 'success');
        window.location.href = data.redirect;
      } else {
        showAlert(data.message || 'Verification failed.');
      }
    } catch {
      showAlert('Network error while verifying OTP.');
    } finally {
      btn.disabled = false;
      spinner.classList.add('hidden');
      text.textContent = 'Verify & Sign In';
    }
  });
})();
</script>
</body>
</html>
