/**
 * PYQLAB Global Reusable Table Pagination Module
 * Automatically paginates any data table with > 10 rows (default 10, options 10/20/50/100),
 * integrates with existing search/filter/sort handlers via MutationObserver,
 * and persists page & limit in URL query parameters.
 */
(function (window, document) {
  'use strict';

  const ALLOWED_LIMITS = [10, 20, 50, 100];
  const STYLE_ID = 'pyqlab-pagination-styles';

  function injectStyles() {
    if (document.getElementById(STYLE_ID)) return;
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = '.pyqlab-pg-hidden { display: none !important; }';
    document.head.appendChild(style);
  }

  function isPlaceholderRow(tr) {
    if (!tr || tr.tagName !== 'TR') return true;
    const cells = tr.cells;
    if (!cells || cells.length === 0) return true;
    if (cells.length === 1 && cells[0].colSpan > 1) return true;
    return false;
  }

  function isFilterHidden(tr) {
    return tr.style.display === 'none' || tr.classList.contains('hidden');
  }

  function buildPageList(cur, totalPages) {
    const pages = [];
    for (let p = 1; p <= totalPages; p++) {
      if (p === 1 || p === totalPages || Math.abs(p - cur) <= 1) {
        pages.push(p);
      } else if (pages[pages.length - 1] !== '...') {
        pages.push('...');
      }
    }
    return pages;
  }

  function getUrlParam(name, fallback) {
    try {
      const sp = new URLSearchParams(window.location.search);
      const val = Number(sp.get(name));
      return Number.isFinite(val) && val > 0 ? val : fallback;
    } catch (_) {
      return fallback;
    }
  }

  function setUrlParams(pageKey, limitKey, pageVal, limitVal) {
    try {
      const url = new URL(window.location.href);
      url.searchParams.set(pageKey, String(pageVal));
      url.searchParams.set(limitKey, String(limitVal));
      window.history.replaceState(null, '', url.toString());
    } catch (_) {}
  }

  function attachTable(table, index) {
    if (!table || table.dataset.pyqlabPaginated === '1') return null;
    if (table.hasAttribute('data-no-paginate')) return null;
    if (table.closest('.fixed, [role="dialog"], .pyqlab-server-pagination')) return null;
    const tbody = table.tBodies && table.tBodies[0];
    if (!tbody) return null;
    // Skip users-students.php main table which has custom #users-pagination
    if (tbody.id === 'users-tbody') return null;

    table.dataset.pyqlabPaginated = '1';
    injectStyles();

    const pageKey = index === 0 ? 'page' : `page_${index + 1}`;
    const limitKey = index === 0 ? 'limit' : `limit_${index + 1}`;

    let initLimit = getUrlParam(limitKey, 10);
    if (!ALLOWED_LIMITS.includes(initLimit)) initLimit = 10;

    const state = {
      currentPage: getUrlParam(pageKey, 1),
      pageSize: initLimit,
      lastVisibleCount: -1,
      lastSignature: '',
      isUpdating: false,
    };

    const bar = document.createElement('div');
    bar.className = 'pyqlab-pagination-bar hidden flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-4 py-3 text-xs';
    bar.innerHTML = `
      <div class="flex flex-wrap items-center gap-3">
        <span data-pg-summary class="font-semibold text-slate-600">Showing 0–0 of 0 entries</span>
        <label class="inline-flex items-center gap-1.5 font-semibold text-slate-600">
          <span>Rows per page:</span>
          <select data-pg-limit class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-bold text-[#064E3B] outline-none focus:border-[#064E3B]">
            <option value="10">10</option>
            <option value="20">20</option>
            <option value="50">50</option>
            <option value="100">100</option>
          </select>
        </label>
      </div>
      <div data-pg-buttons class="flex flex-wrap items-center gap-1"></div>
    `;

    // Place bar right after the scroll wrapper (.overflow-x-auto) or directly after table
    const scrollWrap = table.closest('.overflow-x-auto');
    if (scrollWrap && scrollWrap.parentElement) {
      scrollWrap.parentElement.insertBefore(bar, scrollWrap.nextSibling);
    } else if (table.parentElement) {
      table.parentElement.insertBefore(bar, table.nextSibling);
    }

    const summaryEl = bar.querySelector('[data-pg-summary]');
    const limitSel = bar.querySelector('[data-pg-limit]');
    const btnsEl = bar.querySelector('[data-pg-buttons]');
    limitSel.value = String(state.pageSize);

    const observerConfig = {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['style', 'class'],
    };

    const observer = new MutationObserver(() => {
      if (!state.isUpdating) {
        refresh(true);
      }
    });

    function refresh(resetToFirstIfChanged) {
      if (state.isUpdating) return;
      state.isUpdating = true;
      observer.disconnect();

      try {
        const allRows = Array.from(tbody.rows);
        const visibleRows = allRows.filter(tr => !isPlaceholderRow(tr) && !isFilterHidden(tr));
        const total = visibleRows.length;

        const sig = visibleRows.slice(0, 5).map(r => (r.textContent || '').trim().slice(0, 24)).join('|');
        if (resetToFirstIfChanged && state.lastVisibleCount !== -1 && (total !== state.lastVisibleCount || sig !== state.lastSignature)) {
          state.currentPage = 1;
        }
        state.lastVisibleCount = total;
        state.lastSignature = sig;

        // Clear pagination hidden class from all rows first
        for (const tr of allRows) {
          tr.classList.remove('pyqlab-pg-hidden');
        }

        if (total <= 10) {
          bar.classList.add('hidden');
          bar.classList.remove('flex');
          btnsEl.innerHTML = '';
          return;
        }

        bar.classList.remove('hidden');
        bar.classList.add('flex');

        const totalPages = Math.max(1, Math.ceil(total / state.pageSize));
        if (state.currentPage > totalPages) state.currentPage = totalPages;
        if (state.currentPage < 1) state.currentPage = 1;

        const startIdx = (state.currentPage - 1) * state.pageSize;
        const endIdx = Math.min(startIdx + state.pageSize, total);

        visibleRows.forEach((tr, idx) => {
          if (idx < startIdx || idx >= endIdx) {
            tr.classList.add('pyqlab-pg-hidden');
          }
        });

        summaryEl.textContent = `Showing ${startIdx + 1}\u2013${endIdx} of ${total} entries`;

        const pages = buildPageList(state.currentPage, totalPages);
        btnsEl.innerHTML = '';

        const makeBtn = (label, targetPage, disabled, isActive) => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.innerHTML = label;
          if (disabled) btn.disabled = true;
          if (isActive) {
            btn.setAttribute('aria-current', 'page');
            btn.className = 'rounded-lg bg-[#F97316] px-3 py-1.5 text-xs font-extrabold text-white shadow-2xs';
          } else {
            btn.className = 'rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-[#064E3B] transition hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-40';
          }
          if (!disabled && !isActive) {
            btn.addEventListener('click', () => {
              state.currentPage = targetPage;
              setUrlParams(pageKey, limitKey, state.currentPage, state.pageSize);
              refresh(false);
            });
          }
          return btn;
        };

        btnsEl.appendChild(makeBtn('&larr; Previous', state.currentPage - 1, state.currentPage <= 1, false));
        for (const p of pages) {
          if (p === '...') {
            const span = document.createElement('span');
            span.className = 'px-2 py-1 text-xs font-bold text-slate-400';
            span.textContent = '...';
            btnsEl.appendChild(span);
          } else {
            btnsEl.appendChild(makeBtn(String(p), p, false, p === state.currentPage));
          }
        }
        btnsEl.appendChild(makeBtn('Next &rarr;', state.currentPage + 1, state.currentPage >= totalPages, false));
      } finally {
        observer.takeRecords();
        observer.observe(tbody, observerConfig);
        state.isUpdating = false;
      }
    }

    limitSel.addEventListener('change', () => {
      const val = Number(limitSel.value);
      state.pageSize = ALLOWED_LIMITS.includes(val) ? val : 10;
      state.currentPage = 1;
      setUrlParams(pageKey, limitKey, state.currentPage, state.pageSize);
      refresh(false);
    });

    refresh(false);
    return { refresh, state };
  }

  function initAll() {
    // Skip pages with server-side pagination (e.g. notifications-logs, email-logs)
    const path = (window.location.pathname || '').toLowerCase();
    if (path.endsWith('/notifications-logs.php') || path.endsWith('/email-logs.php') || path.endsWith('/invoice.php')) {
      return;
    }

    const root = document.querySelector('#tabContent, .admin-main, main') || document;
    const tables = Array.from(root.querySelectorAll('table'));
    let idx = 0;
    for (const tbl of tables) {
      if (attachTable(tbl, idx)) {
        idx++;
      }
    }
  }

  window.PyqlabPagination = { attachTable, initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})(window, document);
