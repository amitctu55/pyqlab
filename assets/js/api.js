const BASE_PREFIX = window.PYQLAB_BASE_PREFIX ?? (window.location.pathname.includes('/admin/') ? '../' : '');
const API_BASE = `${BASE_PREFIX}api/index.php?route=`;

const Auth = {
  getToken() {
    return localStorage.getItem('pyq_token');
  },
  getUser() {
    try {
      return JSON.parse(localStorage.getItem('pyq_user') || 'null');
    } catch {
      return null;
    }
  },
  setSession(token, user) {
    localStorage.setItem('pyq_token', token);
    localStorage.setItem('pyq_user', JSON.stringify(user));
  },
  clear() {
    localStorage.removeItem('pyq_token');
    localStorage.removeItem('pyq_user');
  },
  hasPerm(slug) {
    const u = this.getUser();
    if (!u) return false;
    if (u.role_slug === 'super_admin') return true;
    return Array.isArray(u.permissions) && u.permissions.includes(slug);
  }
};

async function apiFetch(route, options = {}) {
  const headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
  const token = Auth.getToken();
  if (token) {
    headers['Authorization'] = `Bearer ${token}`;
  }

  const res = await fetch(`${API_BASE}${encodeURIComponent(route)}${options.query ? '&' + options.query : ''}`, {
    method: options.method || 'GET',
    headers,
    body: options.body ? JSON.stringify(options.body) : undefined,
  });

  const rawText = await res.text();
  let data = null;
  try {
    data = JSON.parse(rawText);
  } catch (parseErr) {
    console.error(`API [${route}] returned non-JSON response (HTTP ${res.status}):`, rawText);
    throw new Error(`Unexpected server response (HTTP ${res.status}). Check console for details.`);
  }

  if (!res.ok || data.success === false) {
    if (res.status === 401 && !route.startsWith('auth/')) {
      Auth.clear();
      window.location.href = window.location.pathname.includes('/admin/') ? 'login.php' : 'login.php';
    }
    throw new Error(data.error || data.message || `Request failed (${res.status})`);
  }
  return data;
}

function showToast(msg, type = 'success') {
  const el = document.createElement('div');
  const bg = type === 'error' ? 'bg-red-600' : type === 'warn' ? 'bg-amber-600' : 'bg-emerald-600';
  el.className = `fixed top-5 right-5 z-50 ${bg} text-white px-4 py-3 rounded-lg shadow-xl text-sm font-medium flex items-center gap-2 transition-opacity duration-300`;
  el.textContent = msg;
  document.body.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    setTimeout(() => el.remove(), 300);
  }, 3200);
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}
