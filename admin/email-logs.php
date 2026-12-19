<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/rbac_guard.php';
require_once __DIR__ . '/../services/MailerService.php';

$sessionUser = require_permission('rbac.view');
new \App\Services\MailerService($pdo);

$search = trim((string) ($_GET['q'] ?? ''));
$typeFilter = trim((string) ($_GET['type'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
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

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM email_logs {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$dataSql = "SELECT id, recipient_email, subject, email_type, status, error_message, sent_at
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
      <p class="text-sm text-slate-600 mt-1">Audit trail of all OTPs, password resets, notifications, and test emails (<?= number_format($totalRows) ?> total).</p>
    </div>
    <a href="email-settings.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-emerald-600 text-sm font-bold text-navy shadow-sm transition">
      &larr; Gateway Settings
    </a>
  </div>

  <!-- Search & Filters -->
  <form method="GET" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
    <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
           placeholder="Search recipient or subject..."
           class="sm:col-span-2 px-3.5 py-2 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600">

    <select name="type" class="px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
      <option value="">All Types</option>
      <option value="otp" <?= $typeFilter === 'otp' ? 'selected' : '' ?>>OTP</option>
      <option value="password_reset" <?= $typeFilter === 'password_reset' ? 'selected' : '' ?>>Password Reset</option>
      <option value="notification" <?= $typeFilter === 'notification' ? 'selected' : '' ?>>Notification</option>
      <option value="test" <?= $typeFilter === 'test' ? 'selected' : '' ?>>Test</option>
    </select>

    <div class="flex gap-2">
      <select name="status" class="flex-1 px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
        <option value="">All Status</option>
        <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>Sent</option>
        <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
      </select>
      <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white text-sm font-bold transition">Filter</button>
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
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$logs): ?>
            <tr>
              <td colspan="6" class="px-4 py-10 text-center text-slate-500 text-sm">No email logs found matching your criteria.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($logs as $log): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 font-semibold text-slate-800 whitespace-nowrap">
                  <?= htmlspecialchars((string) $log['recipient_email'], ENT_QUOTES, 'UTF-8') ?>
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
                <td class="px-4 py-3 text-xs text-rose-700 max-w-sm break-words">
                  <?= $log['error_message'] !== null && $log['error_message'] !== '' ? htmlspecialchars((string) $log['error_message'], ENT_QUOTES, 'UTF-8') : '<span class="text-slate-400">—</span>' ?>
                </td>
                <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">
                  <?= htmlspecialchars((string) $log['sent_at'], ENT_QUOTES, 'UTF-8') ?>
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
          $buildUrl = static function (int $p) use ($search, $typeFilter, $statusFilter): string {
              return 'email-logs.php?' . http_build_query(array_filter([
                  'q' => $search,
                  'type' => $typeFilter,
                  'status' => $statusFilter,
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

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
