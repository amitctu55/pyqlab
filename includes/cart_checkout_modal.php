<!-- Slide-Over Cart Drawer -->
<div id="cartDrawerBackdrop" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-xs transition-opacity" onclick="PyqCart.closeDrawer()"></div>
<aside id="cartDrawer" class="hidden fixed top-0 right-0 z-50 h-full w-full max-w-md bg-white shadow-2xl flex flex-col border-l border-slate-200">
  <div class="px-5 py-4 bg-[#064E3B] text-white flex items-center justify-between">
    <div>
      <h3 class="text-base font-extrabold tracking-tight">Your Study Cart</h3>
      <p class="text-[11px] text-emerald-100/80">Instant access to 2011–2026 bilingual PYQs</p>
    </div>
    <button type="button" onclick="PyqCart.closeDrawer()" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 text-white font-bold">&times;</button>
  </div>

  <div id="cartDrawerItems" class="flex-1 overflow-y-auto p-5 space-y-3 bg-[#F8FAFC]"></div>

  <!-- Quick Cross-Sell -->
  <div class="px-5 py-3 bg-white border-t border-slate-100">
    <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">Add More Courses</div>
    <div class="flex flex-wrap gap-1.5" id="cartCrossSell">
      <button type="button" onclick="PyqCart.add({item_type:'sub_course',item_id:'UPSC::CSE',item_name:'UPSC CSE (2011–2026)',exam_category:'UPSC',validity_label:'2011–2026 Access',price:499}, false)" class="px-2.5 py-1 rounded-full border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-[#064E3B] text-[11px] font-bold">+ UPSC CSE</button>
      <button type="button" onclick="PyqCart.add({item_type:'sub_course',item_id:'UPPSC::GS 1',item_name:'UPPSC GS 1 (2011–2026)',exam_category:'UPPSC',validity_label:'2011–2026 Access',price:499}, false)" class="px-2.5 py-1 rounded-full border border-orange-200 bg-orange-50 hover:bg-orange-100 text-orange-900 text-[11px] font-bold">+ UPPSC GS 1</button>
      <button type="button" onclick="PyqCart.add({item_type:'sub_course',item_id:'UGC NET::Paper 1',item_name:'UGC NET Paper 1 (2011–2026)',exam_category:'UGC NET',validity_label:'2011–2026 Access',price:499}, false)" class="px-2.5 py-1 rounded-full border border-violet-200 bg-violet-50 hover:bg-violet-100 text-violet-900 text-[11px] font-bold">+ UGC NET P1</button>
    </div>
  </div>

  <div class="p-5 bg-white border-t border-slate-200 space-y-3">
    <div class="flex items-center justify-between text-sm">
      <span class="font-semibold text-slate-600">Subtotal</span>
      <span id="cartDrawerSubtotal" class="text-xl font-black text-[#064E3B]">₹0</span>
    </div>
    <button type="button" id="proceedCheckoutBtn" onclick="PyqCart.proceedToCheckout()" class="w-full py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 disabled:opacity-40 text-white font-extrabold text-sm shadow-md transition">
      Proceed to Checkout →
    </button>
  </div>
</aside>

<!-- Auth Gate Modal (Login / Quick Signup) -->
<div id="authGateModal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl overflow-hidden border border-slate-200">
    <div class="px-6 py-4 bg-[#064E3B] text-white flex items-center justify-between">
      <div>
        <h3 class="text-base font-extrabold">Sign In to Complete Purchase</h3>
        <p class="text-[11px] text-emerald-100/80">Your cart items are saved and will resume automatically.</p>
      </div>
      <button type="button" onclick="PyqCart.closeAuthGate()" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 text-white font-bold">&times;</button>
    </div>
    <div class="p-6">
      <div class="grid grid-cols-2 bg-slate-100 p-1 rounded-xl mb-4 text-xs font-bold">
        <button type="button" id="agTabLogin" onclick="PyqCart.switchAuthTab('login')" class="py-2 rounded-lg bg-white text-[#064E3B] shadow-sm">Student Login</button>
        <button type="button" id="agTabSignup" onclick="PyqCart.switchAuthTab('signup')" class="py-2 rounded-lg text-slate-500">Quick Sign Up</button>
      </div>

      <div id="agError" class="hidden mb-3 p-2.5 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-semibold"></div>

      <form id="agLoginForm" class="space-y-3 text-sm">
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Email or Mobile Number *</label>
          <input id="agLoginId" required placeholder="student@pyqlab.in" class="w-full border border-slate-300 rounded-lg px-3 py-2.5 focus:border-[#064E3B] focus:outline-none">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Password *</label>
          <input id="agLoginPass" type="password" required placeholder="••••••••" class="w-full border border-slate-300 rounded-lg px-3 py-2.5 focus:border-[#064E3B] focus:outline-none">
        </div>
        <button type="submit" id="agLoginBtn" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm transition">Login &amp; Continue →</button>
      </form>

      <form id="agSignupForm" class="hidden space-y-3 text-sm">
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Full Name *</label>
          <input id="agRegName" required placeholder="Aarav Verma" class="w-full border border-slate-300 rounded-lg px-3 py-2">
        </div>
        <div class="grid grid-cols-2 gap-2.5">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Email *</label>
            <input id="agRegEmail" type="email" required placeholder="you@example.com" class="w-full border border-slate-300 rounded-lg px-3 py-2">
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Mobile *</label>
            <input id="agRegPhone" type="tel" required placeholder="9876543210" class="w-full border border-slate-300 rounded-lg px-3 py-2">
          </div>
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-600 mb-1">Create Password *</label>
          <input id="agRegPass" type="password" required minlength="6" placeholder="Min 6 characters" class="w-full border border-slate-300 rounded-lg px-3 py-2">
        </div>
        <button type="submit" id="agSignupBtn" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm transition">Create Account &amp; Checkout →</button>
      </form>
    </div>
  </div>
</div>

<!-- Checkout & Payment Summary Modal -->
<div id="cartCheckoutModal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-200 max-h-[92vh] flex flex-col">
    <div class="px-6 py-4 bg-[#064E3B] text-white flex items-center justify-between shrink-0">
      <div>
        <h3 class="text-base font-extrabold">Checkout &amp; Payment Summary</h3>
        <p class="text-[11px] text-emerald-100/80">100% secure Razorpay &amp; UPI enrollment</p>
      </div>
      <button type="button" onclick="PyqCart.closeCheckout()" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 text-white font-bold">&times;</button>
    </div>

    <div class="p-6 overflow-y-auto space-y-4 text-sm">
      <!-- Pre-filled Student Badge -->
      <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between text-xs">
        <div>
          <div class="font-extrabold text-[#064E3B]" id="coStudentName">Student</div>
          <div class="text-slate-600" id="coStudentContact">email • phone</div>
        </div>
        <span class="px-2 py-0.5 rounded-full bg-emerald-600 text-white font-bold text-[10px]">Verified</span>
      </div>

      <!-- Order Summary Items -->
      <div>
        <div class="text-xs font-extrabold uppercase text-slate-400 mb-2">Order Summary</div>
        <div id="coSummaryItems" class="space-y-2 max-h-40 overflow-y-auto pr-1"></div>
      </div>

      <!-- Coupon Code Box -->
      <div class="p-3.5 rounded-xl bg-[#F8FAFC] border border-slate-200 space-y-2">
        <label class="block text-xs font-extrabold text-[#064E3B]">Have a Coupon Code?</label>
        <div class="flex gap-2">
          <input id="coCouponInput" type="text" placeholder="Enter Coupon Code e.g. PYQ20, UGC50" class="flex-1 border border-slate-300 rounded-lg px-3 py-2 text-xs uppercase font-bold focus:border-[#064E3B] focus:outline-none">
          <button type="button" id="coApplyCouponBtn" onclick="PyqCart.applyCoupon()" class="px-4 py-2 rounded-lg bg-[#064E3B] hover:bg-emerald-900 text-white text-xs font-bold transition">Apply</button>
        </div>
        <div id="coCouponSuccess" class="hidden flex items-center justify-between text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
          <span id="coCouponSuccessText"></span>
          <button type="button" onclick="PyqCart.removeCoupon()" class="text-red-600 underline ml-2 shrink-0">Remove Coupon</button>
        </div>
        <div id="coCouponError" class="hidden text-xs font-semibold text-red-600"></div>
      </div>

      <!-- Totals -->
      <div class="border-t border-slate-200 pt-3 space-y-1.5 text-xs">
        <div class="flex justify-between text-slate-600"><span>Subtotal</span><span id="coSubtotalAmt" class="font-bold">₹0</span></div>
        <div id="coDiscountRow" class="hidden flex justify-between text-emerald-700 font-bold"><span>Coupon Discount</span><span id="coDiscountAmt">- ₹0</span></div>
        <div class="flex justify-between text-base font-black text-[#064E3B] pt-1.5 border-t border-slate-100">
          <span>Final Payable Amount</span>
          <span id="coFinalAmt">₹0</span>
        </div>
      </div>

      <button type="button" id="coPayNowBtn" onclick="PyqCart.startPayment()" class="w-full py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm shadow-md transition">
        Pay Now (Razorpay / UPI) →
      </button>
    </div>
  </div>
</div>

<!-- Localhost Test Payment Gateway Simulator Modal -->
<div id="simGatewayModal" class="hidden fixed inset-0 z-[60] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-sm w-full shadow-2xl overflow-hidden border border-slate-200">
    <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
      <div>
        <div class="text-[10px] uppercase tracking-widest text-amber-400 font-bold">Test Payment Gateway Simulator</div>
        <div class="text-sm font-extrabold">PYQLAB Razorpay Sandbox</div>
      </div>
      <span class="px-2 py-0.5 rounded bg-amber-400/20 text-amber-300 text-[10px] font-bold">TEST MODE</span>
    </div>
    <div class="p-5 space-y-4 text-center">
      <div>
        <div class="text-xs text-slate-500">Order ID: <strong id="simOrderUid" class="text-slate-800"></strong></div>
        <div id="simAmount" class="text-3xl font-black text-[#064E3B] mt-1">₹0</div>
      </div>
      <div class="space-y-2.5">
        <button type="button" id="simSuccessBtn" onclick="PyqCart.completeSimulatedPayment('success')" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow transition">
          ✓ Simulate Successful Payment (UPI/Card)
        </button>
        <button type="button" id="simFailBtn" onclick="PyqCart.completeSimulatedPayment('failed')" class="w-full py-2.5 rounded-xl bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-extrabold transition">
          ✕ Simulate Failed Payment
        </button>
      </div>
      <div id="simErrorMsg" class="hidden text-xs font-semibold text-red-600 bg-red-50 p-2 rounded-lg"></div>
    </div>
  </div>
</div>

<!-- Payment Confirmed & Printable GST/Fee Receipt Modal -->
<div id="receiptModal" class="hidden fixed inset-0 z-[60] bg-black/65 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl overflow-hidden border border-emerald-200">
    <div class="px-6 py-5 bg-[#064E3B] text-white text-center">
      <div class="w-12 h-12 rounded-full bg-emerald-500/25 border border-emerald-300/40 flex items-center justify-center mx-auto mb-2 text-2xl">✓</div>
      <h3 class="text-lg font-extrabold">Payment Confirmed!</h3>
      <p class="text-xs text-emerald-100/85">All 2011–2026 PYQ papers are now unlocked on your account.</p>
    </div>
    <div class="p-6 space-y-4 text-xs">
      <div id="receiptDetails" class="bg-[#F8FAFC] border border-slate-200 rounded-xl p-4 space-y-2"></div>
      <div class="grid grid-cols-2 gap-2.5 print:hidden">
        <button type="button" onclick="window.print()" class="py-2.5 rounded-xl border border-slate-300 text-[#064E3B] font-bold hover:bg-slate-50">Print GST/Fee Receipt</button>
        <a href="student.php" class="py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-center shadow-sm">Start Practicing 2011–2026 Papers →</a>
      </div>
    </div>
  </div>
</div>

<script>
const PyqCart = (() => {
  const STORAGE_KEY = 'pyqlab_cart_v1';
  let cart = [];
  let appliedCoupon = null; // { coupon_code, discount_amount, final_amount }
  let activeOrder = null;

  try {
    cart = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
    if (!Array.isArray(cart)) cart = [];
  } catch { cart = []; }

  function persistLocal() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
    updateNavbarBadge();
  }

  function updateNavbarBadge() {
    const el = document.getElementById('navCartCount');
    if (el) el.textContent = String(cart.length);
  }

  async function syncServer() {
    try {
      const res = await fetch('api/checkout_api.php?action=sync_cart', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ cart })
      });
      const data = await res.json();
      if (res.ok && data.success && Array.isArray(data.cart)) {
        cart = data.cart;
        persistLocal();
      }
    } catch {}
  }

  function subtotal() {
    return cart.reduce((s, it) => s + Number(it.price || 0), 0);
  }

  function renderDrawer() {
    const wrap = document.getElementById('cartDrawerItems');
    const subEl = document.getElementById('cartDrawerSubtotal');
    const btn = document.getElementById('proceedCheckoutBtn');
    if (!cart.length) {
      wrap.innerHTML = '<div class="text-center py-12 text-xs text-slate-500">Your study cart is empty.<br>Select any UPSC, UPPSC, BPSC, UGC NET course or Pass Plan to begin.</div>';
      subEl.textContent = '₹0';
      btn.disabled = true;
      return;
    }
    btn.disabled = false;
    wrap.innerHTML = cart.map((it, idx) => `
      <div class="bg-white rounded-xl border border-slate-200 p-3.5 flex items-start justify-between gap-3 shadow-xs">
        <div>
          <span class="inline-block px-2 py-0.5 rounded bg-emerald-50 text-[#064E3B] text-[10px] font-extrabold uppercase">${escapeHtml(it.exam_category || 'COURSE')}</span>
          <div class="font-extrabold text-[#064E3B] text-xs mt-1">${escapeHtml(it.item_name)}</div>
          <div class="text-[11px] text-slate-500">${escapeHtml(it.validity_label || '2011–2026 Access')}</div>
        </div>
        <div class="text-right shrink-0">
          <div class="font-black text-[#064E3B] text-sm">₹${Number(it.price).toFixed(0)}</div>
          <button type="button" onclick="PyqCart.remove(${idx})" class="text-[11px] font-bold text-red-600 hover:underline mt-1">Remove</button>
        </div>
      </div>
    `).join('');
    subEl.textContent = `₹${subtotal().toFixed(0)}`;
  }

  function openDrawer() {
    renderDrawer();
    document.getElementById('cartDrawerBackdrop').classList.remove('hidden');
    document.getElementById('cartDrawer').classList.remove('hidden');
  }

  function closeDrawer() {
    document.getElementById('cartDrawerBackdrop').classList.add('hidden');
    document.getElementById('cartDrawer').classList.add('hidden');
  }

  async function add(item, openCheckoutImmediately = false) {
    const exists = cart.some(c => c.item_type === item.item_type && String(c.item_id) === String(item.item_id));
    if (!exists) {
      cart.push(item);
      persistLocal();
    }
    await syncServer();
    renderDrawer();
    if (openCheckoutImmediately) {
      await proceedToCheckout();
    } else {
      openDrawer();
      if (typeof showToast === 'function') showToast(`${item.item_name} added to cart`);
    }
  }

  async function remove(idx) {
    cart.splice(idx, 1);
    appliedCoupon = null;
    persistLocal();
    renderDrawer();
    await syncServer();
  }

  async function checkAuthStatus() {
    const headers = { 'Content-Type': 'application/json' };
    if (typeof Auth !== 'undefined' && Auth.getToken()) {
      headers['Authorization'] = `Bearer ${Auth.getToken()}`;
    }
    const res = await fetch('api/checkout_api.php?action=check_auth', {
      method: 'POST',
      headers,
      body: JSON.stringify({ cart })
    });
    return res.json();
  }

  async function proceedToCheckout() {
    if (!cart.length) return;
    closeDrawer();
    try {
      const auth = await checkAuthStatus();
      if (auth.authenticated && auth.student) {
        openCheckoutModal(auth.student);
      } else {
        openAuthGate();
      }
    } catch {
      openAuthGate();
    }
  }

  function openAuthGate() {
    document.getElementById('agError').classList.add('hidden');
    document.getElementById('authGateModal').classList.remove('hidden');
  }

  function closeAuthGate() {
    document.getElementById('authGateModal').classList.add('hidden');
  }

  function switchAuthTab(tab) {
    const isLogin = tab === 'login';
    document.getElementById('agLoginForm').classList.toggle('hidden', !isLogin);
    document.getElementById('agSignupForm').classList.toggle('hidden', isLogin);
    document.getElementById('agTabLogin').className = isLogin ? 'py-2 rounded-lg bg-white text-[#064E3B] shadow-sm' : 'py-2 rounded-lg text-slate-500';
    document.getElementById('agTabSignup').className = !isLogin ? 'py-2 rounded-lg bg-white text-[#064E3B] shadow-sm' : 'py-2 rounded-lg text-slate-500';
    document.getElementById('agError').classList.add('hidden');
  }

  function updateNavbarAuth(student) {
    const navBtn = document.getElementById('navAuthLink');
    if (navBtn && student) {
      navBtn.textContent = `Hi, ${student.full_name.split(' ')[0]}`;
      navBtn.href = student.role_slug && student.role_slug !== 'student' ? 'admin/dashboard.php' : 'student.php';
    }
  }

  document.getElementById('agLoginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = document.getElementById('agError');
    errEl.classList.add('hidden');
    try {
      const res = await fetch('api/auth_api.php?action=login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          identifier: document.getElementById('agLoginId').value.trim(),
          password: document.getElementById('agLoginPass').value
        })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Login failed');
      if (typeof Auth !== 'undefined' && data.token) Auth.setSession(data.token, data.user);
      updateNavbarAuth(data.student);
      closeAuthGate();
      openCheckoutModal(data.student);
    } catch (err) {
      errEl.textContent = err.message;
      errEl.classList.remove('hidden');
    }
  });

  document.getElementById('agSignupForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = document.getElementById('agError');
    errEl.classList.add('hidden');
    try {
      const res = await fetch('api/auth_api.php?action=register', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          full_name: document.getElementById('agRegName').value.trim(),
          email: document.getElementById('agRegEmail').value.trim(),
          phone: document.getElementById('agRegPhone').value.trim(),
          password: document.getElementById('agRegPass').value
        })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Signup failed');
      if (typeof Auth !== 'undefined' && data.token) Auth.setSession(data.token, data.user);
      updateNavbarAuth(data.student);
      closeAuthGate();
      openCheckoutModal(data.student);
    } catch (err) {
      errEl.textContent = err.message;
      errEl.classList.remove('hidden');
    }
  });

  function renderCheckoutTotals() {
    const sub = subtotal();
    const disc = appliedCoupon ? Number(appliedCoupon.discount_amount || 0) : 0;
    const fin = Math.max(0, sub - disc);
    document.getElementById('coSubtotalAmt').textContent = `₹${sub.toFixed(0)}`;
    document.getElementById('coDiscountRow').classList.toggle('hidden', disc <= 0);
    document.getElementById('coDiscountAmt').textContent = `- ₹${disc.toFixed(0)}`;
    document.getElementById('coFinalAmt').textContent = `₹${fin.toFixed(0)}`;
  }

  function openCheckoutModal(student) {
    document.getElementById('coStudentName').textContent = student.full_name || 'Student';
    document.getElementById('coStudentContact').textContent = `${student.email || ''}${student.phone ? ' • ' + student.phone : ''}`;
    document.getElementById('coSummaryItems').innerHTML = cart.map(it => `
      <div class="flex items-center justify-between text-xs p-2.5 rounded-lg bg-[#F8FAFC] border border-slate-200">
        <div>
          <div class="font-bold text-[#064E3B]">${escapeHtml(it.item_name)}</div>
          <div class="text-[11px] text-slate-500">${escapeHtml(it.validity_label || '2011–2026 Access')}</div>
        </div>
        <span class="font-extrabold text-[#064E3B]">₹${Number(it.price).toFixed(0)}</span>
      </div>
    `).join('');
    document.getElementById('coCouponError').classList.add('hidden');
    renderCheckoutTotals();
    document.getElementById('cartCheckoutModal').classList.remove('hidden');
  }

  function closeCheckout() {
    document.getElementById('cartCheckoutModal').classList.add('hidden');
  }

  async function applyCoupon() {
    const code = document.getElementById('coCouponInput').value.trim();
    const errEl = document.getElementById('coCouponError');
    const okEl = document.getElementById('coCouponSuccess');
    errEl.classList.add('hidden');
    try {
      const res = await fetch('api/checkout_api.php?action=apply_coupon', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ code, cart, subtotal: subtotal() })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Invalid coupon');
      appliedCoupon = data;
      document.getElementById('coCouponSuccessText').textContent = `✓ ${data.message}`;
      okEl.classList.remove('hidden');
      renderCheckoutTotals();
    } catch (err) {
      appliedCoupon = null;
      okEl.classList.add('hidden');
      errEl.textContent = err.message;
      errEl.classList.remove('hidden');
      renderCheckoutTotals();
    }
  }

  async function removeCoupon() {
    appliedCoupon = null;
    document.getElementById('coCouponInput').value = '';
    document.getElementById('coCouponSuccess').classList.add('hidden');
    document.getElementById('coCouponError').classList.add('hidden');
    await fetch('api/checkout_api.php?action=remove_coupon', { method: 'POST' }).catch(() => {});
    renderCheckoutTotals();
  }

  async function startPayment() {
    const btn = document.getElementById('coPayNowBtn');
    btn.disabled = true;
    btn.textContent = 'Creating Order...';
    try {
      const headers = { 'Content-Type': 'application/json' };
      if (typeof Auth !== 'undefined' && Auth.getToken()) headers['Authorization'] = `Bearer ${Auth.getToken()}`;
      const res = await fetch('api/checkout_api.php?action=create_order', {
        method: 'POST',
        headers,
        body: JSON.stringify({ cart, coupon_code: appliedCoupon ? appliedCoupon.coupon_code : '' })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Order creation failed');

      activeOrder = data.order;
      closeCheckout();

      if (data.razorpay.use_simulator || typeof window.Razorpay !== 'function') {
        document.getElementById('simOrderUid').textContent = activeOrder.order_uid;
        document.getElementById('simAmount').textContent = `₹${Number(activeOrder.final_amount).toFixed(0)}`;
        document.getElementById('simErrorMsg').classList.add('hidden');
        document.getElementById('simGatewayModal').classList.remove('hidden');
      } else {
        const rzp = new window.Razorpay({
          key: data.razorpay.key_id,
          amount: data.razorpay.amount_paise,
          currency: 'INR',
          name: 'PYQLAB',
          description: activeOrder.items.map(i => i.item_name).join(', '),
          prefill: { name: activeOrder.student_name, email: activeOrder.student_email, contact: activeOrder.student_phone },
          handler: (resp) => verifyOrderPayment({
            order_uid: activeOrder.order_uid,
            razorpay_payment_id: resp.razorpay_payment_id,
            razorpay_order_id: resp.razorpay_order_id,
            razorpay_signature: resp.razorpay_signature,
            payment_method: 'Razorpay Online'
          })
        });
        rzp.open();
      }
    } catch (err) {
      if (typeof showToast === 'function') showToast(err.message, 'error');
      else alert(err.message);
    } finally {
      btn.disabled = false;
      btn.textContent = 'Pay Now (Razorpay / UPI) →';
    }
  }

  async function completeSimulatedPayment(status) {
    if (!activeOrder) return;
    await verifyOrderPayment({
      order_uid: activeOrder.order_uid,
      simulate_status: status,
      payment_method: status === 'success' ? 'UPI / Card (Test Simulator)' : 'Simulator Declined'
    });
  }

  async function verifyOrderPayment(payload) {
    const errBox = document.getElementById('simErrorMsg');
    try {
      const headers = { 'Content-Type': 'application/json' };
      if (typeof Auth !== 'undefined' && Auth.getToken()) headers['Authorization'] = `Bearer ${Auth.getToken()}`;
      const res = await fetch('api/checkout_api.php?action=verify_payment', {
        method: 'POST',
        headers,
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Payment verification failed');

      document.getElementById('simGatewayModal').classList.add('hidden');
      cart = [];
      appliedCoupon = null;
      persistLocal();

      const r = data.receipt;
      document.getElementById('receiptDetails').innerHTML = `
        <div class="flex justify-between"><span>Order UID</span><strong>${escapeHtml(r.order_uid)}</strong></div>
        <div class="flex justify-between"><span>Transaction ID</span><strong>${escapeHtml(r.gateway_txn_id)}</strong></div>
        <div class="flex justify-between"><span>Student</span><strong>${escapeHtml(r.student_name)}</strong></div>
        <div class="flex justify-between"><span>Payment Mode</span><strong>${escapeHtml(r.payment_method)}</strong></div>
        <div class="border-t border-slate-200 pt-2 mt-2 space-y-1">
          ${(r.items || []).map(it => `<div class="flex justify-between"><span>${escapeHtml(it.item_name)}</span><span>₹${Number(it.price).toFixed(0)}</span></div>`).join('')}
        </div>
        ${r.discount_amount > 0 ? `<div class="flex justify-between text-emerald-700 font-bold"><span>Coupon (${escapeHtml(r.coupon_code)})</span><span>- ₹${Number(r.discount_amount).toFixed(0)}</span></div>` : ''}
        <div class="flex justify-between text-sm font-black text-[#064E3B] border-t border-slate-200 pt-2">
          <span>Total Paid</span><span>₹${Number(r.final_amount).toFixed(0)}</span>
        </div>
      `;
      document.getElementById('receiptModal').classList.remove('hidden');
      if (typeof showToast === 'function') showToast('Payment confirmed! Papers unlocked.');
    } catch (err) {
      if (errBox) {
        errBox.textContent = err.message;
        errBox.classList.remove('hidden');
      }
      if (typeof showToast === 'function') showToast(err.message, 'error');
    }
  }

  updateNavbarBadge();

  return {
    add, remove, openDrawer, closeDrawer, proceedToCheckout,
    closeAuthGate, switchAuthTab, closeCheckout, applyCoupon, removeCoupon,
    startPayment, completeSimulatedPayment
  };
})();
</script>
