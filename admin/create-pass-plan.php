<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/includes/rbac_guard.php';
require_permission('rbac.view');
$pageTitle = 'Create New Pass Plan — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="space-y-6">
  <!-- Page Header -->
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <div class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">
        <a href="pyqlab-pass-plans.php" class="hover:text-saffron">PYQLAB Pass Plans</a> / Create New
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-navy">Create New Pass Plan</h1>
      <p class="text-sm text-slate-500 mt-1">Configure pricing, validity, badge styling, and included features.</p>
    </div>
    <a href="pyqlab-pass-plans.php" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-navy text-xs font-bold shadow-sm transition shrink-0">
      <span>← Back to Pass Plans</span>
    </a>
  </div>

  <!-- Split Two-Column Builder -->
  <div class="grid lg:grid-cols-12 gap-6 items-start">
    <!-- Left Column: Form Card -->
    <form id="createPassForm" class="lg:col-span-7 bg-white rounded-xl border border-[#E2E8F0] shadow-sm p-6 space-y-5 text-sm">
      <div class="grid sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
          <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Plan Name *</label>
          <input id="cpName" required class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 focus:border-navy focus:outline-none" placeholder="e.g., UPSC Prelims Sprint Pass">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Badge Text</label>
          <input id="cpBadge" value="Exam Special" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 focus:border-navy focus:outline-none" placeholder="Most Popular / Best Value">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Badge Color Theme</label>
          <select id="cpTheme" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 bg-white focus:border-navy focus:outline-none">
            <option value="amber" selected>Amber (Gold)</option>
            <option value="emerald">Emerald (Forest)</option>
            <option value="orange">Orange (Vibrant)</option>
            <option value="blue">Blue (Royal)</option>
          </select>
        </div>
      </div>

      <!-- Duration + Quick-Fill Pills -->
      <div>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
          <label class="block text-xs font-bold text-slate-600 uppercase">Duration (Days) *</label>
          <div class="flex flex-wrap gap-1.5" id="durationPills">
            <button type="button" data-days="30" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-orange-100 text-navy text-[11px] font-bold transition">30 Days</button>
            <button type="button" data-days="90" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-orange-100 text-navy text-[11px] font-bold transition">90 Days</button>
            <button type="button" data-days="180" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-orange-100 text-navy text-[11px] font-bold transition">180 Days</button>
            <button type="button" data-days="365" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-orange-100 text-navy text-[11px] font-bold transition">365 Days</button>
            <button type="button" data-days="3650" class="px-2.5 py-1 rounded-full bg-slate-100 hover:bg-orange-100 text-navy text-[11px] font-bold transition">3650 Days Lifetime</button>
          </div>
        </div>
        <input id="cpDays" type="number" min="1" required value="90" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 font-semibold focus:border-navy focus:outline-none">
      </div>

      <!-- Pricing + Auto Discount -->
      <div class="grid sm:grid-cols-3 gap-4 items-end">
        <div>
          <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Selling Price (₹) *</label>
          <input id="cpPrice" type="number" min="0" step="0.01" required value="499" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 font-bold text-navy focus:border-navy focus:outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 uppercase mb-1">MRP (₹) *</label>
          <input id="cpMrp" type="number" min="0" step="0.01" required value="999" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 focus:border-navy focus:outline-none">
        </div>
        <div class="bg-emerald-50 border border-emerald-200 rounded-lg px-3.5 py-2.5 text-center">
          <div class="text-[10px] font-bold uppercase text-emerald-700">Auto Discount</div>
          <div id="cpDiscountCalc" class="text-base font-black text-emerald-800">50% OFF</div>
        </div>
      </div>

      <!-- Exam Scope -->
      <div>
        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Applicable Exam Scope</label>
        <select id="cpScope" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 bg-white focus:border-navy focus:outline-none">
          <option value="All Exams Pass">All Exams Pass (UPSC, UPPSC, BPSC, UGC NET)</option>
          <option value="UPSC">UPSC Only</option>
          <option value="UPPSC">UPPSC Only</option>
          <option value="BPSC">BPSC Only</option>
          <option value="UGC NET">UGC NET Only</option>
        </select>
      </div>

      <!-- Features -->
      <div>
        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Included Features (One per line) *</label>
        <textarea id="cpFeatures" required rows="4" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs focus:border-navy focus:outline-none" placeholder="Unlimited Bilingual PYQ Papers&#10;Detailed English + Hindi Explanations&#10;All-India Rank &amp; Subject Analytics">Unlimited Bilingual PYQ Papers
Detailed English + Hindi Explanations
All-India Rank &amp; Subject Analytics</textarea>
      </div>

      <!-- Initial Status Toggle -->
      <div class="flex items-center justify-between p-4 rounded-xl bg-slate-50 border border-slate-200">
        <div>
          <div class="text-xs font-extrabold text-navy">Initial Visibility Status</div>
          <div class="text-[11px] text-slate-500">Choose whether to publish immediately or save as Draft/Paused.</div>
        </div>
        <label class="inline-flex items-center gap-2.5 cursor-pointer select-none">
          <input id="cpActive" type="checkbox" checked class="sr-only peer">
          <div class="w-10 h-5 bg-slate-300 rounded-full peer peer-checked:bg-emerald-600 relative transition after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-5"></div>
          <span id="cpStatusLabel" class="text-xs font-bold text-emerald-700">Active Immediately</span>
        </label>
      </div>

      <!-- Footer CTAs -->
      <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-slate-100">
        <a href="pyqlab-pass-plans.php" class="px-5 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold transition">Cancel</a>
        <button type="submit" id="cpSubmitBtn" class="px-6 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white text-xs font-bold shadow-sm transition">
          Save &amp; Publish Pass Plan
        </button>
      </div>
    </form>

    <!-- Right Column: Sticky Live Preview Card -->
    <div class="lg:col-span-5 lg:sticky lg:top-6 space-y-3">
      <div class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Live Card Preview</div>
      <div class="bg-white rounded-2xl border border-[#E2E8F0] p-6 shadow-sm flex flex-col justify-between">
        <div>
          <div class="flex items-center justify-between gap-2 mb-3">
            <span id="pvBadge" class="px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">Exam Special</span>
            <span id="pvStatus" class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[11px] font-bold">Active</span>
          </div>
          <div id="pvScope" class="text-[11px] font-bold uppercase tracking-wider text-saffron mb-1">All Exams Pass</div>
          <h3 id="pvName" class="text-xl font-extrabold text-navy">UPSC Prelims Sprint Pass</h3>
          <div class="flex items-baseline gap-2.5 my-3">
            <span id="pvPrice" class="text-3xl font-black text-navy">₹499.00</span>
            <span id="pvMrp" class="text-sm text-slate-400 line-through">₹999.00</span>
            <span id="pvOff" class="text-xs font-extrabold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">50% OFF</span>
          </div>
          <div id="pvDays" class="text-xs font-semibold text-slate-500 mb-4">Validity: 90 Days</div>
          <ul id="pvFeatures" class="space-y-2 text-xs text-slate-600 mb-5"></ul>
        </div>
        <div class="pt-4 border-t border-slate-100">
          <div class="w-full py-2.5 rounded-xl bg-navy text-white text-center text-xs font-bold">Unlock Pass Now</div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
(() => {
  const THEME_CLASSES = {
    amber: 'bg-amber-100 text-amber-800',
    emerald: 'bg-emerald-100 text-emerald-800',
    orange: 'bg-orange-100 text-orange-800',
    blue: 'bg-blue-100 text-blue-800',
  };

  function updatePreview() {
    const name = document.getElementById('cpName').value.trim() || 'UPSC Prelims Sprint Pass';
    const badge = document.getElementById('cpBadge').value.trim() || 'Pass';
    const theme = document.getElementById('cpTheme').value;
    const days = Math.max(1, Number(document.getElementById('cpDays').value || 1));
    const price = Math.max(0, Number(document.getElementById('cpPrice').value || 0));
    const mrp = Math.max(0, Number(document.getElementById('cpMrp').value || 0));
    const scope = document.getElementById('cpScope').value;
    const active = document.getElementById('cpActive').checked;
    const features = document.getElementById('cpFeatures').value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);

    const off = (mrp > 0 && mrp >= price) ? Math.round(((mrp - price) / mrp) * 100) : 0;
    document.getElementById('cpDiscountCalc').textContent = price > mrp ? 'Invalid (> MRP)' : `${off}% OFF`;

    document.getElementById('pvName').textContent = name;
    const pvBadge = document.getElementById('pvBadge');
    pvBadge.textContent = badge;
    pvBadge.className = `px-3 py-1 rounded-full text-xs font-bold ${THEME_CLASSES[theme] || THEME_CLASSES.amber}`;

    const pvStatus = document.getElementById('pvStatus');
    pvStatus.textContent = active ? 'Active' : 'Paused';
    pvStatus.className = `px-2.5 py-0.5 rounded-full text-[11px] font-bold ${active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'}`;
    document.getElementById('cpStatusLabel').textContent = active ? 'Active Immediately' : 'Save as Draft/Paused';
    document.getElementById('cpStatusLabel').className = `text-xs font-bold ${active ? 'text-emerald-700' : 'text-slate-500'}`;

    document.getElementById('pvScope').textContent = scope;
    document.getElementById('pvPrice').textContent = `₹${price.toFixed(2)}`;
    document.getElementById('pvMrp').textContent = `₹${mrp.toFixed(2)}`;
    const pvOff = document.getElementById('pvOff');
    pvOff.textContent = `${off}% OFF`;
    pvOff.classList.toggle('hidden', off <= 0);
    document.getElementById('pvDays').textContent = days >= 3650 ? 'Validity: Lifetime (3650 Days)' : `Validity: ${days} Days`;

    document.getElementById('pvFeatures').innerHTML = features.length
      ? features.map(f => `<li class="flex items-start gap-2"><span class="text-emerald-600 font-bold">✓</span><span>${escapeHtml(f)}</span></li>`).join('')
      : '<li class="text-slate-400 italic">Add features on the left...</li>';
  }

  document.getElementById('durationPills').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-days]');
    if (!btn) return;
    document.getElementById('cpDays').value = btn.dataset.days;
    updatePreview();
  });

  ['cpName', 'cpBadge', 'cpTheme', 'cpDays', 'cpPrice', 'cpMrp', 'cpScope', 'cpFeatures', 'cpActive'].forEach(id => {
    document.getElementById(id).addEventListener('input', updatePreview);
    document.getElementById(id).addEventListener('change', updatePreview);
  });

  document.getElementById('createPassForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const price = Number(document.getElementById('cpPrice').value);
    const mrp = Number(document.getElementById('cpMrp').value);
    if (price > mrp) {
      showToast('Selling price cannot exceed MRP.', 'error');
      return;
    }

    const btn = document.getElementById('cpSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="inline-block w-3.5 h-3.5 border-2 border-white/40 border-t-white rounded-full animate-spin mr-1.5 align-middle"></span>Saving...';

    try {
      const headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
      const token = Auth.getToken();
      if (token) headers['Authorization'] = `Bearer ${token}`;

      const features = document.getElementById('cpFeatures').value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);
      const res = await fetch('../api/pricing_api.php?action=create_plan', {
        method: 'POST',
        headers,
        body: JSON.stringify({
          name: document.getElementById('cpName').value.trim(),
          badge: document.getElementById('cpBadge').value.trim(),
          badge_theme: document.getElementById('cpTheme').value,
          duration_days: Number(document.getElementById('cpDays').value),
          selling_price: price,
          mrp_inr: mrp,
          exam_scope: document.getElementById('cpScope').value,
          features,
          is_active: document.getElementById('cpActive').checked ? 1 : 0,
        })
      });
      const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
      if (!res.ok || data.success === false) throw new Error(data.error || `Request failed (${res.status})`);

      showToast('Pass Plan created successfully! Redirecting...');
      setTimeout(() => { window.location.href = 'pyqlab-pass-plans.php'; }, 700);
    } catch (err) {
      showToast(err.message, 'error');
      btn.disabled = false;
      btn.textContent = 'Save & Publish Pass Plan';
    }
  });

  updatePreview();
})();
</script>
