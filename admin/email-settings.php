<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/rbac_guard.php';
require_once __DIR__ . '/../config/encryption.php';
require_once __DIR__ . '/../services/MailerService.php';

use App\Services\MailerService;

$sessionUser = require_permission('rbac.view');
$csrfToken = pyqlab_csrf_token();

$mailer = new MailerService($pdo);
$currentSettings = $mailer->getSettings();

// Handle AJAX Test Email Request
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'send_test_ajax'
) {
    header('Content-Type: application/json; charset=utf-8');

    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token. Please refresh the page.']);
        exit;
    }

    $testRecipient = trim((string) ($_POST['test_email'] ?? ''));
    if (!filter_var($testRecipient, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Please enter a valid recipient email address.']);
        exit;
    }

    $result = $mailer->sendTestEmail($testRecipient);
    echo json_encode($result);
    exit;
}

$flashSuccess = '';
$flashError = '';
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf($_POST['csrf_token'] ?? '')) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'save_settings');

        if ($action === 'save_settings') {
            $smtpHost = trim((string) ($_POST['smtp_host'] ?? ''));
            $smtpPort = (int) ($_POST['smtp_port'] ?? 587);
            $smtpEncryption = strtolower(trim((string) ($_POST['smtp_encryption'] ?? 'tls')));
            $smtpUsername = trim((string) ($_POST['smtp_username'] ?? ''));
            $smtpPassword = (string) ($_POST['smtp_password'] ?? '');
            $fromEmail = trim((string) ($_POST['from_email'] ?? ''));
            $fromName = trim((string) ($_POST['from_name'] ?? ''));
            $isEnabled = isset($_POST['is_enabled']) ? 1 : 0;
            $allowSelfSigned = isset($_POST['allow_self_signed_ssl']) ? 1 : 0;

            if ($smtpHost === '') {
                $flashError = 'SMTP Host is required.';
            } elseif ($smtpPort < 1 || $smtpPort > 65535) {
                $flashError = 'SMTP Port must be between 1 and 65535.';
            } elseif (!in_array($smtpEncryption, ['tls', 'ssl', 'none'], true)) {
                $flashError = 'Invalid encryption type selected.';
            } elseif (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Please enter a valid From Email address.';
            } elseif ($fromName === '') {
                $flashError = 'From Name is required.';
            } else {
                // Keep existing encrypted password if left blank on update
                if ($smtpPassword !== '') {
                    $encryptedPassword = EncryptionHelper::encrypt($smtpPassword);
                } elseif ($currentSettings && isset($currentSettings['smtp_password_encrypted'])) {
                    $encryptedPassword = (string) $currentSettings['smtp_password_encrypted'];
                } else {
                    $encryptedPassword = '';
                }

                if ($currentSettings) {
                    $stmt = $pdo->prepare(
                        'UPDATE email_settings
                         SET smtp_host = ?, smtp_port = ?, smtp_encryption = ?, smtp_username = ?,
                             smtp_password_encrypted = ?, from_email = ?, from_name = ?,
                             is_enabled = ?, allow_self_signed_ssl = ?, updated_by = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([
                        $smtpHost,
                        $smtpPort,
                        $smtpEncryption,
                        $smtpUsername,
                        $encryptedPassword,
                        $fromEmail,
                        $fromName,
                        $isEnabled,
                        $allowSelfSigned,
                        (int) $sessionUser['id'],
                        (int) $currentSettings['id'],
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO email_settings
                         (smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password_encrypted, from_email, from_name, is_enabled, allow_self_signed_ssl, updated_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $smtpHost,
                        $smtpPort,
                        $smtpEncryption,
                        $smtpUsername,
                        $encryptedPassword,
                        $fromEmail,
                        $fromName,
                        $isEnabled,
                        $allowSelfSigned,
                        (int) $sessionUser['id'],
                    ]);
                }

                $flashSuccess = 'SMTP Email Gateway settings saved successfully.';
                $currentSettings = $mailer->getSettings();
            }
        } elseif ($action === 'send_test') {
            $testRecipient = trim((string) ($_POST['test_email'] ?? ''));
            if (!filter_var($testRecipient, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Please enter a valid recipient email for the test.';
            } else {
                $testResult = $mailer->sendTestEmail($testRecipient);
            }
        }
    }
}

$pageTitle = 'Email Gateway Settings — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-navy">Email Gateway Management</h1>
      <p class="text-sm text-slate-600 mt-1">Configure dynamic PHPMailer SMTP settings, encrypted credentials, and test delivery.</p>
    </div>
    <a href="email-logs.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-emerald-600 text-sm font-bold text-navy shadow-sm transition">
      View Email Logs &rarr;
    </a>
  </div>

  <?php if ($flashSuccess !== ''): ?>
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">
      <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php if ($flashError !== ''): ?>
    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-semibold">
      <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- SMTP Configuration Form -->
    <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
      <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-5">
        <h2 class="text-lg font-extrabold text-navy">SMTP Configuration</h2>
        <?php if (!empty($currentSettings['is_enabled'])): ?>
          <span class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">Service Enabled</span>
        <?php else: ?>
          <span class="px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-600">Service Disabled</span>
        <?php endif; ?>
      </div>

      <form method="POST" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="save_settings">

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="sm:col-span-2">
            <label for="smtp_host" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">SMTP Host</label>
            <input type="text" id="smtp_host" name="smtp_host" required
                   placeholder="smtp.gmail.com"
                   value="<?= htmlspecialchars((string) ($currentSettings['smtp_host'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>
          <div>
            <label for="smtp_port" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">SMTP Port</label>
            <input type="number" id="smtp_port" name="smtp_port" required min="1" max="65535"
                   value="<?= htmlspecialchars((string) ($currentSettings['smtp_port'] ?? 587), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label for="smtp_encryption" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Encryption</label>
            <?php $enc = (string) ($currentSettings['smtp_encryption'] ?? 'tls'); ?>
            <select id="smtp_encryption" name="smtp_encryption"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
              <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>TLS (STARTTLS - Port 587)</option>
              <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL (SMTPS - Port 465)</option>
              <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>>None</option>
            </select>
          </div>
          <div>
            <label for="smtp_username" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">SMTP Username</label>
            <input type="text" id="smtp_username" name="smtp_username"
                   placeholder="user@example.com"
                   value="<?= htmlspecialchars((string) ($currentSettings['smtp_username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>
          <div>
            <label for="smtp_password" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">SMTP Password</label>
            <input type="password" id="smtp_password" name="smtp_password" autocomplete="new-password"
                   placeholder="<?= !empty($currentSettings['smtp_password_encrypted']) ? '•••••••• (Leave blank to keep)' : 'Enter SMTP password' ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label for="from_email" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">From Email</label>
            <input type="email" id="from_email" name="from_email" required
                   placeholder="noreply@yourdomain.com"
                   value="<?= htmlspecialchars((string) ($currentSettings['from_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>
          <div>
            <label for="from_name" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">From Name</label>
            <input type="text" id="from_name" name="from_name" required
                   placeholder="PYQLAB Support"
                   value="<?= htmlspecialchars((string) ($currentSettings['from_name'] ?? 'PYQLAB'), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-2 border-t border-slate-100">
          <div class="flex flex-wrap items-center gap-5">
            <label class="inline-flex items-center gap-2.5 cursor-pointer">
              <input type="checkbox" name="is_enabled" value="1"
                     <?= !empty($currentSettings['is_enabled']) ? 'checked' : '' ?>
                     class="w-5 h-5 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
              <span class="text-sm font-bold text-slate-700">Enable Email Service</span>
            </label>

            <label class="inline-flex items-center gap-2.5 cursor-pointer" title="Enable for self-signed or mismatched CN mail server certificates">
              <input type="checkbox" name="allow_self_signed_ssl" value="1"
                     <?= !empty($currentSettings['allow_self_signed_ssl']) ? 'checked' : '' ?>
                     class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
              <span class="text-xs font-semibold text-slate-600">Allow Self-Signed SSL</span>
            </label>
          </div>

          <button type="submit"
                  class="px-6 py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white text-sm font-extrabold shadow-sm transition">
            Save Gateway Settings
          </button>
        </div>
      </form>
    </div>

    <!-- Test Connection Panel -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between">
      <div>
        <h2 class="text-lg font-extrabold text-navy border-b border-slate-100 pb-4 mb-5">Test SMTP Connection</h2>
        <p class="text-xs text-slate-600 mb-4 leading-relaxed">
          Sends a test email using your <strong>saved</strong> SMTP configuration and displays the exact PHPMailer status or <code class="bg-slate-100 px-1 rounded">ErrorInfo</code>.
        </p>

        <form id="testEmailForm" method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="send_test">

          <div>
            <label for="test_email" class="block text-xs font-bold text-slate-700 uppercase tracking-wide mb-1.5">Recipient Email</label>
            <input type="email" id="test_email" name="test_email" required
                   placeholder="admin@example.com"
                   value="<?= htmlspecialchars((string) ($sessionUser['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
          </div>

          <button type="submit" id="sendTestBtn"
                  class="w-full py-2.5 px-4 rounded-xl bg-saffron hover:bg-orange-600 text-white text-sm font-extrabold shadow-sm transition">
            Send Test Email
          </button>
        </form>

        <div id="testResultBox" class="mt-4 <?= $testResult === null ? 'hidden' : '' ?>">
          <?php if ($testResult !== null): ?>
            <?php if ($testResult['success']): ?>
              <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs space-y-2">
                <div class="font-bold">
                  <span class="inline-block px-2 py-0.5 rounded-full bg-emerald-600 text-white mr-1.5">DELIVERED</span>
                  Test email sent successfully!
                </div>
                <?php if (!empty($testResult['debug_log'])): ?>
                  <details class="mt-2">
                    <summary class="cursor-pointer font-semibold text-emerald-900 hover:underline">View Raw SMTP Transcript</summary>
                    <pre class="mt-2 whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2.5 rounded border border-emerald-200 max-h-56 overflow-y-auto"><?= htmlspecialchars((string) $testResult['debug_log'], ENT_QUOTES, 'UTF-8') ?></pre>
                  </details>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-2">
                <div class="font-bold">Delivery Failed (PHPMailer ErrorInfo):</div>
                <pre class="whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2 rounded border border-rose-200"><?= htmlspecialchars((string) $testResult['error'], ENT_QUOTES, 'UTF-8') ?></pre>
                <?php if (!empty($testResult['hint'])): ?>
                  <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-[11px]">
                    <strong>Hint:</strong> <?= htmlspecialchars((string) $testResult['hint'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($testResult['debug_log'])): ?>
                  <details class="mt-2">
                    <summary class="cursor-pointer font-semibold text-rose-900 hover:underline">View Raw SMTP Transcript</summary>
                    <pre class="mt-2 whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2.5 rounded border border-rose-200 max-h-56 overflow-y-auto"><?= htmlspecialchars((string) $testResult['debug_log'], ENT_QUOTES, 'UTF-8') ?></pre>
                  </details>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <div class="mt-6 pt-4 border-t border-slate-100 text-[11px] text-slate-500">
        SMTP passwords are encrypted with AES-256-CBC + HMAC-SHA256 before storage.
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('testEmailForm')?.addEventListener('submit', async function (e) {
  e.preventDefault();
  const btn = document.getElementById('sendTestBtn');
  const box = document.getElementById('testResultBox');
  const email = document.getElementById('test_email').value.trim();
  const csrf = this.querySelector('input[name="csrf_token"]').value;

  btn.disabled = true;
  btn.textContent = 'Sending Test Email...';
  box.classList.remove('hidden');
  box.innerHTML = '<div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 text-xs font-semibold">Connecting to SMTP server...</div>';

  try {
    const body = new URLSearchParams({
      action: 'send_test_ajax',
      csrf_token: csrf,
      test_email: email
    });
    const res = await fetch('email-settings.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    });
    const data = await res.json();

    function buildTranscriptDetails(transcript, borderClass, textClass) {
      if (!transcript) return null;
      const details = document.createElement('details');
      details.className = 'mt-2';
      const summary = document.createElement('summary');
      summary.className = `cursor-pointer font-semibold ${textClass} hover:underline`;
      summary.textContent = 'View Raw SMTP Transcript';
      const pre = document.createElement('pre');
      pre.className = `mt-2 whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2.5 rounded border ${borderClass} max-h-56 overflow-y-auto`;
      pre.textContent = transcript;
      details.appendChild(summary);
      details.appendChild(pre);
      return details;
    }

    if (data.success) {
      const okDiv = document.createElement('div');
      okDiv.className = 'p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs space-y-2';
      okDiv.innerHTML = '<div class="font-bold"><span class="inline-block px-2 py-0.5 rounded-full bg-emerald-600 text-white mr-1.5">DELIVERED</span>Test email sent successfully!</div>';
      const transcriptEl = buildTranscriptDetails(data.debug_log, 'border-emerald-200', 'text-emerald-900');
      if (transcriptEl) okDiv.appendChild(transcriptEl);
      box.innerHTML = '';
      box.appendChild(okDiv);
    } else {
      const errDiv = document.createElement('div');
      errDiv.className = 'p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-2';

      const title = document.createElement('div');
      title.className = 'font-bold';
      title.textContent = 'Delivery Failed (PHPMailer ErrorInfo):';
      errDiv.appendChild(title);

      const pre = document.createElement('pre');
      pre.className = 'whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2 rounded border border-rose-200';
      pre.textContent = data.error || 'Unknown SMTP error';
      errDiv.appendChild(pre);

      if (data.hint) {
        const hintDiv = document.createElement('div');
        hintDiv.className = 'p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-[11px]';
        const strong = document.createElement('strong');
        strong.textContent = 'Hint: ';
        hintDiv.appendChild(strong);
        hintDiv.appendChild(document.createTextNode(data.hint));
        errDiv.appendChild(hintDiv);
      }

      const transcriptEl = buildTranscriptDetails(data.debug_log, 'border-rose-200', 'text-rose-900');
      if (transcriptEl) errDiv.appendChild(transcriptEl);

      box.innerHTML = '';
      box.appendChild(errDiv);
    }
  } catch (err) {
    box.innerHTML = '<div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">Network error while sending test email.</div>';
  } finally {
    btn.disabled = false;
    btn.textContent = 'Send Test Email';
  }
});
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
