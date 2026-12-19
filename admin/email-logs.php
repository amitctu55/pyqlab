<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/rbac_guard.php';
require_once __DIR__ . '/../services/MailerService.php';

$sessionUser = require_permission('rbac.view');
$csrfToken = pyqlab_csrf_token();
new \App\Services\MailerService($pdo);

$rawTab = strtolower(trim((string) ($_GET['tab'] ?? 'logs')));
$activeTab = in_array($rawTab, ['otp', 'otps'], true) ? 'otp' : 'logs';

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Combined real-time KPIs
$kpiRow = $pdo->query(
    'SELECT COUNT(*) AS total_emails,
            COALESCE(SUM(CASE WHEN status = "sent" THEN 1 ELSE 0 END), 0) AS sent_count,
            COALESCE(SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END), 0) AS failed_count,
            COALESCE(SUM(CASE WHEN status = "sent" AND DATE(sent_at) = CURDATE() THEN 1 ELSE 0 END), 0) AS sent_today
     FROM email_logs'
)->fetch(PDO::FETCH_ASSOC) ?: ['total_emails' => 0, 'sent_count' => 0, 'failed_count' => 0, 'sent_today' => 0];

$otpKpiRow = ['total_otps' => 0, 'active_otps' => 0, 'locked_otps' => 0];
try {
    $otpKpiRow = $pdo->query(
        'SELECT COUNT(*) AS total_otps,
                COALESCE(SUM(CASE WHEN is_used = 0 AND attempts < 5 AND expires_at >= NOW() THEN 1 ELSE 0 END), 0) AS active_otps,
                COALESCE(SUM(CASE WHEN attempts >= 5 THEN 1 ELSE 0 END), 0) AS locked_otps
         FROM otp_codes'
    )->fetch(PDO::FETCH_ASSOC) ?: $otpKpiRow;
} catch (Throwable) {}

$kpiTotal = (int) $kpiRow['total_emails'];
$kpiSent = (int) $kpiRow['sent_count'];
$kpiFailed = (int) $kpiRow['failed_count'];
$kpiToday = (int) $kpiRow['sent_today'];
$kpiSuccessPct = $kpiTotal > 0 ? round(($kpiSent / $kpiTotal) * 100, 1) : 0.0;
$kpiOtpTotal = (int) $otpKpiRow['total_otps'];
$kpiOtpActive = (int) $otpKpiRow['active_otps'];
$kpiOtpLocked = (int) $otpKpiRow['locked_otps'];

// Tab 1: Delivery Logs filters
$search = trim((string) ($_GET['q'] ?? ''));
$typeFilter = trim((string) ($_GET['type'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));

// Tab 2: OTP Monitor filters
$otpSearch = trim((string) ($_GET['oq'] ?? ''));
$otpStatus = trim((string) ($_GET['ostatus'] ?? ''));
$otpPurpose = trim((string) ($_GET['opurpose'] ?? ''));

$logs = [];
$otpLogs = [];
$totalRows = 0;
$totalPages = 1;

if ($activeTab === 'logs') {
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

    $dataStmt = $pdo->prepare(
        "SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, otp_id, sent_at
         FROM email_logs
         {$whereSql}
         ORDER BY id DESC
         LIMIT ? OFFSET ?"
    );
    foreach ($params as $i => $val) {
        $dataStmt->bindValue($i + 1, $val, PDO::PARAM_STR);
    }
    $dataStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $dataStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $logs = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $where = [];
    $params = [];

    if ($otpSearch !== '') {
        $where[] = 'o.email LIKE ?';
        $params[] = '%' . $otpSearch . '%';
    }
    if ($otpPurpose !== '') {
        $where[] = 'o.purpose = ?';
        $params[] = $otpPurpose;
    }
    if ($otpStatus === 'active') {
        $where[] = 'o.is_used = 0 AND o.attempts < 5 AND o.expires_at >= NOW()';
    } elseif ($otpStatus === 'used') {
        $where[] = 'o.is_used = 1 AND o.attempts < 5';
    } elseif ($otpStatus === 'locked') {
        $where[] = 'o.attempts >= 5';
    } elseif ($otpStatus === 'expired') {
        $where[] = 'o.is_used = 0 AND o.attempts < 5 AND o.expires_at < NOW()';
    } else {
        $otpStatus = '';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM otp_codes o {$whereSql}");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $dataStmt = $pdo->prepare(
        "SELECT o.id, o.email, o.user_role, o.purpose, o.otp_encrypted, o.attempts, o.is_used, o.expires_at, o.created_at,
                (o.expires_at < NOW()) AS is_expired,
                (SELECT e.id FROM email_logs e WHERE e.otp_id = o.id ORDER BY e.id DESC LIMIT 1) AS linked_email_id
         FROM otp_codes o
         {$whereSql}
         ORDER BY o.id DESC
         LIMIT ? OFFSET ?"
    );
    foreach ($params as $i => $val) {
        $dataStmt->bindValue($i + 1, $val, PDO::PARAM_STR);
    }
    $dataStmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $dataStmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $otpLogs = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
}

$hasLogFilters = ($search !== '' || $typeFilter !== '' || $statusFilter !== '' || $dateFrom !== '' || $dateTo !== '');
$hasOtpFilters = ($otpSearch !== '' || $otpStatus !== '' || $otpPurpose !== '');

$pageTitle = 'Email & OTP Logs — PYQLAB Admin';
$activeNav = 'email-logs.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="space-y-6">
  <!-- Header -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-navy tracking-tight">Email &amp; OTP Logs</h1>
      <p class="text-sm text-slate-600 mt-0.5">
        Full email delivery archive, recipient thread history, and live OTP support monitor.
      </p>
    </div>
    <a href="email-settings.php" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:border-emerald-600 text-xs font-bold text-navy shadow-xs transition">
      &larr; Gateway Settings
    </a>
  </div>

  <!-- 5-Card Combined KPI Strip -->
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Emails</div>
      <div class="mt-1 text-2xl font-black text-navy"><?= number_format($kpiTotal) ?></div>
    </div>
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Sent</span>
        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700"><?= $kpiSuccessPct ?>%</span>
      </div>
      <div class="mt-1 text-2xl font-black text-emerald-700"><?= number_format($kpiSent) ?></div>
    </div>
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Failed</div>
      <div class="mt-1 text-2xl font-black text-rose-600"><?= number_format($kpiFailed) ?></div>
    </div>
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Sent Today</div>
      <div class="mt-1 text-2xl font-black text-saffron"><?= number_format($kpiToday) ?></div>
    </div>
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs col-span-2 md:col-span-1">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Active OTPs</span>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600"><?= number_format($kpiOtpTotal) ?> total</span>
      </div>
      <div class="mt-1 text-2xl font-black text-navy">
        <?= number_format($kpiOtpActive) ?>
        <?php if ($kpiOtpLocked > 0): ?>
          <span class="ml-1 text-xs font-bold text-rose-600">(<?= $kpiOtpLocked ?> locked)</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Navigation Tabs -->
  <div class="flex flex-wrap items-center gap-2 border-b border-slate-200">
    <a href="email-logs.php?tab=logs"
       class="px-5 py-2.5 text-xs sm:text-sm font-extrabold rounded-t-xl border-b-2 transition <?= $activeTab === 'logs' ? 'border-saffron bg-white text-navy' : 'border-transparent text-slate-500 hover:text-navy' ?>">
      Delivery Logs
      <span class="ml-1.5 rounded-full px-2 py-0.5 text-[10px] font-extrabold <?= $activeTab === 'logs' ? 'bg-orange-50 text-saffron' : 'bg-slate-200/70 text-slate-600' ?>"><?= number_format($kpiTotal) ?></span>
    </a>
    <a href="email-logs.php?tab=otp"
       class="px-5 py-2.5 text-xs sm:text-sm font-extrabold rounded-t-xl border-b-2 transition <?= $activeTab === 'otp' ? 'border-saffron bg-white text-navy' : 'border-transparent text-slate-500 hover:text-navy' ?>">
      OTP Monitor
      <span class="ml-1.5 rounded-full px-2 py-0.5 text-[10px] font-extrabold <?= $activeTab === 'otp' ? 'bg-orange-50 text-saffron' : 'bg-slate-200/70 text-slate-600' ?>"><?= number_format($kpiOtpTotal) ?></span>
    </a>
  </div>

  <?php if ($activeTab === 'logs'): ?>
    <!-- TAB 1: DELIVERY LOGS -->
    <form method="GET" class="bg-white rounded-2xl border border-emerald-950/10 shadow-xs p-4 flex flex-wrap items-end gap-3 text-xs">
      <input type="hidden" name="tab" value="logs">
      <div class="flex-1 min-w-[200px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">Search Recipient or Subject</label>
        <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="Search recipient email or subject..."
               class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white text-xs font-semibold focus:outline-none focus:border-navy">
      </div>

      <div class="min-w-[140px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">Type</label>
        <select name="type" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white focus:outline-none focus:border-navy">
          <option value="">All Types</option>
          <option value="otp" <?= $typeFilter === 'otp' ? 'selected' : '' ?>>OTP</option>
          <option value="password_reset" <?= $typeFilter === 'password_reset' ? 'selected' : '' ?>>Password Reset</option>
          <option value="notification" <?= $typeFilter === 'notification' ? 'selected' : '' ?>>Notification</option>
          <option value="test" <?= $typeFilter === 'test' ? 'selected' : '' ?>>Test</option>
        </select>
      </div>

      <div class="min-w-[125px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">Status</label>
        <select name="status" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white focus:outline-none focus:border-navy">
          <option value="">All Status</option>
          <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>Sent</option>
          <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
        </select>
      </div>

      <div class="min-w-[155px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">From Date</label>
        <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8') ?>"
               class="w-full min-w-[155px] px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white focus:outline-none focus:border-navy">
      </div>

      <div class="min-w-[155px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">To Date</label>
        <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8') ?>"
               class="w-full min-w-[155px] px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white focus:outline-none focus:border-navy">
      </div>

      <div class="flex items-center gap-2">
        <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white text-xs font-extrabold transition shrink-0">Filter</button>
        <?php if ($hasLogFilters): ?>
          <a href="email-logs.php?tab=logs" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-bold transition shrink-0">Reset</a>
        <?php endif; ?>
      </div>
    </form>

    <div class="bg-white rounded-2xl border border-emerald-950/10 shadow-xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wide text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">Recipient</th>
              <th class="px-4 py-3">Subject &amp; Error Preview</th>
              <th class="px-4 py-3">Type</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Timestamp</th>
              <th class="px-4 py-3 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$logs): ?>
              <tr>
                <td colspan="6" class="px-4 py-12 text-center text-slate-500 text-xs font-semibold">No email logs found matching your criteria.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($logs as $log):
                $errStr = trim((string) ($log['error_message'] ?? ''));
                $hasErr = ($log['status'] === 'failed' && $errStr !== '');
                $tsLabel = !empty($log['sent_at']) ? date('d M Y, h:i A', strtotime((string) $log['sent_at'])) : '—';
              ?>
                <tr class="hover:bg-slate-50/70 transition">
                  <td class="px-4 py-3.5 font-semibold max-w-[210px]">
                    <button type="button"
                            onclick="openRecipientThread(<?= htmlspecialchars(json_encode((string) $log['recipient_email']), ENT_QUOTES, 'UTF-8') ?>)"
                            class="block w-full truncate text-emerald-800 hover:text-saffron hover:underline text-left font-bold"
                            title="<?= htmlspecialchars((string) $log['recipient_email'], ENT_QUOTES, 'UTF-8') ?> — View thread history">
                      <?= htmlspecialchars((string) $log['recipient_email'], ENT_QUOTES, 'UTF-8') ?>
                    </button>
                  </td>
                  <td class="px-4 py-3.5 max-w-[280px]">
                    <div class="font-semibold text-slate-800 truncate" title="<?= htmlspecialchars((string) $log['subject'], ENT_QUOTES, 'UTF-8') ?>">
                      <?= htmlspecialchars((string) $log['subject'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <?php if ($hasErr): ?>
                      <div class="mt-0.5 text-[11px] font-medium text-rose-600 truncate" title="<?= htmlspecialchars($errStr, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($errStr, ENT_QUOTES, 'UTF-8') ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3.5 whitespace-nowrap">
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">
                      <?= htmlspecialchars((string) $log['email_type'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </td>
                  <td class="px-4 py-3.5 whitespace-nowrap">
                    <?php if ($log['status'] === 'sent'): ?>
                      <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-emerald-50 border border-emerald-200 text-emerald-700">Sent</span>
                    <?php else: ?>
                      <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-rose-50 border border-rose-200 text-rose-700">Failed</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3.5 text-[11px] font-medium text-slate-500 whitespace-nowrap">
                    <?= htmlspecialchars($tsLabel, ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td class="px-4 py-3.5 text-right whitespace-nowrap space-x-1">
                    <?php if ($hasErr): ?>
                      <button type="button"
                              onclick="copyQuickError(<?= htmlspecialchars(json_encode($errStr), ENT_QUOTES, 'UTF-8') ?>, this)"
                              title="Copy error message"
                              class="px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition">
                        Copy Err
                      </button>
                    <?php endif; ?>
                    <button type="button"
                            onclick="openEmailLogModal({id: <?= (int) $log['id'] ?>})"
                            class="px-3 py-1.5 rounded-lg bg-navy hover:bg-emerald-900 text-white text-[11px] font-bold transition">
                      View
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
    <!-- TAB 2: OTP MONITOR -->
    <form method="GET" class="bg-white rounded-2xl border border-emerald-950/10 shadow-xs p-4 flex flex-wrap items-end gap-3 text-xs">
      <input type="hidden" name="tab" value="otp">
      <div class="flex-1 min-w-[200px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">Recipient Email</label>
        <input type="text" name="oq" value="<?= htmlspecialchars($otpSearch, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="Search recipient email..."
               class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white text-xs font-semibold focus:outline-none focus:border-navy">
      </div>

      <div class="min-w-[180px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">Purpose</label>
        <select name="opurpose" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white focus:outline-none focus:border-navy">
          <option value="">All Purposes</option>
          <option value="password_reset" <?= $otpPurpose === 'password_reset' ? 'selected' : '' ?>>password_reset</option>
          <option value="login" <?= $otpPurpose === 'login' ? 'selected' : '' ?>>login</option>
          <option value="student_password_reset" <?= $otpPurpose === 'student_password_reset' ? 'selected' : '' ?>>student_password_reset</option>
          <option value="staff_password_change" <?= $otpPurpose === 'staff_password_change' ? 'selected' : '' ?>>staff_password_change</option>
          <option value="modal_reset_student" <?= $otpPurpose === 'modal_reset_student' ? 'selected' : '' ?>>modal_reset_student</option>
          <option value="modal_reset_staff" <?= $otpPurpose === 'modal_reset_staff' ? 'selected' : '' ?>>modal_reset_staff</option>
        </select>
      </div>

      <div class="min-w-[140px]">
        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500">Status</label>
        <select name="ostatus" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white focus:outline-none focus:border-navy">
          <option value="">All Status</option>
          <option value="active" <?= $otpStatus === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="used" <?= $otpStatus === 'used' ? 'selected' : '' ?>>Used</option>
          <option value="expired" <?= $otpStatus === 'expired' ? 'selected' : '' ?>>Expired</option>
          <option value="locked" <?= $otpStatus === 'locked' ? 'selected' : '' ?>>Locked</option>
        </select>
      </div>

      <div class="flex items-center gap-2">
        <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white text-xs font-extrabold transition shrink-0">Filter</button>
        <?php if ($hasOtpFilters): ?>
          <a href="email-logs.php?tab=otp" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-bold transition shrink-0">Reset</a>
        <?php endif; ?>
      </div>
    </form>

    <div class="bg-white rounded-2xl border border-emerald-950/10 shadow-xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wide text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">Recipient Email</th>
              <th class="px-4 py-3">Role &amp; Purpose</th>
              <th class="px-4 py-3">OTP Code</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Attempts</th>
              <th class="px-4 py-3">Created / Expires</th>
              <th class="px-4 py-3 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$otpLogs): ?>
              <tr><td colspan="7" class="px-4 py-12 text-center text-slate-500 text-xs font-semibold">No OTP records found.</td></tr>
            <?php else: ?>
              <?php foreach ($otpLogs as $otp):
                $attempts = (int) $otp['attempts'];
                $isUsed = (int) $otp['is_used'] === 1;
                $isExpired = (int) $otp['is_expired'] === 1;
                if ($attempts >= 5) {
                    $badgeLabel = 'Locked';
                    $badgeCls = 'bg-rose-50 border border-rose-200 text-rose-700';
                } elseif ($isUsed) {
                    $badgeLabel = 'Used';
                    $badgeCls = 'bg-blue-50 border border-blue-200 text-blue-700';
                } elseif ($isExpired) {
                    $badgeLabel = 'Expired';
                    $badgeCls = 'bg-slate-100 border border-slate-200 text-slate-600';
                } else {
                    $badgeLabel = 'Active';
                    $badgeCls = 'bg-emerald-50 border border-emerald-200 text-emerald-700';
                }
                $canRevoke = ($badgeLabel === 'Active');
                $createdLbl = !empty($otp['created_at']) ? date('d M Y, h:i A', strtotime((string) $otp['created_at'])) : '—';
                $expiresLbl = !empty($otp['expires_at']) ? date('d M Y, h:i A', strtotime((string) $otp['expires_at'])) : '—';
              ?>
                <tr class="hover:bg-slate-50/70 transition" id="otpRow-<?= (int) $otp['id'] ?>">
                  <td class="px-4 py-3.5 font-bold text-slate-800 max-w-[200px] truncate" title="<?= htmlspecialchars((string) $otp['email'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars((string) $otp['email'], ENT_QUOTES, 'UTF-8') ?>
                  </td>
                  <td class="px-4 py-3.5">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700"><?= htmlspecialchars((string) $otp['user_role'], ENT_QUOTES, 'UTF-8') ?></span>
                    <div class="mt-0.5 font-mono text-[11px] text-slate-500"><?= htmlspecialchars((string) $otp['purpose'], ENT_QUOTES, 'UTF-8') ?></div>
                  </td>
                  <td class="px-4 py-3.5 whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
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
                  <td class="px-4 py-3.5 whitespace-nowrap">
                    <span id="otpStatus-<?= (int) $otp['id'] ?>" class="px-2.5 py-1 rounded-full text-[11px] font-extrabold <?= $badgeCls ?>"><?= $badgeLabel ?></span>
                  </td>
                  <td class="px-4 py-3.5 font-bold text-slate-700 whitespace-nowrap"><?= $attempts ?> / 5</td>
                  <td class="px-4 py-3.5 text-[11px] text-slate-500 whitespace-nowrap">
                    <div><?= htmlspecialchars($createdLbl, ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-[10px] text-slate-400">Exp: <?= htmlspecialchars($expiresLbl, ENT_QUOTES, 'UTF-8') ?></div>
                  </td>
                  <td class="px-4 py-3.5 text-right whitespace-nowrap space-x-1">
                    <?php if (!empty($otp['linked_email_id'])): ?>
                      <button type="button" onclick="openEmailLogModal({otpId: <?= (int) $otp['id'] ?>})"
                              class="px-2.5 py-1.5 rounded-lg bg-navy hover:bg-emerald-900 text-white text-[11px] font-bold transition">
                        View Email
                      </button>
                    <?php endif; ?>
                    <?php if ($canRevoke): ?>
                      <button type="button" onclick="revokeOtp(<?= (int) $otp['id'] ?>)" id="revokeBtn-<?= (int) $otp['id'] ?>"
                              class="px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition">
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
    <div class="flex items-center justify-between text-xs bg-white px-4 py-3 rounded-2xl border border-emerald-950/10 shadow-xs">
      <div class="font-semibold text-slate-600">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> records)</div>
      <div class="flex gap-2">
        <?php
        $queryBase = $_GET;
        $queryBase['tab'] = $activeTab;
        $buildPageUrl = static function (int $p) use ($queryBase): string {
            $queryBase['page'] = $p;
            return 'email-logs.php?' . http_build_query($queryBase);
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
          View Recipient History
        </button>
        <button type="button" onclick="closeEmailLogModal()"
                class="w-8 h-8 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold">&times;</button>
      </div>
    </div>

    <!-- Modal Body -->
    <div class="p-6 overflow-y-auto space-y-4 flex-1">
      <div id="modalLoading" class="py-12 text-center text-sm text-slate-500 font-semibold">Loading email record...</div>

      <!-- Structured Metadata Card -->
      <div id="modalDetailsGrid" class="hidden grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-xs">
        <div><span class="text-slate-400 font-semibold block">Log ID</span><strong id="mdLogId" class="text-navy"></strong></div>
        <div><span class="text-slate-400 font-semibold block">From (Sender)</span><strong id="mdSender" class="text-slate-800 break-all"></strong></div>
        <div><span class="text-slate-400 font-semibold block">To (Recipient)</span><a id="mdRecipientLink" href="#" class="font-bold text-emerald-800 hover:underline break-all"></a></div>
        <div><span class="text-slate-400 font-semibold block">Timestamp</span><strong id="mdSentAt" class="text-slate-700"></strong></div>
      </div>

      <div id="modalErrorBanner" class="hidden p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
        <div class="flex items-center justify-between gap-2 mb-1.5">
          <span class="font-bold">Delivery Error / SMTP Diagnostic Log:</span>
          <button type="button" onclick="copyModalError(this)" class="px-2.5 py-1 rounded-lg bg-white border border-rose-200 text-rose-700 hover:bg-rose-100 text-[11px] font-bold transition">Copy</button>
        </div>
        <pre id="modalErrorText" class="whitespace-pre-wrap font-mono text-[11px] bg-slate-900 text-rose-200 p-3 rounded-lg max-h-48 overflow-y-auto"></pre>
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
  const detailsGrid = document.getElementById('modalDetailsGrid');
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

  window.copyQuickError = function (text, btn) {
    if (!navigator.clipboard) return;
    navigator.clipboard.writeText(text).then(() => {
      const orig = btn.textContent;
      btn.textContent = 'Copied!';
      setTimeout(() => { btn.textContent = orig; }, 1200);
    });
  };

  window.copyModalError = function (btn) {
    if (!navigator.clipboard) return;
    navigator.clipboard.writeText(errText.textContent || '').then(() => {
      const orig = btn.textContent;
      btn.textContent = 'Copied!';
      setTimeout(() => { btn.textContent = orig; }, 1200);
    });
  };

  window.closeEmailLogModal = function () {
    modal.classList.add('hidden');
    htmlFrame.srcdoc = '';
  };

  window.openEmailLogModal = async function (opts) {
    const id = typeof opts === 'object' ? (opts.id || 0) : Number(opts || 0);
    const otpId = typeof opts === 'object' ? (opts.otpId || 0) : 0;

    modal.classList.remove('hidden');
    loadingEl.classList.remove('hidden');
    detailsGrid.classList.add('hidden');
    singleView.classList.add('hidden');
    threadView.classList.add('hidden');
    errBanner.classList.add('hidden');
    viewThreadBtn.classList.add('hidden');
    subjectEl.textContent = 'Loading...';
    metaEl.innerHTML = '';

    const endpoint = otpId
      ? `api/get-email.php?otp_id=${encodeURIComponent(otpId)}`
      : `api/get-email-log.php?id=${encodeURIComponent(id)}`;

    try {
      const res = await fetch(endpoint, {
        headers: { 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' }
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load email.');

      const log = data.log;
      activeRecipient = log.recipient_email;
      subjectEl.textContent = log.subject || '(No Subject)';

      metaEl.innerHTML = '';
      metaEl.appendChild(badgeHtml(log.email_type, 'bg-slate-200 text-slate-800'));
      metaEl.appendChild(badgeHtml(log.status, log.status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'));

      document.getElementById('mdLogId').textContent = `#${log.id}${log.otp_id ? ` (OTP #${log.otp_id})` : ''}`;
      document.getElementById('mdSender').textContent = log.sender_email || '—';
      const recLink = document.getElementById('mdRecipientLink');
      recLink.textContent = log.recipient_email || '—';
      recLink.href = `email-logs.php?tab=logs&q=${encodeURIComponent(log.recipient_email || '')}`;
      document.getElementById('mdSentAt').textContent = log.sent_at || '—';
      detailsGrid.classList.remove('hidden');

      viewThreadBtn.textContent = 'View Recipient History';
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
    detailsGrid.classList.add('hidden');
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
          btn.onclick = () => window.openEmailLogModal({ id: item.id });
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
        statusEl.className = 'px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-blue-50 border border-blue-200 text-blue-700';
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
