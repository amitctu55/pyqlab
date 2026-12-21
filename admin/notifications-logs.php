<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/notification_helper.php';

$sessionUser = requireAdminAuth();
$roleSlug = strtolower(trim((string) ($sessionUser['role_slug'] ?? '')));
$canViewLogs = in_array($roleSlug, ['super_admin', 'admin'], true) || hasAdminPerm($sessionUser, 'view_notifications_logs');
if (!$canViewLogs) {
    renderAdmin403Page('view_notifications_logs');
}
$canSendNotifs = in_array($roleSlug, ['super_admin', 'admin'], true) || hasAdminPerm($sessionUser, 'send_notifications');

ensureNotificationsSchema($pdo);

$view = ($_GET['view'] ?? 'activity') === 'notifications' ? 'notifications' : 'activity';
$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? 'all'));
$channelFilter = trim((string) ($_GET['channel'] ?? 'all'));
$ipFilter = trim((string) ($_GET['ip'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$buildUrl = static function (array $overrides) use ($view, $q, $roleFilter, $channelFilter, $ipFilter, $dateFrom, $dateTo, $page): string {
    $params = array_merge([
        'view' => $view,
        'q' => $q,
        'role' => $roleFilter,
        'channel' => $channelFilter,
        'ip' => $ipFilter,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'page' => $page,
    ], $overrides);
    $params = array_filter($params, static fn($v): bool => $v !== '' && $v !== 'all');
    return 'notifications-logs.php?' . http_build_query($params);
};

// Handle Mark as Read / Mark All Read POST actions (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
    if (!pyqlab_verify_csrf($submittedCsrf)) {
        header('Location: ' . $buildUrl(['view' => 'notifications', 'err' => 'csrf']));
        exit;
    }

    $postAction = trim((string) ($_POST['action'] ?? ''));
    if ($postAction === 'mark_read') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        if ($notifId > 0) {
            $uStmt = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ?');
            $uStmt->execute([$notifId]);
        }
        header('Location: ' . $buildUrl(['view' => 'notifications', 'notice' => 'marked_one']));
        exit;
    }

    if ($postAction === 'mark_all_read') {
        $pdo->exec('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0');
        header('Location: ' . $buildUrl(['view' => 'notifications', 'notice' => 'marked_all']));
        exit;
    }
}

$pageTitle = 'Notifications & Activity IP Logs | PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';

// KPI Cards (Live SQL counts)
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
    $kpi['email_sms_notifs'] = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE channel IN ('email', 'sms') OR type IN ('email', 'sms')")->fetchColumn();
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
        $where[] = '(al.action LIKE ? OR al.details LIKE ? OR al.ip_address LIKE ? OR al.actor_name LIKE ? OR al.actor_email LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }
    if ($roleFilter !== 'all' && $roleFilter !== '') {
        $normRoleFilter = strtoupper(str_replace('_', ' ', $roleFilter));
        if ($normRoleFilter === 'STAFF') {
            $where[] = "UPPER(REPLACE(al.role, '_', ' ')) IN ('STAFF', 'SME', 'MODERATOR', 'SUPPORT')";
        } elseif ($normRoleFilter === 'ADMIN') {
            $where[] = "UPPER(REPLACE(al.role, '_', ' ')) IN ('ADMIN', 'SUB ADMIN')";
        } else {
            $where[] = "UPPER(REPLACE(al.role, '_', ' ')) = ?";
            $params[] = $normRoleFilter;
        }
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
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id WHERE {$whereSql}");
    $cntStmt->execute($params);
    $totalRows = (int) $cntStmt->fetchColumn();

    $sql = "SELECT al.*,
                   COALESCE(NULLIF(al.actor_name, ''), u.full_name) AS display_name,
                   COALESCE(NULLIF(al.actor_email, ''), u.email) AS display_email
            FROM activity_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE {$whereSql}
            ORDER BY al.id DESC
            LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($sql);
    $idx = 1;
    foreach ($params as $p) {
        $stmt->bindValue($idx++, $p);
    }
    $stmt->bindValue($idx++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($idx, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} else {
    $where = ['1=1'];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(n.title LIKE ? OR n.message LIKE ? OR n.recipient LIKE ? OR n.ip_address LIKE ? OR ru.full_name LIKE ? OR ru.email LIKE ? OR au.full_name LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }
    if ($roleFilter !== 'all' && $roleFilter !== '') {
        $where[] = 'n.recipient_role = ?';
        $params[] = strtolower(str_replace(' ', '_', $roleFilter));
    }
    if ($channelFilter !== 'all' && $channelFilter !== '') {
        $where[] = 'n.channel = ?';
        $params[] = $channelFilter;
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
         WHERE {$whereSql}"
    );
    $cntStmt->execute($params);
    $totalRows = (int) $cntStmt->fetchColumn();

    $sql = "SELECT n.*,
                   ru.full_name AS recipient_name, ru.email AS recipient_email,
                   au.full_name AS actor_name, au.email AS actor_email
            FROM notifications n
            LEFT JOIN users ru ON ru.id = n.recipient_user_id
            LEFT JOIN users au ON au.id = n.actor_user_id
            WHERE {$whereSql}
            ORDER BY n.id DESC
            LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($sql);
    $idx = 1;
    foreach ($params as $p) {
        $stmt->bindValue($idx++, $p);
    }
    $stmt->bindValue($idx++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($idx, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$notice = (string) ($_GET['notice'] ?? '');

$roleBadgeClass = static function (string $role): string {
    $r = strtoupper(str_replace('_', ' ', trim($role)));
    return match ($r) {
        'SUPER ADMIN' => 'bg-purple-50 text-purple-700 border border-purple-200',
        'ADMIN', 'SUB ADMIN' => 'bg-rose-50 text-rose-700 border border-rose-200',
        'STAFF', 'SME', 'MODERATOR', 'SUPPORT' => 'bg-amber-50 text-amber-700 border border-amber-200',
        'MENTOR' => 'bg-indigo-50 text-indigo-700 border border-indigo-200',
        'SYSTEM' => 'bg-slate-100 text-slate-700 border border-slate-200',
        default => 'bg-teal-50 text-teal-700 border border-teal-200',
    };
};
?>

<div class="space-y-6">
  <!-- Header -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Notifications &amp; Activity IP Logs</h1>
      <p class="text-sm text-slate-500 mt-0.5">Unified real-time audit trail for Students, Mentors, Staff, Email/SMS alerts, and client IP addresses.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <?php if ($canSendNotifs): ?>
        <button type="button" onclick="openBroadcastModal()"
                class="px-4 py-2 rounded-xl text-xs font-extrabold bg-slate-900 hover:bg-slate-800 text-white shadow-sm transition inline-flex items-center gap-1.5">
          <span>+ Send Notification / Broadcast</span>
        </button>
      <?php endif; ?>
      <a href="<?= htmlspecialchars($buildUrl(['view' => 'activity', 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
         class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $view === 'activity' ? 'bg-[#0F766E] text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50' ?>">
        Activity &amp; IP Logs
      </a>
      <a href="<?= htmlspecialchars($buildUrl(['view' => 'notifications', 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
         class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $view === 'notifications' ? 'bg-[#0F766E] text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50' ?>">
        All Notifications
        <?php if ($kpi['unread_notifs'] > 0): ?>
          <span class="ml-1.5 px-1.5 py-0.5 rounded-full text-[10px] <?= $view === 'notifications' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' ?>"><?= number_format($kpi['unread_notifs']) ?></span>
        <?php endif; ?>
      </a>
    </div>
  </div>

  <?php if ($notice === 'marked_one' || $notice === 'marked_all'): ?>
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-bold text-emerald-800">
      <?= $notice === 'marked_all' ? 'All unread notifications have been marked as read.' : 'Notification marked as read.' ?>
    </div>
  <?php elseif (($_GET['err'] ?? '') === 'csrf'): ?>
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-800">
      Invalid security token. Please refresh and try again.
    </div>
  <?php endif; ?>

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
    <div class="min-w-[140px]">
      <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Role</label>
      <select name="role" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
        <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>All Roles</option>
        <?php foreach (['student', 'mentor', 'staff', 'admin', 'super_admin', 'system'] as $rOpt): ?>
          <option value="<?= $rOpt ?>" <?= strtolower($roleFilter) === $rOpt ? 'selected' : '' ?>><?= strtoupper(str_replace('_', ' ', $rOpt)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($view === 'notifications'): ?>
      <div class="min-w-[130px]">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Channel</label>
        <select name="channel" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
          <option value="all" <?= $channelFilter === 'all' ? 'selected' : '' ?>>All Channels</option>
          <?php foreach (['in_app' => 'In-App', 'popup' => 'Web Popup', 'email' => 'Email', 'sms' => 'SMS'] as $cVal => $cLabel): ?>
            <option value="<?= $cVal ?>" <?= $channelFilter === $cVal ? 'selected' : '' ?>><?= $cLabel ?></option>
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

  <!-- Table Card -->
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
    <?php if ($view === 'notifications' && $kpi['unread_notifs'] > 0): ?>
      <div class="px-4 py-2.5 bg-amber-50/60 border-b border-amber-100 flex items-center justify-between gap-3">
        <span class="text-xs font-bold text-amber-800"><?= number_format($kpi['unread_notifs']) ?> unread alert(s) across all channels</span>
        <form method="POST" action="<?= htmlspecialchars($buildUrl(['view' => 'notifications']), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="action" value="mark_all_read">
          <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0F766E] hover:bg-[#0D9488] text-white text-[11px] font-extrabold transition">Mark All Read</button>
        </form>
      </div>
    <?php endif; ?>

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
              <?php $dispRole = strtoupper(str_replace('_', ' ', (string) $row['role'])); ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 whitespace-nowrap text-slate-500 font-mono text-[11px]"><?= htmlspecialchars((string) $row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) ($row['display_name'] ?: 'Guest / System'), ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($row['display_email'])): ?>
                    <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $row['display_email'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full font-extrabold text-[10px] uppercase <?= $roleBadgeClass((string) $row['role']) ?>"><?= htmlspecialchars($dispRole, ENT_QUOTES, 'UTF-8') ?></span></td>
                <td class="px-4 py-3 font-bold text-slate-800 font-mono text-[11px]"><?= htmlspecialchars((string) $row['action'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 text-slate-600 max-w-md break-words"><?= htmlspecialchars((string) ($row['details'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <a href="<?= htmlspecialchars($buildUrl(['ip' => (string) $row['ip_address'], 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
                     class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-teal-50 border border-slate-200 font-mono text-[11px] text-slate-700"
                     title="<?= htmlspecialchars((string) ($row['user_agent'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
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
              <th class="px-4 py-3">Role</th>
              <th class="px-4 py-3">Channel</th>
              <th class="px-4 py-3">Title &amp; Message</th>
              <th class="px-4 py-3">Delivery</th>
              <th class="px-4 py-3">Read State &amp; Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$rows): ?>
              <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400 font-semibold">No notifications found for these filters.</td></tr>
            <?php else: foreach ($rows as $row): ?>
              <?php
                $channel = (string) ($row['channel'] ?? 'in_app');
                $delivStatus = (string) ($row['status'] ?? 'sent');
                $recipDisplay = (string) ($row['recipient'] ?: ($row['recipient_name'] ?: ($row['recipient_email'] ?: ($row['recipient_user_id'] ? 'User #' . $row['recipient_user_id'] : strtoupper((string) $row['recipient_role'])))));
              ?>
              <tr class="hover:bg-slate-50/70 <?= (int) $row['is_read'] === 0 ? 'bg-amber-50/20' : '' ?>">
                <td class="px-4 py-3 whitespace-nowrap text-slate-500 font-mono text-[11px]"><?= htmlspecialchars((string) $row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars($recipDisplay, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($row['recipient_email']) && $row['recipient_email'] !== $recipDisplay): ?>
                    <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $row['recipient_email'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full font-extrabold text-[10px] uppercase <?= $roleBadgeClass((string) $row['recipient_role']) ?>"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', (string) $row['recipient_role'])), ENT_QUOTES, 'UTF-8') ?></span></td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200 font-extrabold text-[10px] uppercase"><?= htmlspecialchars($channel, ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td class="px-4 py-3 max-w-md cursor-pointer group" onclick="openNotificationDetail(<?= (int) $row['id'] ?>)" title="Click to view full details">
                  <div class="font-extrabold text-slate-900 group-hover:text-[#0F766E] transition"><?= htmlspecialchars((string) $row['title'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-slate-600 mt-0.5 line-clamp-2 break-words"><?= htmlspecialchars((string) $row['message'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($row['error_log'])): ?>
                    <div class="mt-1 text-[11px] font-semibold text-rose-600 truncate">Error: <?= htmlspecialchars((string) $row['error_log'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <?php if ($delivStatus === 'failed'): ?>
                    <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-extrabold text-[10px] uppercase">Failed</span>
                  <?php elseif ($delivStatus === 'queued'): ?>
                    <span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 font-extrabold text-[10px] uppercase">Queued</span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-extrabold text-[10px] uppercase">Sent</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <div class="flex items-center gap-2">
                    <button type="button" onclick="event.stopPropagation(); openNotificationDetail(<?= (int) $row['id'] ?>)"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] border border-slate-200 text-[10px] font-extrabold transition"
                            title="View full notification">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                      View
                    </button>
                    <?php if ((int) $row['is_read'] === 1): ?>
                      <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold text-[10px]">Read</span>
                    <?php else: ?>
                      <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 font-extrabold text-[10px]">Unread</span>
                      <form method="POST" action="<?= htmlspecialchars($buildUrl(['view' => 'notifications']), ENT_QUOTES, 'UTF-8') ?>" class="inline" onclick="event.stopPropagation();">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="mark_read">
                        <input type="hidden" name="notification_id" value="<?= (int) $row['id'] ?>">
                        <button type="submit" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] border border-slate-200 text-[10px] font-extrabold transition">Mark as Read</button>
                      </form>
                    <?php endif; ?>
                  </div>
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

<?php if ($canSendNotifs): ?>
<!-- Broadcast & Notification Composer Modal -->
<div id="broadcastModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl my-8 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
      <div>
        <h2 class="text-base font-extrabold text-slate-900">Send Notification / Broadcast</h2>
        <p class="text-xs text-slate-500">Dispatch targeted In-App alerts, Web Popups, Emails, and SMS messages.</p>
      </div>
      <button type="button" onclick="closeBroadcastModal()" class="w-8 h-8 rounded-lg hover:bg-slate-200 text-slate-500 font-bold">&times;</button>
    </div>

    <form id="broadcastForm" class="p-6 space-y-5 max-h-[78vh] overflow-y-auto">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

      <div id="broadcastFeedback" class="hidden rounded-xl px-4 py-3 text-xs font-bold"></div>

      <!-- Target Audience -->
      <div class="space-y-2">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">Target Audience</label>
        <div class="grid grid-cols-3 gap-2">
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="radio" name="audience_type" value="all" checked onchange="toggleAudienceFields()"> All Users
          </label>
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="radio" name="audience_type" value="role" onchange="toggleAudienceFields()"> By Role
          </label>
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="radio" name="audience_type" value="users" onchange="toggleAudienceFields()"> Specific User(s)
          </label>
        </div>

        <div id="audienceRoleBox" class="hidden pt-2">
          <select name="target_role" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
            <option value="student">STUDENT</option>
            <option value="mentor">MENTOR</option>
            <option value="staff">STAFF</option>
            <option value="admin">ADMIN</option>
          </select>
        </div>

        <div id="audienceUsersBox" class="hidden pt-2 space-y-2">
          <input type="text" id="bcUserSearch" placeholder="Search by name, email, or phone..."
                 class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium">
          <div id="bcUserResults" class="hidden max-h-36 overflow-y-auto rounded-xl border border-slate-200 divide-y divide-slate-100 bg-white text-xs"></div>
          <div id="bcSelectedUsers" class="flex flex-wrap gap-1.5"></div>
        </div>
      </div>

      <!-- Delivery Channels -->
      <div class="space-y-2">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">Delivery Channels</label>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="checkbox" name="channels[]" value="in_app" checked> In-App Bell
          </label>
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="checkbox" name="channels[]" value="popup" id="bcPopupCheck" onchange="togglePopupOptions()"> Web Popup
          </label>
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="checkbox" name="channels[]" value="email"> Email
          </label>
          <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 text-xs font-bold">
            <input type="checkbox" name="channels[]" value="sms"> SMS
          </label>
        </div>
      </div>

      <!-- Popup Options -->
      <div id="bcPopupOptions" class="hidden p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#0F766E]">Web Popup / Announcement Options</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Style / Priority</label>
            <select name="popup_type" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
              <option value="info">Info (Toast / Banner)</option>
              <option value="success">Success (Toast / Banner)</option>
              <option value="warning">Warning (Modal Alert)</option>
              <option value="urgent">Urgent (Modal Alert)</option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Display Behavior</label>
            <select name="popup_mode" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
              <option value="until_dismissed">Until Dismissed</option>
              <option value="show_once">Show Once</option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">CTA Button Text (Optional)</label>
            <input type="text" name="cta_text" placeholder="e.g. View Offer" maxlength="80" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs bg-white">
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">CTA Action URL (Optional)</label>
            <input type="text" name="cta_url" placeholder="e.g. /pyq_ai/test-series.php" maxlength="255" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs bg-white">
          </div>
          <div class="sm:col-span-2">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Expires At (Optional)</label>
            <input type="datetime-local" name="expires_at" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs bg-white">
          </div>
        </div>
      </div>

      <!-- Message Content -->
      <div class="space-y-3">
        <div>
          <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Title / Subject</label>
          <input type="text" name="title" required maxlength="180" placeholder="Important announcement or alert title..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold">
        </div>
        <div>
          <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Message Body</label>
          <textarea name="message" required rows="4" placeholder="Write the notification message..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"></textarea>
        </div>
        <div class="flex flex-wrap items-center gap-4 pt-1">
          <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
            <input type="radio" name="schedule_mode" value="now" checked onchange="toggleScheduleBox()"> Send Now
          </label>
          <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
            <input type="radio" name="schedule_mode" value="later" onchange="toggleScheduleBox()"> Schedule for Later
          </label>
          <input type="datetime-local" name="scheduled_at" id="bcScheduledAt" class="hidden px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-semibold">
        </div>
      </div>

      <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
        <button type="button" onclick="closeBroadcastModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">Cancel</button>
        <button type="submit" id="bcSubmitBtn" class="px-5 py-2 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white text-xs font-extrabold transition">Send Broadcast</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  var selectedUsers = {};
  var searchTimer = null;

  window.openBroadcastModal = function () {
    document.getElementById('broadcastModal').classList.remove('hidden');
  };
  window.closeBroadcastModal = function () {
    document.getElementById('broadcastModal').classList.add('hidden');
  };
  window.toggleAudienceFields = function () {
    var val = document.querySelector('input[name="audience_type"]:checked').value;
    document.getElementById('audienceRoleBox').classList.toggle('hidden', val !== 'role');
    document.getElementById('audienceUsersBox').classList.toggle('hidden', val !== 'users');
  };
  window.togglePopupOptions = function () {
    var on = document.getElementById('bcPopupCheck').checked;
    document.getElementById('bcPopupOptions').classList.toggle('hidden', !on);
  };
  window.toggleScheduleBox = function () {
    var mode = document.querySelector('input[name="schedule_mode"]:checked').value;
    document.getElementById('bcScheduledAt').classList.toggle('hidden', mode !== 'later');
  };

  function renderSelectedUsers() {
    var box = document.getElementById('bcSelectedUsers');
    box.innerHTML = '';
    Object.keys(selectedUsers).forEach(function (id) {
      var u = selectedUsers[id];
      var chip = document.createElement('span');
      chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-teal-50 border border-teal-200 text-[#0F766E] text-[11px] font-bold';
      chip.textContent = u.full_name + ' (' + u.email + ') ';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'text-rose-600 font-extrabold hover:text-rose-800';
      btn.textContent = '×';
      btn.onclick = function () {
        delete selectedUsers[id];
        renderSelectedUsers();
      };
      chip.appendChild(btn);
      box.appendChild(chip);
    });
  }

  var searchInput = document.getElementById('bcUserSearch');
  var resultsBox = document.getElementById('bcUserResults');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      clearTimeout(searchTimer);
      var q = searchInput.value.trim();
      searchTimer = setTimeout(function () {
        fetch('api/broadcast-notifications.php?action=search_users&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            resultsBox.innerHTML = '';
            if (!data || !data.success || !data.users || !data.users.length) {
              resultsBox.classList.add('hidden');
              return;
            }
            data.users.forEach(function (u) {
              var row = document.createElement('button');
              row.type = 'button';
              row.className = 'w-full text-left px-3 py-2 hover:bg-slate-50 flex items-center justify-between';
              var left = document.createElement('span');
              left.className = 'font-semibold text-slate-800';
              left.textContent = u.full_name + ' (' + u.email + ')';
              var right = document.createElement('span');
              right.className = 'text-[10px] font-extrabold uppercase px-2 py-0.5 rounded-full bg-slate-100 text-slate-600';
              right.textContent = u.role_slug;
              row.appendChild(left);
              row.appendChild(right);
              row.onclick = function () {
                selectedUsers[String(u.id)] = u;
                renderSelectedUsers();
                resultsBox.classList.add('hidden');
                searchInput.value = '';
              };
              resultsBox.appendChild(row);
            });
            resultsBox.classList.remove('hidden');
          });
      }, 220);
    });
  }

  var form = document.getElementById('broadcastForm');
  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fb = document.getElementById('broadcastFeedback');
      var btn = document.getElementById('bcSubmitBtn');
      fb.classList.add('hidden');

      var fd = new FormData(form);
      var channels = [];
      form.querySelectorAll('input[name="channels[]"]:checked').forEach(function (cb) {
        channels.push(cb.value);
      });

      var payload = {
        csrf_token: fd.get('csrf_token'),
        audience_type: fd.get('audience_type'),
        target_role: fd.get('target_role'),
        user_ids: Object.keys(selectedUsers).map(Number),
        channels: channels,
        popup_type: fd.get('popup_type'),
        popup_mode: fd.get('popup_mode'),
        cta_text: fd.get('cta_text'),
        cta_url: fd.get('cta_url'),
        expires_at: fd.get('expires_at'),
        title: fd.get('title'),
        message: fd.get('message'),
        schedule_mode: fd.get('schedule_mode'),
        scheduled_at: fd.get('scheduled_at')
      };

      btn.disabled = true;
      btn.textContent = 'Dispatching...';

      fetch('api/broadcast-notifications.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        fb.classList.remove('hidden');
        if (data && data.success) {
          fb.className = 'rounded-xl px-4 py-3 text-xs font-bold bg-emerald-50 border border-emerald-200 text-emerald-800';
          fb.textContent = data.message || 'Broadcast sent.';
          setTimeout(function () { window.location.reload(); }, 1100);
        } else {
          fb.className = 'rounded-xl px-4 py-3 text-xs font-bold bg-rose-50 border border-rose-200 text-rose-800';
          fb.textContent = (data && data.error) ? data.error : 'Failed to send broadcast.';
        }
      })
      .catch(function () {
        fb.classList.remove('hidden');
        fb.className = 'rounded-xl px-4 py-3 text-xs font-bold bg-rose-50 border border-rose-200 text-rose-800';
        fb.textContent = 'Network error while sending broadcast.';
      })
      .finally(function () {
        btn.disabled = false;
        btn.textContent = 'Send Broadcast';
      });
    });
  }
})();
</script>
<?php endif; ?>

<!-- Notification Detail Modal -->
<div id="notifDetailModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-3xl my-8 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <span id="ndChannelBadge" class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200 text-[10px] font-extrabold uppercase">IN_APP</span>
        <span id="ndStatusBadge" class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold uppercase">SENT</span>
        <span id="ndReadBadge" class="px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-extrabold uppercase">UNREAD</span>
        <span id="ndTimestamp" class="text-[11px] font-mono text-slate-500"></span>
      </div>
      <button type="button" onclick="closeNotificationDetail()" class="w-8 h-8 rounded-lg hover:bg-slate-200 text-slate-500 font-bold shrink-0">&times;</button>
    </div>

    <div id="ndBody" class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
      <div id="ndLoading" class="py-8 text-center text-xs font-semibold text-slate-400">Loading notification details...</div>
      <div id="ndError" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-700"></div>

      <div id="ndContent" class="hidden space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
          <div>
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Recipient</div>
            <div id="ndRecipient" class="font-bold text-slate-900 mt-0.5 break-all"></div>
          </div>
          <div>
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Target Role</div>
            <div id="ndRole" class="font-bold text-slate-800 mt-0.5"></div>
          </div>
          <div>
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Sent By / Actor</div>
            <div id="ndSentBy" class="font-bold text-slate-800 mt-0.5 break-all"></div>
          </div>
        </div>

        <div id="ndPopupMeta" class="hidden p-3.5 rounded-xl bg-indigo-50/60 border border-indigo-200 text-xs space-y-1">
          <div class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700">Web Popup Metadata</div>
          <div id="ndPopupDetails" class="text-slate-700 font-medium"></div>
        </div>

        <div>
          <div class="flex items-center justify-between gap-2 mb-1.5">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Subject / Title</div>
            <span id="ndCharCount" class="hidden text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-600"></span>
          </div>
          <div id="ndTitle" class="text-base font-extrabold text-slate-900 break-words"></div>
        </div>

        <div>
          <div class="flex items-center justify-between gap-2 mb-2">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Full Content Body</div>
            <div id="ndViewToggle" class="hidden flex items-center gap-1">
              <button type="button" id="ndBtnHtml" onclick="switchDetailBodyMode('html')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#0F766E] text-white">HTML Preview</button>
              <button type="button" id="ndBtnRaw" onclick="switchDetailBodyMode('raw')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 hover:bg-slate-200">Raw / Plain Text</button>
            </div>
          </div>
          <iframe id="ndHtmlFrame" sandbox="" class="hidden w-full h-80 rounded-xl border border-slate-200 bg-white"></iframe>
          <div id="ndPlainBody" class="p-4 rounded-xl border border-slate-200 bg-slate-50/60 text-xs sm:text-sm text-slate-800 whitespace-pre-wrap break-words leading-relaxed"></div>
        </div>

        <div id="ndErrorLogBox" class="hidden rounded-xl border border-rose-200 bg-rose-50 p-3.5">
          <div class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700 mb-1">Gateway / Delivery Error Log</div>
          <pre id="ndErrorLogText" class="text-xs font-mono text-rose-800 whitespace-pre-wrap break-words"></pre>
        </div>
      </div>
    </div>

    <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
      <form id="ndMarkReadForm" method="POST" action="<?= htmlspecialchars($buildUrl(['view' => 'notifications']), ENT_QUOTES, 'UTF-8') ?>" class="hidden">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="mark_read">
        <input type="hidden" name="notification_id" id="ndMarkReadId" value="">
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white text-xs font-extrabold transition">Mark as Read</button>
      </form>
      <button type="button" onclick="closeNotificationDetail()" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-extrabold transition">Close</button>
    </div>
  </div>
</div>

<script>
(function () {
  var currentDetailHasHtml = false;

  window.closeNotificationDetail = function () {
    document.getElementById('notifDetailModal').classList.add('hidden');
  };

  window.switchDetailBodyMode = function (mode) {
    var frame = document.getElementById('ndHtmlFrame');
    var plain = document.getElementById('ndPlainBody');
    var bHtml = document.getElementById('ndBtnHtml');
    var bRaw = document.getElementById('ndBtnRaw');
    if (mode === 'html' && currentDetailHasHtml) {
      frame.classList.remove('hidden');
      plain.classList.add('hidden');
      bHtml.className = 'px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#0F766E] text-white';
      bRaw.className = 'px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 hover:bg-slate-200';
    } else {
      frame.classList.add('hidden');
      plain.classList.remove('hidden');
      bRaw.className = 'px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#0F766E] text-white';
      bHtml.className = 'px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 hover:bg-slate-200';
    }
  };

  window.openNotificationDetail = function (id) {
    var modal = document.getElementById('notifDetailModal');
    var loading = document.getElementById('ndLoading');
    var errBox = document.getElementById('ndError');
    var content = document.getElementById('ndContent');
    var markForm = document.getElementById('ndMarkReadForm');

    modal.classList.remove('hidden');
    loading.classList.remove('hidden');
    errBox.classList.add('hidden');
    content.classList.add('hidden');
    markForm.classList.add('hidden');

    fetch('ajax/get-notification-detail.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        loading.classList.add('hidden');
        if (!data || !data.success || !data.notification) {
          errBox.textContent = (data && data.error) ? data.error : 'Unable to load notification details.';
          errBox.classList.remove('hidden');
          return;
        }
        var n = data.notification;
        var chLabel = n.is_popup && n.channel === 'popup' ? 'WEB_POPUP' : String(n.channel || 'in_app').toUpperCase();
        document.getElementById('ndChannelBadge').textContent = chLabel;

        var stBadge = document.getElementById('ndStatusBadge');
        var st = String(n.status || 'sent').toUpperCase();
        stBadge.textContent = st;
        stBadge.className = st === 'FAILED'
          ? 'px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-extrabold uppercase'
          : (st === 'QUEUED'
            ? 'px-2.5 py-0.5 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-extrabold uppercase'
            : 'px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold uppercase');

        var rdBadge = document.getElementById('ndReadBadge');
        rdBadge.textContent = n.is_read ? 'READ' : 'UNREAD';
        rdBadge.className = n.is_read
          ? 'px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold uppercase'
          : 'px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-extrabold uppercase';

        document.getElementById('ndTimestamp').textContent = n.created_at || '';
        document.getElementById('ndRecipient').textContent = n.recipient || '—';
        document.getElementById('ndRole').textContent = n.role || '—';
        document.getElementById('ndSentBy').textContent = n.sent_by_name ? (n.sent_by_name + (n.sent_by_email ? ' (' + n.sent_by_email + ')' : '')) : 'System';
        document.getElementById('ndTitle').textContent = n.title || 'Notification';

        var popupBox = document.getElementById('ndPopupMeta');
        if (n.is_popup) {
          var parts = ['Style: ' + (n.popup_type || 'info').toUpperCase(), 'Mode: ' + (n.popup_mode || 'until_dismissed')];
          if (n.cta_text) parts.push('CTA: ' + n.cta_text + (n.cta_url ? ' (' + n.cta_url + ')' : ''));
          if (n.expires_at) parts.push('Expires: ' + n.expires_at);
          document.getElementById('ndPopupDetails').textContent = parts.join(' • ');
          popupBox.classList.remove('hidden');
        } else {
          popupBox.classList.add('hidden');
        }

        var charBadge = document.getElementById('ndCharCount');
        if (n.channel === 'sms') {
          charBadge.textContent = String((n.message || '').length) + ' chars';
          charBadge.classList.remove('hidden');
        } else {
          charBadge.classList.add('hidden');
        }

        var frame = document.getElementById('ndHtmlFrame');
        var plain = document.getElementById('ndPlainBody');
        var toggle = document.getElementById('ndViewToggle');
        plain.textContent = n.message || '';

        if (n.html_body) {
          currentDetailHasHtml = true;
          frame.srcdoc = n.html_body;
          toggle.classList.remove('hidden');
          switchDetailBodyMode('html');
        } else {
          currentDetailHasHtml = false;
          frame.srcdoc = '';
          toggle.classList.add('hidden');
          switchDetailBodyMode('raw');
        }

        var errLogBox = document.getElementById('ndErrorLogBox');
        if (n.error_log) {
          document.getElementById('ndErrorLogText').textContent = n.error_log;
          errLogBox.classList.remove('hidden');
        } else {
          errLogBox.classList.add('hidden');
        }

        if (!n.is_read) {
          document.getElementById('ndMarkReadId').value = n.id;
          markForm.classList.remove('hidden');
        }

        content.classList.remove('hidden');
      })
      .catch(function () {
        loading.classList.add('hidden');
        errBox.textContent = 'Network error while fetching notification details.';
        errBox.classList.remove('hidden');
      });
  };
})();
</script>

</div>
</main>
</body>
</html>
