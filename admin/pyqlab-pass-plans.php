<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('rbac.view');
$pageTitle = 'PYQLAB Pass Plans — PYQLAB Admin';
$activeNav = 'pyqlab-pass-plans.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">PYQLAB Pass Plans &amp; Pricing</h1>
    <p class="mt-0.5 text-sm text-slate-600">Manage subscription pass tiers, validity, discounts, and sub-course pricing.</p>
  </div>
  <div class="flex items-center gap-2">
    <button type="button" onclick="openPlanModal()" class="rounded-xl bg-saffron px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-orange-600">
      + Create Pass Plan
    </button>
  </div>
</div>

<!-- Tabs -->
<div class="mb-5 flex items-center gap-2 border-b border-slate-200 pb-3">
  <button id="tab-plans" type="button" onclick="switchPassTab('plans')" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white">Pass Plans</button>
  <button id="tab-courses" type="button" onclick="switchPassTab('courses')" class="rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy">Sub-Course Pricing</button>
</div>

<!-- Tab 1: Pass Plans -->
<section id="panel-plans" class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <input id="plan-search" type="text" placeholder="Search plans by name, badge, or feature..." oninput="renderPlans()"
      class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy sm:w-72" />
    <div class="flex items-center gap-2">
      <select id="plan-status-filter" onchange="renderPlans()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-navy">
        <option value="all">All Statuses</option>
        <option value="active">Active Only</option>
        <option value="hidden">Hidden Only</option>
      </select>
      <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-xs font-bold">
        <button id="view-cards-btn" type="button" onclick="setPlanView('cards')" class="rounded-lg bg-navy px-3 py-1.5 text-white">Cards</button>
        <button id="view-table-btn" type="button" onclick="setPlanView('table')" class="rounded-lg px-3 py-1.5 text-slate-600">Table</button>
      </div>
    </div>
  </div>

  <div id="plans-container"></div>
</section>

<!-- Tab 2: Sub-Course Pricing -->
<section id="panel-courses" class="hidden rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
    <input id="course-search" type="text" placeholder="Search sub-courses..." oninput="renderCourses()"
      class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy sm:w-72" />
    <span id="courses-count" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">0 Courses</span>
  </div>
  <div id="courses-list" class="space-y-2"></div>
</section>

<!-- Create / Edit Pass Plan Modal -->
<div id="plan-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="plan-modal-title" class="text-lg font-extrabold text-navy">Create Pass Plan</h3>
      <button type="button" onclick="closePlanModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>
    <form id="plan-form" class="space-y-3 text-xs">
      <input type="hidden" id="pl-id" value="0" />
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Plan Title *</label>
          <input id="pl-name" required placeholder="e.g. Yearly All-India Pass" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Subtitle / Badge</label>
          <input id="pl-badge" placeholder="e.g. Most Popular" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Price (₹) *</label>
          <input id="pl-price" type="number" min="0" required value="499" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-bold outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Original MRP (₹)</label>
          <input id="pl-mrp" type="number" min="0" value="999" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Validity (Days) *</label>
          <input id="pl-days" type="number" min="1" required value="365" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
      </div>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Exam Access Scope</label>
          <select id="pl-scope" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-navy">
            <option value="All Exams">All Exams</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Status</label>
          <select id="pl-status" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-navy">
            <option value="1">Active (Visible)</option>
            <option value="0">Hidden</option>
          </select>
        </div>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Feature Checklist (one bullet per line)</label>
        <textarea id="pl-features" rows="4" placeholder="Unlimited PYQ Mock Tests&#10;Bilingual EN/HI Explanations&#10;All-India Rank &amp; Percentile"
          class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy"></textarea>
      </div>
      <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
        <input id="pl-coupon" type="checkbox" checked class="h-4 w-4 rounded border-slate-300 text-navy" />
        <span class="font-bold text-slate-700">Coupon Eligible (allow promo codes at checkout)</span>
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closePlanModal()" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
        <button type="submit" class="rounded-xl bg-saffron px-5 py-2 font-bold text-white hover:bg-orange-600">Save Plan</button>
      </div>
    </form>
  </div>
</div>

<script>
let passState = {
  plans: [],
  exams: [],
  subCourses: [],
  viewMode: 'cards',
};

function switchPassTab(tab) {
  document.getElementById('panel-plans').classList.toggle('hidden', tab !== 'plans');
  document.getElementById('panel-courses').classList.toggle('hidden', tab !== 'courses');
  document.getElementById('tab-plans').className = tab === 'plans'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200';
  document.getElementById('tab-courses').className = tab === 'courses'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200';
}

function setPlanView(mode) {
  passState.viewMode = mode;
  document.getElementById('view-cards-btn').className = mode === 'cards' ? 'rounded-lg bg-navy px-3 py-1.5 text-white' : 'rounded-lg px-3 py-1.5 text-slate-600';
  document.getElementById('view-table-btn').className = mode === 'table' ? 'rounded-lg bg-navy px-3 py-1.5 text-white' : 'rounded-lg px-3 py-1.5 text-slate-600';
  renderPlans();
}

async function loadPasses() {
  const res = await adminFetch('passes');
  passState.plans = res.plans || [];
  passState.exams = res.exams || [];
  passState.subCourses = res.sub_courses || [];

  const scopeSel = document.getElementById('pl-scope');
  scopeSel.innerHTML = '<option value="All Exams">All Exams</option>' +
    passState.exams.map(e => `<option value="${escapeHtml(e.code)}">${escapeHtml(e.code)} Only</option>`).join('');

  renderPlans();
  renderCourses();
}

function calcDiscount(price, mrp) {
  const p = Number(price || 0);
  const m = Number(mrp || 0);
  if (m <= p || m <= 0) return 0;
  return Math.round(((m - p) / m) * 100);
}

function renderPlans() {
  const q = (document.getElementById('plan-search').value || '').trim().toLowerCase();
  const st = document.getElementById('plan-status-filter').value;
  const rows = passState.plans.filter(p => {
    const active = Number(p.is_active) === 1;
    if (st === 'active' && !active) return false;
    if (st === 'hidden' && active) return false;
    if (q) {
      const hay = [p.name, p.badge || '', ...(p.features || [])].join(' ').toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });

  const container = document.getElementById('plans-container');
  if (!rows.length) {
    container.innerHTML = '<div class="rounded-2xl border border-slate-200 bg-white p-10 text-center text-xs text-slate-400">No pass plans match your filter.</div>';
    return;
  }

  if (passState.viewMode === 'table') {
    container.innerHTML = `
      <div class="overflow-x-auto rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
        <table class="w-full text-left text-xs">
          <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
            <tr>
              <th class="px-4 py-3">Plan Name</th>
              <th class="px-4 py-3">Price &amp; MRP</th>
              <th class="px-4 py-3">Duration</th>
              <th class="px-4 py-3">Subscribers</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            ${rows.map(p => {
              const disc = calcDiscount(p.price_inr, p.mrp_inr);
              const active = Number(p.is_active) === 1;
              return `
                <tr class="hover:bg-slate-50/70">
                  <td class="px-4 py-3">
                    <div class="font-extrabold text-navy">${escapeHtml(p.name)}</div>
                    ${p.badge ? `<span class="mt-0.5 inline-block rounded bg-orange-50 px-2 py-0.5 text-[10px] font-bold text-saffron">${escapeHtml(p.badge)}</span>` : ''}
                  </td>
                  <td class="px-4 py-3">
                    <span class="font-black text-navy">₹${Number(p.price_inr)}</span>
                    <span class="ml-1 text-slate-400 line-through">₹${Number(p.mrp_inr)}</span>
                    ${disc > 0 ? `<span class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">${disc}% OFF</span>` : ''}
                  </td>
                  <td class="px-4 py-3 font-semibold">${Number(p.duration_days)} Days</td>
                  <td class="px-4 py-3 font-bold text-navy">${Number(p.active_subscribers || 0)}</td>
                  <td class="px-4 py-3"><span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ${active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'}">${active ? 'Active' : 'Hidden'}</span></td>
                  <td class="px-4 py-3 text-right space-x-1">
                    <button type="button" onclick="openPlanModal(${Number(p.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-navy">Edit</button>
                    <button type="button" onclick="togglePlan(${Number(p.id)}, ${active ? 0 : 1})" class="rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-slate-700">${active ? 'Hide' : 'Activate'}</button>
                    <button type="button" onclick="deletePlan(${Number(p.id)})" class="rounded-lg bg-red-50 px-2.5 py-1 font-bold text-red-600">Delete</button>
                  </td>
                </tr>`;
            }).join('')}
          </tbody>
        </table>
      </div>`;
    return;
  }

  container.innerHTML = `<div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">${rows.map(p => {
    const disc = calcDiscount(p.price_inr, p.mrp_inr);
    const active = Number(p.is_active) === 1;
    const features = p.features || [];
    return `
      <div class="flex flex-col justify-between rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm transition hover:shadow-md">
        <div>
          <div class="flex items-start justify-between gap-2">
            <div>
              <h3 class="text-base font-extrabold text-navy">${escapeHtml(p.name)}</h3>
              ${p.badge ? `<span class="mt-1 inline-block rounded-full bg-orange-50 px-2.5 py-0.5 text-[10px] font-extrabold uppercase text-saffron">${escapeHtml(p.badge)}</span>` : ''}
            </div>
            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ${active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'}">${active ? 'Active' : 'Hidden'}</span>
          </div>
          <div class="mt-4 flex items-baseline gap-2">
            <span class="text-3xl font-black text-navy">₹${Number(p.price_inr)}</span>
            <span class="text-xs text-slate-400 line-through">₹${Number(p.mrp_inr)}</span>
            ${disc > 0 ? `<span class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-extrabold text-emerald-700">${disc}% OFF</span>` : ''}
          </div>
          <div class="mt-2 flex flex-wrap gap-2 text-[11px] font-semibold text-slate-600">
            <span class="rounded-lg bg-slate-100 px-2.5 py-1">${Number(p.duration_days)} Days</span>
            <span class="rounded-lg bg-emerald-50 px-2.5 py-1 text-navy">${Number(p.active_subscribers || 0)} Active Subscribers</span>
          </div>
          <ul class="mt-4 space-y-1.5 text-xs text-slate-600">
            ${features.slice(0, 5).map(f => `<li class="flex items-start gap-2"><span class="font-bold text-emerald-600">&#10003;</span><span>${escapeHtml(f)}</span></li>`).join('') || '<li class="text-slate-400">No features listed</li>'}
          </ul>
        </div>
        <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
          <button type="button" onclick="togglePlan(${Number(p.id)}, ${active ? 0 : 1})" class="font-bold text-slate-600 hover:text-navy">${active ? 'Hide Plan' : 'Activate Plan'}</button>
          <div class="flex gap-1.5">
            <button type="button" onclick="openPlanModal(${Number(p.id)})" class="rounded-lg bg-navy px-3 py-1.5 font-bold text-white hover:bg-emerald-900">Edit</button>
            <button type="button" onclick="deletePlan(${Number(p.id)})" class="rounded-lg bg-red-50 px-3 py-1.5 font-bold text-red-600 hover:bg-red-100">Delete</button>
          </div>
        </div>
      </div>`;
  }).join('')}</div>`;
}

function renderCourses() {
  const q = (document.getElementById('course-search').value || '').trim().toLowerCase();
  const rows = passState.subCourses.filter(c => !q || `${c.exam_category} ${c.course_name}`.toLowerCase().includes(q));
  document.getElementById('courses-count').textContent = `${rows.length} Courses`;
  document.getElementById('courses-list').innerHTML = rows.slice(0, 60).map(c => `
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/50 px-3.5 py-2.5 text-xs">
      <div>
        <span class="mr-2 rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-navy">${escapeHtml(c.exam_category)}</span>
        <span class="font-bold text-slate-800">${escapeHtml(c.course_name)}</span>
      </div>
      <div class="flex items-center gap-3">
        <span class="font-black text-navy">₹${Number(c.selling_price)}</span>
        <span class="text-slate-400 line-through">₹${Number(c.mrp)}</span>
        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold ${Number(c.is_active) === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'}">${Number(c.is_active) === 1 ? 'Active' : 'Paused'}</span>
      </div>
    </div>
  `).join('') || '<div class="py-8 text-center text-xs text-slate-400">No sub-courses found.</div>';
}

function openPlanModal(id = 0) {
  const p = id ? passState.plans.find(x => Number(x.id) === Number(id)) : null;
  document.getElementById('plan-modal-title').textContent = p ? 'Edit Pass Plan' : 'Create Pass Plan';
  document.getElementById('pl-id').value = p ? p.id : 0;
  document.getElementById('pl-name').value = p ? p.name : '';
  document.getElementById('pl-badge').value = p ? (p.badge || '') : '';
  document.getElementById('pl-price').value = p ? p.price_inr : 499;
  document.getElementById('pl-mrp').value = p ? p.mrp_inr : 999;
  document.getElementById('pl-days').value = p ? p.duration_days : 365;
  document.getElementById('pl-status').value = p ? String(Number(p.is_active)) : '1';
  document.getElementById('pl-features').value = p ? (p.features || []).join('\n') : '';
  const m = document.getElementById('plan-modal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}

function closePlanModal() {
  const m = document.getElementById('plan-modal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}

document.getElementById('plan-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = Number(document.getElementById('pl-id').value || 0);
  const features = document.getElementById('pl-features').value.split('\n').map(s => s.trim()).filter(Boolean);
  try {
    await adminFetch('passes/save', {
      method: 'POST',
      body: JSON.stringify({
        id,
        name: document.getElementById('pl-name').value.trim(),
        badge: document.getElementById('pl-badge').value.trim(),
        price_inr: Number(document.getElementById('pl-price').value),
        mrp_inr: Number(document.getElementById('pl-mrp').value),
        duration_days: Number(document.getElementById('pl-days').value),
        is_active: Number(document.getElementById('pl-status').value),
        features,
      }),
    });
    closePlanModal();
    showToast(id ? 'Pass plan updated' : 'Pass plan created');
    await loadPasses();
  } catch (err) { showToast(err.message, true); }
});

async function togglePlan(id, isActive) {
  try {
    await adminFetch('passes/toggle', { method: 'POST', body: JSON.stringify({ id, is_active: isActive }) });
    showToast(isActive ? 'Plan activated' : 'Plan hidden');
    await loadPasses();
  } catch (err) { showToast(err.message, true); }
}

async function deletePlan(id) {
  if (!confirm('Delete this pass plan?')) return;
  try {
    await adminFetch('passes/delete', { method: 'POST', body: JSON.stringify({ id }) });
    showToast('Plan deleted');
    await loadPasses();
  } catch (err) { showToast(err.message, true); }
}

document.addEventListener('DOMContentLoaded', loadPasses);
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
