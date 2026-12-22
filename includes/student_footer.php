    </main>
  </div>

  <!-- Shared Mentor Guidance Modal -->
  <div id="stuMentorModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
      <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex justify-between items-center">
        <h3 class="text-lg font-extrabold text-[#0F3D2E]">Ask Your Course Mentor</h3>
        <button type="button" onclick="document.getElementById('stuMentorModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-600 font-bold">&times;</button>
      </div>
      <form id="stuMentorForm" class="p-6 space-y-3 text-sm">
        <select id="smCourse" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
          <option value="UPSC">UPSC Mentor (Dr. Raghavendra Kulkarni)</option>
          <option value="UPPSC">UPPSC Mentor (Anjali Srivastava)</option>
          <option value="BPSC">BPSC Mentor (Vivek Kumar Jha)</option>
          <option value="UGC NET">UGC NET Mentor (Prof. Nandini Chatterjee)</option>
        </select>
        <textarea id="smQuery" required rows="3" class="w-full border border-slate-200 rounded-xl p-2.5" placeholder="Describe your PYQ doubt or strategy question..."></textarea>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-bold transition">Send to Mentor</button>
      </form>
    </div>
  </div>

  <script src="assets/js/api.js"></script>
  <script>
    function toggleDesktopSidebar() {
      const sb = document.getElementById('portalSidebar');
      const icon = document.getElementById('collapseIcon');
      sb?.classList.toggle('sidebar-collapsed');
      icon?.classList.toggle('rotate-180');
    }
    function openStudentSidebar() {
      document.getElementById('portalSidebar')?.classList.remove('-translate-x-full');
      document.getElementById('mobileBackdrop')?.classList.remove('hidden');
    }
    function closeStudentSidebar() {
      document.getElementById('portalSidebar')?.classList.add('-translate-x-full');
      document.getElementById('mobileBackdrop')?.classList.add('hidden');
    }
    function logoutStudentPortal() {
      if (typeof Auth !== 'undefined') Auth.clear();
      localStorage.removeItem('pyq_token');
      localStorage.removeItem('pyq_user');
      window.location.href = 'logout.php';
    }
    document.getElementById('stuMentorForm')?.addEventListener('submit', (e) => {
      e.preventDefault();
      const course = document.getElementById('smCourse').value;
      document.getElementById('stuMentorModal').classList.add('hidden');
      document.getElementById('smQuery').value = '';
      if (typeof showToast === 'function') showToast(`Your question has been routed to the ${course} Mentor!`);
    });
  </script>
  <script src="assets/js/pyqlab-pagination.js"></script>
</body>
</html>
