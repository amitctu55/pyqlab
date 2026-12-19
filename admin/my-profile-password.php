<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('dashboard.view');
$pageTitle = 'My Profile & Password — PYQLAB Admin';
$activeNav = 'my-profile-password.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">My Profile &amp; Security</h1>
    <p class="mt-0.5 text-sm text-slate-600">Manage your admin account details, avatar, and password security.</p>
  </div>
  <a href="staff-profile.php?id=<?= (int) $adminUser['id'] ?>" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900">
    View Full Workspace &amp; Permissions &rarr;
  </a>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
  <!-- Left Card: Account Profile -->
  <form id="profile-form" data-lock-form="true" data-lock-label="✎ Edit Profile" class="space-y-4 rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm lg:col-span-6">
    <div class="flex items-center justify-between border-b border-slate-100 pb-4">
      <div class="flex items-center gap-3.5">
        <img id="prof-avatar-img" src="../assets/images/favicon.png" alt="Avatar" class="h-14 w-14 rounded-full border border-emerald-200 object-cover" />
        <div>
          <h2 class="text-base font-extrabold text-navy">Account Profile</h2>
          <span id="prof-role-badge" class="mt-0.5 inline-block rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-extrabold text-navy">Super Admin</span>
        </div>
      </div>
      <label class="cursor-pointer rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-navy hover:bg-emerald-50">
        Upload Avatar
        <input id="prof-avatar-file" type="file" accept="image/*" class="hidden" />
      </label>
    </div>

    <div class="space-y-3 text-xs">
      <div>
        <label class="mb-1 block font-bold uppercase tracking-wide text-slate-500">Full Name *</label>
        <input id="prof-name" required class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label class="mb-1 block font-bold uppercase tracking-wide text-slate-500">Email *</label>
        <input id="prof-email" type="email" required class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label class="mb-1 block font-bold uppercase tracking-wide text-slate-500">Phone</label>
        <input id="prof-phone" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-navy" placeholder="+91 98XXXXXXXX" />
      </div>
    </div>

    <div class="pt-2">
      <button type="submit" class="rounded-xl bg-navy px-5 py-2.5 text-xs font-bold text-white hover:bg-emerald-900">
        Update Profile
      </button>
    </div>
  </form>

  <!-- Right Card: Security & Password -->
  <div class="space-y-5 lg:col-span-6">
    <form id="password-form" class="space-y-4 rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <div class="border-b border-slate-100 pb-3">
        <h2 class="text-base font-extrabold text-navy">Security &amp; Password</h2>
        <p class="text-xs text-slate-500">Use a strong password with uppercase, numbers, and symbols.</p>
      </div>

      <div class="space-y-3 text-xs">
        <div>
          <label class="mb-1 block font-bold uppercase tracking-wide text-slate-500">Current Password *</label>
          <input id="pwd-current" type="password" required placeholder="••••••••" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block font-bold uppercase tracking-wide text-slate-500">New Password *</label>
          <input id="pwd-new" type="password" required minlength="6" oninput="updatePwdStrength()" placeholder="Minimum 6 characters" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-navy" />
          <div class="mt-2 flex items-center gap-2">
            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
              <div id="pwd-strength-bar" class="h-full w-0 rounded-full bg-red-500 transition-all"></div>
            </div>
            <span id="pwd-strength-label" class="text-[11px] font-bold text-slate-400">Enter password</span>
          </div>
        </div>
        <div>
          <label class="mb-1 block font-bold uppercase tracking-wide text-slate-500">Confirm New Password *</label>
          <input id="pwd-confirm" type="password" required minlength="6" placeholder="Re-enter new password" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-navy" />
        </div>
      </div>

      <div class="pt-1">
        <button type="submit" class="rounded-xl bg-saffron px-5 py-2.5 text-xs font-bold text-white hover:bg-orange-600">
          Update Password
        </button>
      </div>
    </form>

    <!-- Last Login & Active Session Info -->
    <div class="rounded-2xl border border-emerald-950/10 bg-emerald-50/50 p-5 text-xs">
      <h3 class="font-extrabold text-navy">Last Login &amp; Active Session</h3>
      <div class="mt-2.5 space-y-1.5 text-slate-600">
        <div class="flex justify-between"><span>Session Status</span><span class="font-bold text-emerald-700">Active (CSRF + JWT Protected)</span></div>
        <div class="flex justify-between"><span>Browser / Client</span><span id="session-ua" class="max-w-xs truncate font-semibold text-slate-800"></span></div>
        <div class="flex justify-between"><span>Last Checked</span><span id="session-time" class="font-semibold text-slate-800"></span></div>
      </div>
    </div>
  </div>
</div>

<script>
function updatePwdStrength() {
  const val = document.getElementById('pwd-new').value || '';
  let score = 0;
  if (val.length >= 6) score++;
  if (val.length >= 10) score++;
  if (/[A-Z]/.test(val) && /[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;

  const bar = document.getElementById('pwd-strength-bar');
  const lbl = document.getElementById('pwd-strength-label');
  const levels = [
    { w: '0%', cls: 'bg-slate-200', txt: 'Enter password' },
    { w: '25%', cls: 'bg-red-500', txt: 'Weak' },
    { w: '50%', cls: 'bg-amber-500', txt: 'Fair' },
    { w: '75%', cls: 'bg-blue-500', txt: 'Good' },
    { w: '100%', cls: 'bg-emerald-600', txt: 'Strong' },
  ];
  const lv = val.length === 0 ? levels[0] : levels[Math.max(1, score)];
  bar.style.width = lv.w;
  bar.className = `h-full rounded-full transition-all ${lv.cls}`;
  lbl.textContent = lv.txt;
}

document.getElementById('prof-avatar-file').addEventListener('change', async (e) => {
  const file = e.target.files[0];
  if (!file) return;
  try {
    const fd = new FormData();
    fd.append('image', file);
    const res = await fetch('../api/admin_actions.php?action=upload', {
      method: 'POST',
      headers: { Authorization: `Bearer ${Auth.getToken()}`, 'X-CSRF-Token': CSRF_TOKEN },
      body: fd,
    }).then(r => r.json());
    if (!res.success) throw new Error(res.error || 'Upload failed');
    document.getElementById('prof-avatar-img').src = resolveAssetUrl(res.url);
    showToast('Avatar uploaded');
  } catch (err) { showToast(err.message, true); }
});

document.getElementById('profile-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    const res = await adminFetch('profile/save', {
      method: 'POST',
      body: JSON.stringify({
        full_name: document.getElementById('prof-name').value.trim(),
        email: document.getElementById('prof-email').value.trim(),
        phone: document.getElementById('prof-phone').value.trim(),
      }),
    });
    Auth.setSession(Auth.getToken(), res.user);
    const hdrName = document.getElementById('adminUserName');
    if (hdrName) hdrName.textContent = res.user.full_name;
    if (window.EditLock) window.EditLock.lock(document.getElementById('profile-form'));
    showToast('Profile updated');
  } catch (err) { showToast(err.message, true); }
});

document.getElementById('password-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const newPwd = document.getElementById('pwd-new').value;
  const confPwd = document.getElementById('pwd-confirm').value;
  if (newPwd !== confPwd) {
    return showToast('New passwords do not match!', true);
  }
  try {
    await adminFetch('profile/save', {
      method: 'POST',
      body: JSON.stringify({
        full_name: document.getElementById('prof-name').value.trim(),
        email: document.getElementById('prof-email').value.trim(),
        phone: document.getElementById('prof-phone').value.trim(),
        current_password: document.getElementById('pwd-current').value,
        new_password: newPwd,
      }),
    });
    document.getElementById('pwd-current').value = '';
    document.getElementById('pwd-new').value = '';
    document.getElementById('pwd-confirm').value = '';
    updatePwdStrength();
    showToast('Password updated successfully');
  } catch (err) { showToast(err.message, true); }
});

document.addEventListener('DOMContentLoaded', () => {
  const u = Auth.getUser() || {};
  document.getElementById('prof-name').value = u.full_name || '';
  document.getElementById('prof-email').value = u.email || '';
  document.getElementById('prof-phone').value = u.phone || '';
  document.getElementById('prof-role-badge').textContent = u.role_name || 'Super Admin';
  document.getElementById('session-ua').textContent = navigator.platform || 'Web Browser';
  document.getElementById('session-time').textContent = new Date().toLocaleString('en-IN');
});
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
