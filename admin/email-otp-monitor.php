<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/rbac_guard.php';
require_once __DIR__ . '/../services/MailerService.php';

$sessionUser = require_permission('rbac.view');
$csrfToken = pyqlab_csrf_token();
new \App\Services\MailerService($pdo);

$activeTab = ($_GET['tab'] ?? 'emails') === 'otps' ? 'otps' : 'emails';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Tab 1: Email Logs filters
$emailSearch = trim((string) ($_GET['eq'] ?? ''));
$emailStatus = trim((string) ($_GET['estatus'] ?? ''));
$emailType = trim((string) ($_GET['etype'] ?? ''));

// Tab 2: OTP Logs filters
$otpSearch = trim((string) ($_GET['oq'] ?? ''));
$otpStatus = trim((string) ($_GET['ostatus'] ?? ''));
$otpPurpose = trim((string) ($_GET['opurpose'] ?? ''));

$emailLogs = [];
$otpLogs = [];
$totalRows = 0;
$totalPages = 1;

if ($activeTab === 'emails') {
    $where = [];
    $params = [];

    if ($emailSearch !== '') {
        $where[] = '(recipient_email LIKE ? OR subject LIKE ?)';
        $like = '%' . $emailSearch . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if (in_array($emailStatus, ['sent', 'failed'], true)) {
        $where[] = 'status = ?';
        $params[] = $emailStatus;
    } else {
        $emailStatus = '';
    }
    if (in_array($emailType, ['otp', 'password_reset', 'notification', 'test'], true)) {
        $where[] = 'email_type = ?';
        $params[] = $emailType;
    } else {
        $emailType = '';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM email_logs {$whereSql}");
    $cStmt->execute($params);
    $totalRows = (int) $cStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $dStmt = $pdo->prepare(
        "SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, otp_id, sent_at
         FROM email_logs {$whereSql}
         ORDER BY id DESC LIMIT ? OFFSET ?"
    );
    foreach ($params as $i => $v) {
        $dStmt->bindValue($i + 1, $v, PDO::PARAM_STR);
    }
    $dStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $dStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $dStmt->execute();
    $emailLogs = $dStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $where = [];
    $params = [];

    if ($otpSearch !== '') {
        $where[] = 'email LIKE ?';
        $params[] = '%' . $otpSearch . '%';
    }
    if ($otpPurpose !== '') {
        $where[] = 'purpose = ?';
        $params[] = $otpPurpose;
    }
    if ($otpStatus === 'active') {
        $where[] = 'is_used = 0 AND attempts < 5 AND expires_at >= NOW()';
    } elseif ($otpStatus === 'used') {
        $where[] = 'is_used = 1 AND attempts < 5';
    } elseif ($otpStatus === 'locked') {
        $where[] = 'attempts >= 5';
    } elseif ($otpStatus === 'expired') {
        $where[] = 'is_used = 0 AND attempts < 5 AND expires_at < NOW()';
    } else {
        $otpStatus = '';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM otp_codes {$whereSql}");
    $cStmt->execute($params);
    $totalRows = (int) $cStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $dStmt = $pdo->prepare(
        "SELECT o.id, o.email, o.user_role, o.purpose, o.otp_encrypted, o.attempts, o.is_used, o.expires_at, o.created_at,
                (o.expires_at < NOW()) AS is_expired,
                (SELECT e.id FROM email_logs e WHERE e.otp_id = o.id ORDER BY e.id DESC LIMIT 1) AS linked_email_id
         FROM otp_codes o
         {$whereSql}
         ORDER BY o.id DESC
         LIMIT ? OFFSET ?"
    );
    foreach ($params as $i => $v) {
        $dStmt->bindValue($i + 1, $v, PDO::PARAM_STR);
    }
    $dStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $dStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $dStmt->execute();
    $otpLogs = $dStmt->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = 'Email & OTP Monitor — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-navy">Email &amp; OTP Support Monitor</h1>
      <p class="text-sm text-slate-600 mt-1">Inspect rendered email deliveries, decrypt active OTPs for support, or revoke codes.</p>
    </div>
    <a href="email-settings.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-emerald-600 text-sm font-bold text-navy shadow-sm transition">
      SMTP Gateway Settings &rarr;
    </a>
  </div>

  <!-- Tabs -->
  <div class="flex items-center gap-2 border-b border-slate-200">
    <a href="?tab=emails"
       class="px-5 py-2.5 text-sm font-extrabold rounded-t-xl border-b-2 transition <?= $activeTab === 'emails' ? 'border-saffron bg-white text-navy' : 'border-transparent text-slate-500 hover:text-navy' ?>">
      Email Logs Viewer
    </a>
    <a href="?tab=otps"
       class="px-5 py-2.5 text-sm font-extrabold rounded-t-xl border-b-2 transition <?= $activeTab === 'otps' ? 'border-saffron bg-white text-navy' : 'border-transparent text-slate-500 hover:text-navy' ?>">
      OTP Logs Viewer
    </a>
  </div>

  <?php if ($activeTab === 'emails'): ?>
    <!-- Tab 1: Email Logs Viewer -->
    <form method="GET" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
      <input type="hidden" name="tab" value="emails">
      <input type="text" name="eq" value="<?= htmlspecialchars($emailSearch, ENT_QUOTES, 'UTF-8') ?>"
             placeholder="Search recipient or subject..."
             class="sm:col-span-2 px-3.5 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
      <select name="etype" class="px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
        <option value="">All Types</option>
        <option value="password_reset" <?= $emailType === 'password_reset' ? 'selected' : '' ?>>Password Reset</option>
        <option value="otp" <?= $emailType === 'otp' ? 'selected' : '' ?>>OTP Login</option>
        <option value="notification" <?= $emailType === 'notification' ? 'selected' : '' ?>>Notification</option>
        <option value="test" <?= $emailType === 'test' ? 'selected' : '' ?>>Test</option>
      </select>
      <div class="flex gap-2">
        <select name="estatus" class="flex-1 px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
          <option value="">All Status</option>
          <option value="sent" <?= $emailStatus === 'sent' ? 'selected' : '' ?>>Sent</option>
          <option value="failed" <?= $emailStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white text-sm font-bold transition">Filter</button>
      </div>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
          <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500 font-bold">
            <tr>
              <th class="px-4 py-3">Recipient</th>
              <th class="px-4 py-3">Subject</th>
              <th class="px-4 py-3">Type</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Error Message</th>
              <th class="px-4 py-3">Timestamp</th>
              <th class="px-4 py-3 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$emailLogs): ?>
              <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No email logs found.</td></tr>
            <?php else: ?>
              <?php foreach ($emailLogs as $log): ?>
                <tr class="hover:bg-slate-50/70">
                  <td class="px-4 py-3 font-semibold text-slate-800 whitespace-nowrap"><?= htmlspecialchars((string) $log['recipient_email'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 text-slate-700 max-w-xs truncate"><?= htmlspecialchars((string) $log['subject'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 whitespace-nowrap"><span class="px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700"><?= htmlspecialchars((string) $log['email_type'], ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $log['status'] === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                      <?= htmlspecialchars((string) $log['status'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </td>
                  <td class="px-4 py-3 text-xs text-rose-700 max-w-xs truncate"><?= $log['error_message'] ? htmlspecialchars((string) $log['error_message'], ENT_QUOTES, 'UTF-8') : '<span class="text-slate-400">—</span>' ?></td>
                  <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap"><?= htmlspecialchars((string) $log['sent_at'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">
                    <button type="button" onclick="openEmailModal({id: <?= (int) $log['id'] ?>})"
                            class="px-3 py-1.5 rounded-lg bg-navy hover:bg-emerald-900 text-white text-xs font-bold transition">
                      View Email
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php else: ?>
    <!-- Tab 2: OTP Logs Viewer -->
    <form method="GET" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
      <input type="hidden" name="tab" value="otps">
      <input type="text" name="oq" value="<?= htmlspecialchars($otpSearch, ENT_QUOTES, 'UTF-8') ?>"
             placeholder="Search recipient email..."
             class="sm:col-span-2 px-3.5 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
      <select name="opurpose" class="px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
        <option value="">All Purposes</option>
        <option value="password_reset" <?= $otpPurpose === 'password_reset' ? 'selected' : '' ?>>password_reset</option>
        <option value="login" <?= $otpPurpose === 'login' ? 'selected' : '' ?>>login</option>
        <option value="student_password_reset" <?= $otpPurpose === 'student_password_reset' ? 'selected' : '' ?>>student_password_reset</option>
        <option value="staff_password_change" <?= $otpPurpose === 'staff_password_change' ? 'selected' : '' ?>>staff_password_change</option>
        <option value="modal_reset_student" <?= $otpPurpose === 'modal_reset_student' ? 'selected' : '' ?>>modal_reset_student</option>
        <option value="modal_reset_staff" <?= $otpPurpose === 'modal_reset_staff' ? 'selected' : '' ?>>modal_reset_staff</option>
      </select>
      <div class="flex gap-2">
        <select name="ostatus" class="flex-1 px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
          <option value="">All Status</option>
          <option value="active" <?= $otpStatus === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="used" <?= $otpStatus === 'used' ? 'selected' : '' ?>>Used</option>
          <option value="expired" <?= $otpStatus === 'expired' ? 'selected' : '' ?>>Expired</option>
          <option value="locked" <?= $otpStatus === 'locked' ? 'selected' : '' ?>>Locked</option>
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white text-sm font-bold transition">Filter</button>
      </div>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
          <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500 font-bold">
            <tr>
              <th class="px-4 py-3">Recipient Email</th>
              <th class="px-4 py-3">Role</th>
              <th class="px-4 py-3">Purpose</th>
              <th class="px-4 py-3">OTP Code</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Attempts</th>
              <th class="px-4 py-3">Created At</th>
              <th class="px-4 py-3">Expires At</th>
              <th class="px-4 py-3 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$otpLogs): ?>
              <tr><td colspan="9" class="px-4 py-10 text-center text-slate-500">No OTP records found.</td></tr>
            <?php else: ?>
              <?php foreach ($otpLogs as $otp): ?>
                <?php
                  $attempts = (int) $otp['attempts'];
                  $isUsed = (int) $otp['is_used'] === 1;
                  $isExpired = (int) $otp['is_expired'] === 1;
                  if ($attempts >= 5) {
                      $badgeLabel = 'Locked';
                      $badgeCls = 'bg-rose-100 text-rose-800';
                  } elseif ($isUsed) {
                      $badgeLabel = 'Used';
                      $badgeCls = 'bg-blue-100 text-blue-800';
                  } elseif ($isExpired) {
                      $badgeLabel = 'Expired';
                      $badgeCls = 'bg-slate-200 text-slate-700';
                  } else {
                      $badgeLabel = 'Active';
                      $badgeCls = 'bg-emerald-100 text-emerald-800';
                  }
                  $canRevoke = ($badgeLabel === 'Active');
                ?>
                <tr class="hover:bg-slate-50/70" id="otpRow-<?= (int) $otp['id'] ?>">
                  <td class="px-4 py-3 font-semibold text-slate-800 whitespace-nowrap"><?= htmlspecialchars((string) $otp['email'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 whitespace-nowrap"><span class="px-2 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700"><?= htmlspecialchars((string) $otp['user_role'], ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td class="px-4 py-3 text-xs font-mono text-slate-700 whitespace-nowrap"><?= htmlspecialchars((string) $otp['purpose'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <div class="inline-flex items-center gap-2">
                      <span id="otpCode-<?= (int) $otp['id'] ?>" class="font-mono font-extrabold text-sm tracking-widest text-slate-800">&bull;&bull;&bull;&bull;&bull;&bull;</span>
                      <?php if (!empty($otp['otp_encrypted'])): ?>
                        <button type="button" onclick="revealOtp(<?= (int) $otp['id'] ?>)" id="revealBtn-<?= (int) $otp['id'] ?>"
                                class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition" title="Reveal OTP">
                          Reveal
                        </button>
                        <button type="button" onclick="copyOtp(<?= (int) $otp['id'] ?>)" id="copyBtn-<?= (int) $otp['id'] ?>"
                                class="hidden px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[11px] font-bold transition">
                          Copy
                        </button>
                      <?php else: ?>
                        <span class="text-[11px] text-slate-400">N/A</span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <span id="otpStatus-<?= (int) $otp['id'] ?>" class="px-2.5 py-1 rounded-full text-xs font-bold <?= $badgeCls ?>"><?= $badgeLabel ?></span>
                  </td>
                  <td class="px-4 py-3 text-xs text-slate-700"><?= $attempts ?> / 5</td>
                  <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap"><?= htmlspecialchars((string) $otp['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap"><?= htmlspecialchars((string) $otp['expires_at'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                    <?php if (!empty($otp['linked_email_id'])): ?>
                      <button type="button" onclick="openEmailModal({otpId: <?= (int) $otp['id'] ?>})"
                              class="px-2.5 py-1 rounded-lg bg-navy hover:bg-emerald-900 text-white text-xs font-bold transition">
                        View Email
                      </button>
                    <?php endif; ?>
                    <?php if ($canRevoke): ?>
                      <button type="button" onclick="revokeOtp(<?= (int) $otp['id'] ?>)" id="revokeBtn-<?= (int) $otp['id'] ?>"
                              class="px-2.5 py-1 rounded-lg bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                        Revoke
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($totalPages > 1): ?>
    <div class="flex items-center justify-between text-xs bg-white px-4 py-3 rounded-2xl border border-slate-200">
      <div class="font-semibold text-slate-600">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> records)</div>
      <div class="flex gap-2">
        <?php
        $queryBase = $_GET;
        $buildPageUrl = static function (int $p) use ($queryBase): string {
            $queryBase['page'] = $p;
            return 'email-otp-monitor.php?' . http_build_query($queryBase);
        };
        ?>
        <?php if ($page > 1): ?>
          <a href="<?= htmlspecialchars($buildPageUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 font-bold text-slate-700 hover:bg-slate-200">Previous</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="<?= htmlspecialchars($buildPageUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 font-bold text-slate-700 hover:bg-slate-200">Next</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<!-- View Email Modal -->
<div id="emailModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-4xl w-full max-h-[90vh] flex flex-col border border-slate-200 shadow-2xl overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-4">
      <div class="min-w-0">
        <h3 id="emSubject" class="text-base font-extrabold text-navy truncate">Email Details</h3>
        <div id="emMeta" class="text-xs text-slate-600 mt-0.5"></div>
      </div>
      <button type="button" onclick="closeEmailModal()" class="w-8 h-8 rounded-lg bg-white border border-slate-300 text-slate-700 font-bold">&times;</button>
    </div>
    <div class="p-6 overflow-y-auto space-y-4 flex-1">
      <div id="emLoading" class="py-10 text-center text-sm text-slate-500 font-semibold">Loading email...</div>
      <div id="emErrBox" class="hidden p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
        <div class="font-bold mb-1">Delivery Error:</div>
        <pre id="emErrText" class="whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2 rounded border border-rose-200"></pre>
      </div>
      <div id="emContent" class="hidden space-y-3">
        <div class="flex gap-2 border-b border-slate-200 pb-2">
          <button type="button" data-em-tab="html" class="em-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-navy text-white">Rendered HTML</button>
          <button type="button" data-em-tab="text" class="em-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 text-slate-700">Plain Text</button>
        </div>
        <div id="emPaneHtml">
          <iframe id="emIframe" sandbox="allow-same-origin" class="w-full h-96 rounded-xl border border-slate-200 bg-white"></iframe>
        </div>
        <div id="emPaneText" class="hidden">
          <pre id="emPlain" class="whitespace-pre-wrap font-mono text-xs bg-slate-50 p-4 rounded-xl border border-slate-200 max-h-96 overflow-y-auto"></pre>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
  const modal = document.getElementById('emailModal');
  const subjectEl = document.getElementById('emSubject');
  const metaEl = document.getElementById('emMeta');
  const loadingEl = document.getElementById('emLoading');
  const errBox = document.getElementById('emErrBox');
  const errText = document.getElementById('emErrText');
  const contentEl = document.getElementById('emContent');
  const iframeEl = document.getElementById('emIframe');
  const plainEl = document.getElementById('emPlain');

  function switchEmTab(tab) {
    document.querySelectorAll('.em-tab-btn').forEach(b => {
      b.className = b.dataset.emTab === tab
        ? 'em-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-navy text-white'
        : 'em-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 text-slate-700';
    });
    document.getElementById('emPaneHtml').classList.toggle('hidden', tab !== 'html');
    document.getElementById('emPaneText').classList.toggle('hidden', tab !== 'text');
  }
  document.querySelectorAll('.em-tab-btn').forEach(b => b.addEventListener('click', () => switchEmTab(b.dataset.emTab)));

  window.closeEmailModal = function () {
    modal.classList.add('hidden');
    iframeEl.srcdoc = '';
  };

  window.openEmailModal = async function (opts) {
    modal.classList.remove('hidden');
    loadingEl.classList.remove('hidden');
    contentEl.classList.add('hidden');
    errBox.classList.add('hidden');
    subjectEl.textContent = 'Loading...';
    metaEl.textContent = '';

    const qs = opts.otpId ? `otp_id=${encodeURIComponent(opts.otpId)}` : `id=${encodeURIComponent(opts.id)}`;
    try {
      const res = await fetch(`api/get-email.php?${qs}`, {
        headers: { 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' }
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load email.');

      const log = data.log;
      subjectEl.textContent = log.subject || '(No Subject)';
      metaEl.textContent = `From: ${log.sender_email || '—'} → To: ${log.recipient_email} • ${log.email_type} • ${log.status} • ${log.sent_at}`;
      if (log.status === 'failed' && log.error_message) {
        errText.textContent = log.error_message;
        errBox.classList.remove('hidden');
      }
      iframeEl.srcdoc = log.body_html || '<p style="font-family:sans-serif;color:#64748b;padding:16px;">No HTML body stored.</p>';
      plainEl.textContent = log.body_text || 'No plain-text body stored.';
      switchEmTab('html');
      loadingEl.classList.add('hidden');
      contentEl.classList.remove('hidden');
    } catch (err) {
      loadingEl.classList.add('hidden');
      subjectEl.textContent = 'Error';
      errText.textContent = err.message;
      errBox.classList.remove('hidden');
    }
  };

  window.revealOtp = async function (id) {
    const codeEl = document.getElementById(`otpCode-${id}`);
    const revBtn = document.getElementById(`revealBtn-${id}`);
    const copyBtn = document.getElementById(`copyBtn-${id}`);
    if (!codeEl || !revBtn) return;

    if (revBtn.dataset.revealed === '1') {
      codeEl.textContent = '\u2022\u2022\u2022\u2022\u2022\u2022';
      revBtn.textContent = 'Reveal';
      revBtn.dataset.revealed = '0';
      copyBtn?.classList.add('hidden');
      return;
    }

    revBtn.disabled = true;
    revBtn.textContent = '...';
    try {
      const res = await fetch('api/reveal-otp.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
        body: JSON.stringify({ action: 'reveal', id, csrf_token: CSRF_TOKEN })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Could not decrypt OTP.');
      codeEl.textContent = data.otp;
      revBtn.textContent = 'Hide';
      revBtn.dataset.revealed = '1';
      copyBtn?.classList.remove('hidden');
    } catch (err) {
      alert(err.message);
      revBtn.textContent = 'Reveal';
    } finally {
      revBtn.disabled = false;
    }
  };

  window.copyOtp = async function (id) {
    const code = document.getElementById(`otpCode-${id}`)?.textContent?.trim() || '';
    if (!/^\d{6}$/.test(code)) return;
    await navigator.clipboard.writeText(code);
    const btn = document.getElementById(`copyBtn-${id}`);
    if (btn) {
      btn.textContent = 'Copied!';
      setTimeout(() => { btn.textContent = 'Copy'; }, 1500);
    }
  };

  window.revokeOtp = async function (id) {
    if (!confirm('Revoke this active OTP so it can no longer be used?')) return;
    const btn = document.getElementById(`revokeBtn-${id}`);
    if (btn) btn.disabled = true;
    try {
      const res = await fetch('api/reveal-otp.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
        body: JSON.stringify({ action: 'revoke', id, csrf_token: CSRF_TOKEN })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Could not revoke OTP.');
      const statusEl = document.getElementById(`otpStatus-${id}`);
      if (statusEl) {
        statusEl.textContent = 'Used';
        statusEl.className = 'px-2.5 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800';
      }
      btn?.remove();
    } catch (err) {
      alert(err.message);
      if (btn) btn.disabled = false;
    }
  };
})();
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
