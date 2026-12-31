<?php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
$sessionUser = requireAdminAuth();

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'PYQLAB Admin & Staff Panel';

$navItems = [
    ['file' => 'dashboard.php', 'label' => 'Dashboard', 'perms' => ['dashboard.view']],
    ['file' => 'exam-studio.php', 'label' => 'Exam & Content Studio', 'perms' => ['questions.view', 'taxonomy.view', 'tests.view']],
    ['file' => 'question-disputes.php', 'label' => 'Question Disputes', 'perms' => ['reports.view']],
    ['file' => 'result-analytics.php', 'label' => 'Result Analytics', 'perms' => ['analytics.view']],
    ['file' => 'users-students.php', 'label' => 'Users & Students', 'perms' => ['rbac.view', 'analytics.view']],
    ['file' => 'rbac-staff.php', 'label' => 'RBAC & Staff', 'perms' => ['rbac.view']],
    ...(defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS ? [['file' => 'pyqlab-pass-plans.php', 'label' => 'PYQLAB Pass Plans', 'perms' => ['rbac.view']]] : []),
    ['file' => 'coupons.php', 'label' => 'Coupon Manager', 'perms' => ['rbac.view']],
    ['file' => 'referrals.php', 'label' => 'Referral Manager', 'perms' => ['manage_referrals']],
    ['file' => 'payment-settings.php', 'label' => 'Payment Settings', 'perms' => ['rbac.view']],
    ['file' => 'email-settings.php', 'label' => 'Email Gateway', 'perms' => ['rbac.view']],
    ['file' => 'email-logs.php', 'label' => 'Email & OTP Logs', 'perms' => ['rbac.view']],
    ['file' => 'notifications-logs.php', 'label' => 'Notifications & IPs', 'perms' => ['view_notifications_logs']],
    ['file' => 'payments-transactions.php', 'label' => 'Payments & Transactions', 'perms' => ['rbac.view', 'analytics.view']],
    ['file' => 'gst-management.php', 'label' => 'GST Management', 'perms' => ['gst_management']],
    ['file' => 'gallery-achievers.php', 'label' => 'Gallery & Achievers', 'perms' => ['cms.view', 'questions.publish']],
    ['file' => 'landing-page-cms.php', 'label' => 'Landing Page CMS', 'perms' => ['cms.view']],
    ['file' => 'seo-manager.php', 'label' => 'SEO Manager', 'perms' => ['manage_seo']],
    ['file' => 'smo-manager.php', 'label' => 'SMO Manager', 'perms' => ['manage_smo']],
    ['file' => 'testimonials.php', 'label' => 'Testimonials', 'perms' => ['cms.view', 'questions.publish']],
    ['file' => 'mentors.php', 'label' => 'Mentor System', 'perms' => ['cms.view']],
    ['file' => 'my-profile-password.php', 'label' => 'My Profile & Password', 'perms' => ['dashboard.view']],
];
$hasAnyAdminPerm = static function (?array $user, array $perms): bool {
    foreach ($perms as $p) {
        if (hasAdminPerm($user, $p)) {
            return true;
        }
    }
    return false;
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="../assets/css/theme.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    html, body { max-width: 100%; overflow-x: clip; }
    .admin-shell { display: flex; flex-direction: column; min-height: 100vh; width: 100%; max-width: 100vw; overflow-x: clip; }
    .admin-sidebar { width: 100%; flex-shrink: 0; }
    .admin-main { flex: 1 1 0%; min-width: 0; max-width: 100%; }
    #tabContent { width: 100%; min-width: 0; }
    @media (min-width: 768px) {
      .admin-shell { flex-direction: row; align-items: stretch; }
      .admin-sidebar { width: 256px; min-width: 256px; max-width: 256px; position: sticky; top: 0; height: 100vh; max-height: 100vh; }
    }
  </style>
  <script>
    window.PYQLAB_BASE_PREFIX = '../';
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', parchment: '#F0FDF4', saffron: '#F97316' } } } }
  </script>
</head>
<body class="bg-lab-grid text-navy font-sans antialiased">

<div class="relative z-10 admin-shell">
  <!-- Unified Deep Forest Green Sidebar -->
  <aside class="admin-sidebar bg-navy text-white flex flex-col shrink-0 shadow-xl">
    <div class="px-4 py-3.5 border-b border-emerald-900 flex items-center justify-between gap-2">
      <div class="flex items-center gap-2 min-w-0">
        <img src="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>" alt="PYQ Lab Logo" class="w-8 h-8 rounded-lg bg-white p-0.5 object-contain shrink-0">
        <div class="min-w-0">
          <div class="font-extrabold text-white text-sm leading-tight whitespace-nowrap">PYQLAB Admin</div>
          <div class="text-[11px] text-amber-300 font-bold truncate" id="adminRoleBadge">
            <?= htmlspecialchars($sessionUser['role_name'] ?? 'Super Admin', ENT_QUOTES, 'UTF-8') ?>
          </div>
        </div>
      </div>
      <a href="<?= BASE_URL ?>/index.php" class="text-[11px] px-2 py-1 rounded bg-emerald-900 hover:bg-emerald-800 text-white font-semibold shrink-0">Home</a>
    </div>

    <nav class="p-3 space-y-1 flex-1 overflow-y-auto sidebar-scroll text-sm" id="adminNav">
      <?php foreach ($navItems as $item):
        if (!$hasAnyAdminPerm($sessionUser, $item['perms'])) {
            continue;
        }
        $isActive = ($currentPage === $item['file'])
            || ($item['file'] === 'pyqlab-pass-plans.php' && $currentPage === 'create-pass-plan.php')
            || ($item['file'] === 'rbac-staff.php' && $currentPage === 'staff-profile.php');
        $cls = $isActive ? 'bg-saffron font-bold text-white' : 'hover:bg-emerald-900/70 text-white/90';
      ?>
        <a href="<?= htmlspecialchars($item['file'], ENT_QUOTES, 'UTF-8') ?>"
           class="nav-link block w-full text-left px-3.5 py-2.5 rounded-lg transition <?= $cls ?>">
          <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="p-4 border-t border-emerald-900 text-xs">
      <div class="font-bold text-white truncate" id="adminUserName">
        <?= htmlspecialchars($sessionUser['full_name'] ?? 'Staff User', ENT_QUOTES, 'UTF-8') ?>
      </div>
      <button onclick="adminLogout()" class="mt-2 w-full py-1.5 rounded bg-emerald-900 hover:bg-red-600 text-white font-semibold transition">Sign Out</button>
    </div>
  </aside>

  <!-- Main Content -->
  <main class="admin-main p-5 sm:p-8 overflow-y-auto overflow-x-hidden bg-[#EEF2F6]/70">
    <div class="w-full min-w-0 max-w-7xl mx-auto mb-4 flex items-center justify-end gap-3">
      <?php
        $notifBarTheme = 'light';
        include __DIR__ . '/../../includes/notification_bar.php';
      ?>
    </div>
    <div id="tabContent" class="w-full min-w-0 max-w-7xl mx-auto">
