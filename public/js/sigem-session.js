/**
 * SIGEM Session Keep-Alive & Inactivity Manager
 *
 * - Mientras el usuario interactúa (clics, teclado, formularios, scroll, Livewire),
 *   renueva silenciosamente la sesión cada 5 minutos mediante POST /session/keep-alive.
 * - Si NO hay actividad, NO envía pings (permite expiración real por inactividad).
 * - Sincroniza actividad entre pestañas vía localStorage.
 * - A los (lifetime - 2) min de inactividad muestra aviso con cuenta regresiva y
 *   botón "Continuar sesión"; al minuto lifetime redirige a login?expired=1.
 */
(function () {
  'use strict';

  const lifetimeMeta = document.querySelector('meta[name="sigem-session-lifetime"]');
  const keepAliveMeta = document.querySelector('meta[name="sigem-keepalive-url"]');
  const loginUrlMeta = document.querySelector('meta[name="sigem-login-url"]');

  if (!lifetimeMeta || !keepAliveMeta) {
    return;
  }

  const LIFETIME_MIN = Math.max(5, parseInt(lifetimeMeta.content, 10) || 30);
  const WARNING_MIN = Math.max(1, LIFETIME_MIN - 2);
  const LIFETIME_MS = LIFETIME_MIN * 60 * 1000;
  const WARNING_MS = WARNING_MIN * 60 * 1000;
  const PING_INTERVAL_MS = 5 * 60 * 1000;
  const CHECK_INTERVAL_MS = 1000;
  const STORAGE_KEY = 'sigem_last_activity_ts';

  const KEEP_ALIVE_URL = keepAliveMeta.content;
  const LOGIN_URL = (loginUrlMeta && loginUrlMeta.content) || (window.location.pathname.includes('servicio-social') ? '/servicio-social/login' : '/admin/login');

  let lastActivityAt = Date.now();
  let lastPingAt = Date.now();
  let pingInFlight = false;
  let redirecting = false;
  let modalEl = null;
  let countdownEl = null;
  let lastActivityWriteAt = 0;

  function readStoredActivity() {
    try {
      const raw = window.localStorage.getItem(STORAGE_KEY);
      const parsed = raw ? parseInt(raw, 10) : 0;
      return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
    } catch (_) {
      return 0;
    }
  }

  function writeStoredActivity(ts) {
    try {
      window.localStorage.setItem(STORAGE_KEY, String(ts));
    } catch (_) {
      // Ignorar si localStorage no está disponible (modo privado estricto)
    }
  }

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.content) {
      return meta.content;
    }
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
  }

  function redirectToExpiredLogin() {
    if (redirecting) return;
    redirecting = true;
    const sep = LOGIN_URL.includes('?') ? '&' : '?';
    window.location.assign(LOGIN_URL + sep + 'expired=1');
  }

  function removeWarningModal() {
    if (modalEl && modalEl.parentNode) {
      modalEl.parentNode.removeChild(modalEl);
    }
    modalEl = null;
    countdownEl = null;
  }

  function formatRemaining(ms) {
    const totalSec = Math.max(0, Math.ceil(ms / 1000));
    const min = Math.floor(totalSec / 60);
    const sec = totalSec % 60;
    return String(min).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
  }

  function showWarningModal(remainingMs) {
    if (modalEl) {
      if (countdownEl) {
        countdownEl.textContent = formatRemaining(remainingMs);
      }
      return;
    }

    const overlay = document.createElement('div');
    overlay.id = 'sigem-session-warning-modal';
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-labelledby', 'sigem-session-warn-title');
    overlay.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,0.55);display:flex;align-items:center;justify-content:center;padding:16px;';

    const card = document.createElement('div');
    card.style.cssText = 'background:#ffffff;border-radius:14px;max-width:420px;width:100%;padding:24px;box-shadow:0 20px 50px rgba(15,23,42,0.28);border:1px solid #fde68a;font-family:inherit;color:#0f172a;';

    const title = document.createElement('h2');
    title.id = 'sigem-session-warn-title';
    title.textContent = 'Tu sesión está por expirar';
    title.style.cssText = 'margin:0 0 8px 0;font-size:17px;font-weight:700;color:#92400e;';

    const body = document.createElement('p');
    body.style.cssText = 'margin:0 0 18px 0;font-size:14px;line-height:1.5;color:#334155;';
    body.appendChild(document.createTextNode('Por inactividad, tu sesión se cerrará en '));

    const timerSpan = document.createElement('strong');
    timerSpan.style.cssText = 'color:#b45309;font-variant-numeric:tabular-nums;';
    timerSpan.textContent = formatRemaining(remainingMs);
    body.appendChild(timerSpan);
    body.appendChild(document.createTextNode('. Haz clic en "Continuar sesión" para seguir trabajando sin perder tus cambios.'));

    const actions = document.createElement('div');
    actions.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';

    const stayBtn = document.createElement('button');
    stayBtn.type = 'button';
    stayBtn.textContent = 'Continuar sesión';
    stayBtn.style.cssText = 'background:#1b65d4;color:#ffffff;border:none;border-radius:8px;padding:9px 18px;font-size:14px;font-weight:600;cursor:pointer;';
    stayBtn.addEventListener('click', function () {
      stayBtn.disabled = true;
      stayBtn.textContent = 'Renovando...';
      sendKeepAlive(true).then(function (ok) {
        if (ok) {
          recordActivity(true);
          removeWarningModal();
        }
      });
    });

    actions.appendChild(stayBtn);
    card.appendChild(title);
    card.appendChild(body);
    card.appendChild(actions);
    overlay.appendChild(card);
    document.body.appendChild(overlay);

    modalEl = overlay;
    countdownEl = timerSpan;
    stayBtn.focus();
  }

  function sendKeepAlive(force) {
    if (pingInFlight && !force) {
      return Promise.resolve(true);
    }
    pingInFlight = true;

    return fetch(KEEP_ALIVE_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-CSRF-TOKEN': getCsrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
      },
    })
      .then(function (response) {
        if (response.status === 401 || response.status === 419) {
          redirectToExpiredLogin();
          return false;
        }
        if (response.ok) {
          lastPingAt = Date.now();
          return true;
        }
        return false;
      })
      .catch(function () {
        // Error de red temporal: no expulsar al usuario
        return false;
      })
      .finally(function () {
        pingInFlight = false;
      });
  }

  function recordActivity(forceSync) {
    // Mientras el modal de advertencia está abierto, exigir clic explícito en "Continuar sesión"
    if (modalEl && !forceSync) {
      return;
    }

    const now = Date.now();
    lastActivityAt = now;
    if (forceSync || now - lastActivityWriteAt >= 15000) {
      lastActivityWriteAt = now;
      writeStoredActivity(now);
    }
  }

  writeStoredActivity(lastActivityAt);

  ['pointerdown', 'keydown', 'input', 'scroll', 'touchstart'].forEach(function (ev) {
    document.addEventListener(ev, function () { recordActivity(false); }, { passive: true, capture: true });
  });

  window.addEventListener('storage', function (event) {
    if (event.key !== STORAGE_KEY || !event.newValue) return;
    const remoteTs = parseInt(event.newValue, 10);
    if (Number.isFinite(remoteTs) && remoteTs > lastActivityAt) {
      lastActivityAt = remoteTs;
      lastPingAt = Math.max(lastPingAt, remoteTs);
      removeWarningModal();
    }
  });

  window.addEventListener('sigem:session-expired', function () {
    setTimeout(redirectToExpiredLogin, 1200);
  });

  function hookLivewireRequests() {
    if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;
    window.Livewire.hook('request', function ({ respond }) {
      recordActivity(true);
      respond(function () {
        lastPingAt = Date.now();
      });
    });
  }

  if (window.Livewire) {
    hookLivewireRequests();
  } else {
    document.addEventListener('livewire:init', hookLivewireRequests);
  }

  // Keep-alive silencioso cada 5 min SOLO si el usuario estuvo activo
  window.setInterval(function () {
    const latest = Math.max(lastActivityAt, readStoredActivity());
    lastActivityAt = latest;
    if (latest > lastPingAt && (Date.now() - latest) < WARNING_MS) {
      sendKeepAlive(false);
    }
  }, PING_INTERVAL_MS);

  // Verificación de inactividad cada segundo (aviso en min 28, cierre en min 30)
  window.setInterval(function () {
    const latest = Math.max(lastActivityAt, readStoredActivity());
    if (latest > lastActivityAt) {
      lastActivityAt = latest;
      if ((Date.now() - latest) < WARNING_MS) {
        removeWarningModal();
      }
    }

    const idleMs = Date.now() - lastActivityAt;
    if (idleMs >= LIFETIME_MS) {
      redirectToExpiredLogin();
    } else if (idleMs >= WARNING_MS) {
      showWarningModal(LIFETIME_MS - idleMs);
    }
  }, CHECK_INTERVAL_MS);
})();
