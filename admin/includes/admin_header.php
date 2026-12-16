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
    ['file' => 'dashboard.php', 'label' => 'Dashboard', 'perm' => 'dashboard.view'],
    ['file' => 'exam-studio.php', 'label' => 'Exam & Content Studio', 'perm' => 'questions.view'],
    ['file' => 'question-disputes.php', 'label' => 'Question Disputes', 'perm' => 'reports.view'],
    ['file' => 'result-analytics.php', 'label' => 'Result Analytics', 'perm' => 'analytics.view'],
    ['file' => 'users-students.php', 'label' => 'Users & Students', 'perm' => 'rbac.view'],
    ['file' => 'rbac-staff.php', 'label' => 'RBAC & Staff', 'perm' => 'rbac.view'],
    ['file' => 'pyqlab-pass-plans.php', 'label' => 'PYQLAB Pass Plans', 'perm' => 'rbac.view'],
    ['file' => 'coupons.php', 'label' => 'Coupon Manager', 'perm' => 'rbac.view'],
    ['file' => 'payment-settings.php', 'label' => 'Payment Settings', 'perm' => 'rbac.view'],
    ['file' => 'payments-transactions.php', 'label' => 'Payments & Transactions', 'perm' => 'rbac.view'],
    ['file' => 'gallery-achievers.php', 'label' => 'Gallery & Achievers', 'perm' => 'cms.view'],
    ['file' => 'landing-page-cms.php', 'label' => 'Landing Page CMS', 'perm' => 'cms.view'],
    ['file' => 'mentors.php', 'label' => 'Mentor System', 'perm' => 'cms.view'],
    ['file' => 'my-profile-password.php', 'label' => 'My Profile & Password', 'perm' => 'dashboard.view'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="icon" type="image/png" href="../assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="../assets/css/theme.css">
  <script>
    window.PYQLAB_BASE_PREFIX = '../';
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', parchment: '#F0FDF4', saffron: '#F97316' } } } }
  </script>
</head>
<body class="bg-lab-grid text-navy font-sans antialiased">
<div class="page-watermark" aria-hidden="true"><img src="../assets/images/pyqlab-logo.png" alt=""></div>

<div class="relative z-10 min-h-screen flex flex-col lg:flex-row">
  <!-- Unified Deep Forest Green Sidebar -->
  <aside class="w-full lg:w-64 bg-navy text-white flex flex-col shrink-0 shadow-xl">
    <div class="p-5 border-b border-emerald-900 flex items-center justify-between gap-2">
      <div class="flex items-center gap-2.5 min-w-0">
        <img src="../assets/images/favicon.png" alt="PYQLAB" class="w-8 h-8 rounded-lg bg-white p-0.5 object-contain shrink-0">
        <div class="min-w-0">
          <div class="font-extrabold text-white text-base truncate">PYQLAB Admin</div>
          <div class="text-[11px] text-amber-300 font-bold truncate" id="adminRoleBadge">
            <?= htmlspecialchars($sessionUser['role_name'] ?? 'Super Admin', ENT_QUOTES, 'UTF-8') ?>
          </div>
        </div>
      </div>
      <a href="<?= BASE_URL ?>/index.php" class="text-xs px-2.5 py-1 rounded bg-emerald-900 hover:bg-emerald-800 text-white font-semibold shrink-0">Home</a>
    </div>

    <nav class="p-3 space-y-1 flex-1 text-sm" id="adminNav">
      <?php foreach ($navItems as $item):
        $isActive = ($currentPage === $item['file']) || ($item['file'] === 'pyqlab-pass-plans.php' && $currentPage === 'create-pass-plan.php');
        $cls = $isActive ? 'bg-saffron font-bold text-white' : 'hover:bg-emerald-900/70 text-white/90';
        $hidden = !hasAdminPerm($sessionUser, $item['perm']) ? 'hidden' : '';
      ?>
        <a href="<?= htmlspecialchars($item['file'], ENT_QUOTES, 'UTF-8') ?>"
           data-perm="<?= htmlspecialchars($item['perm'], ENT_QUOTES, 'UTF-8') ?>"
           class="nav-link block w-full text-left px-3.5 py-2.5 rounded-lg transition <?= $cls ?> <?= $hidden ?>">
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
  <main class="flex-1 p-5 sm:p-8 overflow-y-auto">
    <div id="tabContent" class="max-w-7xl mx-auto">
