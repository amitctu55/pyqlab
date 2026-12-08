<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'RBAC & Staff — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  async function loadRbacPage() {
    const res = await adminFetch('rbac');
    let selectedRole = res.roles[1] ? res.roles[1].id : res.roles[0].id;
    const render = (roleId) => {
      const assigned = res.role_permissions[roleId] || [];
      document.getElementById('pageRoot').innerHTML = `
        <h1 class="text-2xl font-extrabold text-navy mb-6">RBAC Permission Matrix &amp; Staff</h1>
        <div class="grid lg:grid-cols-12 gap-6">
          <div class="lg:col-span-7 bg-white p-5 rounded-xl border border-slate-200">
            <div class="flex items-center justify-between mb-4">
              <h3 class="font-bold text-navy">Permission Matrix</h3>
              <select id="rbacRoleSelect" class="border rounded-lg p-2 text-sm">
                ${res.roles.map(r => `<option value="${r.id}" ${r.id == roleId ? 'selected' : ''}>${escapeHtml(r.name)}</option>`).join('')}
              </select>
            </div>
            <div class="grid sm:grid-cols-2 gap-2 max-h-80 overflow-y-auto text-xs mb-4">
              ${res.permissions.map(p => `
                <label class="flex items-center gap-2 p-2 rounded border border-slate-100 hover:bg-slate-50">
                  <input type="checkbox" class="rbac-perm-cb" value="${p.id}" ${assigned.includes(p.id) ? 'checked' : ''} ${roleId == 1 ? 'disabled' : ''}>
                  <span><strong class="text-navy">${escapeHtml(p.slug)}</strong><br><span class="text-slate-500">${escapeHtml(p.description)}</span></span>
                </label>
              `).join('')}
            </div>
            ${roleId != 1 ? `<button onclick="saveRolePerms(${roleId})" class="px-4 py-2 rounded-lg bg-navy text-white text-sm font-bold">Save Permissions</button>` : '<div class="text-xs text-amber-700">Super Admin has unrestricted access.</div>'}
          </div>

          <div class="lg:col-span-5 bg-white p-5 rounded-xl border border-slate-200">
            <h3 class="font-bold text-navy mb-3">Staff &amp; User Accounts</h3>
            <div class="space-y-2 max-h-60 overflow-y-auto text-xs mb-4">
              ${res.staff.map(u => `
                <div class="flex items-center justify-between p-2 border rounded-lg gap-2">
                  <div class="min-w-0">
                    <div class="font-semibold text-navy truncate">${escapeHtml(u.full_name)}</div>
                    <div class="text-slate-500 truncate">${escapeHtml(u.email)} • ${escapeHtml(u.role_name)}</div>
                  </div>
                  <div class="flex gap-1 shrink-0">
                    <button onclick="resetStaffPwd(${u.id})" class="px-2 py-1 rounded bg-slate-100 text-navy text-[11px] font-bold">Reset Pass</button>
                    <button onclick="toggleUser(${u.id}, '${u.status === 'active' ? 'suspended' : 'active'}')"
                      class="px-2 py-1 rounded text-[11px] font-bold ${u.status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'}">
                      ${u.status}
                    </button>
                  </div>
                </div>
              `).join('')}
            </div>
            <form id="newStaffForm" class="space-y-2 text-xs border-t pt-3">
              <div class="font-bold text-navy">Create Staff Account</div>
              <input id="stName" required class="w-full border rounded p-2" placeholder="Full Name">
              <input id="stEmail" type="email" required class="w-full border rounded p-2" placeholder="Email">
              <select id="stRole" class="w-full border rounded p-2">${res.roles.filter(r => r.slug !== 'student').map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('')}</select>
              <button class="w-full py-2 rounded bg-saffron text-white font-bold">Create Staff</button>
            </form>
          </div>
        </div>
      `;
      document.getElementById('rbacRoleSelect').addEventListener('change', (e) => render(Number(e.target.value)));
      document.getElementById('newStaffForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          await adminFetch('staff', { method: 'POST', body: { full_name: stName.value, email: stEmail.value, role_id: stRole.value } });
          showToast('Staff account created (Password: Password@123)');
          loadRbacPage();
        } catch (err) { showToast(err.message, 'error'); }
      });
    };
    render(selectedRole);
  }
  async function saveRolePerms(roleId) {
    const ids = Array.from(document.querySelectorAll('.rbac-perm-cb:checked')).map(c => Number(c.value));
    await adminFetch('rbac/permissions', { method: 'POST', body: { role_id: roleId, permission_ids: ids } });
    showToast('Role permissions updated!');
  }
  async function toggleUser(userId, status) {
    await adminFetch('staff/status', { method: 'POST', body: { user_id: userId, status } });
    showToast(`User status updated to ${status}`);
    loadRbacPage();
  }
  async function resetStaffPwd(userId) {
    await adminFetch('staff/reset-password', { method: 'POST', body: { user_id: userId, new_password: 'Password@123' } });
    showToast('Password reset to Password@123');
  }
  loadRbacPage();
</script>
