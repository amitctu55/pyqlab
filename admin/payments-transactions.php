<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('rbac.view');
$pageTitle = 'Payments & Transactions — PYQLAB Admin';
$activeNav = 'payments-transactions.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Payments &amp; Transactions</h1>
    <p class="mt-0.5 text-sm text-slate-600">Track revenue, verify orders, issue refunds, and manage Razorpay &amp; promo coupons.</p>
  </div>
  <div class="flex items-center gap-2">
    <button type="button" onclick="toggleConfigDrawer()" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-navy hover:bg-slate-50">
      Gateway &amp; Coupons
    </button>
    <button type="button" onclick="exportPaymentsCsv()" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-900">
      Export CSV
    </button>
  </div>
</div>

<!-- Revenue Summary Cards -->
<div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Revenue</div>
    <div id="rev-total" class="mt-1 text-2xl font-black text-navy">₹0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">This Month's Revenue</div>
    <div id="rev-month" class="mt-1 text-2xl font-black text-emerald-700">₹0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Successful Transactions</div>
    <div id="rev-success" class="mt-1 text-2xl font-black text-navy">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Pending / Failed / Refunded</div>
    <div id="rev-issues" class="mt-1 text-2xl font-black text-saffron">0</div>
  </div>
</div>

<!-- Collapsible Gateway & Coupons Panel -->
<div id="config-panel" class="mb-6 hidden grid-cols-1 gap-5 lg:grid-cols-12">
  <form id="gw-form" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 text-xs lg:col-span-6">
    <h3 class="text-sm font-extrabold text-navy">Payment Gateway Config (Razorpay / UPI)</h3>
    <div class="grid gap-3 sm:grid-cols-2">
      <div><label class="font-bold text-slate-500">Razorpay Key ID</label><input id="gw-key" class="mt-1 w-full rounded-xl border border-slate-200 p-2" /></div>
      <div><label class="font-bold text-slate-500">Mode</label>
        <select id="gw-mode" class="mt-1 w-full rounded-xl border border-slate-200 bg-white p-2">
          <option value="test">Test Mode (Sandbox)</option>
          <option value="live">Live Mode</option>
        </select>
      </div>
    </div>
    <div><label class="font-bold text-slate-500">Key Secret</label><input id="gw-secret" type="password" placeholder="••••••••" class="mt-1 w-full rounded-xl border border-slate-200 p-2" /></div>
    <button type="submit" class="rounded-xl bg-navy px-4 py-2 font-bold text-white">Save Gateway Settings</button>
  </form>

  <div class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 text-xs lg:col-span-6">
    <h3 class="text-sm font-extrabold text-navy">Discount Coupons</h3>
    <div id="coupons-list" class="max-h-32 space-y-1.5 overflow-y-auto"></div>
    <form id="coupon-form" class="grid grid-cols-4 gap-2 border-t border-slate-100 pt-2">
      <input id="cp-code" required placeholder="CODE" class="rounded-lg border border-slate-200 p-2 font-bold uppercase" />
      <select id="cp-type" class="rounded-lg border border-slate-200 bg-white p-2"><option value="percent">% OFF</option><option value="flat">₹ Flat</option></select>
      <input id="cp-val" type="number" value="20" class="rounded-lg border border-slate-200 p-2" />
      <button type="submit" class="rounded-lg bg-saffron font-bold text-white">Add</button>
    </form>
  </div>
</div>

<!-- Filters Bar -->
<div class="mb-5 rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
  <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
    <div class="md:col-span-4">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Search</label>
      <input id="pay-search" type="text" placeholder="Txn ID, Order ID, student name/email..." oninput="renderTransactions()"
        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy" />
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Status</label>
      <select id="pay-status" onchange="renderTransactions()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="all">All Statuses</option>
        <option value="success">Success</option>
        <option value="pending">Pending</option>
        <option value="failed">Failed</option>
        <option value="refunded">Refunded</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Pass Plan</label>
      <select id="pay-plan" onchange="renderTransactions()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="all">All Plans</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Method</label>
      <select id="pay-method" onchange="renderTransactions()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="all">All Methods</option>
        <option value="upi">UPI</option>
        <option value="card">Card</option>
        <option value="netbanking">NetBanking</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Date Range</label>
      <select id="pay-range" onchange="renderTransactions()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <option value="all">All Time</option>
        <option value="7d">Last 7 Days</option>
        <option value="30d">Last 30 Days</option>
      </select>
    </div>
  </div>
</div>

<!-- Transactions Table -->
<div class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
        <tr>
          <th class="px-4 py-3">Txn ID &amp; Date</th>
          <th class="px-4 py-3">Student</th>
          <th class="px-4 py-3">Pass Plan</th>
          <th class="px-4 py-3">Amount</th>
          <th class="px-4 py-3">Method</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody id="pay-tbody" class="divide-y divide-slate-100"></tbody>
    </table>
  </div>
</div>

<!-- Receipt Modal -->
<div id="receipt-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 class="text-lg font-extrabold text-navy">Transaction Receipt</h3>
      <button type="button" onclick="closeReceipt()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>
    <div id="receipt-body" class="space-y-2 text-xs"></div>
  </div>
</div>

<script>
let payState = { orders: [], coupons: [], plans: [], gateway: {} };

function toggleConfigDrawer() {
  const el = document.getElementById('config-panel');
  el.classList.toggle('hidden');
  el.classList.toggle('grid');
}

async function loadPayments() {
  const res = await adminFetch('payments');
  payState.orders = res.orders || [];
  payState.coupons = res.coupons || [];
  payState.plans = res.plans || [];
  payState.gateway = res.gateway || {};

  const s = res.summary || {};
  document.getElementById('rev-total').textContent = `₹${Number(s.total_revenue || 0).toLocaleString('en-IN')}`;
  document.getElementById('rev-month').textContent = `₹${Number(s.month_revenue || 0).toLocaleString('en-IN')}`;
  document.getElementById('rev-success').textContent = String(s.success_count || 0);
  document.getElementById('rev-issues').textContent = String(s.issue_count || 0);

  document.getElementById('gw-key').value = payState.gateway.razorpay_key_id || '';
  document.getElementById('gw-mode').value = payState.gateway.razorpay_mode || 'test';
  document.getElementById('gw-secret').value = payState.gateway.razorpay_key_secret || '';

  const planSel = document.getElementById('pay-plan');
  planSel.innerHTML = '<option value="all">All Plans</option>' +
    payState.plans.map(p => `<option value="${escapeHtml(p.name)}">${escapeHtml(p.name)}</option>`).join('');

  renderCoupons();
  renderTransactions();
}

function renderCoupons() {
  document.getElementById('coupons-list').innerHTML = payState.coupons.map(c => `
    <div class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-1.5">
      <span><strong class="text-navy">${escapeHtml(c.code)}</strong> • ${c.discount_type === 'percent' ? c.discount_value + '%' : '₹' + c.discount_value} OFF (${c.used_count}/${c.max_uses})</span>
      <button type="button" onclick="deleteCoupon(${c.id})" class="font-bold text-red-600">Delete</button>
    </div>
  `).join('') || '<div class="text-slate-400">No coupons configured.</div>';
}

function getFilteredOrders() {
  const q = (document.getElementById('pay-search').value || '').trim().toLowerCase();
  const st = document.getElementById('pay-status').value;
  const plan = document.getElementById('pay-plan').value;
  const method = document.getElementById('pay-method').value;
  const range = document.getElementById('pay-range').value;
  const now = Date.now();

  return payState.orders.filter(o => {
    if (st !== 'all' && o.status !== st) return false;
    if (plan !== 'all' && (o.item_title || '') !== plan) return false;
    if (method !== 'all' && (o.payment_method || '').toLowerCase() !== method) return false;
    if (range !== 'all' && o.created_at) {
      const days = range === '7d' ? 7 : 30;
      const dt = new Date(o.created_at.replace(' ', 'T')).getTime();
      if (!Number.isNaN(dt) && (now - dt) > days * 86400000) return false;
    }
    if (q) {
      const hay = [o.order_uid, o.gateway_txn_id || '', o.student_name, o.student_email].join(' ').toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });
}

function renderTransactions() {
  const rows = getFilteredOrders();
  const tbody = document.getElementById('pay-tbody');
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-12 text-center text-xs text-slate-400">No transactions found matching your filters.</td></tr>';
    return;
  }

  const badgeCls = {
    success: 'bg-emerald-100 text-emerald-700',
    pending: 'bg-amber-100 text-amber-800',
    failed: 'bg-red-100 text-red-700',
    refunded: 'bg-purple-100 text-purple-700',
  };

  tbody.innerHTML = rows.map(o => `
    <tr class="hover:bg-slate-50/70">
      <td class="px-4 py-3">
        <div class="font-mono font-extrabold text-navy">${escapeHtml(o.gateway_txn_id || o.order_uid)}</div>
        <div class="text-[11px] text-slate-400">${escapeHtml((o.created_at || '').slice(0, 16))}</div>
      </td>
      <td class="px-4 py-3">
        <div class="font-bold text-slate-800">${escapeHtml(o.student_name)}</div>
        <div class="text-[11px] text-slate-500">${escapeHtml(o.student_email)}</div>
      </td>
      <td class="px-4 py-3 font-semibold text-slate-700">${escapeHtml(o.item_title)}</td>
      <td class="px-4 py-3 font-black text-navy">₹${Number(o.amount_inr)}</td>
      <td class="px-4 py-3 uppercase text-slate-600">${escapeHtml(o.payment_method || '—')}</td>
      <td class="px-4 py-3"><span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold capitalize ${badgeCls[o.status] || 'bg-slate-100 text-slate-600'}">${escapeHtml(o.status)}</span></td>
      <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
        <button type="button" onclick="openReceipt(${Number(o.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-navy hover:bg-emerald-50">View Receipt</button>
        ${o.status !== 'success' ? `<button type="button" onclick="setOrderStatus(${Number(o.id)}, 'success')" class="rounded-lg bg-emerald-600 px-2.5 py-1 font-bold text-white">Mark Verified</button>` : ''}
        ${o.status === 'success' ? `<button type="button" onclick="setOrderStatus(${Number(o.id)}, 'refunded')" class="rounded-lg bg-purple-50 px-2.5 py-1 font-bold text-purple-700">Issue Refund</button>` : ''}
      </td>
    </tr>
  `).join('');
}

function openReceipt(id) {
  const o = payState.orders.find(x => Number(x.id) === Number(id));
  if (!o) return;
  document.getElementById('receipt-body').innerHTML = `
    <div class="rounded-xl bg-emerald-50/70 p-3">
      <div class="font-mono text-sm font-extrabold text-navy">${escapeHtml(o.order_uid)}</div>
      <div class="text-slate-500">Gateway Txn: ${escapeHtml(o.gateway_txn_id || '—')}</div>
    </div>
    <div class="flex justify-between border-b py-2"><span class="text-slate-500">Student</span><span class="font-bold">${escapeHtml(o.student_name)}</span></div>
    <div class="flex justify-between border-b py-2"><span class="text-slate-500">Email</span><span>${escapeHtml(o.student_email)}</span></div>
    <div class="flex justify-between border-b py-2"><span class="text-slate-500">Pass Plan</span><span class="font-bold">${escapeHtml(o.item_title)}</span></div>
    <div class="flex justify-between border-b py-2"><span class="text-slate-500">Amount</span><span class="font-black text-navy">₹${Number(o.amount_inr)}</span></div>
    <div class="flex justify-between border-b py-2"><span class="text-slate-500">Method / Status</span><span class="font-bold uppercase">${escapeHtml(o.payment_method || '—')} • ${escapeHtml(o.status)}</span></div>
    <div class="flex justify-between py-2"><span class="text-slate-500">Date</span><span>${escapeHtml(o.created_at || '')}</span></div>`;
  const m = document.getElementById('receipt-modal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}

function closeReceipt() {
  const m = document.getElementById('receipt-modal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}

async function setOrderStatus(id, status) {
  await adminFetch('payments/order-status', { method: 'POST', body: JSON.stringify({ id, status }) });
  showToast(`Order #${id} marked ${status}`);
  await loadPayments();
}

async function deleteCoupon(id) {
  await adminFetch('payments/coupon-delete', { method: 'POST', body: JSON.stringify({ id }) });
  showToast('Coupon deleted');
  await loadPayments();
}

document.getElementById('gw-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  await adminFetch('payments/gateway', {
    method: 'POST',
    body: JSON.stringify({
      razorpay_key_id: document.getElementById('gw-key').value,
      razorpay_mode: document.getElementById('gw-mode').value,
      razorpay_key_secret: document.getElementById('gw-secret').value,
    }),
  });
  showToast('Gateway settings saved');
});

document.getElementById('coupon-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  await adminFetch('payments/coupon', {
    method: 'POST',
    body: JSON.stringify({
      code: document.getElementById('cp-code').value,
      discount_type: document.getElementById('cp-type').value,
      discount_value: document.getElementById('cp-val').value,
    }),
  });
  showToast('Coupon added');
  await loadPayments();
});

function exportPaymentsCsv() {
  const rows = [['Order UID', 'Txn ID', 'Student', 'Email', 'Plan', 'Amount INR', 'Method', 'Status', 'Date']];
  getFilteredOrders().forEach(o => rows.push([o.order_uid, o.gateway_txn_id || '', o.student_name, o.student_email, o.item_title, o.amount_inr, o.payment_method || '', o.status, o.created_at || '']));
  const csv = rows.map(r => r.map(v => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\n');
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
  a.download = `pyqlab_transactions_${new Date().toISOString().slice(0, 10)}.csv`;
  a.click();
}

document.addEventListener('DOMContentLoaded', loadPayments);
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
