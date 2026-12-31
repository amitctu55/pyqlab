    </div>
  </main>
</div>

<script src="../assets/js/api.js"></script>
<script>
  const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const serverSessionUser = <?= json_encode([
      'id' => (int) ($sessionUser['id'] ?? 0),
      'full_name' => (string) ($sessionUser['full_name'] ?? 'Staff User'),
      'role_name' => (string) ($sessionUser['role_name'] ?? 'Staff'),
      'role_slug' => (string) ($sessionUser['role_slug'] ?? 'staff'),
      'permissions' => array_values((array) ($sessionUser['permissions'] ?? [])),
  ], JSON_UNESCAPED_UNICODE) ?>;
  const currentUser = (Auth.getUser() && Auth.getToken()) ? Auth.getUser() : serverSessionUser;
  if (!currentUser || !currentUser.id) {
    window.location.href = <?= json_encode(ADMIN_URL . '/login.php?auth_error=session_expired') ?>;
  } else if (currentUser.role_slug === 'student') {
    window.location.href = <?= json_encode(BASE_URL . '/student.php') ?>;
  }
  if (currentUser) {
    document.getElementById('adminUserName').textContent = currentUser.full_name;
    document.getElementById('adminRoleBadge').textContent = currentUser.role_name;
    document.querySelectorAll('.nav-link').forEach(el => {
      const perm = el.getAttribute('data-perm');
      const perms = Array.isArray(currentUser.permissions) ? currentUser.permissions : [];
      const hasPerm = currentUser.role_slug === 'super_admin' || perms.includes(perm) || (typeof Auth.hasPerm === 'function' && Auth.getToken() && Auth.hasPerm(perm));
      if (perm && !hasPerm) el.classList.add('hidden');
    });
  }

  function resolveAssetUrl(url) {
    const val = String(url || '').trim();
    if (!val) return '';
    if (/^(https?:|data:|\/|\.\.\/)/i.test(val)) return val;
    return '../' + val.replace(/^\.\//, '');
  }

  function adminLogout() {
    Auth.clear();
    fetch('../api/index.php?route=auth/logout', { method: 'POST' }).finally(() => {
      window.location.href = <?= json_encode(ADMIN_URL . '/logout.php') ?>;
    });
  }

  async function apiRequest(action, options = {}) {
    const headers = {
      'Content-Type': 'application/json',
      'X-CSRF-Token': CSRF_TOKEN,
      ...(options.headers || {})
    };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;

    const q = options.query ? '&' + options.query : '';
    const res = await fetch(`../api/admin_actions.php?action=${encodeURIComponent(action)}${q}`, {
      method: options.method || 'GET',
      headers,
      body: options.body ? (typeof options.body === 'string' ? options.body : JSON.stringify(options.body)) : undefined,
    });
    const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
    if (!res.ok || data.success === false) {
      if (res.status === 401) { Auth.clear(); window.location.href = <?= json_encode(ADMIN_URL . '/login.php?auth_error=session_expired') ?>; }
      throw new Error(data.error || `Request failed (${res.status})`);
    }
    return data;
  }

  const adminFetch = apiRequest;
</script>
<script src="../assets/js/edit-lock.js"></script>
<script src="../assets/js/pyqlab-pagination.js"></script>
</body>
</html>
