  <?php if (!isset($cmsEnabled) || $cmsEnabled('show_footer_section')): ?>
  <!-- Deep Midnight Navy Footer -->
  <footer id="contact-us" class="bg-[#081833] text-white mt-auto py-12 lg:py-16">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-10">

        <!-- Col 1: Brand -->
        <div class="space-y-3">
          <a href="<?= htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') ?>" class="inline-flex items-center gap-2.5">
            <img src="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>" alt="PYQ Lab Logo" class="w-10 h-10 rounded-xl bg-white p-1 object-contain shrink-0">
            <span class="font-wordmark text-xl font-extrabold tracking-wider uppercase">
              <span class="text-white">PYQ</span><span class="text-[#1EC8F5]">LAB</span>
            </span>
          </a>
          <p class="text-xs text-[#94A3B8] leading-relaxed max-w-xs">
            High-trust bilingual PYQ practice, real mock tests, and personal mentorship for India's top civil services &amp; NET exams.
          </p>
          <?php
            if (function_exists('getSeoSmoSocialLinks') && isset($pdo)):
              $footerSocials = getSeoSmoSocialLinks($pdo);
              if (!empty($footerSocials)):
          ?>
            <div class="flex flex-wrap gap-2 pt-1">
              <?php foreach ($footerSocials as $soc): ?>
                <a href="<?= htmlspecialchars($soc['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"
                   class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-[11px] font-semibold text-white transition">
                  <?= htmlspecialchars($soc['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; endif; ?>
        </div>

        <!-- Col 2: Exam Categories -->
        <div>
          <h4 class="text-sm font-bold text-white mb-3">Exam Categories</h4>
          <ul class="space-y-2 text-xs text-[#94A3B8]">
            <?php
              $footerCats = [];
              try {
                  if (isset($pdo)) {
                      $footerCats = $pdo->query(
                          'SELECT DISTINCT ec.exam_name, ec.exam_code
                           FROM exam_categories ec
                           JOIN sub_exams se ON se.exam_category_id = ec.id AND se.is_active = 1
                           JOIN year_wise_papers ywp ON ywp.sub_exam_id = se.id AND ywp.status = "published"
                           WHERE ec.is_active = 1
                           ORDER BY ec.id ASC'
                      )->fetchAll();
                  }
              } catch (Throwable) {}
              if (empty($footerCats)) {
                  $footerCats = [
                      ['exam_name' => 'UPSC PYQs', 'exam_code' => 'UPSC'],
                      ['exam_name' => 'UPPSC PYQs', 'exam_code' => 'UPPSC'],
                      ['exam_name' => 'BPSC PYQs', 'exam_code' => 'BPSC'],
                      ['exam_name' => 'UGC NET PYQs', 'exam_code' => 'UGC_NET'],
                  ];
              }
              foreach ($footerCats as $fc):
            ?>
              <li><a href="courses.php?exam=<?= urlencode(str_replace('_', ' ', (string) $fc['exam_code'])) ?>" class="hover:text-white smooth-200"><?= htmlspecialchars((string) $fc['exam_name'], ENT_QUOTES, 'UTF-8') ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>

        <!-- Col 3: Platform & Legal -->
        <div>
          <h4 class="text-sm font-bold text-white mb-3">Platform &amp; Policies</h4>
          <ul class="space-y-2 text-xs text-[#94A3B8]">
            <li><a href="test-series.php" class="hover:text-white smooth-200">Live Test Series</a></li>
            <li><a href="our-stories.php" class="hover:text-white smooth-200">Toppers &amp; Stories</a></li>
            <li><a href="techniques.php" class="hover:text-white smooth-200">Mentor Techniques &amp; FAQs</a></li>
            <li><a href="about-us.php" class="hover:text-white smooth-200">About Us</a></li>
            <li><a href="terms-and-conditions.php" class="hover:text-white smooth-200">Terms &amp; Conditions</a></li>
            <li><a href="refund-policy.php" class="hover:text-white smooth-200">Refund Policy</a></li>
            <li><a href="privacy-policy.php" class="hover:text-white smooth-200">Privacy Policy</a></li>
          </ul>
        </div>

        <!-- Col 4: Business & Support -->
        <div class="space-y-3">
          <h4 class="text-sm font-bold text-white mb-3">Owned &amp; Operated By</h4>
          <div class="text-xs text-[#94A3B8] leading-relaxed space-y-1.5">
            <div class="font-bold text-white">Bhagirathi Enterprises</div>
            <div>100 Ledhupur, Ashapur, Sarnath,<br>Varanasi - 221007, Uttar Pradesh, India</div>
            <div>
              Support: <a href="tel:+917607777883" id="footerPhone" class="text-white font-bold hover:underline">+91 7607777883</a>
            </div>
            <div id="footerEmail"><?= htmlspecialchars($cms['contact_email'] ?? 'support@pyqlab.in', ENT_QUOTES, 'UTF-8') ?></div>
          </div>
          <p class="text-[11px] text-[#94A3B8]/80 pt-1">
            Languages: English, हिंदी, বাংলা, मराठी, தமிழ், తెలుగు, ಕನ್ನಡ, ગુજરાતી
          </p>
        </div>
      </div>

      <div class="mt-10 pt-6 border-t border-white/10 flex flex-wrap items-center justify-between gap-4 text-xs text-[#94A3B8]">
        <span>&copy; <?= date('Y') ?> Bhagirathi Enterprises. All Rights Reserved.</span>
        <span>PYQLAB (pyqlab.in) &bull; Varanasi, Uttar Pradesh, India</span>
      </div>
    </div>
  </footer>
  <?php endif; ?>

  <!-- Shared Auth Gate Modal (Student / Admin Login & Sign Up) -->
  <div id="authModal" class="hidden fixed inset-0 z-[120] bg-slate-900/55 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-md w-full border border-[#E2E8F0] shadow-xl overflow-hidden my-auto">
      <div class="p-5 border-b border-[#E2E8F0] flex items-center justify-between bg-[#F8FAFC]">
        <div>
          <h3 class="text-base font-extrabold text-[#0F172A]" id="authModalTitle">Sign In to PYQLAB</h3>
          <p class="text-xs text-[#475569]">Student Portal &amp; Staff RBAC Access</p>
        </div>
        <button type="button" onclick="closeAuthModal()" class="w-8 h-8 rounded-lg bg-white border border-[#E2E8F0] text-[#0F172A] font-bold">&times;</button>
      </div>
      <div class="p-6">
        <div id="loginTabs" class="grid grid-cols-2 bg-[#F1F5F9] p-1 rounded-xl mb-4 border border-[#E2E8F0]">
          <button type="button" id="tabStudent" onclick="setLoginType('student')"
            class="py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200">
            Student Login
          </button>
          <button type="button" id="tabStaff" onclick="setLoginType('staff')"
            class="py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200">
            Admin / Staff Login
          </button>
        </div>

        <form id="loginForm" class="space-y-3.5">
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Email or Mobile</label>
            <input type="text" id="loginIdentifier" required placeholder="student@pyqlab.in"
              class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
          </div>
          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569]">Password</label>
              <button type="button" onclick="openForgotPassword()" class="text-[11px] font-bold accent-text hover:underline">
                Forgot Password?
              </button>
            </div>
            <input type="password" id="loginPassword" required placeholder="••••••••"
              class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
          </div>
          <button type="submit" id="loginSubmitBtn" class="w-full py-3 rounded-xl accent-bg text-white font-bold text-sm">
            Sign In
          </button>
        </form>

        <form id="registerForm" class="hidden space-y-3">
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Full Name</label>
            <input type="text" id="modalRegName" name="full_name" required placeholder="Aarav Sharma"
              class="w-full px-3.5 py-2 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Email Address</label>
            <input type="email" id="modalRegEmail" name="email" required placeholder="you@example.com"
              class="w-full px-3.5 py-2 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Create Password (min 6 chars)</label>
            <input type="password" id="modalRegPassword" name="password" required minlength="6" placeholder="••••••••"
              class="w-full px-3.5 py-2 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Confirm Password</label>
            <input type="password" id="modalRegConfirmPassword" name="confirm_password" required minlength="6" placeholder="••••••••"
              class="w-full px-3.5 py-2 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
          </div>
          <?php
            require_once __DIR__ . '/ReferralService.php';
            $modalCapturedRef = ReferralService::getCapturedReferralCode();
          ?>
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Referral Code <span class="text-slate-400 font-semibold">(Optional)</span></label>
            <input type="text" id="modalRegReferralCode" name="referral_code" maxlength="24"
              value="<?= htmlspecialchars($modalCapturedRef, ENT_QUOTES, 'UTF-8') ?>"
              placeholder="Enter friend's referral code"
              class="w-full px-3.5 py-2 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm font-mono uppercase text-[#0F172A]">
          </div>
          <div id="modalRegInlineAlert" class="hidden rounded-xl px-3 py-2 text-xs font-semibold"></div>
          <button type="submit" id="modalRegSubmitBtn" class="w-full py-3 rounded-xl accent-bg text-white font-bold text-sm">
            Create Free Account
          </button>
        </form>

        <div id="forgotPasswordBox" class="hidden space-y-3.5">
          <div class="flex items-center justify-between">
            <span id="fpRoleBadge" class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-[#F1F5F9] text-[#0F172A] border border-[#E2E8F0]">
              Student Account Recovery
            </span>
            <button type="button" onclick="closeForgotPassword()" class="text-xs font-bold accent-text hover:underline">
              &larr; Back to Sign In
            </button>
          </div>

          <div id="fpInlineAlert" class="hidden rounded-xl px-3 py-2 text-xs font-semibold"></div>

          <!-- Step 1: Request OTP -->
          <form id="fpStep1Form" class="space-y-3.5" novalidate>
            <div>
              <label for="fpIdentifier" class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Email or Mobile</label>
              <input type="text" id="fpIdentifier" required placeholder="student@pyqlab.in"
                class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
            </div>
            <button type="submit" id="fpSendBtn" class="w-full py-3 rounded-xl accent-bg text-white font-bold text-sm flex items-center justify-center gap-2">
              <span id="fpSendText">Send OTP / Reset Code</span>
            </button>
          </form>

          <!-- Step 2: Verify OTP & Set New Password -->
          <form id="fpStep2Form" class="hidden space-y-3" novalidate>
            <div>
              <div class="flex items-center justify-between mb-1">
                <label for="fpOtpCode" class="block text-[11px] font-bold uppercase tracking-wider text-[#475569]">6-Digit Verification Code</label>
                <button type="button" id="fpResendBtn" disabled class="text-[11px] font-bold accent-text hover:underline disabled:text-[#94A3B8] disabled:no-underline">
                  Resend in 60s
                </button>
              </div>
              <input type="text" id="fpOtpCode" inputmode="numeric" maxlength="6" pattern="\d{6}" required placeholder="123456"
                class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm font-mono font-bold tracking-widest text-[#0F172A]">
            </div>
            <div>
              <label for="fpNewPassword" class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">New Password</label>
              <input type="password" id="fpNewPassword" required minlength="6" placeholder="••••••••"
                class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
            </div>
            <div>
              <label for="fpConfirmPassword" class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mb-1">Confirm Password</label>
              <input type="password" id="fpConfirmPassword" required minlength="6" placeholder="••••••••"
                class="w-full px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] focus:border-[#0284C7] outline-none text-sm text-[#0F172A]">
            </div>
            <button type="submit" id="fpResetBtn" class="w-full py-3 rounded-xl accent-bg text-white font-bold text-sm">
              Reset Password
            </button>
          </form>
        </div>

        <div id="authToggleRow" class="mt-4 pt-3 border-t border-[#E2E8F0] text-center text-xs text-[#475569]">
          <span id="authToggleLabel">New to PYQLAB?</span>
          <button type="button" id="authToggleBtn" onclick="toggleRegister()" class="font-bold accent-text ml-1">Sign Up</button>
        </div>
      </div>
    </div>
  </div>

  <script src="assets/js/api.js"></script>
  <script>
    // Theme Switcher
    const VALID_THEMES = ['sky', 'indigo', 'rose', 'emerald'];
    function applyAccentTheme(theme) {
      if (!VALID_THEMES.includes(theme)) theme = 'sky';
      document.documentElement.setAttribute('data-theme', theme);
      localStorage.setItem('pyqlab_accent_theme', theme);
      document.querySelectorAll('[data-set-theme]').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.setTheme === theme);
      });
    }
    document.querySelectorAll('[data-set-theme]').forEach(btn => {
      btn.addEventListener('click', () => applyAccentTheme(btn.dataset.setTheme));
    });
    applyAccentTheme(localStorage.getItem('pyqlab_accent_theme') || 'sky');

    // Bilingual EN / HI Toggle
    function getPublicLang() {
      return localStorage.getItem('pyqlab_lang') === 'hi' ? 'hi' : 'en';
    }
    function applyPublicLang(lang) {
      localStorage.setItem('pyqlab_lang', lang);
      const btn = document.getElementById('langToggleBtn');
      if (btn) btn.textContent = lang === 'hi' ? 'हिंदी / EN' : 'EN / हिं';
      window.dispatchEvent(new CustomEvent('pyqlab:langchange', { detail: { lang } }));
    }
    function togglePublicLang() {
      applyPublicLang(getPublicLang() === 'en' ? 'hi' : 'en');
    }
    applyPublicLang(getPublicLang());

    // Mobile Navigation Drawer
    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const mobileNavDrawer = document.getElementById('mobileNavDrawer');
    const hamburgerIcon = document.getElementById('hamburgerIcon');
    const closeIcon = document.getElementById('closeIcon');
    mobileMenuBtn?.addEventListener('click', () => {
      const expanded = mobileMenuBtn.getAttribute('aria-expanded') === 'true';
      mobileMenuBtn.setAttribute('aria-expanded', String(!expanded));
      mobileNavDrawer?.classList.toggle('hidden', expanded);
      hamburgerIcon?.classList.toggle('hidden', !expanded);
      closeIcon?.classList.toggle('hidden', expanded);
    });
    document.querySelectorAll('.mobile-nav-link').forEach(link => {
      link.addEventListener('click', () => {
        mobileMenuBtn?.setAttribute('aria-expanded', 'false');
        mobileNavDrawer?.classList.add('hidden');
        hamburgerIcon?.classList.remove('hidden');
        closeIcon?.classList.add('hidden');
      });
    });

    // Global Search
    let searchTimer = null;
    const globalSearchInput = document.getElementById('globalSearchInput');
    const searchDropdown = document.getElementById('searchDropdown');
    globalSearchInput?.addEventListener('input', (e) => {
      clearTimeout(searchTimer);
      const q = e.target.value.trim();
      if (q.length < 2) { searchDropdown?.classList.add('hidden'); return; }
      searchTimer = setTimeout(async () => {
        try {
          const data = await apiFetch('public/search', { query: 'q=' + encodeURIComponent(q) });
          const items = [
            ...(data.tests || []).map(t => `<a href="exam-simulator.php?test_id=${t.id}" class="block px-3.5 py-2.5 hover:bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs"><strong class="text-[#0F172A]">${escapeHtml(t.title)}</strong><div class="text-[11px] accent-text font-semibold">${escapeHtml(t.exam_code)} • Test</div></a>`),
          ];
          if (searchDropdown) {
            searchDropdown.innerHTML = items.length ? items.join('') : '<div class="px-3.5 py-3 text-xs text-[#94A3B8]">No matching PYQs or tests found.</div>';
            searchDropdown.classList.remove('hidden');
          }
        } catch {}
      }, 260);
    });
    document.addEventListener('click', (e) => {
      if (searchDropdown && !e.target.closest('#globalSearchInput') && !e.target.closest('#searchDropdown')) {
        searchDropdown.classList.add('hidden');
      }
    });

    // Shared AJAX Add to Cart
    async function addToCartAjax(itemType, itemId) {
      const fd = new FormData();
      fd.append('item_type', itemType);
      fd.append('item_id', String(itemId));
      fd.append('action_mode', 'add');
      fd.append('ajax', '1');
      try {
        const res = await fetch('cart_action.php', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.error || 'Could not add to cart');
        const navCnt = document.getElementById('navCartCount');
        if (navCnt) navCnt.textContent = String(data.count);
        const mobCnt = document.getElementById('mobileCartCount');
        if (mobCnt) mobCnt.textContent = String(data.count);
        showToast(data.message || 'Added to cart!');
      } catch (err) {
        showToast(err.message, 'error');
      }
    }

    // Shared Auth Modal Logic
    let loginType = 'student';
    let isRegisterMode = false;
    let isForgotMode = false;
    let fpCooldownTimer = null;
    const MODAL_CSRF_TOKEN = <?= json_encode(pyqlab_csrf_token()) ?>;

    function openAuthModal(type = 'student') {
      closeForgotPassword();
      setLoginType(type);
      document.getElementById('authModal')?.classList.remove('hidden');
    }
    function closeAuthModal() {
      document.getElementById('authModal')?.classList.add('hidden');
    }
    function showFpAlert(message, isError = true) {
      const box = document.getElementById('fpInlineAlert');
      if (!box) return;
      box.textContent = message;
      box.className = `rounded-xl px-3 py-2 text-xs font-semibold ${isError
        ? 'bg-red-50 border border-red-200 text-red-700'
        : 'bg-emerald-50 border border-emerald-200 text-emerald-800'}`;
    }
    function startFpCooldown(seconds) {
      const btn = document.getElementById('fpResendBtn');
      if (!btn) return;
      if (fpCooldownTimer) clearInterval(fpCooldownTimer);
      let left = Number(seconds) || 0;
      btn.disabled = left > 0;
      btn.textContent = left > 0 ? `Resend in ${left}s` : 'Resend Code';
      if (left <= 0) return;
      fpCooldownTimer = setInterval(() => {
        left -= 1;
        if (left <= 0) {
          clearInterval(fpCooldownTimer);
          btn.disabled = false;
          btn.textContent = 'Resend Code';
        } else {
          btn.textContent = `Resend in ${left}s`;
        }
      }, 1000);
    }
    function openForgotPassword() {
      isForgotMode = true;
      if (isRegisterMode) toggleRegister();
      document.getElementById('loginForm')?.classList.add('hidden');
      document.getElementById('loginTabs')?.classList.add('hidden');
      document.getElementById('authToggleRow')?.classList.add('hidden');
      document.getElementById('forgotPasswordBox')?.classList.remove('hidden');
      document.getElementById('fpStep1Form')?.classList.remove('hidden');
      document.getElementById('fpStep2Form')?.classList.add('hidden');
      document.getElementById('fpInlineAlert')?.classList.add('hidden');

      const title = document.getElementById('authModalTitle');
      if (title) title.textContent = 'Reset Your Password';
      const badge = document.getElementById('fpRoleBadge');
      if (badge) badge.textContent = loginType === 'staff' ? 'Admin / Staff Recovery' : 'Student Account Recovery';

      const loginId = document.getElementById('loginIdentifier')?.value.trim() || '';
      const fpId = document.getElementById('fpIdentifier');
      if (fpId) {
        fpId.placeholder = loginType === 'staff' ? 'admin@pyqlab.in' : 'student@pyqlab.in or mobile';
        if (loginId) fpId.value = loginId;
        fpId.focus();
      }
    }
    function closeForgotPassword() {
      isForgotMode = false;
      document.getElementById('forgotPasswordBox')?.classList.add('hidden');
      document.getElementById('loginForm')?.classList.remove('hidden');
      document.getElementById('loginTabs')?.classList.remove('hidden');
      document.getElementById('authToggleRow')?.classList.remove('hidden');
      const title = document.getElementById('authModalTitle');
      if (title) title.textContent = 'Sign In to PYQLAB';
    }
    async function requestModalPasswordReset(identifier) {
      const res = await fetch('api/forgot_password.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': MODAL_CSRF_TOKEN
        },
        body: JSON.stringify({
          action: 'request_reset',
          identifier,
          login_type: loginType,
          csrf_token: MODAL_CSRF_TOKEN
        })
      });
      const data = await res.json();
      return { ok: res.ok, data };
    }
    document.getElementById('fpStep1Form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const identifier = document.getElementById('fpIdentifier').value.trim();
      if (!identifier) return showFpAlert('Please enter your email or mobile number.');
      const btn = document.getElementById('fpSendBtn');
      const txt = document.getElementById('fpSendText');
      btn.disabled = true;
      if (txt) txt.textContent = 'Sending...';
      try {
        const { ok, data } = await requestModalPasswordReset(identifier);
        if (!ok || !data.success) {
          showFpAlert(data.message || 'Unable to send reset code.');
          if (data.cooldown_remaining > 0) startFpCooldown(data.cooldown_remaining);
          return;
        }
        showFpAlert(data.message, false);
        document.getElementById('fpStep1Form')?.classList.add('hidden');
        document.getElementById('fpStep2Form')?.classList.remove('hidden');
        startFpCooldown(data.cooldown_remaining || 60);
        document.getElementById('fpOtpCode')?.focus();
      } catch {
        showFpAlert('Network error. Please try again.');
      } finally {
        btn.disabled = false;
        if (txt) txt.textContent = 'Send OTP / Reset Code';
      }
    });
    document.getElementById('fpResendBtn')?.addEventListener('click', async () => {
      const identifier = document.getElementById('fpIdentifier').value.trim();
      if (!identifier) return;
      try {
        const { ok, data } = await requestModalPasswordReset(identifier);
        showFpAlert(data.message || 'Code sent.', !(ok && data.success));
        startFpCooldown(data.cooldown_remaining || 60);
      } catch {
        showFpAlert('Network error while resending code.');
      }
    });
    document.getElementById('fpStep2Form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const identifier = document.getElementById('fpIdentifier').value.trim();
      const otpCode = document.getElementById('fpOtpCode').value.trim();
      const newPassword = document.getElementById('fpNewPassword').value;
      const confirmPassword = document.getElementById('fpConfirmPassword').value;

      if (!/^\d{6}$/.test(otpCode)) return showFpAlert('Please enter the 6-digit verification code.');
      if (newPassword !== confirmPassword) return showFpAlert('Passwords do not match.');
      if (loginType === 'staff' && (newPassword.length < 8 || !/[A-Z]/.test(newPassword) || !/\d/.test(newPassword))) {
        return showFpAlert('Staff passwords require min 8 characters, 1 uppercase letter, and 1 number.');
      }
      if (newPassword.length < 6) return showFpAlert('Password must be at least 6 characters.');

      const btn = document.getElementById('fpResetBtn');
      btn.disabled = true;
      btn.textContent = 'Resetting...';
      try {
        const res = await fetch('api/forgot_password.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': MODAL_CSRF_TOKEN
          },
          body: JSON.stringify({
            action: 'complete_reset',
            identifier,
            login_type: loginType,
            otp_code: otpCode,
            new_password: newPassword,
            confirm_password: confirmPassword,
            csrf_token: MODAL_CSRF_TOKEN
          })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
          return showFpAlert(data.message || 'Could not reset password.');
        }
        showToast(data.message || 'Password updated!');
        closeForgotPassword();
        document.getElementById('loginIdentifier').value = identifier;
        document.getElementById('loginPassword').value = '';
        document.getElementById('loginPassword').focus();
      } catch {
        showFpAlert('Network error. Please try again.');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Reset Password';
      }
    });
    function setLoginType(type) {
      loginType = type;
      if (isRegisterMode) toggleRegister();
      const ts = document.getElementById('tabStudent');
      const tf = document.getElementById('tabStaff');
      if (ts) ts.className = type === 'student'
        ? 'py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200'
        : 'py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200';
      if (tf) tf.className = type === 'staff'
        ? 'py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200'
        : 'py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200';
      const idInp = document.getElementById('loginIdentifier');
      if (idInp) idInp.placeholder = type === 'staff' ? 'admin@pyqlab.in' : 'student@pyqlab.in';
    }
    function toggleRegister() {
      isRegisterMode = !isRegisterMode;
      document.getElementById('loginForm')?.classList.toggle('hidden', isRegisterMode);
      document.getElementById('registerForm')?.classList.toggle('hidden', !isRegisterMode);
      document.getElementById('loginTabs')?.classList.toggle('hidden', isRegisterMode);
      const lbl = document.getElementById('authToggleLabel');
      const btn = document.getElementById('authToggleBtn');
      if (lbl) lbl.textContent = isRegisterMode ? 'Already registered?' : 'New to PYQLAB?';
      if (btn) btn.textContent = isRegisterMode ? 'Back to Login' : 'Sign Up';
    }

    document.getElementById('loginForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const res = await apiFetch('auth/login', {
          method: 'POST',
          body: {
            identifier: document.getElementById('loginIdentifier').value.trim(),
            password: document.getElementById('loginPassword').value,
            login_type: loginType,
          }
        });
        Auth.setSession(res.token, res.user);
        showToast(`Welcome back, ${res.user.full_name}!`);
        setTimeout(() => {
          window.location.href = res.redirect || (res.user.role_slug === 'student' ? <?= json_encode(BASE_URL . '/student.php') ?> : <?= json_encode(ADMIN_URL . '/dashboard.php') ?>);
        }, 300);
      } catch (err) { showToast(err.message, 'error'); }
    });

    function showRegAlert(message, isError = true) {
      const box = document.getElementById('modalRegInlineAlert');
      if (!box) return;
      box.textContent = message;
      box.className = `rounded-xl px-3 py-2 text-xs font-semibold ${isError
        ? 'bg-red-50 border border-red-200 text-red-700'
        : 'bg-emerald-50 border border-emerald-200 text-emerald-800'}`;
    }

    document.getElementById('registerForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fullName = document.getElementById('modalRegName').value.trim();
      const email = document.getElementById('modalRegEmail').value.trim();
      const password = document.getElementById('modalRegPassword').value;
      const confirmPassword = document.getElementById('modalRegConfirmPassword').value;
      const referralCode = (document.getElementById('modalRegReferralCode')?.value || '').trim();
      const btn = document.getElementById('modalRegSubmitBtn');
      document.getElementById('modalRegInlineAlert')?.classList.add('hidden');
      if (password.length < 6) return showRegAlert('Password must be at least 6 characters.');
      if (password !== confirmPassword) return showRegAlert('Passwords do not match.');

      btn.disabled = true;
      btn.textContent = 'Creating Account...';
      try {
        const response = await fetch('api/register.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': MODAL_CSRF_TOKEN },
          body: JSON.stringify({
            full_name: fullName,
            email,
            password,
            confirm_password: confirmPassword,
            referral_code: referralCode,
            csrf_token: MODAL_CSRF_TOKEN
          }),
        });
        const data = await response.json();
        if (!response.ok || data.status !== 'success') throw new Error(data.message || data.error || 'Registration failed.');
        if (data.token && data.user) Auth.setSession(data.token, data.user);
        showRegAlert(data.message || 'Account created!', false);
        showToast(data.message || 'Account created!');
        setTimeout(() => { window.location.href = data.redirect || <?= json_encode(BASE_URL . '/student.php') ?>; }, 450);
      } catch (err) {
        showRegAlert(err.message || 'Registration failed.');
        showToast(err.message || 'Registration failed.', 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Create Free Account';
      }
    });
  </script>
</body>
</html>
