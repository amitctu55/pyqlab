<?php
/**
 * Reusable Role-Based Notification Bar & Bell Dropdown
 * Include inside any panel header after session/auth is initialized.
 * Optional variable: $notifBarTheme = 'light' | 'dark' (defaults to 'light')
 */
if (!function_exists('pyqlabNormalizeNotifRole')) {
    require_once __DIR__ . '/notification_helper.php';
}

$notifBarTheme = isset($notifBarTheme) && $notifBarTheme === 'dark' ? 'dark' : 'light';
$notifCsrf = function_exists('pyqlab_csrf_token') ? pyqlab_csrf_token() : '';
$notifApiUrl = (defined('BASE_URL') ? BASE_URL : '/pyq_ai') . '/api/notifications.php';
$notifFetchUrl = (defined('BASE_URL') ? BASE_URL : '/pyq_ai') . '/api/fetch-notifications.php';
$notifDismissUrl = (defined('BASE_URL') ? BASE_URL : '/pyq_ai') . '/api/dismiss-notification.php';
$notifLogsPageUrl = (defined('ADMIN_URL') ? ADMIN_URL : '/pyq_ai/admin') . '/notifications-logs.php';

$notifRawRole = '';
if (isset($sessionUser['role_slug'])) {
    $notifRawRole = (string) $sessionUser['role_slug'];
} elseif (!empty($_SESSION['staff_role'])) {
    $notifRawRole = (string) $_SESSION['staff_role'];
} elseif (!empty($_SESSION['role_slug'])) {
    $notifRawRole = (string) $_SESSION['role_slug'];
} else {
    $notifRawRole = 'student';
}

$notifRole = pyqlabNormalizeNotifRole($notifRawRole);
$notifIsAdmin = in_array($notifRole, ['admin', 'super_admin'], true);

$notifBtnClasses = $notifBarTheme === 'dark'
    ? 'relative inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/15 transition'
    : 'relative inline-flex items-center justify-center w-9 h-9 rounded-xl bg-[#F8FAFC] hover:bg-slate-100 text-[#0F172A] border border-[#E2E8F0] transition';
?>
<div class="relative inline-block text-left" id="pyqNotifRoot">
  <button
    type="button"
    id="pyqNotifToggleBtn"
    onclick="pyqToggleNotifDropdown(event)"
    aria-label="Notifications"
    aria-expanded="false"
    class="<?= $notifBtnClasses ?>">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
    </svg>
    <span
      id="pyqNotifBadge"
      class="hidden absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-[#F97316] text-white text-[10px] font-extrabold leading-[18px] text-center shadow-sm">
      0
    </span>
  </button>

  <div
    id="pyqNotifDropdown"
    class="hidden fixed sm:absolute right-3 sm:right-0 left-3 sm:left-auto mt-2 sm:w-[390px] max-w-[calc(100vw-24px)] bg-white text-[#0F172A] rounded-2xl border border-slate-200 shadow-2xl z-[120] overflow-hidden">
    <!-- Header -->
    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
      <div class="flex items-center gap-2 min-w-0">
        <span class="text-xs font-extrabold uppercase tracking-wider text-slate-800">Notifications</span>
        <span id="pyqNotifHeaderCount" class="px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200 text-[10px] font-extrabold">0 unread</span>
      </div>
      <button
        type="button"
        onclick="pyqMarkAllNotifsRead()"
        class="text-[11px] font-bold text-[#0F766E] hover:text-teal-900 transition shrink-0">
        Mark all read
      </button>
    </div>

    <!-- Filter Tabs -->
    <div class="px-3 pt-2 pb-1.5 border-b border-slate-100 flex items-center gap-1 overflow-x-auto bg-white text-[11px] font-bold" id="pyqNotifTabs">
      <button type="button" data-filter="all" onclick="pyqSetNotifFilter('all')" class="pyq-notif-tab px-2.5 py-1 rounded-lg bg-[#0F766E] text-white">All</button>
      <button type="button" data-filter="unread" onclick="pyqSetNotifFilter('unread')" class="pyq-notif-tab px-2.5 py-1 rounded-lg text-slate-600 hover:bg-slate-100">Unread</button>
      <button type="button" data-filter="email_sms" onclick="pyqSetNotifFilter('email_sms')" class="pyq-notif-tab px-2.5 py-1 rounded-lg text-slate-600 hover:bg-slate-100">Email / SMS</button>
      <?php if ($notifIsAdmin): ?>
        <button type="button" data-filter="logs" onclick="pyqSetNotifFilter('logs')" class="pyq-notif-tab px-2.5 py-1 rounded-lg text-slate-600 hover:bg-slate-100">Logs &amp; IPs</button>
      <?php endif; ?>
    </div>

    <!-- List Body -->
    <div id="pyqNotifList" class="max-h-[360px] overflow-y-auto divide-y divide-slate-100 bg-white">
      <div class="p-6 text-center text-xs text-slate-400 font-semibold">Loading notifications...</div>
    </div>

    <!-- Footer -->
    <?php if ($notifIsAdmin): ?>
      <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Admin Audit Enabled</span>
        <a href="<?= htmlspecialchars($notifLogsPageUrl, ENT_QUOTES, 'UTF-8') ?>" class="text-[11px] font-extrabold text-[#0F766E] hover:underline">
          Full Logs &amp; IPs &rarr;
        </a>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  if (window.__pyqNotifInitialized) return;
  window.__pyqNotifInitialized = true;

  var API_URL = <?= json_encode($notifApiUrl, JSON_UNESCAPED_SLASHES) ?>;
  var FETCH_POPUP_URL = <?= json_encode($notifFetchUrl, JSON_UNESCAPED_SLASHES) ?>;
  var DISMISS_POPUP_URL = <?= json_encode($notifDismissUrl, JSON_UNESCAPED_SLASHES) ?>;
  var CSRF_TOKEN = <?= json_encode($notifCsrf) ?>;
  var IS_ADMIN = <?= $notifIsAdmin ? 'true' : 'false' ?>;
  var currentFilter = 'all';
  var isOpen = false;

  function escHtml(str) {
    return String(str || '').replace(/[&<>"']/g, function (m) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
    });
  }

  function timeAgo(dateStr) {
    if (!dateStr) return '';
    var d = new Date(String(dateStr).replace(' ', 'T'));
    if (isNaN(d.getTime())) return dateStr;
    var diff = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
    if (diff < 60) return diff + 's ago';
    if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
    if (diff < 86400) return Math.floor(diff / 3600) + 'h ago';
    return Math.floor(diff / 86400) + 'd ago';
  }

  function typeBadge(type) {
    var map = {
      payment: { label: 'Payment', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
      booking: { label: 'Mentor', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200' },
      email:   { label: 'Email', cls: 'bg-sky-50 text-sky-700 border-sky-200' },
      sms:     { label: 'SMS', cls: 'bg-cyan-50 text-cyan-700 border-cyan-200' },
      dispute: { label: 'Dispute', cls: 'bg-amber-50 text-amber-700 border-amber-200' },
      security:{ label: 'Security', cls: 'bg-rose-50 text-rose-700 border-rose-200' },
      activity:{ label: 'Activity', cls: 'bg-slate-100 text-slate-700 border-slate-200' },
      system:  { label: 'System', cls: 'bg-teal-50 text-teal-700 border-teal-200' }
    };
    var cfg = map[type] || map.system;
    return '<span class="px-1.5 py-0.5 rounded border text-[9px] font-extrabold uppercase tracking-wider ' + cfg.cls + '">' + cfg.label + '</span>';
  }

  function updateBadge(unread) {
    var badge = document.getElementById('pyqNotifBadge');
    var hdr = document.getElementById('pyqNotifHeaderCount');
    var n = parseInt(unread || 0, 10);
    if (badge) {
      if (n > 0) {
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.classList.remove('hidden');
      } else {
        badge.classList.add('hidden');
      }
    }
    if (hdr) {
      hdr.textContent = n + ' unread';
    }
  }

  function renderItems(data) {
    var listEl = document.getElementById('pyqNotifList');
    if (!listEl) return;

    if (data.csrf_token) CSRF_TOKEN = data.csrf_token;
    updateBadge(data.unread_count);

    if (currentFilter === 'logs' && IS_ADMIN) {
      var logs = data.activity_logs || [];
      if (!logs.length) {
        listEl.innerHTML = '<div class="p-6 text-center text-xs text-slate-400 font-semibold">No activity logs recorded yet.</div>';
        return;
      }
      listEl.innerHTML = logs.map(function (row) {
        var actor = row.user_name ? escHtml(row.user_name) : (row.user_email ? escHtml(row.user_email) : 'Guest / System');
        return '' +
          '<div class="px-4 py-3 hover:bg-slate-50 transition">' +
            '<div class="flex items-center justify-between gap-2 mb-1">' +
              '<span class="text-[11px] font-extrabold text-slate-800 truncate">' + actor + ' <span class="text-[10px] font-bold uppercase text-teal-700">(' + escHtml(row.role) + ')</span></span>' +
              '<span class="text-[10px] font-semibold text-slate-400 shrink-0">' + escHtml(timeAgo(row.created_at)) + '</span>' +
            '</div>' +
            '<div class="text-xs font-semibold text-slate-700">' + escHtml(row.action) + (row.details ? ' — <span class="font-normal text-slate-500">' + escHtml(row.details) + '</span>' : '') + '</div>' +
            '<div class="mt-1 flex items-center gap-2">' +
              '<span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px] text-slate-600">IP: ' + escHtml(row.ip_address || '0.0.0.0') + '</span>' +
            '</div>' +
          '</div>';
      }).join('');
      return;
    }

    var items = data.items || [];
    if (!items.length) {
      listEl.innerHTML = '<div class="p-6 text-center text-xs text-slate-400 font-semibold">You are all caught up! No notifications here.</div>';
      return;
    }

    listEl.innerHTML = items.map(function (item) {
      var unread = parseInt(item.is_read || 0, 10) === 0;
      var bgCls = unread ? 'bg-teal-50/40' : 'bg-white';
      var dot = unread ? '<span class="w-2 h-2 rounded-full bg-[#F97316] shrink-0"></span>' : '';
      var adminMeta = '';
      if (IS_ADMIN && (item.ip_address || item.actor_name)) {
        adminMeta = '<div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500">' +
          (item.actor_name ? '<span class="font-semibold text-slate-600">By: ' + escHtml(item.actor_name) + '</span>' : '') +
          (item.ip_address ? '<span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px]">' + escHtml(item.ip_address) + '</span>' : '') +
        '</div>';
      }
      return '' +
        '<button type="button" onclick="pyqOpenNotification(' + Number(item.id) + ', ' + JSON.stringify(item.action_url || '') + ')" class="w-full text-left px-4 py-3 hover:bg-slate-50 transition block ' + bgCls + '">' +
          '<div class="flex items-center justify-between gap-2 mb-1">' +
            '<div class="flex items-center gap-1.5">' + dot + typeBadge(item.type) + '</div>' +
            '<span class="text-[10px] font-semibold text-slate-400 shrink-0">' + escHtml(timeAgo(item.created_at)) + '</span>' +
          '</div>' +
          '<div class="text-xs font-extrabold text-slate-900 leading-snug">' + escHtml(item.title) + '</div>' +
          '<div class="text-[11px] text-slate-600 mt-0.5 leading-relaxed line-clamp-2">' + escHtml(item.message) + '</div>' +
          adminMeta +
        '</button>';
    }).join('');
  }

  window.pyqFetchNotifications = function () {
    fetch(API_URL + '?action=list&filter=' + encodeURIComponent(currentFilter) + '&limit=15', {
      credentials: 'same-origin'
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data && data.success) {
        renderItems(data);
      }
    })
    .catch(function () {});
  };

  window.pyqToggleNotifDropdown = function (ev) {
    if (ev) ev.stopPropagation();
    var dd = document.getElementById('pyqNotifDropdown');
    var btn = document.getElementById('pyqNotifToggleBtn');
    if (!dd) return;
    isOpen = !isOpen;
    dd.classList.toggle('hidden', !isOpen);
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (isOpen) {
      window.pyqFetchNotifications();
    }
  };

  window.pyqSetNotifFilter = function (filter) {
    currentFilter = filter;
    var tabs = document.querySelectorAll('#pyqNotifTabs .pyq-notif-tab');
    tabs.forEach(function (t) {
      var active = t.getAttribute('data-filter') === filter;
      t.className = active
        ? 'pyq-notif-tab px-2.5 py-1 rounded-lg bg-[#0F766E] text-white'
        : 'pyq-notif-tab px-2.5 py-1 rounded-lg text-slate-600 hover:bg-slate-100';
    });
    window.pyqFetchNotifications();
  };

  window.pyqOpenNotification = function (id, actionUrl) {
    fetch(API_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'mark_read', id: id, csrf_token: CSRF_TOKEN })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data && data.success) {
        updateBadge(data.unread_count);
      }
    })
    .finally(function () {
      if (actionUrl) {
        window.location.href = actionUrl;
      } else {
        window.pyqFetchNotifications();
      }
    });
  };

  window.pyqMarkAllNotifsRead = function () {
    fetch(API_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'mark_all_read', csrf_token: CSRF_TOKEN })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data && data.success) {
        updateBadge(0);
        window.pyqFetchNotifications();
      }
    });
  };

  document.addEventListener('click', function (ev) {
    var root = document.getElementById('pyqNotifRoot');
    var dd = document.getElementById('pyqNotifDropdown');
    if (isOpen && root && dd && !root.contains(ev.target)) {
      isOpen = false;
      dd.classList.add('hidden');
      var btn = document.getElementById('pyqNotifToggleBtn');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && isOpen) {
      isOpen = false;
      var dd = document.getElementById('pyqNotifDropdown');
      if (dd) dd.classList.add('hidden');
    }
  });

  // Initial load + 30s polling
  window.pyqFetchNotifications();
  setInterval(function () {
    if (document.visibilityState === 'visible') {
      window.pyqFetchNotifications();
      pyqFetchWebPopups();
    }
  }, 30000);

  // Web Popups & Announcements (Modal for warning/urgent, Toast for info/success)
  var shownPopupIds = {};

  function pyqDismissPopup(id, el) {
    if (el && el.parentNode) {
      el.parentNode.removeChild(el);
    }
    fetch(DISMISS_POPUP_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ notification_id: id, csrf_token: CSRF_TOKEN })
    }).catch(function () {});
  }

  function renderWebPopups(popups) {
    if (!Array.isArray(popups) || !popups.length) return;
    var toastContainer = document.getElementById('pyqPopupToastContainer');
    if (!toastContainer) {
      toastContainer = document.createElement('div');
      toastContainer.id = 'pyqPopupToastContainer';
      toastContainer.className = 'fixed bottom-4 right-4 z-[135] flex flex-col gap-3 max-w-sm w-[calc(100vw-2rem)]';
      document.body.appendChild(toastContainer);
    }

    popups.forEach(function (p) {
      var pid = String(p.id);
      if (shownPopupIds[pid]) return;
      shownPopupIds[pid] = true;

      var pType = (p.popup_type || 'info').toLowerCase();
      var isModal = (pType === 'warning' || pType === 'urgent');

      if (p.popup_mode === 'show_once') {
        fetch(DISMISS_POPUP_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ notification_id: p.id, csrf_token: CSRF_TOKEN })
        }).catch(function () {});
      }

      if (isModal) {
        var overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-[140] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4';
        var badgeCls = pType === 'urgent'
          ? 'bg-rose-100 text-rose-800 border-rose-200'
          : 'bg-amber-100 text-amber-800 border-amber-200';
        var ctaHtml = (p.cta_text && p.cta_url)
          ? '<a href="' + escHtml(p.cta_url) + '" class="px-4 py-2 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white text-xs font-extrabold transition">' + escHtml(p.cta_text) + '</a>'
          : '';
        overlay.innerHTML =
          '<div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden">' +
            '<div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">' +
              '<span class="px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold uppercase ' + badgeCls + '">' + escHtml(pType) + ' Alert</span>' +
              '<button type="button" data-dismiss="1" class="text-slate-400 hover:text-slate-700 font-bold text-lg leading-none">&times;</button>' +
            '</div>' +
            '<div class="p-5 space-y-2">' +
              '<h3 class="text-base font-extrabold text-slate-900">' + escHtml(p.title) + '</h3>' +
              '<p class="text-xs sm:text-sm text-slate-600 leading-relaxed whitespace-pre-line">' + escHtml(p.message) + '</p>' +
            '</div>' +
            '<div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">' +
              ctaHtml +
              '<button type="button" data-dismiss="1" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-extrabold transition">Dismiss</button>' +
            '</div>' +
          '</div>';
        overlay.querySelectorAll('[data-dismiss]').forEach(function (btn) {
          btn.addEventListener('click', function () { pyqDismissPopup(p.id, overlay); });
        });
        document.body.appendChild(overlay);
      } else {
        var toast = document.createElement('div');
        var borderCls = pType === 'success' ? 'border-emerald-300 bg-emerald-50/95' : 'border-sky-300 bg-white';
        var pillCls = pType === 'success' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800';
        var ctaLink = (p.cta_text && p.cta_url)
          ? '<a href="' + escHtml(p.cta_url) + '" class="inline-block mt-2 text-xs font-extrabold text-[#0F766E] hover:underline">' + escHtml(p.cta_text) + ' &rarr;</a>'
          : '';
        toast.className = 'rounded-2xl border shadow-xl p-4 ' + borderCls;
        toast.innerHTML =
          '<div class="flex items-start justify-between gap-2">' +
            '<div class="min-w-0 flex-1">' +
              '<span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase ' + pillCls + '">' + escHtml(pType) + '</span>' +
              '<div class="text-xs font-extrabold text-slate-900 mt-1">' + escHtml(p.title) + '</div>' +
              '<div class="text-xs text-slate-600 mt-0.5 whitespace-pre-line">' + escHtml(p.message) + '</div>' +
              ctaLink +
            '</div>' +
            '<button type="button" data-dismiss="1" class="text-slate-400 hover:text-slate-700 font-bold text-base leading-none shrink-0">&times;</button>' +
          '</div>';
        toast.querySelector('[data-dismiss]').addEventListener('click', function () {
          pyqDismissPopup(p.id, toast);
        });
        toastContainer.appendChild(toast);
      }
    });
  }

  function pyqFetchWebPopups() {
    fetch(FETCH_POPUP_URL, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.success && Array.isArray(data.popups)) {
          renderWebPopups(data.popups);
        }
      })
      .catch(function () {});
  }

  pyqFetchWebPopups();
})();
</script>
