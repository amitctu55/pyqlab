<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'My Profile & Password — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  (function loadProfilePage() {
    const u = Auth.getUser();
    document.getElementById('pageRoot').innerHTML = `
      <h1 class="text-2xl font-extrabold text-navy mb-6">My Admin Profile &amp; Security</h1>
      <form id="adminProfileForm" class="bg-white p-6 rounded-xl border border-slate-200 max-w-xl space-y-4 text-sm">
        <div>
          <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Full Name</label>
          <input id="profName" required value="${escapeHtml(u.full_name)}" class="w-full border rounded-lg p-2.5">
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Email</label>
            <input id="profEmail" type="email" required value="${escapeHtml(u.email)}" class="w-full border rounded-lg p-2.5">
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Phone</label>
            <input id="profPhone" value="${escapeHtml(u.phone || '')}" class="w-full border rounded-lg p-2.5">
          </div>
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">New Password (optional)</label>
            <input id="profPwd" type="password" minlength="6" placeholder="••••••••" class="w-full border rounded-lg p-2.5">
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Confirm New Password</label>
            <input id="profPwdConfirm" type="password" minlength="6" placeholder="••••••••" class="w-full border rounded-lg p-2.5">
          </div>
        </div>
        <button class="px-6 py-2.5 rounded-lg bg-saffron hover:bg-orange-600 text-white font-bold">Update My Profile</button>
      </form>
    `;
    adminProfileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (profPwd.value && profPwd.value !== profPwdConfirm.value) {
        return showToast('New passwords do not match!', 'error');
      }
      try {
        const res = await adminFetch('profile/save', {
          method: 'POST',
          body: { full_name: profName.value.trim(), email: profEmail.value.trim(), phone: profPhone.value.trim(), new_password: profPwd.value }
        });
        Auth.setSession(Auth.getToken(), res.user);
        document.getElementById('adminUserName').textContent = res.user.full_name;
        profPwd.value = ''; profPwdConfirm.value = '';
        showToast('Admin profile updated!');
      } catch (err) { showToast(err.message, 'error'); }
    });
  })();
</script>
