<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('rbac.view');
$pageTitle = 'Users & Students — PYQLAB Admin';
$activeNav = 'users-students.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Users &amp; Students Manager</h1>
    <p class="mt-0.5 text-sm text-slate-600">Create accounts, assign test papers or platform services, and inspect complete student scores &amp; activity.</p>
  </div>
  <button id="open-create-user-btn" type="button" onclick="openUserModal()" class="hidden rounded-xl bg-saffron px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-orange-600">
    + Create User / Student
  </button>
</div>

<!-- KPI Summary Strip -->
<div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Accounts</div>
    <div id="kpi-total-users" class="mt-1 text-2xl font-black text-navy">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Registered Students</div>
    <div id="kpi-students" class="mt-1 text-2xl font-black text-emerald-700">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Active Passes &amp; Services</div>
    <div id="kpi-services" class="mt-1 text-2xl font-black text-saffron">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Test Attempts</div>
    <div id="kpi-attempts" class="mt-1 text-2xl font-black text-navy">0</div>
  </div>
</div>

<!-- Search & Filter Bar -->
<div class="mb-5 rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
  <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
    <div class="md:col-span-4">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Search</label>
      <input id="u-search" type="text" placeholder="Name, email, or phone..." oninput="debouncedLoadUsers()"
        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy" />
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Role</label>
      <select id="u-role" onchange="loadUsers()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="0">All Roles</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Target Exam</label>
      <select id="u-exam" onchange="loadUsers()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="">All Exams</option>
        <option value="UPSC">UPSC</option>
        <option value="UPPSC">UPPSC</option>
        <option value="BPSC">BPSC</option>
        <option value="UGC_NET">UGC NET</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Status</label>
      <select id="u-status" onchange="loadUsers()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="">All Statuses</option>
        <option value="active">Active</option>
        <option value="suspended">Suspended</option>
        <option value="pending">Pending</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Services / Pass</label>
      <select id="u-service" onchange="loadUsers()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="">All Users</option>
        <option value="assigned">Has Pass / Test</option>
        <option value="none">No Assignments</option>
      </select>
    </div>
  </div>
</div>

<!-- Users & Students Directory Table -->
<div class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
        <tr>
          <th class="px-4 py-3">User / Student</th>
          <th class="px-4 py-3">Role &amp; Target Exam</th>
          <th class="px-4 py-3">Assigned Tests / Services</th>
          <th class="px-4 py-3">Attempts &amp; Best Score</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody id="users-tbody" class="divide-y divide-slate-100">
        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-400">Loading users...</td></tr>
      </tbody>
    </table>
  </div>
  <!-- Table Pagination Bar -->
  <div id="users-pagination" class="hidden flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/60 px-4 py-3 text-xs">
    <div class="flex flex-wrap items-center gap-3">
      <span id="users-page-summary" class="font-semibold text-slate-600">Showing 0–0 of 0 entries</span>
      <label class="inline-flex items-center gap-1.5 text-slate-600 font-semibold">
        <span>Rows:</span>
        <select id="u-page-size" onchange="changeUsersPageSize(this.value)"
                class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-bold text-navy outline-none focus:border-navy">
          <option value="10" selected>10</option>
          <option value="20">20</option>
          <option value="50">50</option>
          <option value="100">100</option>
        </select>
      </label>
    </div>
    <div id="users-page-buttons" class="flex flex-wrap items-center gap-1"></div>
  </div>
</div>

<!-- Modal 1: Create / Edit User -->
<div id="user-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="user-modal-title" class="text-lg font-extrabold text-navy">Create User / Student</h3>
      <button type="button" onclick="closeModal('user-modal')" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>
    <form id="user-form" class="space-y-3 text-xs">
      <input type="hidden" id="uf-id" value="0" />
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Full Name *</label>
          <input id="uf-name" required placeholder="e.g. Aarav Sharma" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Phone</label>
          <input id="uf-phone" placeholder="+91 98XXXXXXXX" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Email *</label>
        <input id="uf-email" type="email" required placeholder="student@pyqlab.in" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label id="uf-pwd-label" class="mb-1 block font-bold text-slate-700">Password *</label>
        <input id="uf-pwd" type="password" minlength="6" placeholder="Minimum 6 characters" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Role *</label>
          <select id="uf-role" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold"></select>
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Target Exam</label>
          <select id="uf-exam" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold">
            <option value="UPSC">UPSC</option>
            <option value="UPPSC">UPPSC</option>
            <option value="BPSC">BPSC</option>
            <option value="UGC_NET">UGC NET</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Status</label>
          <select id="uf-status" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold">
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
            <option value="pending">Pending</option>
          </select>
        </div>
      </div>

      <!-- Optional Initial Assignment (Create only) -->
      <div id="uf-initial-assign" class="space-y-3 rounded-xl border border-emerald-200 bg-emerald-50/40 p-3.5">
        <div class="font-extrabold text-navy">Optional Initial Assignment (On Creation)</div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block font-semibold text-slate-600">Assign Initial Test Paper</label>
            <select id="uf-init-test" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs">
              <option value="0">— None —</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block font-semibold text-slate-600">Assign PYQLAB Pass Plan</label>
            <select id="uf-init-plan" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs">
              <option value="0">— None —</option>
            </select>
          </div>
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('user-modal')" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
        <button type="submit" class="rounded-xl bg-saffron px-5 py-2 font-bold text-white hover:bg-orange-600">Save User</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal 2: Assign Test Papers & Platform Services -->
<div id="assign-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <div>
        <h3 class="text-lg font-extrabold text-navy">Assign Tests &amp; Services</h3>
        <p id="assign-user-label" class="text-xs text-slate-500"></p>
      </div>
      <button type="button" onclick="closeModal('assign-modal')" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>

    <div class="mb-4 flex gap-2 border-b border-slate-100 pb-3 text-xs">
      <button id="atab-tests" type="button" onclick="switchAssignTab('tests')" class="rounded-xl bg-navy px-4 py-2 font-bold text-white">Assign Test Papers</button>
      <button id="atab-service" type="button" onclick="switchAssignTab('service')" class="rounded-xl bg-slate-100 px-4 py-2 font-bold text-slate-600">Assign Platform Service</button>
    </div>

    <!-- Tab A: Assign Test Papers -->
    <form id="assign-test-form" class="space-y-3 text-xs">
      <input type="hidden" id="at-user-id" value="0" />
      <input id="at-search" type="text" placeholder="Filter exams / test series..." oninput="renderAssignTestsList()"
        class="w-full rounded-xl border border-slate-200 px-3 py-2 outline-none focus:border-navy" />
      <div id="at-tests-list" class="max-h-64 space-y-2 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/50 p-3"></div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Access Expiry Date (optional — leave blank for lifetime)</label>
        <input id="at-expires" type="date" class="w-full rounded-xl border border-slate-200 px-3 py-2" />
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('assign-modal')" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
        <button type="submit" class="rounded-xl bg-navy px-5 py-2 font-bold text-white hover:bg-emerald-900">Grant Test Access</button>
      </div>
    </form>

    <!-- Tab B: Assign Platform Service -->
    <form id="assign-service-form" class="hidden space-y-3 text-xs">
      <input type="hidden" id="as-user-id" value="0" />
      <div>
        <label class="mb-1 block font-bold text-slate-700">Service Type *</label>
        <select id="as-type" onchange="toggleServicePlanField()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 font-bold">
          <option value="pass_plan">PYQLAB Pass Plan</option>
          <option value="test_series">Test Series Bundle</option>
          <option value="mentor_guidance">1:1 Mentor Guidance Access</option>
          <option value="analytics_planner">Analytics &amp; Study Planner</option>
        </select>
      </div>
      <div id="as-plan-wrap">
        <label class="mb-1 block font-bold text-slate-700">Select Pass Plan</label>
        <select id="as-plan-id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2"></select>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Custom Service Title / Note</label>
        <input id="as-title" placeholder="e.g. UPSC 2025 Mentorship + All-Access Pass" class="w-full rounded-xl border border-slate-200 px-3 py-2" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Start Date</label>
          <input id="as-starts" type="date" class="w-full rounded-xl border border-slate-200 px-3 py-2" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Expiry Date (optional)</label>
          <input id="as-expires" type="date" class="w-full rounded-xl border border-slate-200 px-3 py-2" />
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('assign-modal')" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
        <button type="submit" class="rounded-xl bg-saffron px-5 py-2 font-bold text-white hover:bg-orange-600">Activate Service</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal 3: Safe Delete / Deactivate Confirmation -->
<div id="delete-user-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
    <h3 class="text-lg font-extrabold text-red-700">Remove or Deactivate User</h3>
    <p id="del-user-msg" class="mt-2 text-xs text-slate-600"></p>
    <div class="mt-5 flex flex-wrap justify-end gap-2 text-xs">
      <button type="button" onclick="closeModal('delete-user-modal')" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
      <button type="button" onclick="executeUserDelete('deactivate')" class="rounded-xl bg-amber-500 px-4 py-2 font-bold text-white hover:bg-amber-600">Suspend Account</button>
      <button type="button" onclick="executeUserDelete('delete')" class="rounded-xl bg-red-600 px-4 py-2 font-bold text-white hover:bg-red-700">Permanently Delete</button>
    </div>
  </div>
</div>

<!-- Drawer 4: Complete Student Information & Score Inspector -->
<div id="inspector-backdrop" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-xs" onclick="closeInspector()"></div>
<aside id="inspector-drawer" class="fixed inset-y-0 right-0 z-50 flex w-full max-w-3xl translate-x-full flex-col bg-white shadow-2xl transition-transform duration-200">
  <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
    <div>
      <div class="text-[11px] font-extrabold uppercase tracking-wide text-saffron">COMPLETE STUDENT INSPECTOR</div>
      <h2 id="insp-name" class="text-lg font-extrabold text-navy">Student Profile</h2>
    </div>
    <button type="button" onclick="closeInspector()" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100">&times;</button>
  </div>
  <div id="inspector-body" class="flex-1 space-y-5 overflow-y-auto p-6 text-xs"></div>
</aside>

<script>
const API_USERS = '../api/admin_users.php';
let usersState = {
  users: [],
  roles: [],
  exams: [],
  tests: [],
  testModules: [],
  plans: [],
  currentAdminId: 0,
  deleteTargetId: 0,
  inspectedUserId: 0,
  canCreate: false,
  canEdit: false,
  currentPage: Math.max(1, Number(new URLSearchParams(window.location.search).get('page') || 1)),
  pageSize: [10, 20, 50, 100].includes(Number(new URLSearchParams(window.location.search).get('limit')))
    ? Number(new URLSearchParams(window.location.search).get('limit'))
    : 10,
  initialized: false,
};

function syncUsersPageUrl() {
  try {
    const url = new URL(window.location.href);
    url.searchParams.set('page', String(usersState.currentPage));
    url.searchParams.set('limit', String(usersState.pageSize));
    window.history.replaceState(null, '', url.toString());
  } catch (_) {}
}
let searchTimer = null;

function openModal(id) {
  const el = document.getElementById(id);
  el.classList.remove('hidden');
  el.classList.add('flex');
}
function closeModal(id) {
  const el = document.getElementById(id);
  el.classList.add('hidden');
  el.classList.remove('flex');
}

async function apiUsers(action, options = {}) {
  const headers = {
    'Content-Type': 'application/json',
    'X-CSRF-Token': CSRF_TOKEN,
    ...(options.headers || {}),
  };
  const token = Auth.getToken();
  if (token) headers['Authorization'] = `Bearer ${token}`;

  const q = options.query ? '&' + options.query : '';
  const res = await fetch(`${API_USERS}?action=${encodeURIComponent(action)}${q}`, {
    method: options.method || 'GET',
    headers,
    body: options.body ? JSON.stringify(options.body) : undefined,
  });
  const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
  if (!res.ok || data.success === false) {
    throw new Error(data.error || `Request failed (${res.status})`);
  }
  return data;
}

function debouncedLoadUsers() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(loadUsers, 250);
}

async function loadUsers() {
  const qs = new URLSearchParams({
    q: document.getElementById('u-search').value.trim(),
    role_id: document.getElementById('u-role').value,
    exam: document.getElementById('u-exam').value,
    status: document.getElementById('u-status').value,
    service_filter: document.getElementById('u-service').value,
  });
  const res = await apiUsers('list', { query: qs.toString() });
  usersState.users = res.users || [];
  usersState.roles = res.roles || [];
  usersState.exams = res.exams || [];
  usersState.tests = res.tests || [];
  usersState.testModules = res.test_modules || [];
  usersState.plans = res.pass_plans || [];
  usersState.currentAdminId = Number(res.current_admin_id || 0);
  if (usersState.initialized) {
    usersState.currentPage = 1;
    syncUsersPageUrl();
  } else {
    usersState.initialized = true;
    const limSel = document.getElementById('u-page-size');
    if (limSel) limSel.value = String(usersState.pageSize);
  }

  const k = res.kpis || {};
  document.getElementById('kpi-total-users').textContent = String(k.total_users ?? 0);
  document.getElementById('kpi-students').textContent = String(k.students_count ?? 0);
  document.getElementById('kpi-services').textContent = String(k.active_services ?? 0);
  document.getElementById('kpi-attempts').textContent = String(k.total_attempts ?? 0);

  const roleFilter = document.getElementById('u-role');
  if (roleFilter.options.length <= 1) {
    roleFilter.innerHTML = '<option value="0">All Roles</option>' +
      usersState.roles.map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('');
  }

  renderUsersTable();
}

function initials(name) {
  return (name || 'U').split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('');
}

function changeUsersPageSize(val) {
  const size = Number(val);
  usersState.pageSize = [10, 20, 50, 100].includes(size) ? size : 10;
  usersState.currentPage = 1;
  syncUsersPageUrl();
  renderUsersTable();
}

function goToUsersPage(page) {
  const totalPages = Math.max(1, Math.ceil(usersState.users.length / usersState.pageSize));
  usersState.currentPage = Math.min(Math.max(1, Number(page)), totalPages);
  syncUsersPageUrl();
  renderUsersTable();
}

function renderUsersPagination(total) {
  const bar = document.getElementById('users-pagination');
  const summaryEl = document.getElementById('users-page-summary');
  const btnsEl = document.getElementById('users-page-buttons');
  if (!bar || !summaryEl || !btnsEl) return;

  if (total <= 10) {
    bar.classList.add('hidden');
    bar.classList.remove('flex');
    btnsEl.innerHTML = '';
    return;
  }

  bar.classList.remove('hidden');
  bar.classList.add('flex');

  const pageSize = usersState.pageSize;
  const totalPages = Math.max(1, Math.ceil(total / pageSize));
  const cur = Math.min(Math.max(1, usersState.currentPage), totalPages);
  usersState.currentPage = cur;

  const startIdx = (cur - 1) * pageSize;
  const endIdx = Math.min(startIdx + pageSize, total);
  summaryEl.textContent = `Showing ${startIdx + 1}–${endIdx} of ${total} entries`;

  const pages = [];
  for (let p = 1; p <= totalPages; p++) {
    if (p === 1 || p === totalPages || Math.abs(p - cur) <= 1) {
      pages.push(p);
    } else if (pages[pages.length - 1] !== '...') {
      pages.push('...');
    }
  }

  let html = `
    <button type="button" onclick="goToUsersPage(${cur - 1})" ${cur <= 1 ? 'disabled' : ''}
      class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-navy transition hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-40">
      &larr; Previous
    </button>`;

  for (const p of pages) {
    if (p === '...') {
      html += `<span class="px-2 py-1 text-xs font-bold text-slate-400">...</span>`;
    } else if (p === cur) {
      html += `<button type="button" aria-current="page" class="rounded-lg bg-saffron px-3 py-1.5 text-xs font-extrabold text-white shadow-2xs">${p}</button>`;
    } else {
      html += `<button type="button" onclick="goToUsersPage(${p})" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-navy transition hover:bg-emerald-50">${p}</button>`;
    }
  }

  html += `
    <button type="button" onclick="goToUsersPage(${cur + 1})" ${cur >= totalPages ? 'disabled' : ''}
      class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-navy transition hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-40">
      Next &rarr;
    </button>`;

  btnsEl.innerHTML = html;
}

function renderUsersTable() {
  const tbody = document.getElementById('users-tbody');
  const total = usersState.users.length;
  if (!total) {
    tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-12 text-center text-xs text-slate-400">No users or students match your filters.</td></tr>';
    renderUsersPagination(0);
    return;
  }

  const pageSize = usersState.pageSize || 10;
  const totalPages = Math.max(1, Math.ceil(total / pageSize));
  if (usersState.currentPage > totalPages) usersState.currentPage = totalPages;
  const startIdx = (usersState.currentPage - 1) * pageSize;
  const pageUsers = usersState.users.slice(startIdx, startIdx + pageSize);

  tbody.innerHTML = pageUsers.map(u => {
    const uid = Number(u.id);
    const isSelf = uid === usersState.currentAdminId;
    const statusCls = u.status === 'active'
      ? 'bg-emerald-100 text-emerald-700'
      : (u.status === 'suspended' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800');
    const totalAssigned = Number(u.assigned_tests_count || 0) + Number(u.assigned_services_count || 0);

    return `
      <tr class="hover:bg-slate-50/70">
        <td class="px-4 py-3">
          <div class="flex items-center gap-2.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-extrabold text-navy">${escapeHtml(initials(u.full_name))}</span>
            <div class="min-w-0">
              <div class="font-extrabold text-navy">${escapeHtml(u.full_name)} ${isSelf ? '<span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[9px] text-slate-500">YOU</span>' : ''}</div>
              <div class="text-[11px] text-slate-500">${escapeHtml(u.email)}</div>
            </div>
          </div>
        </td>
        <td class="px-4 py-3">
          <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-navy">${escapeHtml(u.role_name)}</span>
          <div class="mt-1 text-[11px] font-semibold text-slate-500">${escapeHtml((u.preferred_exam || 'UPSC').replace(/_/g, ' '))}</div>
        </td>
        <td class="px-4 py-3">
          <div class="font-bold text-slate-700">${totalAssigned} Active Assignment${totalAssigned === 1 ? '' : 's'}</div>
          ${u.active_pass_name ? `<span class="mt-0.5 inline-block rounded-full bg-orange-50 px-2 py-0.5 text-[10px] font-extrabold text-saffron">${escapeHtml(u.active_pass_name)}</span>` : '<span class="text-[11px] text-slate-400">No active pass</span>'}
        </td>
        <td class="px-4 py-3">
          <div class="font-bold text-navy">${Number(u.attempts_count || 0)} Attempts</div>
          <div class="text-[11px] text-slate-500">Best: ${Number(u.attempts_count || 0) > 0 && u.best_score !== null ? Number(u.best_score).toFixed(2) : '—'}</div>
        </td>
        <td class="px-4 py-3">
          <span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold capitalize ${statusCls}">${escapeHtml(u.status)}</span>
        </td>
        <td class="whitespace-nowrap px-4 py-3 text-right space-x-1">
          <button type="button" onclick="openInspector(${uid})" class="rounded-lg bg-navy px-2.5 py-1 text-[11px] font-bold text-white hover:bg-emerald-900">View</button>
          ${usersState.canEdit ? `
            <button type="button" onclick="openAssignModal(${uid})" class="rounded-lg bg-orange-50 px-2.5 py-1 text-[11px] font-bold text-saffron hover:bg-orange-100">Assign</button>
            <button type="button" onclick="openUserModal(${uid})" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-200">Edit</button>
            ${!isSelf ? `<button type="button" onclick="confirmDeleteUser(${uid})" class="rounded-lg bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-600 hover:bg-red-100">Delete</button>` : ''}
          ` : ''}
        </td>
      </tr>`;
  }).join('');
  renderUsersPagination(total);
}

// ---- Create / Edit User Modal ----
function openUserModal(id = 0) {
  const u = id ? usersState.users.find(x => Number(x.id) === Number(id)) : null;
  document.getElementById('user-modal-title').textContent = u ? 'Edit User / Student' : 'Create User / Student';
  document.getElementById('uf-id').value = u ? u.id : 0;
  document.getElementById('uf-name').value = u ? u.full_name : '';
  document.getElementById('uf-phone').value = u ? (u.phone || '') : '';
  document.getElementById('uf-email').value = u ? u.email : '';
  document.getElementById('uf-pwd').value = '';
  document.getElementById('uf-pwd').required = !u;
  document.getElementById('uf-pwd-label').textContent = u ? 'New Password (optional)' : 'Password *';
  document.getElementById('uf-initial-assign').classList.toggle('hidden', !!u);

  const roleSel = document.getElementById('uf-role');
  roleSel.innerHTML = usersState.roles.map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('');
  if (u) {
    roleSel.value = String(u.role_id);
  } else {
    const stuRole = usersState.roles.find(r => r.slug === 'student');
    if (stuRole) roleSel.value = String(stuRole.id);
  }

  document.getElementById('uf-exam').value = u ? (u.preferred_exam || 'UPSC') : 'UPSC';
  document.getElementById('uf-status').value = u ? (u.status || 'active') : 'active';

  document.getElementById('uf-init-test').innerHTML = '<option value="0">— None —</option>' +
    usersState.tests.map(t => `<option value="${t.id}">[${escapeHtml(t.exam_code)}] ${escapeHtml(t.title)}</option>`).join('');
  document.getElementById('uf-init-plan').innerHTML = '<option value="0">— None —</option>' +
    usersState.plans.map(p => `<option value="${p.id}">${escapeHtml(p.name)} (₹${p.price_inr})</option>`).join('');

  openModal('user-modal');
}

document.getElementById('user-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = Number(document.getElementById('uf-id').value || 0);
  const payload = {
    id,
    full_name: document.getElementById('uf-name').value.trim(),
    phone: document.getElementById('uf-phone').value.trim(),
    email: document.getElementById('uf-email').value.trim(),
    password: document.getElementById('uf-pwd').value,
    role_id: Number(document.getElementById('uf-role').value),
    preferred_exam: document.getElementById('uf-exam').value,
    status: document.getElementById('uf-status').value,
  };
  if (!id) {
    payload.initial_test_id = Number(document.getElementById('uf-init-test').value || 0);
    payload.initial_plan_id = Number(document.getElementById('uf-init-plan').value || 0);
  }
  try {
    await apiUsers(id ? 'update' : 'create', { method: 'POST', body: payload });
    closeModal('user-modal');
    showToast(id ? 'User updated' : 'User created');
    await loadUsers();
  } catch (err) { showToast(err.message, true); }
});

// ---- Assign Tests & Services Modal ----
function switchAssignTab(tab) {
  document.getElementById('assign-test-form').classList.toggle('hidden', tab !== 'tests');
  document.getElementById('assign-service-form').classList.toggle('hidden', tab !== 'service');
  document.getElementById('atab-tests').className = tab === 'tests' ? 'rounded-xl bg-navy px-4 py-2 font-bold text-white' : 'rounded-xl bg-slate-100 px-4 py-2 font-bold text-slate-600';
  document.getElementById('atab-service').className = tab === 'service' ? 'rounded-xl bg-navy px-4 py-2 font-bold text-white' : 'rounded-xl bg-slate-100 px-4 py-2 font-bold text-slate-600';
}

function toggleServicePlanField() {
  const type = document.getElementById('as-type').value;
  document.getElementById('as-plan-wrap').classList.toggle('hidden', type !== 'pass_plan');
}

function renderAssignTestsList() {
  const q = (document.getElementById('at-search').value || '').trim().toLowerCase();
  const series = usersState.testModules || [];
  const filtered = series.filter(m => {
    if (!q) return true;
    return `${m.exam_badge} ${m.sub_exam_code} ${m.module_label}`.toLowerCase().includes(q);
  });

  document.getElementById('at-tests-list').innerHTML = filtered.map(m => `
    <label class="flex cursor-pointer items-center justify-between gap-2 rounded-xl bg-white px-3.5 py-2.5 ring-1 ring-slate-200/80 transition hover:ring-emerald-700/40">
      <div class="flex items-center gap-2.5 min-w-0">
        <input type="checkbox" class="assign-series-cb h-4 w-4 rounded border-slate-300 text-navy accent-[#064E3B]"
               value="${Number(m.sub_exam_id)}" />
        <div class="min-w-0">
          <div class="font-bold text-slate-900 truncate">${escapeHtml(m.module_label)}</div>
          <div class="text-[10px] font-semibold text-slate-500">${escapeHtml(m.sub_exam_code)} &bull; Full Exam / Test Series Access</div>
        </div>
      </div>
      <span class="shrink-0 rounded-md bg-emerald-50 px-2.5 py-0.5 text-[10px] font-extrabold text-navy">${escapeHtml(m.exam_badge)}</span>
    </label>
  `).join('') || '<div class="py-4 text-center text-slate-400">No exams or test series found.</div>';
}

function openAssignModal(uid, defaultTab = 'tests') {
  const u = usersState.users.find(x => Number(x.id) === Number(uid));
  document.getElementById('assign-user-label').textContent = u ? `${u.full_name} (${u.email})` : `User #${uid}`;
  document.getElementById('at-user-id').value = uid;
  document.getElementById('as-user-id').value = uid;
  document.getElementById('at-expires').value = '';
  document.getElementById('as-starts').value = new Date().toISOString().slice(0, 10);
  document.getElementById('as-expires').value = '';
  document.getElementById('as-title').value = '';

  document.getElementById('as-plan-id').innerHTML = usersState.plans.map(p => `<option value="${p.id}">${escapeHtml(p.name)} (${p.duration_days} days • ₹${p.price_inr})</option>`).join('');
  renderAssignTestsList();
  switchAssignTab(defaultTab);
  toggleServicePlanField();
  openModal('assign-modal');
}

document.getElementById('assign-test-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const uid = Number(document.getElementById('at-user-id').value);
  const subExamIds = Array.from(document.querySelectorAll('.assign-series-cb:checked')).map(cb => Number(cb.value)).filter(n => n > 0);
  try {
    const res = await apiUsers('assign_test', {
      method: 'POST',
      body: { user_id: uid, sub_exam_ids: subExamIds, expires_at: document.getElementById('at-expires').value },
    });
    closeModal('assign-modal');
    showToast(`Granted access to ${res.assigned_count || subExamIds.length} exam / test series!`);
    await loadUsers();
    if (usersState.inspectedUserId === uid) await openInspector(uid);
  } catch (err) { showToast(err.message, true); }
});

document.getElementById('assign-service-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const uid = Number(document.getElementById('as-user-id').value);
  const serviceType = document.getElementById('as-type').value;
  try {
    await apiUsers('assign_service', {
      method: 'POST',
      body: {
        user_id: uid,
        service_type: serviceType,
        service_ref_id: serviceType === 'pass_plan' ? Number(document.getElementById('as-plan-id').value || 0) : null,
        title: document.getElementById('as-title').value.trim(),
        starts_at: document.getElementById('as-starts').value,
        expires_at: document.getElementById('as-expires').value,
      },
    });
    closeModal('assign-modal');
    showToast('Platform service activated');
    await loadUsers();
    if (usersState.inspectedUserId === uid) await openInspector(uid);
  } catch (err) { showToast(err.message, true); }
});

// ---- Delete / Deactivate Modal ----
function confirmDeleteUser(uid) {
  const u = usersState.users.find(x => Number(x.id) === Number(uid));
  if (!u) return;
  usersState.deleteTargetId = uid;
  document.getElementById('del-user-msg').textContent = `Choose how to handle account "${u.full_name}" (${u.email}). Permanent deletion removes all test/service assignments and attempts.`;
  openModal('delete-user-modal');
}

async function executeUserDelete(mode) {
  try {
    await apiUsers('delete', { method: 'POST', body: { id: usersState.deleteTargetId, mode } });
    closeModal('delete-user-modal');
    showToast(mode === 'deactivate' ? 'Account suspended' : 'User permanently deleted');
    await loadUsers();
  } catch (err) { showToast(err.message, true); }
}

// ---- Complete Student Data & Score Inspector ----
async function openInspector(uid) {
  usersState.inspectedUserId = uid;
  document.getElementById('inspector-backdrop').classList.remove('hidden');
  document.getElementById('inspector-drawer').classList.remove('translate-x-full');
  document.getElementById('inspector-body').innerHTML = '<div class="py-12 text-center text-slate-400">Loading complete student profile &amp; scores...</div>';

  try {
    const res = await apiUsers('detail', { query: `user_id=${uid}` });
    const u = res.user;
    document.getElementById('insp-name').textContent = `${u.full_name} (${u.role_name})`;

    const testAssigns = res.test_assignments || [];
    const svcAssigns = res.service_assignments || [];
    const userSubs = res.user_subscriptions || [];
    const attempts = res.attempts || [];
    const mentorships = res.mentorships || [];
    const logs = res.activity_logs || [];

    document.getElementById('inspector-body').innerHTML = `
      <!-- 1. Profile & Account Info -->
      <section class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
        <div class="mb-2 flex items-center justify-between">
          <h3 class="text-sm font-extrabold text-navy">Profile &amp; Account Info</h3>
          <span class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase ${u.status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'}">${escapeHtml(u.status)}</span>
        </div>
        <div class="grid grid-cols-2 gap-2 text-slate-700 sm:grid-cols-3">
          <div><span class="text-slate-400">Email:</span> <strong class="block truncate">${escapeHtml(u.email)}</strong></div>
          <div><span class="text-slate-400">Phone:</span> <strong class="block">${escapeHtml(u.phone || '—')}</strong></div>
          <div><span class="text-slate-400">Target Exam:</span> <strong class="block">${escapeHtml((u.preferred_exam || 'UPSC').replace(/_/g, ' '))}</strong></div>
          <div><span class="text-slate-400">Joined:</span> <strong class="block">${escapeHtml((u.created_at || '').slice(0, 10))}</strong></div>
          <div><span class="text-slate-400">Last Login:</span> <strong class="block">${escapeHtml(u.last_login_at || 'Never')}</strong></div>
          <div><span class="text-slate-400">Bookmarks:</span> <strong class="block">${Number(res.bookmarks_count || 0)} PYQs</strong></div>
        </div>
      </section>

      <!-- 2. Assigned Tests & Active Services -->
      <section class="rounded-2xl border border-slate-200 bg-white p-4">
        <div class="mb-3 flex items-center justify-between">
          <h3 class="text-sm font-extrabold text-navy">Assigned Tests &amp; Platform Services</h3>
          <button type="button" onclick="openAssignModal(${uid})" class="rounded-lg bg-saffron px-3 py-1 text-[11px] font-bold text-white">+ Assign More</button>
        </div>
        <div class="space-y-2">
          ${testAssigns.map(ta => `
            <div class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2">
              <div>
                <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-navy">${escapeHtml(ta.exam_code)}</span>
                <strong class="ml-1 text-slate-800">${escapeHtml(ta.test_title)}</strong>
                <span class="ml-2 text-[11px] text-slate-400">${ta.expires_at ? 'Exp: ' + ta.expires_at.slice(0, 10) : 'Lifetime'}</span>
              </div>
              ${ta.status === 'active'
                ? `<button type="button" onclick="revokeTest(${Number(ta.id)}, ${uid})" class="font-bold text-red-600 hover:underline">Revoke</button>`
                : `<span class="text-[10px] font-bold uppercase text-slate-400">${escapeHtml(ta.status)}</span>`}
            </div>
          `).join('')}
          ${svcAssigns.map(sa => `
            <div class="flex items-center justify-between rounded-xl border border-orange-100 bg-orange-50/50 px-3 py-2">
              <div>
                <span class="rounded bg-orange-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-saffron">${escapeHtml(sa.service_type.replace('_', ' '))}</span>
                <strong class="ml-1 text-slate-800">${escapeHtml(sa.title)}</strong>
                <span class="ml-2 text-[11px] text-slate-400">${sa.expires_at ? 'Exp: ' + sa.expires_at.slice(0, 10) : 'No Expiry'}</span>
              </div>
              ${sa.status === 'active'
                ? `<button type="button" onclick="revokeService(${Number(sa.id)}, ${uid})" class="font-bold text-red-600 hover:underline">Revoke</button>`
                : `<span class="text-[10px] font-bold uppercase text-slate-400">${escapeHtml(sa.status)}</span>`}
            </div>
          `).join('')}
          ${userSubs.map(us => `
            <div class="flex items-center justify-between rounded-xl border border-blue-100 bg-blue-50/40 px-3 py-2">
              <div>
                <span class="rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-blue-700">${escapeHtml((us.item_type || 'course').replace('_', ' '))}</span>
                <strong class="ml-1 text-slate-800">${escapeHtml(us.item_name)}</strong>
                <span class="ml-2 text-[11px] text-slate-400">${us.valid_until ? 'Exp: ' + us.valid_until.slice(0, 10) : 'Lifetime'}</span>
              </div>
              <span class="text-[10px] font-bold uppercase ${us.status === 'active' ? 'text-emerald-700' : 'text-slate-400'}">${escapeHtml(us.status)}</span>
            </div>
          `).join('')}
          ${(!testAssigns.length && !svcAssigns.length && !userSubs.length) ? '<div class="py-3 text-center text-slate-400">No tests or services assigned yet.</div>' : ''}
        </div>
      </section>

      <!-- 3. Complete Score & Attempt Data -->
      <section class="rounded-2xl border border-slate-200 bg-white p-4">
        <h3 class="mb-3 text-sm font-extrabold text-navy">Test Attempts &amp; Scores (${attempts.length})</h3>
        <div class="overflow-x-auto">
          <table class="w-full text-left text-[11px]">
            <thead class="border-b bg-slate-50 font-extrabold uppercase text-slate-500">
              <tr>
                <th class="px-3 py-2">Test &amp; Exam</th>
                <th class="px-3 py-2">Score</th>
                <th class="px-3 py-2">Accuracy</th>
                <th class="px-3 py-2">AIR</th>
                <th class="px-3 py-2">Status</th>
                <th class="px-3 py-2">Date</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              ${attempts.map(a => `
                <tr>
                  <td class="px-3 py-2"><strong class="text-navy">${escapeHtml(a.test_title)}</strong> <span class="text-slate-400">(${escapeHtml(a.exam_code)})</span></td>
                  <td class="px-3 py-2 font-black text-navy">${Number(a.score).toFixed(2)} / ${Number(a.total_marks || 100)}</td>
                  <td class="px-3 py-2 font-bold text-emerald-700">${a.accuracy_pct}% <span class="text-slate-400">(${a.correct_count}C/${a.incorrect_count}W)</span></td>
                  <td class="px-3 py-2 font-bold text-saffron">${a.air_rank ? '#' + a.air_rank : '—'}</td>
                  <td class="px-3 py-2 uppercase">${escapeHtml(a.status)}</td>
                  <td class="px-3 py-2 text-slate-400">${escapeHtml((a.submitted_at || a.started_at || '').slice(0, 16))}</td>
                </tr>
              `).join('') || '<tr><td colspan="6" class="px-3 py-6 text-center text-slate-400">No test attempts recorded yet.</td></tr>'}
            </tbody>
          </table>
        </div>
      </section>

      <!-- 4. Mentorship & Recent Activity -->
      <section class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
          <h3 class="mb-2 text-sm font-extrabold text-navy">Mentorship History (${mentorships.length})</h3>
          <div class="space-y-2">
            ${mentorships.map(m => `
              <div class="rounded-lg bg-slate-50 p-2">
                <div class="font-bold text-navy">${escapeHtml(m.exam_target || 'General')} &bull; ${escapeHtml(m.mentor_name || 'Unassigned')}</div>
                <div class="text-slate-500">${escapeHtml(m.status)} (${escapeHtml(m.preferred_slot || 'Flexible')})</div>
              </div>
            `).join('') || '<div class="text-slate-400">No mentorship requests.</div>'}
          </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
          <h3 class="mb-2 text-sm font-extrabold text-navy">Recent Activity Logs</h3>
          <div class="space-y-1.5 max-h-40 overflow-y-auto">
            ${logs.map(l => `
              <div class="flex justify-between border-b border-slate-100 pb-1">
                <span class="font-semibold text-slate-700">${escapeHtml(l.action)}</span>
                <span class="text-slate-400">${escapeHtml((l.created_at || '').slice(0, 16))}</span>
              </div>
            `).join('') || '<div class="text-slate-400">No recent activity logs.</div>'}
          </div>
        </div>
      </section>
    `;
  } catch (err) {
    document.getElementById('inspector-body').innerHTML = `<div class="rounded-xl bg-red-50 p-4 text-red-700">${escapeHtml(err.message)}</div>`;
  }
}

function closeInspector() {
  document.getElementById('inspector-backdrop').classList.add('hidden');
  document.getElementById('inspector-drawer').classList.add('translate-x-full');
}

async function revokeTest(assignId, uid) {
  await apiUsers('revoke_test', { method: 'POST', body: { assignment_id: assignId } });
  showToast('Test assignment revoked');
  await openInspector(uid);
  await loadUsers();
}

async function revokeService(assignId, uid) {
  await apiUsers('revoke_service', { method: 'POST', body: { assignment_id: assignId } });
  showToast('Service assignment revoked');
  await openInspector(uid);
  await loadUsers();
}

document.addEventListener('DOMContentLoaded', async () => {
  usersState.canCreate = Auth.hasPerm('rbac.create');
  usersState.canEdit = Auth.hasPerm('rbac.edit');
  if (usersState.canCreate) {
    document.getElementById('open-create-user-btn').classList.remove('hidden');
  }
  await loadUsers();
});
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
