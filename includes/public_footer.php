  <!-- 7. Deep Midnight Navy Footer -->
  <footer id="contact-us" class="bg-[#081833] text-white mt-auto py-12 lg:py-16">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-10">

        <!-- Col 1: Inverted Brand Logo + 2-Line Muted Tagline -->
        <div class="space-y-3">
          <a href="index.php" class="inline-flex items-center gap-2.5">
            <span class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#0F2952] via-[#0284C7] to-[#1EC8F5] text-white font-extrabold text-sm flex items-center justify-center tracking-tight">
              PQ
            </span>
            <span class="font-wordmark text-xl font-extrabold tracking-wider uppercase">
              <span class="text-white">PYQ</span><span class="text-[#1EC8F5]">LAB</span>
            </span>
          </a>
          <p class="text-xs text-[#94A3B8] leading-relaxed max-w-xs">
            High-trust bilingual PYQ practice, real CBT mock tests, and personal mentorship for India's top civil services &amp; NET exams.
          </p>
        </div>

        <!-- Col 2: Course Bundles -->
        <div>
          <h4 class="text-sm font-bold text-white mb-3">Course Bundles</h4>
          <ul class="space-y-2 text-xs text-[#94A3B8]">
            <li><a href="index.php#courses" class="hover:text-white smooth-200">UPSC Module</a></li>
            <li><a href="index.php#courses" class="hover:text-white smooth-200">UPPSC Bundle</a></li>
            <li><a href="index.php#courses" class="hover:text-white smooth-200">BPSC Prelims</a></li>
            <li><a href="index.php#courses" class="hover:text-white smooth-200">UGC NET Humanities</a></li>
          </ul>
        </div>

        <!-- Col 3: Practice -->
        <div>
          <h4 class="text-sm font-bold text-white mb-3">Practice</h4>
          <ul class="space-y-2 text-xs text-[#94A3B8]">
            <li><a href="index.php#passPlansSection" class="hover:text-white smooth-200">Year-Wise Test Series</a></li>
            <li><a href="index.php#courses" class="hover:text-white smooth-200">Previous Year Papers</a></li>
            <li><a href="index.php#mentors" class="hover:text-white smooth-200">Mentor Guidance Lab</a></li>
          </ul>
        </div>

        <!-- Col 4: Languages & Contact -->
        <div class="space-y-3">
          <h4 class="text-sm font-bold text-white mb-3">Languages</h4>
          <p class="text-xs text-[#94A3B8] leading-relaxed">
            English, हिंदी (Hindi), বাংলা, मराठी, தமிழ், తెలుగు, ಕನ್ನಡ, ગુજરાતી
          </p>
          <div class="pt-2 text-xs text-[#94A3B8] space-y-1">
            <div id="footerEmail"><?= htmlspecialchars($cms['contact_email'] ?? 'support@pyqlab.in', ENT_QUOTES, 'UTF-8') ?></div>
            <div id="footerPhone"><?= htmlspecialchars($cms['contact_phone'] ?? '+91 98765 43210', ENT_QUOTES, 'UTF-8') ?></div>
          </div>
        </div>
      </div>

      <div class="mt-10 pt-6 border-t border-white/10 flex flex-wrap items-center justify-between gap-4 text-xs text-[#94A3B8]">
        <span>&copy; <?= date('Y') ?> PYQLAB. All rights reserved.</span>
        <span>Built for serious Govt Exam Aspirants.</span>
      </div>
    </div>
  </footer>

  <script src="assets/js/api.js"></script>
  <script>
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

    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const mobileNavDrawer = document.getElementById('mobileNavDrawer');
    const hamburgerIcon = document.getElementById('hamburgerIcon');
    const closeIcon = document.getElementById('closeIcon');
    mobileMenuBtn?.addEventListener('click', () => {
      const expanded = mobileMenuBtn.getAttribute('aria-expanded') === 'true';
      mobileMenuBtn.setAttribute('aria-expanded', String(!expanded));
      mobileNavDrawer.classList.toggle('hidden', expanded);
      hamburgerIcon.classList.toggle('hidden', !expanded);
      closeIcon.classList.toggle('hidden', expanded);
    });
    document.querySelectorAll('.mobile-nav-link').forEach(link => {
      link.addEventListener('click', () => {
        mobileMenuBtn?.setAttribute('aria-expanded', 'false');
        mobileNavDrawer?.classList.add('hidden');
        hamburgerIcon?.classList.remove('hidden');
        closeIcon?.classList.add('hidden');
      });
    });
  </script>
</body>
</html>
