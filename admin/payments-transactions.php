<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Payments & Transactions — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  async function loadPaymentsPage() {
    const res = await adminFetch('payments');
    const gw = res.gateway || {};
    document.getElementById('pageRoot').innerHTML = `
      <h1 class="text-2xl font-extrabold text-navy mb-6">Payments, Gateway &amp; Coupons</h1>
      <div class="grid lg:grid-cols-12 gap-6 mb-6">
        <form id="gwForm" class="lg:col-span-6 bg-white p-5 rounded-2xl border border-slate-200 space-y-3 text-sm">
          <h3 class="font-bold text-navy">Payment Gateway Config (Razorpay / UPI)</h3>
          <div class="grid sm:grid-cols-2 gap-3">
            <div><label class="text-[11px] font-bold text-slate-500">Razorpay Key ID</label><input id="gwKey" value="${escapeHtml(gw.razorpay_key_id || '')}" class="w-full border rounded-lg p-2 mt-1"></div>
            <div><label class="text-[11px] font-bold text-slate-500">Mode</label>
              <select id="gwMode" class="w-full border rounded-lg p-2 mt-1 bg-white">
                <option value="test" ${gw.razorpay_mode==='test'?'selected':''}>Test Mode (Sandbox)</option>
                <option value="live" ${gw.razorpay_mode==='live'?'selected':''}>Live Mode</option>
              </select>
            </div>
          </div>
          <div><label class="text-[11px] font-bold text-slate-500">Key Secret</label><input id="gwSecret" type="password" value="${escapeHtml(gw.razorpay_key_secret || '')}" placeholder="••••••••" class="w-full border rounded-lg p-2 mt-1"></div>
          <button class="px-4 py-2 rounded-lg bg-navy text-white font-bold text-xs">Save Gateway Settings</button>
        </form>

        <div class="lg:col-span-6 bg-white p-5 rounded-2xl border border-slate-200 space-y-3 text-sm">
          <h3 class="font-bold text-navy">Discount Coupons</h3>
          <div class="space-y-1.5 max-h-32 overflow-y-auto text-xs">
            ${res.coupons.map(c => `
              <div class="flex items-center justify-between bg-slate-50 px-3 py-1.5 rounded-lg border">
                <span><strong class="text-navy">${escapeHtml(c.code)}</strong> • ${c.discount_type==='percent' ? c.discount_value+'%' : '₹'+c.discount_value} OFF (${c.used_count}/${c.max_uses})</span>
                <button onclick="delCoupon(${c.id})" class="text-red-600 font-bold">Delete</button>
              </div>
            `).join('')}
          </div>
          <form id="couponForm" class="grid grid-cols-4 gap-2 pt-2 border-t text-xs">
            <input id="cpCode" required placeholder="CODE" class="border rounded-lg p-2 uppercase font-bold">
            <select id="cpType" class="border rounded-lg p-2 bg-white"><option value="percent">% OFF</option><option value="flat">₹ Flat</option></select>
            <input id="cpVal" type="number" value="20" class="border rounded-lg p-2" placeholder="Val">
            <button class="rounded-lg bg-saffron text-white font-bold">Add</button>
          </form>
        </div>
      </div>

      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="p-4 border-b font-bold text-navy">Transactions Ledger</div>
        <table class="w-full text-xs text-left">
          <thead class="bg-slate-50 text-slate-500 uppercase border-b">
            <tr><th class="p-3">Order ID</th><th class="p-3">Student</th><th class="p-3">Item</th><th class="p-3">Amount</th><th class="p-3">Method / Txn</th><th class="p-3">Status</th><th class="p-3">Actions</th></tr>
          </thead>
          <tbody class="divide-y">
            ${res.orders.map(o => `
              <tr>
                <td class="p-3 font-mono font-bold">${escapeHtml(o.order_uid)}</td>
                <td class="p-3"><div class="font-semibold">${escapeHtml(o.student_name)}</div><div class="text-slate-500">${escapeHtml(o.student_email)}</div></td>
                <td class="p-3">${escapeHtml(o.item_title)} ${o.coupon_code ? `<span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800">${escapeHtml(o.coupon_code)}</span>` : ''}</td>
                <td class="p-3 font-bold">₹${o.amount_inr}</td>
                <td class="p-3">${escapeHtml(o.payment_method || '-')}<div class="text-[10px] text-slate-400">${escapeHtml(o.gateway_txn_id || '')}</div></td>
                <td class="p-3"><span class="px-2 py-0.5 rounded-full font-bold ${o.status==='success'?'bg-emerald-100 text-emerald-700':o.status==='refunded'?'bg-purple-100 text-purple-700':'bg-amber-100 text-amber-800'}">${escapeHtml(o.status)}</span></td>
                <td class="p-3 space-x-1 whitespace-nowrap">
                  ${o.status!=='success'?`<button onclick="setOrderSt(${o.id},'success')" class="px-2 py-1 rounded bg-emerald-600 text-white font-bold">Verify</button>`:''}
                  ${o.status==='success'?`<button onclick="setOrderSt(${o.id},'refunded')" class="px-2 py-1 rounded bg-slate-200 text-navy font-bold">Refund</button>`:''}
                </td>
              </tr>
            `).join('') || '<tr><td colspan="7" class="p-6 text-center text-slate-400">No orders yet.</td></tr>'}
          </tbody>
        </table>
      </div>
    `;
    gwForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      await adminFetch('payments/gateway', { method: 'POST', body: { razorpay_key_id: gwKey.value, razorpay_mode: gwMode.value, razorpay_key_secret: gwSecret.value } });
      showToast('Gateway config saved!');
    });
    couponForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      await adminFetch('payments/coupon', { method: 'POST', body: { code: cpCode.value, discount_type: cpType.value, discount_value: cpVal.value } });
      showToast('Coupon saved!'); loadPaymentsPage();
    });
  }
  async function setOrderSt(id, status) {
    await adminFetch('payments/order-status', { method: 'POST', body: { id, status } });
    showToast(`Order #${id} marked ${status}`); loadPaymentsPage();
  }
  async function delCoupon(id) {
    await adminFetch('payments/coupon-delete', { method: 'POST', body: { id } });
    showToast('Coupon deleted'); loadPaymentsPage();
  }
  loadPaymentsPage();
</script>
