(function () {
  if (window.EditLock) return;

  function injectStyles() {
    if (document.getElementById('edit-lock-styles')) return;
    const style = document.createElement('style');
    style.id = 'edit-lock-styles';
    style.textContent = `
      [data-lock-form="true"][data-locked="true"] input:not([type="hidden"]):not([data-lock-exempt="true"]),
      [data-lock-form="true"][data-locked="true"] select:not([data-lock-exempt="true"]),
      [data-lock-form="true"][data-locked="true"] textarea:not([data-lock-exempt="true"]),
      [data-lock-container="true"][data-locked="true"] input:not([type="hidden"]):not([data-lock-exempt="true"]),
      [data-lock-container="true"][data-locked="true"] select:not([data-lock-exempt="true"]),
      [data-lock-container="true"][data-locked="true"] textarea:not([data-lock-exempt="true"]) {
        background-color: #F8FAFC !important;
        color: #475569 !important;
        border-color: #E2E8F0 !important;
        cursor: not-allowed !important;
        opacity: 0.92;
      }
      .edit-lock-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.75rem;
        border-radius: 0.75rem;
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        margin-bottom: 0.75rem;
      }
      .edit-lock-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.2rem 0.6rem;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 800;
      }
      .edit-lock-pill.is-locked {
        background: #E2E8F0;
        color: #334155;
      }
      .edit-lock-pill.is-editing {
        background: #FFEDD5;
        color: #C2410C;
      }
      .edit-lock-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.375rem 0.85rem;
        border-radius: 0.625rem;
        font-size: 11px;
        font-weight: 800;
        cursor: pointer;
        transition: all 0.15s ease;
      }
      .edit-lock-btn-edit {
        background: #0A3D2E;
        color: #FFFFFF;
        border: 1px solid #0A3D2E;
      }
      .edit-lock-btn-edit:hover {
        background: #064E3B;
      }
      .edit-lock-btn-cancel {
        background: #FFFFFF;
        color: #475569;
        border: 1px solid #CBD5E1;
      }
      .edit-lock-btn-cancel:hover {
        background: #F1F5F9;
        color: #0F172A;
      }
    `;
    document.head.appendChild(style);
  }

  function getLockableControls(root) {
    return Array.from(root.querySelectorAll('input, select, textarea, button[data-lock-control="true"]')).filter((el) => {
      if (el.closest('.edit-lock-bar')) return false;
      if (el.getAttribute('data-lock-exempt') === 'true') return false;
      if (el.tagName === 'INPUT' && el.type === 'hidden') return false;
      if (el.tagName === 'INPUT' && (el.type === 'submit' || el.type === 'button' || el.type === 'reset')) return false;
      return true;
    });
  }

  function getSubmitControls(root) {
    return Array.from(root.querySelectorAll('button[type="submit"], input[type="submit"], [data-lock-save="true"]')).filter(
      (el) => !el.closest('.edit-lock-bar') && el.getAttribute('data-lock-exempt') !== 'true'
    );
  }

  function snapshotValues(root) {
    getLockableControls(root).forEach((el) => {
      if (el.tagName === 'INPUT' && (el.type === 'checkbox' || el.type === 'radio')) {
        el.setAttribute('data-el-init', el.checked ? '1' : '0');
      } else {
        el.setAttribute('data-el-init', el.value ?? '');
      }
    });
  }

  function restoreValues(root) {
    if (root.tagName === 'FORM') {
      root.reset();
    } else {
      getLockableControls(root).forEach((el) => {
        const init = el.getAttribute('data-el-init');
        if (init === null) return;
        if (el.tagName === 'INPUT' && (el.type === 'checkbox' || el.type === 'radio')) {
          el.checked = init === '1';
        } else {
          el.value = init;
        }
      });
    }
  }

  function setLockedState(root, locked) {
    root.setAttribute('data-locked', locked ? 'true' : 'false');
    const bar = root.querySelector(':scope > .edit-lock-bar') || root.querySelector('.edit-lock-bar');

    getLockableControls(root).forEach((el) => {
      if (locked) {
        if (!el.disabled) {
          el.setAttribute('data-el-locked', '1');
          el.disabled = true;
        }
      } else {
        if (el.getAttribute('data-el-locked') === '1') {
          el.disabled = false;
          el.removeAttribute('data-el-locked');
        }
      }
    });

    getSubmitControls(root).forEach((btn) => {
      if (locked) {
        btn.classList.add('hidden');
        btn.disabled = true;
      } else {
        btn.classList.remove('hidden');
        btn.disabled = false;
      }
    });

    if (bar) {
      const pill = bar.querySelector('.edit-lock-pill');
      const editBtn = bar.querySelector('.edit-lock-btn-edit');
      const cancelBtn = bar.querySelector('.edit-lock-btn-cancel');
      if (pill) {
        pill.className = 'edit-lock-pill ' + (locked ? 'is-locked' : 'is-editing');
        pill.textContent = locked ? '🔒 Locked (Read-Only)' : '✎ Editing Mode';
      }
      if (editBtn) editBtn.classList.toggle('hidden', !locked);
      if (cancelBtn) cancelBtn.classList.toggle('hidden', locked);
    }

    if (!locked) {
      const first = getLockableControls(root).find((el) => !el.disabled && el.offsetParent !== null);
      if (first) {
        try { first.focus(); } catch (_) {}
      }
    }
  }

  function initTarget(root) {
    if (!root || root.getAttribute('data-el-init-done') === '1') return;
    root.setAttribute('data-el-init-done', '1');
    snapshotValues(root);

    const label = root.getAttribute('data-lock-label') || '✎ Edit';
    const bar = document.createElement('div');
    bar.className = 'edit-lock-bar';
    bar.innerHTML = `
      <span class="edit-lock-pill is-locked">🔒 Locked (Read-Only)</span>
      <div class="flex items-center gap-2">
        <button type="button" class="edit-lock-btn edit-lock-btn-edit">${label}</button>
        <button type="button" class="edit-lock-btn edit-lock-btn-cancel hidden">Cancel</button>
      </div>
    `;

    const slot = root.querySelector('[data-lock-toolbar="true"]');
    if (slot) {
      slot.innerHTML = '';
      slot.appendChild(bar);
    } else {
      root.insertBefore(bar, root.firstChild);
    }

    bar.querySelector('.edit-lock-btn-edit').addEventListener('click', () => {
      snapshotValues(root);
      setLockedState(root, false);
    });

    bar.querySelector('.edit-lock-btn-cancel').addEventListener('click', () => {
      restoreValues(root);
      setLockedState(root, true);
    });

    if (root.tagName === 'FORM') {
      root.addEventListener('submit', (e) => {
        if (root.getAttribute('data-locked') === 'true') {
          e.preventDefault();
          e.stopImmediatePropagation();
          return false;
        }
      }, true);
    }

    setLockedState(root, true);
  }

  function initAll() {
    injectStyles();
    document.querySelectorAll('[data-lock-form="true"], [data-lock-container="true"]').forEach(initTarget);
  }

  window.EditLock = {
    initAll,
    lock: (el) => {
      if (!el) return;
      if (el.getAttribute('data-el-init-done') !== '1') {
        el.setAttribute('data-lock-form', el.tagName === 'FORM' ? 'true' : 'false');
        if (el.tagName !== 'FORM') el.setAttribute('data-lock-container', 'true');
        injectStyles();
        initTarget(el);
      } else {
        snapshotValues(el);
        setLockedState(el, true);
      }
    },
    unlock: (el) => {
      if (!el) return;
      if (el.getAttribute('data-el-init-done') === '1') {
        setLockedState(el, false);
      }
    },
    reset: (el) => {
      if (!el) return;
      restoreValues(el);
      setLockedState(el, true);
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
