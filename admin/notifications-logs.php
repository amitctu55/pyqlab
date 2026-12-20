<?php
declare(strict_types=1);

$pageTitle = 'Notifications & Activity IP Logs | PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
require_once __DIR__ . '/../includes/notification_helper.php';

$roleSlug = strtolower((string) ($sessionUser['role_slug'] ?? ''));
if (!in_array($roleSlug, ['super_admin', 'admin'], true)) {
    http_response_code(403);
    echo '<div class="p-8 bg-white rounded-2xl border border-red-200 text-red-700 font-bold">Access denied. Only Admin and Super Admin can view global Notifications &amp; IP Activity Logs.</div></div></main></body></html>';
    exit;
}

ensureNotificationsSchema($pdo);

$view = ($_GET['view'] ?? 'activity') === 'notifications' ? 'notifications' : 'activity';
$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? 'all'));
$typeFilter = trim((string) ($_GET['type'] ?? 'all'));
$ipFilter = trim((string) ($_GET['ip'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

// KPIs
$kpi = [
    'total_notifs' => 0,
    'unread_notifs' => 0,
    'email_sms_notifs' => 0,
    'activity_24h' => 0,
    'unique_ips_24h' => 0,
];
try {
    $kpi['total_notifs'] = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
    $kpi['unread_notifs'] = (int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
    $kpi['email_sms_notifs'] = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE type IN ('email', 'sms')")->fetchColumn();
    $kpi['activity_24h'] = (int) $pdo->query('SELECT COUNT(*) FROM activity_logs WHERE created_at >= (NOW() - INTERVAL 24 HOUR)')->fetchColumn();
    $kpi['unique_ips_24h'] = (int) $pdo->query('SELECT COUNT(DISTINCT ip_address) FROM activity_logs WHERE created_at >= (NOW() - INTERVAL 24 HOUR)')->fetchColumn();
} catch (Throwable $e) {
    error_log('notifications-logs KPI error: ' . $e->getMessage());
}

$rows = [];
$totalRows = 0;

if ($view === 'activity') {
    $where = ['1=1'];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(al.action LIKE ? OR al.details LIKE ? OR al.ip_address LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($roleFilter !== 'all' && $roleFilter !== '') {
        $where[] = 'al.role = ?';
        $params[] = $roleFilter;
    }
    if ($ipFilter !== '') {
        $where[] = 'al.ip_address LIKE ?';
        $params[] = '%' . $ipFilter . '%';
    }
    if ($dateFrom !== '') {
        $where[] = 'DATE(al.created_at) >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $where[] = 'DATE(al.created_at) <= ?';
        $params[] = $dateTo;
    }

    $whereSql = implode(' AND ', $where);
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id WHERE $whereSql");
    $cntStmt->execute($params);
    $totalRows = (int) $cntStmt->fetchColumn();

    $sql = "SELECT al.*, u.full_name AS user_name, u.email AS user_email
            FROM activity_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE $whereSql
            ORDER BY al.id DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} else {
    $where = ['1=1'];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(n.title LIKE ? OR n.message LIKE ? OR n.ip_address LIKE ? OR ru.full_name LIKE ? OR ru.email LIKE ? OR au.full_name LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    if ($roleFilter !== 'all' && $roleFilter !== '') {
        $where[] = 'n.recipient_role = ?';
        $params[] = $roleFilter;
    }
    if ($typeFilter !== 'all' && $typeFilter !== '') {
        $where[] = 'n.type = ?';
        $params[] = $typeFilter;
    }
    if ($ipFilter !== '') {
        $where[] = 'n.ip_address LIKE ?';
        $params[] = '%' . $ipFilter . '%';
    }
    if ($dateFrom !== '') {
        $where[] = 'DATE(n.created_at) >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $where[] = 'DATE(n.created_at) <= ?';
        $params[] = $dateTo;
    }

    $whereSql = implode(' AND ', $where);
    $cntStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications n
         LEFT JOIN users ru ON ru.id = n.recipient_user_id
         LEFT JOIN users au ON au.id = n.actor_user_id
         WHERE $whereSql"
    );
    $cntStmt->execute($params);
    $totalRows = (int) $cntStmt->fetchColumn();

    $sql = "SELECT n.*,
                   ru.full_name AS recipient_name, ru.email AS recipient_email,
                   au.full_name AS actor_name, au.email AS actor_email
            FROM notifications n
            LEFT JOIN users ru ON ru.id = n.recipient_user_id
            LEFT JOIN users au ON au.id = n.actor_user_id
            WHERE $whereSql
            ORDER BY n.id DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$buildUrl = static function (array $overrides) use ($view, $q, $roleFilter, $typeFilter, $ipFilter, $dateFrom, $dateTo, $page): string {
    $params = array_merge([
        'view' => $view,
        'q' => $q,
        'role' => $roleFilter,
        'type' => $typeFilter,
        'ip' => $ipFilter,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'page' => $page,
    ], $overrides);
    $params = array_filter($params, static fn($v): bool => $v !== '' && $v !== 'all');
    return 'notifications-logs.php?' . http_build_query($params);
};
?>

<div class="space-y-6">
  <!-- Header -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Notifications &amp; Activity IP Logs</h1>
      <p class="text-sm text-slate-500 mt-0.5">Unified real-time audit trail for Students, Mentors, Staff, Email/SMS alerts, and client IP addresses.</p>
    </div>
    <div class="flex items-center gap-2">
      <a href="<?= htmlspecialchars($buildUrl(['view' => 'activity', 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
         class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $view === 'activity' ? 'bg-[#0F766E] text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50' ?>">
        Activity &amp; IP Logs
      </a>
      <a href="<?= htmlspecialchars($buildUrl(['view' => 'notifications', 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
         class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $view === 'notifications' ? 'bg-[#0F766E] text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50' ?>">
        All Notifications
      </a>
    </div>
  </div>

  <!-- KPI Cards -->
  <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Notifications</div>
      <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($kpi['total_notifs']) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Unread Alerts</div>
      <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= number_format($kpi['unread_notifs']) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-sky-600">Email / SMS Alerts</div>
      <div class="text-2xl font-extrabold text-sky-700 mt-1"><?= number_format($kpi['email_sms_notifs']) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Activity (24h)</div>
      <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= number_format($kpi['activity_24h']) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs col-span-2 lg:col-span-1">
      <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Unique IPs (24h)</div>
      <div class="text-2xl font-extrabold text-indigo-700 mt-1"><?= number_format($kpi['unique_ips_24h']) ?></div>
    </div>
  </div>

  <!-- Filter Bar -->
  <form method="GET" action="notifications-logs.php" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs flex flex-wrap items-end gap-3">
    <input type="hidden" name="view" value="<?= htmlspecialchars($view, ENT_QUOTES, 'UTF-8') ?>">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Search</label>
      <input type="text" name="q" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" placeholder="User, email, action, message..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-teal-500/30">
    </div>
    <div class="min-w-[130px]">
      <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Role</label>
      <select name="role" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
        <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>All Roles</option>
        <?php foreach (['student', 'mentor', 'staff', 'admin', 'super_admin'] as $rOpt): ?>
          <option value="<?= $rOpt ?>" <?= $roleFilter === $rOpt ? 'selected' : '' ?>><?= strtoupper(str_replace('_', ' ', $rOpt)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($view === 'notifications'): ?>
      <div class="min-w-[130px]">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Type</label>
        <select name="type" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
          <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Types</option>
          <?php foreach (['system', 'email', 'sms', 'booking', 'payment', 'dispute', 'security', 'activity'] as $tOpt): ?>
            <option value="<?= $tOpt ?>" <?= $typeFilter === $tOpt ? 'selected' : '' ?>><?= ucfirst($tOpt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="min-w-[140px]">
      <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">IP Address</label>
      <input type="text" name="ip" value="<?= htmlspecialchars($ipFilter, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 127.0.0.1" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono">
    </div>
    <div class="min-w-[140px]">
      <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">From Date</label>
      <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold">
    </div>
    <div class="min-w-[140px]">
      <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">To Date</label>
      <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold">
    </div>
    <div class="flex items-center gap-2">
      <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white text-xs font-extrabold transition">Filter</button>
      <a href="notifications-logs.php?view=<?= htmlspecialchars($view, ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">Reset</a>
    </div>
  </form>

  <!-- Table -->
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
    <div class="overflow-x-auto">
      <?php if ($view === 'activity'): ?>
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">Timestamp</th>
              <th class="px-4 py-3">User / Actor</th>
              <th class="px-4 py-3">Role</th>
              <th class="px-4 py-3">Action</th>
              <th class="px-4 py-3">Details</th>
              <th class="px-4 py-3">IP Address</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$rows): ?>
              <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400 font-semibold">No activity logs found for these filters.</td></tr>
            <?php else: foreach ($rows as $row): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 whitespace-nowrap text-slate-500 font-mono text-[11px]"><?= htmlspecialchars((string) $row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) ($row['user_name'] ?: 'Guest / System'), ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($row['user_email'])): ?>
                    <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $row['user_email'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-extrabold text-[10px] uppercase"><?= htmlspecialchars((string) $row['role'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td class="px-4 py-3 font-bold text-slate-800"><?= htmlspecialchars((string) $row['action'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 text-slate-600 max-w-md"><?= htmlspecialchars((string) ($row['details'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <a href="<?= htmlspecialchars($buildUrl(['ip' => (string) $row['ip_address'], 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
                     class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-teal-50 border border-slate-200 font-mono text-[11px] text-slate-700">
                    <?= htmlspecialchars((string) $row['ip_address'], ENT_QUOTES, 'UTF-8') ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      <?php else: ?>
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">Timestamp</th>
              <th class="px-4 py-3">Recipient</th>
              <th class="px-4 py-3">Type</th>
              <th class="px-4 py-3">Notification</th>
              <th class="px-4 py-3">Actor &amp; IP</th>
              <th class="px-4 py-3">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$rows): ?>
              <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400 font-semibold">No notifications found for these filters.</td></tr>
            <?php else: foreach ($rows as $row): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 whitespace-nowrap text-slate-500 font-mono text-[11px]"><?= htmlspecialchars((string) $row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900">
                    <?= $row['recipient_user_id'] ? htmlspecialchars((string) ($row['recipient_name'] ?: 'User #' . $row['recipient_user_id']), ENT_QUOTES, 'UTF-8') : ('Role: ' . strtoupper((string) $row['recipient_role'])) ?>
                  </div>
                  <div class="text-[11px] text-slate-400 uppercase font-bold"><?= htmlspecialchars((string) $row['recipient_role'], ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200 font-extrabold text-[10px] uppercase"><?= htmlspecialchars((string) $row['type'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td class="px-4 py-3 max-w-md">
                  <div class="font-extrabold text-slate-900"><?= htmlspecialchars((string) $row['title'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-slate-600 mt-0.5"><?= htmlspecialchars((string) $row['message'], ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <div class="text-slate-700 font-semibold"><?= htmlspecialchars((string) ($row['actor_name'] ?: 'System'), ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($row['ip_address'])): ?>
                    <a href="<?= htmlspecialchars($buildUrl(['ip' => (string) $row['ip_address'], 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
                       class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px] text-slate-600">
                      <?= htmlspecialchars((string) $row['ip_address'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <?php if ((int) $row['is_read'] === 1): ?>
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold text-[10px]">Read</span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 font-extrabold text-[10px]">Unread</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Pagination -->
    <div class="px-4 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
      <span class="text-slate-500 font-semibold">Showing <?= count($rows) ?> of <?= number_format($totalRows) ?> records (Page <?= $page ?> of <?= $totalPages ?>)</span>
      <div class="flex items-center gap-2">
        <?php if ($page > 1): ?>
          <a href="<?= htmlspecialchars($buildUrl(['page' => $page - 1]), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 font-bold text-slate-700 hover:bg-slate-100">Previous</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="<?= htmlspecialchars($buildUrl(['page' => $page + 1]), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 font-bold text-slate-700 hover:bg-slate-100">Next</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

</div>
</main>
</body>
</html>
