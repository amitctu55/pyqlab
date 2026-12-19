<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/rbac_guard.php';
require_once __DIR__ . '/../services/MailerService.php';

$sessionUser = require_permission('rbac.view');
$csrfToken = pyqlab_csrf_token();
new \App\Services\MailerService($pdo);

$search = trim((string) ($_GET['q'] ?? ''));
$typeFilter = trim((string) ($_GET['type'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(recipient_email LIKE ? OR subject LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

if (in_array($typeFilter, ['otp', 'password_reset', 'notification', 'test'], true)) {
    $where[] = 'email_type = ?';
    $params[] = $typeFilter;
} else {
    $typeFilter = '';
}

if (in_array($statusFilter, ['sent', 'failed'], true)) {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
} else {
    $statusFilter = '';
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(sent_at) >= ?';
    $params[] = $dateFrom;
} else {
    $dateFrom = '';
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(sent_at) <= ?';
    $params[] = $dateTo;
} else {
    $dateTo = '';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM email_logs {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$dataSql = "SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, sent_at
            FROM email_logs
            {$whereSql}
            ORDER BY id DESC
            LIMIT ? OFFSET ?";
$dataStmt = $pdo->prepare($dataSql);
foreach ($params as $i => $val) {
    $dataStmt->bindValue($i + 1, $val, PDO::PARAM_STR);
}
$dataStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$dataStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$dataStmt->execute();
$logs = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Email Logs — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-navy">Email Delivery Logs</h1>
      <p class="text-sm text-slate-600 mt-1">
        Full message archive &amp; delivery audit trail (<?= number_format($totalRows) ?> total). Click a recipient for full thread history.
      </p>
    </div>
    <a href="email-settings.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-emerald-600 text-sm font-bold text-navy shadow-sm transition">
      &larr; Gateway Settings
    </a>
  </div>

  <!-- Search & Filters -->
  <form method="GET" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
    <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
           placeholder="Search recipient or subject..."
           class="lg:col-span-2 px-3.5 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">

    <select name="type" class="px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
      <option value="">All Types</option>
      <option value="otp" <?= $typeFilter === 'otp' ? 'selected' : '' ?>>OTP</option>
      <option value="password_reset" <?= $typeFilter === 'password_reset' ? 'selected' : '' ?>>Password Reset</option>
      <option value="notification" <?= $typeFilter === 'notification' ? 'selected' : '' ?>>Notification</option>
      <option value="test" <?= $typeFilter === 'test' ? 'selected' : '' ?>>Test</option>
    </select>

    <select name="status" class="px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
      <option value="">All Status</option>
      <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>Sent</option>
      <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
    </select>

    <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8') ?>"
           title="From Date"
           class="px-3 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">

    <div class="flex gap-2">
      <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8') ?>"
             title="To Date"
             class="flex-1 min-w-0 px-3 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">
      <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white text-sm font-bold transition shrink-0">Filter</button>
    </div>
  </form>

  <!-- Logs Table -->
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
          <?php if (!$logs): ?>
            <tr>
              <td colspan="7" class="px-4 py-10 text-center text-slate-500 text-sm">No email logs found matching your criteria.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($logs as $log): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 font-semibold whitespace-nowrap">
                  <button type="button"
                          onclick="openRecipientThread(<?= htmlspecialchars(json_encode((string) $log['recipient_email']), ENT_QUOTES, 'UTF-8') ?>)"
                          class="text-emerald-800 hover:text-saffron hover:underline text-left"
                          title="View all messages sent to this recipient">
                    <?= htmlspecialchars((string) $log['recipient_email'], ENT_QUOTES, 'UTF-8') ?>
                  </button>
                </td>
                <td class="px-4 py-3 text-slate-700 max-w-xs truncate" title="<?= htmlspecialchars((string) $log['subject'], ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars((string) $log['subject'], ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700">
                    <?= htmlspecialchars((string) $log['email_type'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <?php if ($log['status'] === 'sent'): ?>
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">sent</span>
                  <?php else: ?>
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800">failed</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-xs text-rose-700 max-w-xs truncate" title="<?= htmlspecialchars((string) ($log['error_message'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                  <?= $log['error_message'] !== null && $log['error_message'] !== '' ? htmlspecialchars((string) $log['error_message'], ENT_QUOTES, 'UTF-8') : '<span class="text-slate-400">—</span>' ?>
                </td>
                <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">
                  <?= htmlspecialchars((string) $log['sent_at'], ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                  <button type="button"
                          onclick="openEmailLogModal(<?= (int) $log['id'] ?>)"
                          class="px-3 py-1.5 rounded-lg bg-navy hover:bg-emerald-900 text-white text-xs font-bold transition">
                    View
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="px-4 py-3 border-t border-slate-200 bg-slate-50 flex items-center justify-between text-xs">
        <div class="text-slate-600 font-semibold">
          Page <?= $page ?> of <?= $totalPages ?>
        </div>
        <div class="flex gap-2">
          <?php
          $buildUrl = static function (int $p) use ($search, $typeFilter, $statusFilter, $dateFrom, $dateTo): string {
              return 'email-logs.php?' . http_build_query(array_filter([
                  'q' => $search,
                  'type' => $typeFilter,
                  'status' => $statusFilter,
                  'date_from' => $dateFrom,
                  'date_to' => $dateTo,
                  'page' => $p,
              ], static fn($v) => $v !== ''));
          };
          ?>
          <?php if ($page > 1): ?>
            <a href="<?= htmlspecialchars($buildUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-bold text-slate-700 hover:bg-slate-100">Previous</a>
          <?php endif; ?>
          <?php if ($page < $totalPages): ?>
            <a href="<?= htmlspecialchars($buildUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-bold text-slate-700 hover:bg-slate-100">Next</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- View Email & Recipient Thread Modal -->
<div id="emailDetailModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-4xl w-full max-h-[90vh] flex flex-col border border-slate-200 shadow-2xl overflow-hidden">
    <!-- Modal Header -->
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-4">
      <div class="min-w-0">
        <h3 id="modalEmailSubject" class="text-base font-extrabold text-navy truncate">Email Details</h3>
        <div id="modalEmailMeta" class="text-xs text-slate-600 mt-0.5 flex flex-wrap items-center gap-2"></div>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button type="button" id="modalViewThreadBtn"
                class="hidden px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 hover:bg-emerald-100 text-xs font-bold transition">
          View All for this Recipient
        </button>
        <button type="button" onclick="closeEmailLogModal()"
                class="w-8 h-8 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">&times;</button>
      </div>
    </div>

    <!-- Modal Body -->
    <div class="p-6 overflow-y-auto space-y-4 flex-1">
      <div id="modalLoading" class="py-12 text-center text-sm text-slate-500 font-semibold">Loading email record...</div>
      <div id="modalErrorBanner" class="hidden p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
        <div class="font-bold mb-1">Delivery Error:</div>
        <pre id="modalErrorText" class="whitespace-pre-wrap font-mono text-[11px] bg-white/80 p-2 rounded border border-rose-200"></pre>
      </div>

      <!-- Single Email Tabs -->
      <div id="singleEmailView" class="hidden space-y-3">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-2">
          <button type="button" data-modal-tab="html" class="modal-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-navy text-white">Rendered HTML</button>
          <button type="button" data-modal-tab="text" class="modal-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200">Plain Text</button>
          <button type="button" data-modal-tab="raw" class="modal-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200">Raw HTML Source</button>
        </div>

        <div id="tabPaneHtml">
          <iframe id="modalHtmlFrame" sandbox="allow-same-origin" class="w-full h-96 rounded-xl border border-slate-200 bg-white"></iframe>
        </div>
        <div id="tabPaneText" class="hidden">
          <pre id="modalPlainText" class="whitespace-pre-wrap font-mono text-xs bg-slate-50 p-4 rounded-xl border border-slate-200 max-h-96 overflow-y-auto text-slate-800"></pre>
        </div>
        <div id="tabPaneRaw" class="hidden">
          <pre id="modalRawSource" class="whitespace-pre-wrap font-mono text-[11px] bg-slate-900 text-emerald-200 p-4 rounded-xl max-h-96 overflow-y-auto"></pre>
        </div>
      </div>

      <!-- Recipient Thread View -->
      <div id="threadTimelineView" class="hidden space-y-3">
        <div id="threadList" class="space-y-3"></div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
  const modal = document.getElementById('emailDetailModal');
  const subjectEl = document.getElementById('modalEmailSubject');
  const metaEl = document.getElementById('modalEmailMeta');
  const loadingEl = document.getElementById('modalLoading');
  const errBanner = document.getElementById('modalErrorBanner');
  const errText = document.getElementById('modalErrorText');
  const singleView = document.getElementById('singleEmailView');
  const threadView = document.getElementById('threadTimelineView');
  const threadList = document.getElementById('threadList');
  const viewThreadBtn = document.getElementById('modalViewThreadBtn');
  const htmlFrame = document.getElementById('modalHtmlFrame');
  const plainPre = document.getElementById('modalPlainText');
  const rawPre = document.getElementById('modalRawSource');

  let activeRecipient = '';

  function switchModalTab(tab) {
    document.querySelectorAll('.modal-tab-btn').forEach(btn => {
      const active = btn.dataset.modalTab === tab;
      btn.className = active
        ? 'modal-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-navy text-white'
        : 'modal-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200';
    });
    document.getElementById('tabPaneHtml').classList.toggle('hidden', tab !== 'html');
    document.getElementById('tabPaneText').classList.toggle('hidden', tab !== 'text');
    document.getElementById('tabPaneRaw').classList.toggle('hidden', tab !== 'raw');
  }

  document.querySelectorAll('.modal-tab-btn').forEach(btn => {
    btn.addEventListener('click', () => switchModalTab(btn.dataset.modalTab));
  });

  function badgeHtml(text, cls) {
    const span = document.createElement('span');
    span.className = `px-2 py-0.5 rounded-full text-[11px] font-bold ${cls}`;
    span.textContent = text;
    return span;
  }

  window.closeEmailLogModal = function () {
    modal.classList.add('hidden');
    htmlFrame.srcdoc = '';
  };

  window.openEmailLogModal = async function (id) {
    modal.classList.remove('hidden');
    loadingEl.classList.remove('hidden');
    singleView.classList.add('hidden');
    threadView.classList.add('hidden');
    errBanner.classList.add('hidden');
    viewThreadBtn.classList.add('hidden');
    subjectEl.textContent = 'Loading...';
    metaEl.innerHTML = '';

    try {
      const res = await fetch(`api/get-email-log.php?id=${encodeURIComponent(id)}`, {
        headers: { 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' }
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load email.');

      const log = data.log;
      activeRecipient = log.recipient_email;
      subjectEl.textContent = log.subject || '(No Subject)';

      metaEl.innerHTML = '';
      const fromText = document.createElement('span');
      fromText.textContent = `From: ${log.sender_email || '—'} → To: ${log.recipient_email} • ${log.sent_at}`;
      metaEl.appendChild(fromText);
      metaEl.appendChild(badgeHtml(log.email_type, 'bg-slate-200 text-slate-800'));
      metaEl.appendChild(badgeHtml(log.status, log.status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'));

      viewThreadBtn.classList.remove('hidden');
      viewThreadBtn.onclick = () => window.openRecipientThread(activeRecipient);

      if (log.status === 'failed' && log.error_message) {
        errText.textContent = log.error_message;
        errBanner.classList.remove('hidden');
      }

      const fallbackNotice = '<p style="font-family:sans-serif;color:#64748b;padding:16px;">No HTML body was stored for this legacy log entry.</p>';
      htmlFrame.srcdoc = log.body_html || fallbackNotice;
      plainPre.textContent = log.body_text || 'No plain-text body was stored for this log entry.';
      rawPre.textContent = log.body_html || '(empty)';

      switchModalTab('html');
      loadingEl.classList.add('hidden');
      singleView.classList.remove('hidden');
    } catch (err) {
      loadingEl.classList.add('hidden');
      subjectEl.textContent = 'Error';
      errText.textContent = err.message;
      errBanner.classList.remove('hidden');
    }
  };

  window.openRecipientThread = async function (recipient) {
    modal.classList.remove('hidden');
    loadingEl.classList.remove('hidden');
    singleView.classList.add('hidden');
    threadView.classList.add('hidden');
    errBanner.classList.add('hidden');
    viewThreadBtn.classList.add('hidden');
    subjectEl.textContent = `Message History: ${recipient}`;
    metaEl.textContent = 'Chronological delivery timeline';

    try {
      const res = await fetch(`api/get-email-log.php?recipient=${encodeURIComponent(recipient)}`, {
        headers: { 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' }
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load recipient thread.');

      threadList.innerHTML = '';
      if (!data.thread || data.thread.length === 0) {
        threadList.innerHTML = '<div class="text-sm text-slate-500 text-center py-8">No messages found for this recipient.</div>';
      } else {
        data.thread.forEach(item => {
          const card = document.createElement('div');
          card.className = 'p-4 rounded-2xl border border-slate-200 bg-slate-50/70 hover:bg-white transition space-y-2';

          const top = document.createElement('div');
          top.className = 'flex flex-wrap items-center justify-between gap-2';

          const left = document.createElement('div');
          left.className = 'flex items-center gap-2 flex-wrap';
          const subj = document.createElement('span');
          subj.className = 'font-bold text-sm text-navy';
          subj.textContent = item.subject;
          left.appendChild(subj);
          left.appendChild(badgeHtml(item.email_type, 'bg-slate-200 text-slate-700'));
          left.appendChild(badgeHtml(item.status, item.status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'));

          const right = document.createElement('div');
          right.className = 'flex items-center gap-2';
          const ts = document.createElement('span');
          ts.className = 'text-xs text-slate-500';
          ts.textContent = item.sent_at;
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'px-2.5 py-1 rounded-lg bg-navy text-white text-[11px] font-bold hover:bg-emerald-900';
          btn.textContent = 'Open';
          btn.onclick = () => window.openEmailLogModal(item.id);
          right.appendChild(ts);
          right.appendChild(btn);

          top.appendChild(left);
          top.appendChild(right);
          card.appendChild(top);

          if (item.body_text) {
            const preview = document.createElement('p');
            preview.className = 'text-xs text-slate-600 line-clamp-2';
            preview.textContent = item.body_text;
            card.appendChild(preview);
          }

          if (item.status === 'failed' && item.error_message) {
            const err = document.createElement('div');
            err.className = 'text-[11px] text-rose-700 font-semibold';
            err.textContent = `Error: ${item.error_message}`;
            card.appendChild(err);
          }

          threadList.appendChild(card);
        });
      }

      loadingEl.classList.add('hidden');
      threadView.classList.remove('hidden');
    } catch (err) {
      loadingEl.classList.add('hidden');
      errText.textContent = err.message;
      errBanner.classList.remove('hidden');
    }
  };
})();
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
