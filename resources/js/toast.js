/**
 * Unified Toast Notification System for Barangay Calarian Operations
 * Types: success, error/failed, warning, info/status.
 * Position: Fixed bottom-right corner, vertically stacked.
 * Auto-dismiss: 4.5s with pause-on-hover and manual dismiss (X).
 * Deduplication: Identical visible toasts refresh timer instead of duplicating.
 * Accessible: role="status" / role="alert", aria-live.
 */

const TOAST_DURATION = 4500;

// Registry of currently active toasts (key -> { element, timer, key })
const activeToasts = new Map();

export function ensureToastContainer() {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    container.className = 'toast-container';
    container.setAttribute('aria-label', 'Notifications');
    container.setAttribute('role', 'region');
    document.body.appendChild(container);
  }
  return container;
}

const TYPE_CONFIG = {
  success: {
    icon: 'fa-solid fa-circle-check',
    role: 'status',
    ariaLive: 'polite',
    badgeClass: 'toast-success',
  },
  error: {
    icon: 'fa-solid fa-circle-exclamation',
    role: 'alert',
    ariaLive: 'assertive',
    badgeClass: 'toast-error',
  },
  failed: {
    icon: 'fa-solid fa-circle-exclamation',
    role: 'alert',
    ariaLive: 'assertive',
    badgeClass: 'toast-error',
  },
  warning: {
    icon: 'fa-solid fa-triangle-exclamation',
    role: 'alert',
    ariaLive: 'polite',
    badgeClass: 'toast-warning',
  },
  info: {
    icon: 'fa-solid fa-circle-info',
    role: 'status',
    ariaLive: 'polite',
    badgeClass: 'toast-info',
  },
  status: {
    icon: 'fa-solid fa-circle-info',
    role: 'status',
    ariaLive: 'polite',
    badgeClass: 'toast-info',
  },
};

/**
 * Show a toast notification
 * @param {'success'|'error'|'failed'|'warning'|'info'|'status'} type
 * @param {string} message
 * @param {object} [options]
 * @param {number} [options.duration]
 * @returns {HTMLElement|null}
 */
export function showToast(type, message, options = {}) {
  if (!message || typeof message !== 'string' || message.trim() === '') {
    return null;
  }

  const normalizedType = (type || 'info').toLowerCase();
  const config = TYPE_CONFIG[normalizedType] || TYPE_CONFIG.info;
  const cleanMessage = message.trim();
  const duration = options.duration || TOAST_DURATION;

  // Deduplication key: identical type + message
  const key = `${normalizedType}:${cleanMessage}`;

  // If already visible, reset timer and pulse instead of creating duplicate
  if (activeToasts.has(key)) {
    const existing = activeToasts.get(key);
    if (existing && existing.element && existing.element.isConnected) {
      clearTimeout(existing.timer);
      existing.timer = setTimeout(() => dismissToast(key), duration);

      existing.element.classList.remove('toast-pulse');
      void existing.element.offsetWidth; // trigger reflow
      existing.element.classList.add('toast-pulse');
      return existing.element;
    }
  }

  const container = ensureToastContainer();

  const toast = document.createElement('div');
  toast.className = `toast-item ${config.badgeClass}`;
  toast.setAttribute('role', config.role);
  toast.setAttribute('aria-live', config.ariaLive);
  toast.setAttribute('aria-atomic', 'true');
  toast.dataset.toastKey = key;

  toast.innerHTML = `
    <div class="toast-icon-wrap" aria-hidden="true">
      <i class="${config.icon} toast-icon"></i>
    </div>
    <div class="toast-content">
      <div class="toast-message">${escapeHtml(cleanMessage)}</div>
    </div>
    <button type="button" class="toast-close" aria-label="Close notification" title="Dismiss">
      <i class="fa-solid fa-xmark" aria-hidden="true"></i>
    </button>
  `;

  const closeBtn = toast.querySelector('.toast-close');
  closeBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    dismissToast(key);
  });

  // Auto-dismiss with pause on hover
  let remainingTime = duration;
  let timerStart = Date.now();
  let timerId = setTimeout(() => dismissToast(key), duration);

  toast.addEventListener('mouseenter', () => {
    clearTimeout(timerId);
    remainingTime -= Date.now() - timerStart;
  });

  toast.addEventListener('mouseleave', () => {
    timerStart = Date.now();
    timerId = setTimeout(() => dismissToast(key), Math.max(remainingTime, 1000));
    if (activeToasts.has(key)) {
      activeToasts.get(key).timer = timerId;
    }
  });

  activeToasts.set(key, {
    element: toast,
    timer: timerId,
    key,
  });

  container.appendChild(toast);

  requestAnimationFrame(() => {
    toast.classList.add('is-visible');
  });

  return toast;
}

/**
 * Dismiss a specific toast by key or element
 */
export function dismissToast(keyOrEl) {
  let key = keyOrEl;
  if (keyOrEl instanceof HTMLElement) {
    key = keyOrEl.dataset.toastKey;
  }
  if (!key || !activeToasts.has(key)) return;

  const record = activeToasts.get(key);
  activeToasts.delete(key);

  clearTimeout(record.timer);

  const el = record.element;
  if (!el || !el.isConnected) return;

  el.classList.remove('is-visible');
  el.classList.add('is-leaving');

  const onEnd = () => {
    el.removeEventListener('transitionend', onEnd);
    if (el.parentNode) {
      el.parentNode.removeChild(el);
    }
  };
  el.addEventListener('transitionend', onEnd);
  setTimeout(() => {
    if (el.parentNode) {
      el.parentNode.removeChild(el);
    }
  }, 350);
}

/**
 * Clear all toasts (used during Turbo cache and cleanup)
 */
export function clearAllToasts() {
  activeToasts.forEach((record) => {
    clearTimeout(record.timer);
    if (record.element && record.element.parentNode) {
      record.element.parentNode.removeChild(record.element);
    }
  });
  activeToasts.clear();
}

/**
 * Process server-side session flash messages once
 */
export function processFlashMessages() {
  const flashMeta = document.querySelectorAll('[data-session-toast]:not([data-toast-consumed])');
  flashMeta.forEach((meta) => {
    meta.setAttribute('data-toast-consumed', 'true');
    const type = meta.dataset.type || 'info';
    const message = meta.dataset.message || meta.textContent || '';
    if (message.trim()) {
      showToast(type, message);
    }
    meta.remove();
  });
}

function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

// Global window attachment
if (typeof window !== 'undefined') {
  window.showToast = showToast;
  window.dismissToast = dismissToast;
  window.clearAllToasts = clearAllToasts;
  window.processFlashMessages = processFlashMessages;
}
