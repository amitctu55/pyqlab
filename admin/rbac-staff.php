<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('rbac.view');
$pageTitle = 'RBAC & Staff — PYQLAB Admin';
$activeNav = 'rbac-staff.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">RBAC &amp; Staff Management</h1>
    <p class="mt-0.5 text-sm text-slate-600">Manage staff accounts, role assignments, and module-level access permissions.</p>
  </div>
  <button id="add-staff-btn" type="button" onclick="openStaffModal()" class="hidden rounded-xl bg-saffron px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-orange-600">
    + Add Staff Member
  </button>
</div>

<!-- Tabs -->
<div class="mb-5 flex items-center gap-2 border-b border-slate-200 pb-3">
  <button id="tab-staff" type="button" onclick="switchRbacTab('staff')" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white">Staff Directory</button>
  <button id="tab-matrix" type="button" onclick="switchRbacTab('matrix')" class="rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy">Roles &amp; Permissions</button>
</div>

<!-- Tab 1: Staff Directory -->
<section id="panel-staff" class="rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4">
    <input id="staff-search" type="text" placeholder="Search staff by name, email, or role..." oninput="renderStaffTable()"
      class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy sm:w-72" />
    <span id="staff-count-badge" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">0 Accounts</span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
        <tr>
          <th class="px-4 py-3">Name &amp; Avatar</th>
          <th class="px-4 py-3">Email</th>
          <th class="px-4 py-3">Assigned Role</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3">Last Login</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody id="staff-tbody" class="divide-y divide-slate-100"></tbody>
    </table>
  </div>
</section>

<!-- Tab 2: Roles & Permissions Matrix -->
<section id="panel-matrix" class="hidden rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
    <div>
      <h2 class="text-base font-extrabold text-navy">Roles &amp; Permissions Matrix</h2>
      <p class="text-xs text-slate-500">Select a role to configure module-level View, Create/Edit, and Delete permissions.</p>
    </div>
    <div class="flex items-center gap-2">
      <select id="rbac-role-select" onchange="renderPermissionsMatrix()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-navy outline-none focus:border-navy"></select>
      <button id="save-perms-btn" type="button" onclick="saveRolePermissions()" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900">
        Save Permissions
      </button>
    </div>
  </div>
  <div id="matrix-notice" class="mb-4 hidden rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-800">
    Super Admin has unrestricted system access and cannot be modified.
  </div>
  <div id="permissions-grid" class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"></div>
</section>

<!-- Add / Edit Staff Modal -->
<div id="staff-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="staff-modal-title" class="text-lg font-extrabold text-navy">Add Staff Member</h3>
      <button type="button" onclick="closeStaffModal()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>
    <form id="staff-form" class="space-y-3 text-xs">
      <input type="hidden" id="st-id" value="0" />
      <div>
        <label class="mb-1 block font-bold text-slate-700">Full Name *</label>
        <input id="st-name" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" placeholder="e.g. Priya Verma" />
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Email *</label>
        <input id="st-email" type="email" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" placeholder="staff@pyqlab.in" />
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Phone</label>
        <input id="st-phone" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" placeholder="+91 98XXXXXXXX" />
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Assigned Role *</label>
        <select id="st-role" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-navy"></select>
      </div>
      <div id="st-password-wrap">
        <label class="mb-1 block font-bold text-slate-700">Initial Password</label>
        <input id="st-password" type="text" value="Password@123" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeStaffModal()" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">Cancel</button>
        <button type="submit" class="rounded-xl bg-saffron px-4 py-2 font-bold text-white hover:bg-orange-600">Save Staff</button>
      </div>
    </form>
  </div>
</div>

<script>
let rbacState = {
  roles: [],
  permissions: [],
  rolePermissions: {},
  staff: [],
  activeTab: 'staff',
  canEdit: false,
};

function switchRbacTab(tab) {
  rbacState.activeTab = tab;
  document.getElementById('panel-staff').classList.toggle('hidden', tab !== 'staff');
  document.getElementById('panel-matrix').classList.toggle('hidden', tab !== 'matrix');
  document.getElementById('tab-staff').className = tab === 'staff'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy';
  document.getElementById('tab-matrix').className = tab === 'matrix'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy';
}

async function loadRbac() {
  const res = await adminFetch('rbac');
  rbacState.roles = res.roles || [];
  rbacState.permissions = res.permissions || [];
  rbacState.rolePermissions = res.role_permissions || {};
  rbacState.staff = res.staff || [];

  const roleSel = document.getElementById('rbac-role-select');
  const prevRole = roleSel.value;
  roleSel.innerHTML = rbacState.roles.map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('');
  if (prevRole && [...roleSel.options].some(o => o.value === prevRole)) roleSel.value = prevRole;
  else if (rbacState.roles[1]) roleSel.value = String(rbacState.roles[1].id);

  renderStaffTable();
  renderPermissionsMatrix();
}

function getInitials(name) {
  return (name || 'U').split(/\s+/).filter(Boolean).slice(0, 2).map(p => p[0].toUpperCase()).join('');
}

function renderStaffTable() {
  const q = (document.getElementById('staff-search').value || '').trim().toLowerCase();
  const rows = rbacState.staff.filter(u => {
    if (u.role_slug === 'student') return false;
    if (!q) return true;
    return [u.full_name, u.email, u.role_name].join(' ').toLowerCase().includes(q);
  });
  document.getElementById('staff-count-badge').textContent = `${rows.length} Accounts`;

  const tbody = document.getElementById('staff-tbody');
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-10 text-center text-xs text-slate-400">No matching staff accounts.</td></tr>';
    return;
  }

  tbody.innerHTML = rows.map(u => {
    const active = u.status === 'active';
    const actions = rbacState.canEdit ? `
      <div class="flex justify-end gap-1.5">
        <a href="staff-profile.php?id=${Number(u.id)}" class="rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-1 text-[11px] font-bold text-navy hover:bg-emerald-100">View Profile</a>
        <button type="button" onclick="openStaffModal(${Number(u.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-navy hover:bg-emerald-50">Edit</button>
        <button type="button" onclick="resetStaffPwd(${Number(u.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-200">Reset Pass</button>
        <button type="button" onclick="toggleStaffStatus(${Number(u.id)}, '${active ? 'suspended' : 'active'}')" class="rounded-lg px-2.5 py-1 text-[11px] font-bold ${active ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'}">
          ${active ? 'Deactivate' : 'Activate'}
        </button>
      </div>` : `<a href="staff-profile.php?id=${Number(u.id)}" class="rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-navy">View Profile</a>`;

    return `
      <tr class="hover:bg-slate-50/70">
        <td class="px-4 py-3">
          <div class="flex items-center gap-2.5">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-extrabold text-navy">${escapeHtml(getInitials(u.full_name))}</span>
            <div>
              <a href="staff-profile.php?id=${Number(u.id)}" class="font-bold text-navy hover:underline">${escapeHtml(u.full_name)}</a>
              <div class="text-[11px] text-slate-400">${escapeHtml(u.phone || '—')}</div>
            </div>
          </div>
        </td>
        <td class="px-4 py-3 text-slate-600">${escapeHtml(u.email)}</td>
        <td class="px-4 py-3"><span class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-navy">${escapeHtml(u.role_name)}</span></td>
        <td class="px-4 py-3">
          <span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ${active ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'}">
            ${active ? 'Active' : 'Suspended'}
          </span>
        </td>
        <td class="px-4 py-3 text-[11px] text-slate-500">${escapeHtml(u.last_login_at || 'Never')}</td>
        <td class="px-4 py-3 text-right">${actions}</td>
      </tr>`;
  }).join('');
}

function renderPermissionsMatrix() {
  const roleId = Number(document.getElementById('rbac-role-select').value || 1);
  const assigned = rbacState.rolePermissions[roleId] || [];
  const isSuper = roleId === 1;
  document.getElementById('matrix-notice').classList.toggle('hidden', !isSuper);
  document.getElementById('save-perms-btn').disabled = isSuper || !rbacState.canEdit;
  document.getElementById('save-perms-btn').classList.toggle('opacity-50', isSuper || !rbacState.canEdit);

  const grouped = {};
  rbacState.permissions.forEach(p => {
    const mod = p.module || 'general';
    if (!grouped[mod]) grouped[mod] = [];
    grouped[mod].push(p);
  });

  document.getElementById('permissions-grid').innerHTML = Object.entries(grouped).map(([mod, perms]) => `
    <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4">
      <div class="mb-2.5 flex items-center justify-between border-b border-slate-200 pb-2">
        <span class="text-xs font-extrabold uppercase tracking-wide text-navy">${escapeHtml(mod)}</span>
        <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold text-slate-500">${perms.length}</span>
      </div>
      <div class="space-y-2 text-xs">
        ${perms.map(p => `
          <label class="flex cursor-pointer items-start gap-2 rounded-lg bg-white p-2 ring-1 ring-slate-100 hover:ring-emerald-700/20">
            <input type="checkbox" class="rbac-perm-cb mt-0.5 h-4 w-4 rounded border-slate-300 text-navy" value="${p.id}" ${assigned.includes(p.id) ? 'checked' : ''} ${isSuper || !rbacState.canEdit ? 'disabled' : ''} />
            <div>
              <div class="font-bold text-slate-800">${escapeHtml(p.slug)}</div>
              <div class="text-[11px] text-slate-500">${escapeHtml(p.description || '')}</div>
            </div>
          </label>
        `).join('')}
      </div>
    </div>
  `).join('');
}

async function saveRolePermissions() {
  const roleId = Number(document.getElementById('rbac-role-select').value);
  const ids = Array.from(document.querySelectorAll('.rbac-perm-cb:checked')).map(cb => Number(cb.value));
  try {
    await adminFetch('rbac/permissions', { method: 'POST', body: JSON.stringify({ role_id: roleId, permission_ids: ids }) });
    showToast('Role permissions updated');
    await loadRbac();
  } catch (err) { showToast(err.message, true); }
}

function openStaffModal(id = 0) {
  const u = id ? rbacState.staff.find(s => Number(s.id) === Number(id)) : null;
  document.getElementById('staff-modal-title').textContent = u ? 'Edit Staff Member' : 'Add Staff Member';
  document.getElementById('st-id').value = u ? u.id : 0;
  document.getElementById('st-name').value = u ? u.full_name : '';
  document.getElementById('st-email').value = u ? u.email : '';
  document.getElementById('st-phone').value = u ? (u.phone || '') : '';
  document.getElementById('st-password-wrap').classList.toggle('hidden', !!u);

  const roleSel = document.getElementById('st-role');
  roleSel.innerHTML = rbacState.roles.filter(r => r.slug !== 'student').map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('');
  if (u) roleSel.value = String(u.role_id);

  const m = document.getElementById('staff-modal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}

function closeStaffModal() {
  const m = document.getElementById('staff-modal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}

document.getElementById('staff-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = Number(document.getElementById('st-id').value || 0);
  const payload = {
    id,
    full_name: document.getElementById('st-name').value.trim(),
    email: document.getElementById('st-email').value.trim(),
    phone: document.getElementById('st-phone').value.trim(),
    role_id: Number(document.getElementById('st-role').value),
  };
  if (!id) payload.password = document.getElementById('st-password').value || 'Password@123';

  try {
    await adminFetch(id ? 'staff/update' : 'staff', { method: 'POST', body: JSON.stringify(payload) });
    closeStaffModal();
    showToast(id ? 'Staff updated' : 'Staff account created');
    await loadRbac();
  } catch (err) { showToast(err.message, true); }
});

async function toggleStaffStatus(userId, status) {
  try {
    await adminFetch('staff/status', { method: 'POST', body: JSON.stringify({ user_id: userId, status }) });
    showToast(`Account marked ${status}`);
    await loadRbac();
  } catch (err) { showToast(err.message, true); }
}

async function resetStaffPwd(userId) {
  try {
    await adminFetch('staff/reset-password', { method: 'POST', body: JSON.stringify({ user_id: userId, new_password: 'Password@123' }) });
    showToast('Password reset to Password@123');
  } catch (err) { showToast(err.message, true); }
}

document.addEventListener('DOMContentLoaded', async () => {
  rbacState.canEdit = Auth.hasPerm('rbac.edit');
  if (rbacState.canEdit) {
    document.getElementById('add-staff-btn').classList.remove('hidden');
  }
  await loadRbac();
});
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
