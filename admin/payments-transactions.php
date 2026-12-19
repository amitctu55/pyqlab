<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('analytics.view');
$isSuperAdmin = (($adminUser['role_slug'] ?? '') === 'super_admin');
$pageTitle = 'Payments & Transactions — PYQLAB Admin';
$activeNav = 'payments-transactions.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Payments &amp; UPI Verification</h1>
    <p class="mt-0.5 text-sm text-slate-600">Verify student UTR numbers, inspect payment proofs, approve &amp; unlock courses, or reject invalid payments.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2">
    <div class="inline-flex items-center gap-1.5 bg-white border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs">
      <input id="gstMonthFilter" type="month" value="<?= date('Y-m') ?>" onchange="loadOrders()" class="outline-none font-bold text-slate-700 bg-transparent">
      <button type="button" onclick="downloadGstCsv()" class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-2.5 py-1 text-[11px] font-extrabold text-white">
        Download GST Report (CSV)
      </button>
    </div>
    <?php if (hasAdminPerm($adminUser, 'rbac.view')): ?>
      <a href="payment-settings.php" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-navy hover:bg-slate-50">
        UPI / Gateway Settings
      </a>
    <?php endif; ?>
    <button type="button" onclick="loadOrders()" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-900">
      Refresh
    </button>
  </div>
</div>

<!-- Revenue & Verification Summary Cards -->
<div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Verified Revenue</div>
    <div id="rev-total" class="mt-1 text-2xl font-black text-navy">₹0.00</div>
  </div>
  <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-amber-800">Pending Verification</div>
    <div id="rev-pending-ver" class="mt-1 text-2xl font-black text-saffron">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Approved / Paid Orders</div>
    <div id="rev-success" class="mt-1 text-2xl font-black text-emerald-700">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Rejected / Failed / Pending</div>
    <div id="rev-issues" class="mt-1 text-2xl font-black text-slate-700">0</div>
  </div>
</div>

<!-- Filters Bar -->
<div class="mb-5 rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs space-y-3">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap gap-1.5 text-xs font-bold" id="payStatusTabs">
      <button type="button" onclick="setStatusTab('all')" data-pst="all" class="px-3.5 py-1.5 rounded-xl bg-navy text-white">All Orders</button>
      <button type="button" onclick="setStatusTab('pending_verification')" data-pst="pending_verification" class="px-3.5 py-1.5 rounded-xl bg-amber-100 text-amber-900">⏳ Pending Verification</button>
      <button type="button" onclick="setStatusTab('paid')" data-pst="paid" class="px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700">✓ Approved / Paid</button>
      <button type="button" onclick="setStatusTab('rejected')" data-pst="rejected" class="px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700">✕ Rejected</button>
    </div>

    <input id="pay-search" type="text" placeholder="Search Order #, UTR, student name/email..." oninput="renderOrders()"
      class="w-full sm:w-72 rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy" />
  </div>
</div>

<!-- Orders Table -->
<div class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
        <tr>
          <th class="px-4 py-3">Order &amp; Date</th>
          <th class="px-4 py-3">Student</th>
          <th class="px-4 py-3">Items</th>
          <th class="px-4 py-3">UTR / Proof</th>
          <th class="px-4 py-3">Amount</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody id="pay-tbody" class="divide-y divide-slate-100"></tbody>
    </table>
  </div>
</div>

<!-- Proof Image Modal -->
<div id="proof-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
  <div class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-2xl space-y-3">
    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
      <h3 class="text-sm font-extrabold text-navy">Payment Screenshot Proof</h3>
      <button type="button" onclick="closeProofModal()" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <img id="proof-modal-img" src="" alt="Payment Proof" class="w-full max-h-[70vh] object-contain rounded-xl border border-slate-200 bg-slate-50">
  </div>
</div>

<?php if ($isSuperAdmin): ?>
<!-- Super Admin Delete Transaction Confirmation Modal -->
<div id="deleteOrderModal" class="hidden fixed inset-0 z-50 bg-slate-900/65 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="w-full max-w-md rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 bg-rose-700 text-white flex items-center justify-between">
      <h3 class="text-sm font-extrabold">Confirm Delete Transaction</h3>
      <button type="button" onclick="closeDeleteOrderModal()" class="text-xl font-bold text-white/80 hover:text-white">&times;</button>
    </div>
    <div class="p-5 space-y-4 text-xs">
      <input type="hidden" id="delOrderId">
      <p class="text-slate-600 leading-relaxed">
        Are you sure you want to permanently delete this payment transaction? Linked course enrollments for this order will also be removed and this action will be logged.
      </p>
      <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 space-y-1.5">
        <div class="flex justify-between"><span class="text-slate-500">Transaction / Order #:</span><strong id="delOrderNo" class="font-mono text-navy"></strong></div>
        <div class="flex justify-between"><span class="text-slate-500">Student Name:</span><strong id="delStudentName" class="text-slate-900"></strong></div>
        <div class="flex justify-between"><span class="text-slate-500">Amount:</span><strong id="delAmount" class="text-rose-700 font-black"></strong></div>
      </div>
      <div class="flex justify-end gap-2 pt-1">
        <button type="button" onclick="closeDeleteOrderModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">Cancel</button>
        <button type="button" onclick="confirmDeleteOrder()" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold">Yes, Delete Permanently</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  const IS_SUPER_ADMIN = <?= json_encode($isSuperAdmin) ?>;
  let allOrders = [];
  let activeStatusTab = 'all';

  function setStatusTab(st) {
    activeStatusTab = st;
    document.querySelectorAll('#payStatusTabs [data-pst]').forEach(b => {
      const act = b.dataset.pst === st;
      if (act) b.className = 'px-3.5 py-1.5 rounded-xl bg-navy text-white';
      else if (b.dataset.pst === 'pending_verification') b.className = 'px-3.5 py-1.5 rounded-xl bg-amber-100 text-amber-900';
      else b.className = 'px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700';
    });
    renderOrders();
  }

  async function loadOrders() {
    const month = document.getElementById('gstMonthFilter')?.value || '';
    const qs = month ? `&month=${encodeURIComponent(month)}` : '';
    const res = await fetch(`../api/admin-verify-order.php?action=list${qs}`);
    const data = await res.json();
    if (!data.success) return showToast(data.error || 'Failed to load orders', 'error');

    allOrders = data.orders || [];
    const s = data.summary || {};
    document.getElementById('rev-total').textContent = `₹${Number(s.total_revenue || 0).toFixed(2)}`;
    document.getElementById('rev-pending-ver').textContent = String(s.pending_verification_count || 0);
    document.getElementById('rev-success').textContent = String(s.success_count || 0);
    document.getElementById('rev-issues').textContent = String(s.issue_count || 0);
    renderOrders();
  }

  function renderOrders() {
    const q = (document.getElementById('pay-search').value || '').trim().toLowerCase();
    const rows = allOrders.filter(o => {
      const st = String(o.payment_status || o.status || '').toLowerCase();
      if (activeStatusTab === 'paid' && st !== 'paid' && st !== 'success') return false;
      else if (activeStatusTab !== 'all' && activeStatusTab !== 'paid' && st !== activeStatusTab) return false;
      if (q) {
        const hay = `${o.order_number || ''} ${o.utr_number || ''} ${o.student_name || ''} ${o.student_email || ''} ${o.items_title || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const tbody = document.getElementById('pay-tbody');
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">No orders match this filter.</td></tr>';
      return;
    }

    tbody.innerHTML = rows.map(o => {
      const st = String(o.payment_status || o.status || 'pending').toLowerCase();
      const isPendingVer = st === 'pending_verification';
      const isPaid = st === 'paid' || st === 'success';
      const badge = isPaid
        ? '<span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">✓ Approved</span>'
        : (isPendingVer
          ? '<span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-extrabold">⏳ Pending Verification</span>'
          : (st === 'rejected'
            ? '<span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-extrabold">✕ Rejected</span>'
            : `<span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold">${escapeHtml(st)}</span>`));

      const utrHtml = o.utr_number
        ? `<div class="font-mono font-extrabold text-navy">${escapeHtml(o.utr_number)}</div>`
        : '<span class="text-slate-400">—</span>';
      const proofHtml = o.payment_proof
        ? `<button type="button" onclick="openProofModal('${escapeHtml(o.payment_proof)}')" class="mt-0.5 text-[11px] font-bold text-[#0284C7] underline">View Proof</button>`
        : '';

      const deleteBtnHtml = IS_SUPER_ADMIN
        ? `<button type="button" onclick="openDeleteOrderModal(${o.id})" class="px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-[11px]">🗑 Delete</button>`
        : '';

      const actionsHtml = isPendingVer ? `
        <div class="inline-flex flex-wrap justify-end gap-1.5">
          <button type="button" onclick="verifyOrder(${o.id}, 'approve')" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-[11px]">✓ Approve &amp; Unlock</button>
          <button type="button" onclick="verifyOrder(${o.id}, 'reject')" class="px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 font-bold text-[11px]">✕ Reject</button>
          ${deleteBtnHtml}
        </div>` : (isPaid
          ? `<div class="inline-flex items-center gap-2">
               <span class="text-[10px] font-mono text-slate-500">${escapeHtml(o.invoice_number || o.order_number || o.order_uid || '')}</span>
               <a href="../invoice.php?order_id=${o.id}" target="_blank" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-navy text-navy font-extrabold text-[11px]">🧾 Invoice</a>
               ${deleteBtnHtml}
             </div>`
          : `<div class="inline-flex items-center gap-2">
               ${o.rejection_reason ? `<span class="text-[10px] text-rose-600 font-semibold">${escapeHtml(o.rejection_reason)}</span>` : '<span class="text-slate-400">—</span>'}
               ${deleteBtnHtml}
             </div>`);

      const finalAmt = Number(o.final_amount ?? o.total_amount ?? 0);
      const gstAmt = Number(o.gst_total ?? 0);
      const baseAmt = Number(o.taxable_amount ?? 0) > 0 ? Number(o.taxable_amount) : Math.max(0, finalAmt - gstAmt);
      const amountSubHtml = gstAmt > 0
        ? `<div class="text-[10px] font-semibold text-slate-500">Base ₹${baseAmt.toFixed(2)} + GST ₹${gstAmt.toFixed(2)}</div>`
        : (finalAmt > 0 ? `<div class="text-[10px] font-semibold text-slate-400">Base ₹${baseAmt.toFixed(2)} + GST ₹0.00</div>` : '');

      return `
        <tr class="${isPendingVer ? 'bg-amber-50/40' : 'hover:bg-slate-50/70'}">
          <td class="px-4 py-3 whitespace-nowrap">
            <div class="font-mono font-extrabold text-navy">${escapeHtml(o.order_number || o.order_uid)}</div>
            <div class="text-[10px] text-slate-400">${escapeHtml(o.created_at || '')}</div>
          </td>
          <td class="px-4 py-3">
            <div class="font-bold text-navy">${escapeHtml(o.student_name || 'Student')}</div>
            <div class="text-[11px] text-slate-500">${escapeHtml(o.student_email || '')}</div>
          </td>
          <td class="px-4 py-3 max-w-[200px]">
            <div class="font-semibold text-slate-700 truncate" title="${escapeHtml(o.items_title || '')}">${escapeHtml(o.items_title || 'Course Purchase')}</div>
            <div class="text-[10px] text-slate-400">${escapeHtml(o.payment_method || 'UPI / QR')}</div>
          </td>
          <td class="px-4 py-3 whitespace-nowrap">${utrHtml}${proofHtml}</td>
          <td class="px-4 py-3 whitespace-nowrap">
            <div class="font-extrabold text-navy">₹${finalAmt.toFixed(2)}</div>
            ${amountSubHtml}
          </td>
          <td class="px-4 py-3 whitespace-nowrap">${badge}</td>
          <td class="px-4 py-3 whitespace-nowrap text-right">${actionsHtml}</td>
        </tr>`;
    }).join('');
  }

  async function verifyOrder(orderId, decision) {
    let reason = '';
    if (decision === 'reject') {
      reason = prompt('Enter rejection reason (e.g. Invalid UTR / Payment not received):', 'Invalid UTR / Payment not received');
      if (reason === null) return;
    } else if (!confirm('Approve this UPI payment and unlock the purchased courses for the student?')) {
      return;
    }

    const res = await fetch('../api/admin-verify-order.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({ order_id: orderId, decision, rejection_reason: reason, csrf_token: CSRF_TOKEN })
    });
    const d = await res.json();
    if (!res.ok || !d.success) return showToast(d.error || 'Action failed', 'error');
    showToast(d.message);
    await loadOrders();
  }

  function downloadGstCsv() {
    const m = document.getElementById('gstMonthFilter')?.value || '';
    window.location.href = `../api/admin-verify-order.php?action=gst_csv&month=${encodeURIComponent(m)}`;
  }

  function openDeleteOrderModal(orderId) {
    if (!IS_SUPER_ADMIN) return;
    const o = allOrders.find(x => Number(x.id) === Number(orderId));
    if (!o) return;
    document.getElementById('delOrderId').value = o.id;
    document.getElementById('delOrderNo').textContent = o.order_number || o.order_uid || ('#' + o.id);
    document.getElementById('delStudentName').textContent = o.student_name || 'Student';
    document.getElementById('delAmount').textContent = '₹' + Number(o.final_amount ?? o.total_amount ?? 0).toFixed(2);
    document.getElementById('deleteOrderModal').classList.remove('hidden');
  }

  function closeDeleteOrderModal() {
    document.getElementById('deleteOrderModal').classList.add('hidden');
  }

  async function confirmDeleteOrder() {
    const orderId = Number(document.getElementById('delOrderId').value || 0);
    if (!orderId) return;
    const res = await fetch('../api/admin-verify-order.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({ order_id: orderId, decision: 'delete', csrf_token: CSRF_TOKEN })
    });
    const d = await res.json();
    if (!res.ok || !d.success) return showToast(d.error || 'Delete failed', 'error');
    closeDeleteOrderModal();
    showToast(d.message);
    await loadOrders();
  }

  function openProofModal(relPath) {
    document.getElementById('proof-modal-img').src = '../' + relPath;
    const m = document.getElementById('proof-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  }
  function closeProofModal() {
    const m = document.getElementById('proof-modal');
    m.classList.add('hidden');
    m.classList.remove('flex');
  }

  window.addEventListener('DOMContentLoaded', loadOrders);
</script>
