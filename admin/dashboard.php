<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = require_permission('dashboard.view');

$pageTitle = 'Executive Dashboard — PYQLAB Admin';
$activeNav = 'dashboard.php';
require_once __DIR__ . '/includes/admin_header.php';

$roleName = (string) ($adminUser['role_name'] ?? 'Staff');
$canContent = has_permission('questions.view') || has_permission('taxonomy.view') || has_permission('tests.view');
$canDisputes = has_permission('reports.view');
$canAnalytics = has_permission('analytics.view');
$canFinance = has_permission('rbac.view') || has_permission('analytics.view') || (($adminUser['role_slug'] ?? '') === 'super_admin');
$canAudit = has_permission('audit.view') || has_permission('rbac.view');
$canCms = has_permission('cms.view') || has_permission('questions.publish');
?>

<style>
  .bento-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 1.25rem;
    box-shadow: 0 4px 20px -4px rgba(15, 23, 42, 0.05);
    transition: background-color 0.2s ease, border-color 0.2s ease, transform 0.15s ease;
  }
  .bento-card:hover {
    box-shadow: 0 10px 28px -6px rgba(10, 61, 46, 0.09);
  }
  .exec-dark .bento-card {
    background: #0f172a;
    border-color: #1e293b;
    color: #f1f5f9;
    box-shadow: 0 8px 24px -6px rgba(0, 0, 0, 0.45);
  }
  .exec-dark .exec-muted { color: #94a3b8 !important; }
  .exec-dark .exec-title { color: #f8fafc !important; }
  .exec-dark .exec-sub { background: #1e293b !important; border-color: #334155 !important; color: #e2e8f0 !important; }
  .exec-dark .exec-table-head { background: #1e293b !important; color: #94a3b8 !important; border-color: #334155 !important; }
  .exec-dark .exec-row:hover { background: rgba(30, 41, 59, 0.7) !important; }
  .exec-dark .exec-border { border-color: #1e293b !important; }
</style>

<div id="execDashRoot" class="space-y-6">
  <?php if ($canFinance): ?>
    <!-- Executive Header & Global Filter Bar -->
    <div class="bento-card p-5 space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-emerald-50 text-[#0A3D2E] text-[10px] font-extrabold uppercase tracking-wider mb-1">
            Executive Command Center &bull; <?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?>
          </div>
          <h1 class="exec-title text-2xl sm:text-3xl font-black text-[#0A3D2E] tracking-tight">
            Financial, User &amp; Staff Sales Analytics
          </h1>
          <p class="exec-muted text-xs text-slate-500 mt-0.5">
            Real-time revenue intelligence, GST collections, student conversions, and staff attribution.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
          <button type="button" id="themeToggleBtn" onclick="toggleExecTheme()"
                  class="exec-sub px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 font-bold text-slate-700 hover:bg-slate-100">
            🌙 Dark Mode
          </button>
          <a id="exportReportBtn" href="../api/admin-dashboard-reports.php?action=export_csv&range=30d"
             class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold shadow-xs">
            ⬇ Export Report (CSV)
          </a>
          <a href="payments-transactions.php" class="px-4 py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shadow-xs">
            Verify UPI Orders &rarr;
          </a>
        </div>
      </div>

      <!-- Quick Date-Range Pills + Custom Range -->
      <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100 exec-border text-xs">
        <div class="flex flex-wrap items-center gap-1.5" id="dateRangePills">
          <button type="button" data-range="today" onclick="setDashRange('today')" class="dr-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700">Today</button>
          <button type="button" data-range="7d" onclick="setDashRange('7d')" class="dr-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700">Last 7 Days</button>
          <button type="button" data-range="30d" onclick="setDashRange('30d')" class="dr-pill px-3 py-1.5 rounded-xl font-bold bg-[#0A3D2E] text-white">Last 30 Days</button>
          <button type="button" data-range="month" onclick="setDashRange('month')" class="dr-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700">This Month</button>
          <button type="button" data-range="year" onclick="setDashRange('year')" class="dr-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700">This Year</button>
          <button type="button" data-range="custom" onclick="setDashRange('custom')" class="dr-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700">Custom Range</button>
        </div>

        <div id="customRangeInputs" class="hidden flex flex-wrap items-center gap-2">
          <input type="date" id="drFrom" class="exec-sub rounded-xl border border-slate-200 px-2.5 py-1.5 font-bold text-slate-700">
          <span class="exec-muted text-slate-400">to</span>
          <input type="date" id="drTo" class="exec-sub rounded-xl border border-slate-200 px-2.5 py-1.5 font-bold text-slate-700">
          <button type="button" onclick="loadExecDashboard()" class="px-3.5 py-1.5 rounded-xl bg-[#0A3D2E] text-white font-extrabold">Apply</button>
        </div>

        <div id="activePeriodBadge" class="exec-muted text-[11px] font-bold text-slate-500">
          Period: Last 30 Days
        </div>
      </div>
    </div>

    <div id="execErrorBanner" class="hidden rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-700 flex items-center justify-between gap-3">
      <span id="execErrorText">Failed to load dashboard reports.</span>
      <button type="button" onclick="loadExecDashboard()" class="px-3 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-extrabold shrink-0">Retry</button>
    </div>

    <!-- Top 4 KPI Bento Row -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
      <!-- Hero Revenue Card -->
      <div class="rounded-2xl bg-gradient-to-br from-[#0A3D2E] via-[#064E3B] to-[#047857] text-white p-5 shadow-lg relative overflow-hidden">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-200">Total Revenue (₹)</div>
            <div id="kpiRev" class="text-3xl font-black mt-1 tracking-tight">₹0</div>
          </div>
          <span id="kpiRevGrowth" class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-white/15 text-emerald-100">0%</span>
        </div>
        <div class="mt-3 h-12">
          <canvas id="sparkRevCanvas"></canvas>
        </div>
      </div>

      <!-- Total Sales / Orders -->
      <div class="bento-card p-5 flex flex-col justify-between">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="exec-muted text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Total Sales / Orders</div>
            <div id="kpiOrders" class="exec-title text-3xl font-black text-[#0A3D2E] mt-1">0</div>
          </div>
          <span id="kpiOrdersGrowth" class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-emerald-50 text-emerald-700">0%</span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 exec-border flex items-center justify-between text-xs">
          <span class="exec-muted text-slate-500 font-semibold">Average Order Value</span>
          <span id="kpiAov" class="exec-title font-black text-slate-900">₹0</span>
        </div>
      </div>

      <!-- Total Users / Students -->
      <div class="bento-card p-5 flex flex-col justify-between">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="exec-muted text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Total Students</div>
            <div id="kpiStudents" class="exec-title text-3xl font-black text-[#0A3D2E] mt-1">0</div>
          </div>
          <span id="kpiStudentsGrowth" class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-emerald-50 text-emerald-700">0%</span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 exec-border flex items-center justify-between text-xs">
          <span class="exec-muted text-slate-500 font-semibold">New Signups in Period</span>
          <span id="kpiNewStudents" class="font-black text-[#0284C7]">+0</span>
        </div>
      </div>

      <!-- Staff-Driven Sales & Commissions -->
      <div class="bento-card p-5 flex flex-col justify-between">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="exec-muted text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Staff Sales &amp; Commissions</div>
            <div id="kpiStaffRev" class="exec-title text-3xl font-black text-[#F97316] mt-1">₹0</div>
          </div>
          <span id="kpiStaffShare" class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-orange-50 text-[#F97316]">0% share</span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 exec-border flex items-center justify-between text-xs">
          <span class="exec-muted text-slate-500 font-semibold">Comm. Payable / Paid</span>
          <span id="kpiCommSummary" class="exec-title font-black text-slate-800">₹0 / ₹0</span>
        </div>
      </div>
    </div>

    <!-- Financial & Sales Analytics Bento Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
      <!-- Area/Line Chart: Revenue & Orders Trend -->
      <div class="bento-card p-5 lg:col-span-6 space-y-3">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">Revenue &amp; Sales Trend</h2>
            <p class="exec-muted text-[11px] text-slate-500">Revenue (₹) vs. completed orders over selected period</p>
          </div>
        </div>
        <div class="h-64 relative">
          <canvas id="trendChartCanvas"></canvas>
        </div>
      </div>

      <!-- Donut Chart: Revenue by Exam / Test Series -->
      <div class="bento-card p-5 lg:col-span-3 space-y-3">
        <div>
          <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">Revenue by Exam</h2>
          <p class="exec-muted text-[11px] text-slate-500">Share across courses &amp; test series</p>
        </div>
        <div class="h-44 relative flex items-center justify-center">
          <canvas id="examDonutCanvas"></canvas>
        </div>
        <div id="examLegendList" class="space-y-1.5 text-[11px] max-h-28 overflow-y-auto"></div>
      </div>

      <!-- Financial Health Breakdown -->
      <div class="bento-card p-5 lg:col-span-3 flex flex-col justify-between space-y-4">
        <div>
          <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">Financial Health</h2>
          <p class="exec-muted text-[11px] text-slate-500">Settlement &amp; verification breakdown</p>
        </div>
        <div class="space-y-2.5 text-xs">
          <div class="exec-sub p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/70 flex items-center justify-between">
            <div>
              <div class="font-bold text-emerald-900">Completed Payments</div>
              <div id="fhCompCount" class="text-[10px] text-emerald-700">0 orders</div>
            </div>
            <div id="fhCompAmt" class="font-black text-emerald-800 text-sm">₹0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-amber-50/70 border border-amber-200/70 flex items-center justify-between">
            <div>
              <div class="font-bold text-amber-900">Pending Verification</div>
              <div id="fhPendCount" class="text-[10px] text-amber-700">0 orders</div>
            </div>
            <div id="fhPendAmt" class="font-black text-amber-800 text-sm">₹0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-rose-50/70 border border-rose-200/70 flex items-center justify-between">
            <div>
              <div class="font-bold text-rose-900">Failed / Rejected / Refunded</div>
              <div id="fhFailCount" class="text-[10px] text-rose-700">0 orders</div>
            </div>
            <div id="fhFailAmt" class="font-black text-rose-700 text-sm">₹0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-indigo-50/70 border border-indigo-200/70 flex items-center justify-between">
            <div>
              <div class="font-bold text-indigo-900">Staff Commissions Payable</div>
              <div class="text-[10px] text-indigo-700">Selected month liability</div>
            </div>
            <div id="fhCommPayable" class="font-black text-indigo-800 text-sm">₹0</div>
          </div>
        </div>
        <div class="pt-3 border-t border-slate-100 exec-border flex items-center justify-between text-xs">
          <span class="exec-muted font-bold text-slate-500">Net Realized Revenue</span>
          <span id="fhNetRev" class="text-lg font-black text-[#0A3D2E]">₹0</span>
        </div>
      </div>
    </div>

    <!-- User Analytics Bento Row -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
      <!-- User Growth & Conversion -->
      <div class="bento-card p-5 lg:col-span-5 space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">User Growth &amp; Conversion</h2>
            <p class="exec-muted text-[11px] text-slate-500">Free-to-Paid student conversion funnel</p>
          </div>
          <span id="uaConvBadge" class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-black">0% Conv.</span>
        </div>
        <div class="grid grid-cols-3 gap-3 text-center text-xs">
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">New Signups</div>
            <div id="uaNewReg" class="exec-title text-xl font-black text-[#0A3D2E] mt-1">0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Period Buyers</div>
            <div id="uaPeriodBuyers" class="exec-title text-xl font-black text-[#0284C7] mt-1">0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Lifetime Paid</div>
            <div id="uaTotalPaid" class="exec-title text-xl font-black text-emerald-700 mt-1">0</div>
          </div>
        </div>
      </div>

      <!-- User Activity Snapshot -->
      <div class="bento-card p-5 lg:col-span-7 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">User Activity Snapshot</h2>
            <p class="exec-muted text-[11px] text-slate-500">Test engagement &amp; top subscribed courses</p>
          </div>
          <div class="flex items-center gap-4 text-xs">
            <div><span class="exec-muted text-slate-500">Active Students:</span> <strong id="uaActiveStu" class="exec-title text-[#0A3D2E]">0</strong></div>
            <div><span class="exec-muted text-slate-500">Tests Attempted:</span> <strong id="uaAttempts" class="text-[#F97316]">0</strong></div>
          </div>
        </div>
        <div id="uaTopExams" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs"></div>
      </div>
    </div>

    <!-- Aggregated Reports Row (No Raw Data Tables on Initial Load) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
      <!-- Staff Sales Report Card -->
      <div class="bento-card p-5 lg:col-span-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">Staff Sales &amp; Targets Report</h2>
            <p class="exec-muted text-[11px] text-slate-500">Aggregated monthly staff attribution, targets &amp; commissions</p>
          </div>
          <div class="flex items-center gap-2">
            <input id="staffMonthSel" type="month" value="<?= date('Y-m') ?>" onchange="loadExecDashboard()"
                   class="exec-sub rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-bold text-slate-700">
            <button type="button" onclick="openStaffReportModal()"
                    class="px-3.5 py-1.5 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white text-xs font-extrabold transition">
              View Staff Report &rarr;
            </button>
          </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Staff Sales</div>
            <div id="srSalesCount" class="exec-title text-xl font-black text-[#0A3D2E] mt-1">0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Staff Revenue</div>
            <div id="srStaffRev" class="exec-title text-xl font-black text-emerald-700 mt-1">₹0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Comm. Earned / Pend.</div>
            <div id="srComm" class="exec-title text-sm font-black text-[#F97316] mt-1.5">₹0 / ₹0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Target Achv.</div>
            <div id="srTargetPct" class="exec-title text-xl font-black text-[#0284C7] mt-1">0%</div>
          </div>
        </div>

        <div class="exec-sub rounded-xl bg-emerald-50/60 border border-emerald-200/70 px-3.5 py-2.5 flex items-center justify-between text-xs">
          <span class="font-bold text-emerald-900">🏆 Top Performer (Selected Month)</span>
          <span id="srTopPerformer" class="font-black text-[#0A3D2E]">—</span>
        </div>

        <div class="h-56 relative">
          <canvas id="staffBarCanvas"></canvas>
        </div>
      </div>

      <!-- Sales & Transactions Report Card -->
      <div class="bento-card p-5 lg:col-span-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="exec-title text-base font-extrabold text-[#0A3D2E]">Sales &amp; Transactions Report</h2>
            <p class="exec-muted text-[11px] text-slate-500">Order status summary, channel split &amp; payment modes</p>
          </div>
          <a href="payments-transactions.php"
             class="px-3.5 py-1.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold transition">
            Open Full Ledger &rarr;
          </a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Paid Orders</div>
            <div id="txPaidOrders" class="exec-title text-xl font-black text-emerald-700 mt-1">0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Failed / Rejected</div>
            <div id="txFailedOrders" class="exec-title text-xl font-black text-rose-600 mt-1">0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Direct Revenue</div>
            <div id="txDirectRev" class="exec-title text-lg font-black text-[#0A3D2E] mt-1">₹0</div>
          </div>
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200">
            <div class="exec-muted text-[10px] font-bold uppercase text-slate-400">Staff-Attributed</div>
            <div id="txStaffRev" class="exec-title text-lg font-black text-[#0284C7] mt-1">₹0</div>
          </div>
        </div>

        <div class="space-y-2">
          <div class="text-[11px] font-extrabold uppercase tracking-wider exec-muted text-slate-400">Payment Mode Breakdown</div>
          <div class="h-56 relative">
            <canvas id="payModeCanvas"></canvas>
          </div>
        </div>
      </div>
    </div>

    <!-- On-Demand Detailed Staff Report Modal -->
    <div id="staffReportModal" class="hidden fixed inset-0 z-50 bg-slate-900/65 backdrop-blur-xs flex items-center justify-center p-4">
      <div class="bento-card max-w-5xl w-full overflow-hidden shadow-2xl">
        <div class="px-5 py-4 bg-[#0A3D2E] text-white flex flex-wrap items-center justify-between gap-3">
          <div>
            <div class="text-[10px] uppercase tracking-wider text-emerald-200 font-bold">On-Demand Report</div>
            <h3 class="text-base font-extrabold">Detailed Staff Sales, Targets &amp; Commission Payouts</h3>
          </div>
          <button type="button" onclick="closeStaffReportModal()" class="text-2xl font-bold text-white/80 hover:text-white">&times;</button>
        </div>
        <div class="p-5 space-y-4 max-h-[78vh] overflow-y-auto">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="exec-muted text-slate-500 font-semibold">Showing unique staff accounts for selected month</div>
            <div class="flex flex-wrap items-center gap-2">
              <input id="staffSearch" type="text" placeholder="Search staff..." oninput="renderStaffTable()"
                     class="exec-sub rounded-xl border border-slate-200 px-3 py-1.5 font-semibold outline-none focus:border-[#0A3D2E]">
              <select id="staffSort" onchange="renderStaffTable()" class="exec-sub rounded-xl border border-slate-200 px-2.5 py-1.5 font-bold">
                <option value="revenue">Sort: Revenue</option>
                <option value="sales">Sort: Sales Count</option>
                <option value="name">Sort: Name</option>
              </select>
            </div>
          </div>
          <div class="overflow-x-auto rounded-xl border border-slate-200 exec-border">
            <table class="w-full text-left text-xs">
              <thead class="exec-table-head bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                <tr>
                  <th class="px-3 py-2.5">Staff Member</th>
                  <th class="px-3 py-2.5 text-right">Sales</th>
                  <th class="px-3 py-2.5 text-right">Actual (₹)</th>
                  <th class="px-3 py-2.5 min-w-[140px]">Target &amp; Progress</th>
                  <th class="px-3 py-2.5 text-right">Comm. (%) / Earned</th>
                  <th class="px-3 py-2.5">Payout</th>
                  <th class="px-3 py-2.5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody id="staffTbody" class="divide-y divide-slate-100 exec-border"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Set Monthly Target Modal -->
    <div id="targetModal" class="hidden fixed inset-0 z-50 bg-slate-900/65 backdrop-blur-xs flex items-center justify-center p-4">
      <div class="bento-card max-w-md w-full overflow-hidden shadow-2xl">
        <div class="px-5 py-4 bg-[#0A3D2E] text-white flex items-center justify-between">
          <h3 id="targetModalTitle" class="text-sm font-extrabold">Set Monthly Target &amp; Commission</h3>
          <button type="button" onclick="document.getElementById('targetModal').classList.add('hidden')" class="text-xl font-bold">&times;</button>
        </div>
        <form id="targetForm" class="p-5 space-y-3 text-xs">
          <input type="hidden" id="tgtStaffId">
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Month</label>
            <input type="month" id="tgtMonth" required class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Monthly Revenue Target (₹)</label>
            <input type="number" step="0.01" min="0" id="tgtAmount" required class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Commission Rate (% per Completed Sale)</label>
            <input type="number" step="0.01" min="0" max="100" id="tgtCommRate" required class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold">Save Target &amp; Rate</button>
        </form>
      </div>
    </div>

    <!-- Record Commission Payout Modal -->
    <div id="payoutModal" class="hidden fixed inset-0 z-50 bg-slate-900/65 backdrop-blur-xs flex items-center justify-center p-4">
      <div class="bento-card max-w-md w-full overflow-hidden shadow-2xl">
        <div class="px-5 py-4 bg-[#0A3D2E] text-white flex items-center justify-between">
          <h3 id="payoutModalTitle" class="text-sm font-extrabold">Record Commission Payout</h3>
          <button type="button" onclick="document.getElementById('payoutModal').classList.add('hidden')" class="text-xl font-bold">&times;</button>
        </div>
        <form id="payoutForm" class="p-5 space-y-3 text-xs">
          <input type="hidden" id="payStaffId">
          <input type="hidden" id="payMonth">
          <div class="exec-sub rounded-xl bg-slate-50 border border-slate-200 p-3 flex justify-between">
            <span class="font-semibold">Commission Earned:</span>
            <strong id="payCommEarnedLbl" class="text-emerald-700">₹0</strong>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Payout Amount (₹)</label>
              <input type="number" step="0.01" min="0" id="payAmount" required class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status</label>
              <select id="payStatus" class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
                <option value="paid">Paid</option>
                <option value="partial">Partial</option>
                <option value="pending">Pending</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Payment Reference / UTR</label>
            <input type="text" id="payRef" placeholder="e.g. NEFT/IMPS/UPI Ref" class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-mono font-semibold">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Notes (Optional)</label>
            <textarea id="payNotes" rows="2" class="exec-sub w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold"></textarea>
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold">Save Payout Record</button>
        </form>
      </div>
    </div>

    <!-- Staff Sales Drill-Down Modal -->
    <div id="staffModal" class="hidden fixed inset-0 z-50 bg-slate-900/65 backdrop-blur-xs flex items-center justify-center p-4">
      <div class="bento-card max-w-2xl w-full overflow-hidden shadow-2xl">
        <div class="px-5 py-4 bg-[#0A3D2E] text-white flex items-center justify-between">
          <div>
            <div class="text-[10px] uppercase tracking-wider text-emerald-200 font-bold">Staff Sales Breakdown</div>
            <h3 id="staffModalTitle" class="text-base font-extrabold">Staff Orders</h3>
          </div>
          <button type="button" onclick="closeStaffModal()" class="text-xl font-bold text-white/80 hover:text-white">&times;</button>
        </div>
        <div id="staffModalBody" class="p-5 max-h-[65vh] overflow-y-auto text-xs space-y-2"></div>
      </div>
    </div>

  <?php else: ?>
    <!-- Non-Financial Staff Workspace (SME / Content Reviewer) -->
    <div id="pageRoot">
      <div class="py-12 text-center text-xs font-semibold text-slate-400">Loading role workspace...</div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>

<script>
const CAN_FINANCE = <?= json_encode($canFinance) ?>;
const ROLE_CAPS = {
  roleName: <?= json_encode($roleName, JSON_UNESCAPED_UNICODE) ?>,
  staffId: <?= (int) $adminUser['id'] ?>,
  canContent: <?= json_encode($canContent) ?>,
  canDisputes: <?= json_encode($canDisputes) ?>,
  canCms: <?= json_encode($canCms) ?>,
};

if (!CAN_FINANCE) {
  (async function loadContentWorkspace() {
    try {
      const res = await adminFetch('dashboard');
      const m = res.metrics || {};
      const quickActions = [];
      if (ROLE_CAPS.canContent) quickActions.push(`<a href="exam-studio.php" class="px-3.5 py-2 rounded-lg bg-navy text-white font-bold">+ Exam &amp; Content Studio</a>`);
      if (ROLE_CAPS.canDisputes) quickActions.push(`<a href="question-disputes.php" class="px-3.5 py-2 rounded-lg bg-white border border-slate-300 text-navy font-bold">Review Disputes (${m.open_disputes ?? 0})</a>`);
      if (ROLE_CAPS.canCms) quickActions.push(`<a href="testimonials.php" class="px-3.5 py-2 rounded-lg bg-white border border-slate-300 text-navy font-bold">Testimonials</a>`);
      quickActions.push(`<a href="staff-profile.php?id=${ROLE_CAPS.staffId}" class="px-3.5 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-navy font-bold">My Workspace &amp; Permissions</a>`);
      document.getElementById('pageRoot').innerHTML = `
        <div class="space-y-6">
          <div class="flex flex-wrap justify-between items-center gap-3">
            <div>
              <h1 class="text-2xl font-extrabold text-navy">${escapeHtml(ROLE_CAPS.roleName)} Workspace</h1>
              <p class="text-xs text-slate-500">Focused content &amp; review tools for your role.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">${quickActions.join('')}</div>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
              <div class="text-[11px] font-bold text-slate-500 uppercase">Total PYQs</div>
              <div class="text-3xl font-black text-navy mt-1">${m.total_pyqs ?? 0}</div>
            </div>
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
              <div class="text-[11px] font-bold text-slate-500 uppercase">Published Tests</div>
              <div class="text-3xl font-black text-navy mt-1">${m.published_tests ?? 0}</div>
            </div>
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
              <div class="text-[11px] font-bold text-slate-500 uppercase">Open Disputes</div>
              <div class="text-3xl font-black text-saffron mt-1">${m.open_disputes ?? 0}</div>
            </div>
          </div>
        </div>`;
    } catch (err) {
      document.getElementById('pageRoot').innerHTML = `<div class="p-6 rounded-xl bg-rose-50 text-rose-700 text-xs font-bold">${escapeHtml(err.message)}</div>`;
    }
  })();
} else {
  let execRange = '30d';
  let staffRowsCache = [];
  let charts = { spark: null, trend: null, donut: null, staff: null, payModes: null };

  function fmtInr(v) {
    return '₹' + Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
  }

  function applyGrowthBadge(elId, pct, suffix = '') {
    const el = document.getElementById(elId);
    if (!el) return;
    const n = Number(pct || 0);
    const up = n >= 0;
    el.textContent = `${up ? '▲ +' : '▼ '}${n.toFixed(1)}%${suffix}`;
    if (elId === 'kpiRevGrowth') {
      el.className = `px-2.5 py-1 rounded-full text-[11px] font-extrabold ${up ? 'bg-emerald-400/20 text-emerald-100' : 'bg-rose-500/30 text-rose-100'}`;
    } else {
      el.className = `px-2.5 py-1 rounded-full text-[11px] font-extrabold ${up ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`;
    }
  }

  function toggleExecTheme() {
    const root = document.getElementById('execDashRoot');
    const isDark = root.classList.toggle('exec-dark');
    localStorage.setItem('pyqlab_exec_dark', isDark ? '1' : '0');
    document.getElementById('themeToggleBtn').textContent = isDark ? '☀️ Light Mode' : '🌙 Dark Mode';
    loadExecDashboard();
  }

  function setDashRange(r) {
    execRange = r;
    document.querySelectorAll('.dr-pill').forEach(btn => {
      const active = btn.dataset.range === r;
      btn.className = `dr-pill px-3 py-1.5 rounded-xl font-bold ${active ? 'bg-[#0A3D2E] text-white' : 'bg-slate-100 text-slate-700'}`;
    });
    document.getElementById('customRangeInputs').classList.toggle('hidden', r !== 'custom');
    if (r !== 'custom') loadExecDashboard();
  }

  function getExecHeaders(includeJson = false) {
    const h = { 'Accept': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
    if (includeJson) h['Content-Type'] = 'application/json';
    const token = typeof Auth !== 'undefined' && Auth.getToken ? Auth.getToken() : '';
    if (token) h['Authorization'] = `Bearer ${token}`;
    return h;
  }

  async function loadExecDashboard() {
    const from = document.getElementById('drFrom')?.value || '';
    const to = document.getElementById('drTo')?.value || '';
    const staffMonth = document.getElementById('staffMonthSel')?.value || '<?= date('Y-m') ?>';
    const qs = new URLSearchParams({ range: execRange, from, to, staff_month: staffMonth }).toString();
    document.getElementById('exportReportBtn').href = `../api/admin-dashboard-reports.php?action=export_csv&${qs}`;
    const errBanner = document.getElementById('execErrorBanner');
    if (errBanner) errBanner.classList.add('hidden');

    try {
      const res = await fetch(`../api/admin-dashboard-reports.php?${qs}`, {
        credentials: 'same-origin',
        headers: getExecHeaders(false)
      });
      const rawText = await res.text();
      let d;
      try {
        d = JSON.parse(rawText);
      } catch (parseErr) {
        throw new Error(`Invalid JSON from dashboard API (HTTP ${res.status}): ${rawText.slice(0, 160)}`);
      }
      if (!res.ok || !d.success) throw new Error(d.error || `Failed to load reports (HTTP ${res.status})`);

      document.getElementById('activePeriodBadge').textContent = `Period: ${d.period?.label || execRange}`;

      // 1. KPIs
      const k = d.kpis || {};
      document.getElementById('kpiRev').textContent = fmtInr(k.total_revenue);
      applyGrowthBadge('kpiRevGrowth', k.revenue_growth_pct);
      document.getElementById('kpiOrders').textContent = String(k.total_orders ?? 0);
      applyGrowthBadge('kpiOrdersGrowth', k.orders_growth_pct);
      document.getElementById('kpiAov').textContent = fmtInr(k.aov);
      document.getElementById('kpiStudents').textContent = Number(k.total_students || 0).toLocaleString('en-IN');
      applyGrowthBadge('kpiStudentsGrowth', k.students_growth_pct);
      document.getElementById('kpiNewStudents').textContent = `+${k.new_students ?? 0}`;
      document.getElementById('kpiStaffRev').textContent = fmtInr(k.staff_revenue);
      document.getElementById('kpiStaffShare').textContent = `${Number(k.staff_share_pct || 0).toFixed(1)}% share`;
      document.getElementById('kpiCommSummary').textContent = `${fmtInr(k.commissions_payable)} / ${fmtInr(k.commissions_paid)}`;

      // 2. Financial Health
      const fh = d.financial_health || {};
      document.getElementById('fhCompCount').textContent = `${fh.completed_count ?? 0} orders`;
      document.getElementById('fhCompAmt').textContent = fmtInr(fh.completed_amount);
      document.getElementById('fhPendCount').textContent = `${fh.pending_count ?? 0} orders`;
      document.getElementById('fhPendAmt').textContent = fmtInr(fh.pending_amount);
      document.getElementById('fhFailCount').textContent = `${fh.failed_count ?? 0} orders`;
      document.getElementById('fhFailAmt').textContent = fmtInr(fh.failed_amount);
      document.getElementById('fhCommPayable').textContent = fmtInr(fh.commissions_payable);
      document.getElementById('fhNetRev').textContent = fmtInr(fh.net_revenue);

      // 3. User Analytics
      const ua = d.user_analytics || {};
      document.getElementById('uaConvBadge').textContent = `${Number(ua.conversion_rate_pct || 0).toFixed(1)}% Conv.`;
      document.getElementById('uaNewReg').textContent = String(ua.new_registrations ?? 0);
      document.getElementById('uaPeriodBuyers').textContent = String(ua.paid_conversions_period ?? 0);
      document.getElementById('uaTotalPaid').textContent = String(ua.total_paid_users ?? 0);
      document.getElementById('uaActiveStu').textContent = String(ua.active_students ?? 0);
      document.getElementById('uaAttempts').textContent = String(ua.attempts_count ?? 0);

      const topExamsEl = document.getElementById('uaTopExams');
      const tops = ua.top_exams || [];
      topExamsEl.innerHTML = tops.length
        ? tops.map(t => `
            <div class="exec-sub rounded-xl bg-slate-50 border border-slate-200 px-3 py-2 flex items-center justify-between gap-2">
              <span class="font-bold truncate" title="${escapeHtml(t.item_name)}">${escapeHtml(t.item_name)}</span>
              <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-extrabold text-[10px] shrink-0">${t.sub_count}</span>
            </div>`).join('')
        : '<div class="col-span-3 text-slate-400 text-center py-3">No active subscriptions yet.</div>';

      // 4. Staff Summary Card & Sales Summary Card
      const ss = d.staff_summary || {};
      document.getElementById('srSalesCount').textContent = String(ss.total_sales_count ?? 0);
      document.getElementById('srStaffRev').textContent = fmtInr(ss.total_staff_revenue);
      document.getElementById('srComm').textContent = `${fmtInr(ss.total_comm_earned)} / ${fmtInr(ss.total_comm_pending)}`;
      document.getElementById('srTargetPct').textContent = `${Number(ss.overall_target_pct || 0).toFixed(1)}%`;
      const tp = ss.top_performer || {};
      document.getElementById('srTopPerformer').textContent = tp.revenue > 0 ? `${tp.name} (${fmtInr(tp.revenue)})` : 'No staff sales yet';

      document.getElementById('txPaidOrders').textContent = String(k.total_orders ?? 0);
      document.getElementById('txFailedOrders').textContent = String(fh.failed_count ?? 0);
      document.getElementById('txDirectRev').textContent = fmtInr(k.direct_revenue);
      document.getElementById('txStaffRev').textContent = fmtInr(k.staff_revenue);

      // 5. Charts & On-Demand Staff Cache
      renderCharts(d);
      staffRowsCache = d.staff_sales || [];
      if (!document.getElementById('staffReportModal').classList.contains('hidden')) {
        renderStaffTable();
      }
    } catch (err) {
      console.error('Dashboard load error:', err);
      const errBanner = document.getElementById('execErrorBanner');
      const errText = document.getElementById('execErrorText');
      if (errBanner && errText) {
        errText.textContent = err.message || 'Failed to load dashboard reports.';
        errBanner.classList.remove('hidden');
      }
    }
  }

  function renderCharts(d) {
    if (typeof Chart === 'undefined') {
      console.error('Chart.js is not loaded.');
      return;
    }
    const isDark = document.getElementById('execDashRoot').classList.contains('exec-dark');
    const tickColor = isDark ? '#94a3b8' : '#64748b';
    const gridColor = isDark ? 'rgba(148,163,184,0.12)' : 'rgba(148,163,184,0.2)';

    const trend = d.trend || [];
    const labels = trend.length ? trend.map(r => r.bucket) : ['No Data'];
    const revs = trend.length ? trend.map(r => Number(r.rev || 0)) : [0];
    const cnts = trend.length ? trend.map(r => Number(r.cnt || 0)) : [0];

    // Mini Sparkline
    if (charts.spark) charts.spark.destroy();
    charts.spark = new Chart(document.getElementById('sparkRevCanvas'), {
      type: 'line',
      data: {
        labels,
        datasets: [{ data: revs, borderColor: '#6EE7B7', borderWidth: 2, pointRadius: 0, fill: true, backgroundColor: 'rgba(110,231,183,0.18)', tension: 0.35 }]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { enabled: false } }, scales: { x: { display: false }, y: { display: false } } }
    });

    // Revenue & Sales Trend
    if (charts.trend) charts.trend.destroy();
    const tCtx = document.getElementById('trendChartCanvas').getContext('2d');
    const grad = tCtx.createLinearGradient(0, 0, 0, 240);
    grad.addColorStop(0, 'rgba(10,61,46,0.32)');
    grad.addColorStop(1, 'rgba(10,61,46,0.01)');
    charts.trend = new Chart(tCtx, {
      type: 'line',
      data: {
        labels,
        datasets: [
          { label: 'Revenue (₹)', data: revs, borderColor: '#10B981', backgroundColor: grad, fill: true, tension: 0.35, yAxisID: 'y' },
          { label: 'Orders', data: cnts, borderColor: '#F97316', backgroundColor: 'rgba(249,115,22,0.15)', borderDash: [4, 4], tension: 0.35, yAxisID: 'y1' }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { labels: { color: tickColor, boxWidth: 12, font: { size: 11, weight: 'bold' } } } },
        scales: {
          x: { ticks: { color: tickColor, font: { size: 10 } }, grid: { display: false } },
          y: { ticks: { color: tickColor, font: { size: 10 } }, grid: { color: gridColor } },
          y1: { position: 'right', ticks: { color: '#F97316', font: { size: 10 } }, grid: { display: false } }
        }
      }
    });

    // Donut: Revenue by Exam
    const ex = d.exam_breakdown || [];
    const exLabels = ex.length ? ex.map(x => x.exam_label) : ['No Sales'];
    const exRevs = ex.length ? ex.map(x => Number(x.rev || 0)) : [1];
    const palette = ['#0A3D2E', '#F97316', '#0284C7', '#10B981', '#8B5CF6', '#EC4899', '#64748B'];
    if (charts.donut) charts.donut.destroy();
    charts.donut = new Chart(document.getElementById('examDonutCanvas'), {
      type: 'doughnut',
      data: { labels: exLabels, datasets: [{ data: ex.length ? exRevs : [0], backgroundColor: palette, borderWidth: 0 }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { display: false } } }
    });
    const totalExRev = exRevs.reduce((a, b) => a + b, 0) || 1;
    document.getElementById('examLegendList').innerHTML = ex.length
      ? ex.map((x, idx) => {
          const pct = ((Number(x.rev || 0) / totalExRev) * 100).toFixed(1);
          return `<div class="flex items-center justify-between gap-2">
            <span class="inline-flex items-center gap-1.5 truncate"><span class="w-2.5 h-2.5 rounded-full shrink-0" style="background:${palette[idx % palette.length]}"></span><span class="truncate">${escapeHtml(x.exam_label)}</span></span>
            <span class="font-bold shrink-0">${fmtInr(x.rev)} (${pct}%)</span>
          </div>`;
        }).join('')
      : '<div class="text-center text-slate-400">No exam revenue in period.</div>';

    // Staff Target vs Actual Grouped Bar Chart
    const topStaff = (d.staff_sales || []).slice(0, 6);
    if (charts.staff) charts.staff.destroy();
    charts.staff = new Chart(document.getElementById('staffBarCanvas'), {
      type: 'bar',
      data: {
        labels: topStaff.length ? topStaff.map(s => s.full_name) : ['No Staff'],
        datasets: [
          { label: 'Target (₹)', data: topStaff.length ? topStaff.map(s => Number(s.target_amount || 0)) : [0], backgroundColor: 'rgba(148,163,184,0.45)', borderRadius: 4 },
          { label: 'Actual (₹)', data: topStaff.length ? topStaff.map(s => Number(s.revenue || 0)) : [0], backgroundColor: '#0A3D2E', borderRadius: 4 }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { labels: { color: tickColor, boxWidth: 10, font: { size: 10, weight: 'bold' } } } },
        scales: {
          x: { ticks: { color: tickColor, font: { size: 10 } }, grid: { display: false } },
          y: { ticks: { color: tickColor, font: { size: 10 } }, grid: { color: gridColor } }
        }
      }
    });

    // Payment Mode Breakdown Bar Chart
    const pms = d.payment_modes || [];
    if (charts.payModes) charts.payModes.destroy();
    charts.payModes = new Chart(document.getElementById('payModeCanvas'), {
      type: 'bar',
      data: {
        labels: pms.length ? pms.map(p => p.mode) : ['No Paid Orders'],
        datasets: [{
          label: 'Revenue (₹)',
          data: pms.length ? pms.map(p => Number(p.rev || 0)) : [0],
          backgroundColor: ['#0A3D2E', '#0284C7', '#F97316', '#10B981'],
          borderRadius: 6
        }]
      },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: tickColor, font: { size: 10 } }, grid: { color: gridColor } },
          y: { ticks: { color: tickColor, font: { size: 10, weight: 'bold' } }, grid: { display: false } }
        }
      }
    });
  }

  function openStaffReportModal() {
    renderStaffTable();
    document.getElementById('staffReportModal').classList.remove('hidden');
  }

  function closeStaffReportModal() {
    document.getElementById('staffReportModal').classList.add('hidden');
  }

  function renderStaffTable() {
    const q = (document.getElementById('staffSearch')?.value || '').trim().toLowerCase();
    const sortBy = document.getElementById('staffSort')?.value || 'revenue';
    let rows = staffRowsCache.filter(s => !q || `${s.full_name} ${s.role_name}`.toLowerCase().includes(q));
    rows.sort((a, b) => {
      if (sortBy === 'sales') return Number(b.sales_count) - Number(a.sales_count);
      if (sortBy === 'name') return String(a.full_name).localeCompare(String(b.full_name));
      return Number(b.revenue) - Number(a.revenue);
    });

    const tbody = document.getElementById('staffTbody');
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="7" class="p-6 text-center text-slate-400">No staff members found.</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map(s => {
      const init = String(s.full_name || 'S').split(/\s+/).map(p => p[0]).slice(0, 2).join('').toUpperCase();
      const pct = Math.min(100, Number(s.target_progress_pct || 0));
      const barColor = pct >= 100 ? 'bg-emerald-600' : (pct >= 50 ? 'bg-amber-500' : 'bg-rose-500');
      const pSt = String(s.payout_status || 'pending');
      const pBadge = pSt === 'paid'
        ? '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">Paid</span>'
        : (pSt === 'partial'
          ? '<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold">Partial</span>'
          : '<span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-extrabold">Pending</span>');

      return `
        <tr class="exec-row hover:bg-slate-50">
          <td class="px-3 py-2.5">
            <div class="flex items-center gap-2">
              <span class="w-7 h-7 rounded-full bg-[#0A3D2E] text-white font-extrabold text-[10px] flex items-center justify-center shrink-0">${escapeHtml(init)}</span>
              <div>
                <div class="exec-title font-bold text-slate-900">${escapeHtml(s.full_name)}</div>
                <div class="exec-muted text-[10px] text-slate-500">${escapeHtml(s.role_name)}</div>
              </div>
            </div>
          </td>
          <td class="px-3 py-2.5 text-right font-bold">${s.sales_count}</td>
          <td class="px-3 py-2.5 text-right font-black text-emerald-700">${fmtInr(s.revenue)}</td>
          <td class="px-3 py-2.5">
            <div class="flex justify-between text-[10px] font-bold mb-1">
              <span>${fmtInr(s.target_amount)}</span>
              <span>${Number(s.target_progress_pct || 0).toFixed(0)}%</span>
            </div>
            <div class="w-full h-1.5 rounded-full bg-slate-200 overflow-hidden">
              <div class="h-full ${barColor}" style="width:${pct}%"></div>
            </div>
          </td>
          <td class="px-3 py-2.5 text-right whitespace-nowrap">
            <div class="font-black text-[#0A3D2E]">${fmtInr(s.commission_earned)}</div>
            <div class="text-[10px] text-slate-500">${Number(s.commission_rate || 0).toFixed(1)}% rate</div>
          </td>
          <td class="px-3 py-2.5 whitespace-nowrap">${pBadge}</td>
          <td class="px-3 py-2.5 text-right whitespace-nowrap">
            <div class="inline-flex gap-1">
              <button type="button" onclick="openTargetModal(${s.id})" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-[#0A3D2E] hover:text-white text-slate-700 font-bold text-[10px]">Set Target</button>
              <button type="button" onclick="openPayoutModal(${s.id})" class="px-2 py-1 rounded-lg bg-orange-50 hover:bg-[#F97316] hover:text-white text-[#F97316] font-bold text-[10px]">Mark Paid</button>
              <button type="button" onclick="openStaffSalesModal(${s.id}, '${escapeHtml(s.full_name)}')" class="px-2 py-1 rounded-lg bg-white border border-slate-200 text-slate-700 font-bold text-[10px]">View Sales</button>
            </div>
          </td>
        </tr>`;
    }).join('');
  }

  function openTargetModal(staffId) {
    const s = staffRowsCache.find(x => Number(x.id) === Number(staffId));
    if (!s) return;
    document.getElementById('targetModalTitle').textContent = `Set Target — ${s.full_name}`;
    document.getElementById('tgtStaffId').value = s.id;
    document.getElementById('tgtMonth').value = document.getElementById('staffMonthSel')?.value || '<?= date('Y-m') ?>';
    document.getElementById('tgtAmount').value = Number(s.target_amount || 0).toFixed(2);
    document.getElementById('tgtCommRate').value = Number(s.commission_rate || 0).toFixed(2);
    document.getElementById('targetModal').classList.remove('hidden');
  }

  function openPayoutModal(staffId) {
    const s = staffRowsCache.find(x => Number(x.id) === Number(staffId));
    if (!s) return;
    document.getElementById('payoutModalTitle').textContent = `Commission Payout — ${s.full_name}`;
    document.getElementById('payStaffId').value = s.id;
    document.getElementById('payMonth').value = document.getElementById('staffMonthSel')?.value || '<?= date('Y-m') ?>';
    document.getElementById('payCommEarnedLbl').textContent = fmtInr(s.commission_earned);
    document.getElementById('payAmount').value = Number(s.payout_amount > 0 ? s.payout_amount : s.commission_earned).toFixed(2);
    document.getElementById('payStatus').value = s.payout_status === 'pending' ? 'paid' : s.payout_status;
    document.getElementById('payRef').value = s.payment_reference || '';
    document.getElementById('payNotes').value = s.payout_notes || '';
    document.getElementById('payoutModal').classList.remove('hidden');
  }

  document.getElementById('targetForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await fetch('../api/admin-dashboard-reports.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({
        action: 'save_target',
        csrf_token: CSRF_TOKEN,
        staff_id: Number(document.getElementById('tgtStaffId').value),
        month_year: document.getElementById('tgtMonth').value,
        target_amount: Number(document.getElementById('tgtAmount').value || 0),
        commission_rate: Number(document.getElementById('tgtCommRate').value || 0),
      })
    });
    const d = await res.json();
    if (!res.ok || !d.success) return alert(d.error || 'Failed to save target');
    document.getElementById('targetModal').classList.add('hidden');
    loadExecDashboard();
  });

  document.getElementById('payoutForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await fetch('../api/admin-dashboard-reports.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({
        action: 'record_payout',
        csrf_token: CSRF_TOKEN,
        staff_id: Number(document.getElementById('payStaffId').value),
        month_year: document.getElementById('payMonth').value,
        payout_amount: Number(document.getElementById('payAmount').value || 0),
        status: document.getElementById('payStatus').value,
        payment_reference: document.getElementById('payRef').value.trim(),
        notes: document.getElementById('payNotes').value.trim(),
      })
    });
    const d = await res.json();
    if (!res.ok || !d.success) return alert(d.error || 'Failed to record payout');
    document.getElementById('payoutModal').classList.add('hidden');
    loadExecDashboard();
  });

  async function openStaffSalesModal(staffId, staffName) {
    document.getElementById('staffModalTitle').textContent = `${staffName} — Closed & Verified Sales`;
    document.getElementById('staffModalBody').innerHTML = '<div class="py-8 text-center text-slate-400">Loading sales...</div>';
    document.getElementById('staffModal').classList.remove('hidden');
    const qs = new URLSearchParams({
      action: 'staff_orders',
      staff_id: staffId,
      range: execRange,
      from: document.getElementById('drFrom')?.value || '',
      to: document.getElementById('drTo')?.value || ''
    }).toString();
    const res = await fetch(`../api/admin-dashboard-reports.php?${qs}`, {
      credentials: 'same-origin',
      headers: getExecHeaders(false)
    });
    const d = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
    if (!res.ok || !d.success) {
      document.getElementById('staffModalBody').innerHTML = `<div class="py-8 text-center text-rose-600 font-bold">${escapeHtml(d.error || 'Failed to load sales')}</div>`;
      return;
    }
    const list = d.orders || [];
    document.getElementById('staffModalBody').innerHTML = list.length
      ? list.map(o => `
          <div class="exec-sub p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
            <div>
              <div class="font-mono font-extrabold text-[#0A3D2E]">${escapeHtml(o.order_no)}</div>
              <div class="font-bold">${escapeHtml(o.student_name || 'Student')} &bull; ${escapeHtml(o.items_title || 'Course')}</div>
              <div class="text-[10px] text-slate-400">${escapeHtml(o.paid_at || o.created_at || '')}</div>
            </div>
            <div class="text-right font-black text-emerald-700">${fmtInr(o.amount)}</div>
          </div>`).join('')
      : '<div class="py-8 text-center text-slate-400">No orders attributed to this staff member in the selected period.</div>';
  }

  function closeStaffModal() {
    document.getElementById('staffModal').classList.add('hidden');
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (localStorage.getItem('pyqlab_exec_dark') === '1') {
      document.getElementById('execDashRoot').classList.add('exec-dark');
      document.getElementById('themeToggleBtn').textContent = '☀️ Light Mode';
    }
    loadExecDashboard();
  });
}
</script>
