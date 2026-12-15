/**
 * SIGEM - Manejo de Red Lenta, Spinners en Botones y Toasts de Red
 * FASE 1 RED LENTA - BATCH 2 & FIX SPINNERS DUPLICADOS
 */
(function () {
  'use strict';

  // -------------------------------------------------------------
  // 1. BATCH 2A: Mapeo de textos y helpers de spinners en botones (UX-01, UX-03)
  // -------------------------------------------------------------
  const LOADING_TEXT_MAP = {
    'iniciar sesión': 'Iniciando sesión...',
    'entrar': 'Iniciando sesión...',
    'guardar cambios': 'Guardando...',
    'guardar preferencias': 'Guardando...',
    'guardar': 'Guardando...',
    'crear y crear otro': 'Creando...',
    'crear': 'Creando...',
    'registrar': 'Registrando...',
    'editar': 'Editando...',
    'modificar': 'Modificando...',
    'eliminar todos': 'Eliminando...',
    'eliminar': 'Eliminando...',
    'purgar': 'Purgando...',
    'restaurar': 'Restaurando...',
    'exportar csv': 'Exportando...',
    'exportar excel': 'Exportando...',
    '↓ exportar': 'Exportando...',
    '↓ excel': 'Exportando...',
    '↓ csv': 'Exportando...',
    '⬇ exportar': 'Exportando...',
    'exportar': 'Exportando...',
    'descargar': 'Descargando...',
    'generar formato pdf': 'Generando PDF...',
    'aplicar a todos': 'Aplicando...',
    'aplicar cambio': 'Aplicando...',
    'aplicar': 'Aplicando...',
    'confirmar baja': 'Procesando baja...',
    'confirmar cambio': 'Aplicando cambio...',
    'confirmar rechazo': 'Rechazando...',
    'confirmar': 'Procesando...',
    'solicitar baja': 'Enviando solicitud...',
    'solicitar cambio': 'Enviando solicitud...',
    'sí, autorizar baja': 'Autorizando baja...',
    'sí, autorizar cambio': 'Autorizando cambio...',
    'sí, autorizar': 'Autorizando...',
    'autorizar': 'Autorizando...',
    'completar': 'Completando...',
    'sí, completar': 'Completando...',
    'sí, cancelar': 'Cancelando...',
    'cancelar': 'Cancelando...',
    'sí, rechazar': 'Rechazando...',
    'rechazar': 'Rechazando...',
    'sí, reactivar': 'Reactivando...',
    'reactivar': 'Reactivando...',
    'aprobar': 'Aprobando...',
    'enviar': 'Enviando...',
  };

  // Claves ordenadas por longitud descendente para evitar colisiones de prefijos
  // (ej. "confirmar baja" siempre gana sobre "confirmar")
  const LOADING_TEXT_KEYS = Object.keys(LOADING_TEXT_MAP).sort((a, b) => b.length - a.length);

  function getLoadingText(label) {
    const normalized = (label || '').trim().toLowerCase().replace(/\s+/g, ' ');
    if (!normalized) return 'Procesando...';
    if (LOADING_TEXT_MAP[normalized]) return LOADING_TEXT_MAP[normalized];
    for (const key of LOADING_TEXT_KEYS) {
      if (normalized.startsWith(key)) {
        return LOADING_TEXT_MAP[key];
      }
    }
    return 'Procesando...';
  }

  const SPINNER_SVG = `<svg class="sigem-btn-spinner" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"></circle><path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>`;

  function getButtonLabelEl(button) {
    return button.querySelector('.fi-btn-label') || button;
  }

  /**
   * REGLA 4: Comprueba si el botón ya cuenta con un spinner nativo de Filament
   * o un indicador de carga embebido en Blade (wire:loading).
   */
  function hasNativeSpinner(button) {
    // 1. Si el botón tiene SVGs de carga nativos de Filament
    if (button.querySelector('svg.animate-spin, svg[wire\\:loading], .fi-btn-icon')) {
      return true;
    }
    // 2. Si el botón ya tiene bloque wire:loading con spinner sigem embebido en Blade
    if (button.querySelector('.sigem-btn-loading-content, svg.sigem-btn-spinner')) {
      return true;
    }
    // 3. Si es un botón nativo de Filament (.fi-btn o .fi-ac-action)
    if (button.classList.contains('fi-btn') || button.classList.contains('fi-ac-action')) {
      return true;
    }
    return false;
  }

  /**
   * REGLA 3: Garantiza que el botón tenga SOLO 1 spinner visible en el DOM.
   * Si Filament renderiza múltiples svgs hermanos (ej. wire:loading + isProcessing en Login),
   * oculta y marca los duplicados para que solo se muestre el primero.
   */
  function deduplicateButtonSpinners(button) {
    if (!button) return;
    const spinners = button.querySelectorAll('svg.animate-spin, svg.sigem-btn-spinner');
    if (spinners.length > 1) {
      for (let i = 1; i < spinners.length; i++) {
        if (!spinners[i].classList.contains('sigem-spinner-duplicate')) {
          spinners[i].classList.add('sigem-spinner-duplicate');
          spinners[i].style.setProperty('display', 'none', 'important');
        }
      }
    }
  }

  function applyButtonLoading(button, forceText = null) {
    if (button.dataset.sigemLoading === 'true') return;

    const labelEl = getButtonLabelEl(button);
    const text = (labelEl.innerText || labelEl.textContent || '').trim().toLowerCase();

    let targetLoadingText = forceText;
    if (!targetLoadingText) {
      const normalized = text.replace(/\s+/g, ' ');
      let matched = null;
      if (LOADING_TEXT_MAP[normalized]) {
        matched = LOADING_TEXT_MAP[normalized];
      } else {
        for (const key of LOADING_TEXT_KEYS) {
          if (normalized.startsWith(key)) {
            matched = LOADING_TEXT_MAP[key];
            break;
          }
        }
      }
      targetLoadingText = matched;
    }

    if (!targetLoadingText && !button.classList.contains('fi-btn') && button.type !== 'submit') {
      return;
    }

    if (!targetLoadingText) {
      targetLoadingText = getLoadingText(text);
    }

    button.dataset.sigemLoading = 'true';
    button.dataset.originalHtml = labelEl.innerHTML;
    button.classList.add('is-loading');
    button.setAttribute('aria-busy', 'true');

    // Deshabilitar en el siguiente macrotask (setTimeout 0) DESPUÉS de que termine
    // el despacho completo del click y la activación nativa del submit del form.
    // (queueMicrotask corre antes del evento submit y aborta <button type="submit">.)
    setTimeout(() => {
      if (button.dataset.sigemLoading === 'true') {
        button.disabled = true;
      }
    }, 0);

    // Desduplicar cualquier spinner nativo redundante antes de proceder
    deduplicateButtonSpinners(button);

    // REGLA 4: Si el botón ya tiene spinner nativo → NO agregar otro
    if (hasNativeSpinner(button)) {
      // Si el botón tiene bloque blade de wire:loading (como en configuracion o reportes)
      const loadingContent = button.querySelector('.sigem-btn-loading-content');
      const staticLabel = button.querySelector('[wire\\:loading\\.remove]');
      if (loadingContent && staticLabel) {
        staticLabel.style.display = 'none';
        loadingContent.style.display = 'inline-flex';
      } else if (targetLoadingText) {
        // En botones de Filament, solo actualizar el texto del label si existe sin inyectar nuevo SVG
        const fiLabel = button.querySelector('.fi-btn-label') || labelEl;
        fiLabel.textContent = targetLoadingText;
      }

      // Si es un botón con spinner nativo en preview, asegurar que el primer spinner sea visible
      const firstSpinner = button.querySelector('svg.animate-spin, svg.sigem-btn-spinner');
      if (firstSpinner) {
        firstSpinner.style.removeProperty('display');
      }
    } else {
      // REGLA 5: Si el botón NO tiene spinner → agregar el nuestro sin inyección HTML (SEG-14)
      const tpl = document.createElement('template');
      tpl.innerHTML = SPINNER_SVG;
      const span = document.createElement('span');
      span.textContent = targetLoadingText || 'Procesando...';
      labelEl.textContent = '';
      labelEl.appendChild(tpl.content.cloneNode(true));
      labelEl.appendChild(span);
    }
  }

  function resetButtonLoading(button) {
    if (button.dataset.sigemLoading !== 'true') return;
    const labelEl = getButtonLabelEl(button);
    if (button.dataset.originalHtml) {
      labelEl.innerHTML = button.dataset.originalHtml;
    }

    const loadingContent = button.querySelector('.sigem-btn-loading-content');
    const staticLabel = button.querySelector('[wire\\:loading\\.remove]');
    if (loadingContent && staticLabel) {
      staticLabel.style.removeProperty('display');
      loadingContent.style.display = 'none';
    }

    button.querySelectorAll('.sigem-spinner-duplicate').forEach(el => {
      el.classList.remove('sigem-spinner-duplicate');
      el.style.removeProperty('display');
    });

    button.disabled = false;
    button.removeAttribute('aria-busy');
    delete button.dataset.sigemLoading;
    delete button.dataset.originalHtml;
    button.classList.remove('is-loading');
  }

  function resetAllLoadingButtons() {
    document.querySelectorAll('[data-sigem-loading="true"]').forEach((btn) => {
      resetButtonLoading(btn);
    });
  }

  // Interceptar eventos de clic en botones de submit y acciones
  document.addEventListener('click', (e) => {
    if (!(e.target instanceof Element)) return;
    const button = e.target.closest('button, [role="button"]');
    if (!button) return;

    if (button.dataset.sigemLoading === 'true') {
      e.preventDefault();
      e.stopPropagation();
      return;
    }

    if (button.disabled || button.getAttribute('aria-disabled') === 'true') return;

    // NO aplicar loading a botones con wire:confirm (si el usuario cancela el diálogo, no habrá request Livewire)
    if (
      button.hasAttribute('wire:confirm') ||
      button.closest('[wire\\:confirm]') ||
      Array.from(button.attributes).some((attr) => attr.name.startsWith('wire:confirm'))
    ) {
      return;
    }

    // NO aplicar loading al botón compacto de cierre de sesión en el sidebar
    if (
      button.classList.contains('sigem-logout') ||
      button.closest('.sigem-logout') ||
      button.getAttribute('href')?.includes('logout') ||
      button.textContent?.trim() === '⏻'
    ) {
      return;
    }

    // Si es submit de un formulario con errores de validación HTML5, no entrar en loading
    if (button.type === 'submit' && button.form && !button.form.checkValidity()) {
      return;
    }

    // Feedback inmediato al iniciar descarga de PDF (UX-13)
    if (button.classList.contains('sigem-pdf-btn') || button.classList.contains('sigem-pdf-row-btn')) {
      showCustomToast('Generando documento PDF...', 'info', 4000);
    }

    const tieneWireClick = Array.from(button.attributes).some((attr) => attr.name.startsWith('wire:click'));
    const tieneAccionServidor = Boolean(
      button.type === 'submit' ||
      tieneWireClick ||
      button.classList.contains('sigem-rep-btn-primary') ||
      button.classList.contains('sigem-btn-primary')
    );

    if (tieneAccionServidor) {
      applyButtonLoading(button);
    }
  }, true);

  // Resetear botones si el navegador restaura la página desde bfcache (botón Atrás)
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
      resetAllLoadingButtons();
    }
  });

  // -------------------------------------------------------------
  // 2. BATCH 2B: Toasts de error de red, HTTP y timeout (UX-03, UX-13, UX-14)
  // -------------------------------------------------------------
  let isOffline = !navigator.onLine;
  let activeRequests = 0;
  let timeoutTimer = null;

  function showCustomToast(title, status = 'warning', duration = 6000) {
    if (!title) return;

    if (window.FilamentNotification) {
      new window.FilamentNotification()
        .title(title)
        .status(status)
        .duration(duration)
        .send();
    } else {
      window.dispatchEvent(
        new CustomEvent('notificationSent', {
          detail: {
            notification: {
              id: 'sigem-net-' + Date.now(),
              title: title,
              status: status,
              duration: duration
            }
          }
        })
      );
    }
  }

  function showNetworkToast(type) {
    if (type === 'offline') {
      showCustomToast('Sin conexión a internet. Verifica tu red e intenta de nuevo.', 'warning', 8000);
    } else if (type === 'timeout') {
      showCustomToast('La solicitud está tardando más de lo normal. Espera un momento...', 'warning', 6000);
    } else if (type === 'online') {
      showCustomToast('Conexión restaurada. Ya puedes continuar.', 'success', 4000);
    }
  }

  // Eventos de estado de red del navegador
  window.addEventListener('offline', () => {
    isOffline = true;
    showNetworkToast('offline');
  });

  window.addEventListener('online', () => {
    if (isOffline) {
      isOffline = false;
      showNetworkToast('online');
    }
  });

  function clearRequestState() {
    activeRequests = Math.max(0, activeRequests - 1);
    if (activeRequests === 0 && timeoutTimer) {
      clearTimeout(timeoutTimer);
      timeoutTimer = null;
    }
    resetAllLoadingButtons();
  }

  // Hook de Livewire v3 para timeout (>5s) y fallos HTTP/red (UX-03)
  function registerLivewireHooks() {
    if (!window.Livewire) return;

    window.Livewire.hook('request', ({ respond, succeed, fail }) => {
      activeRequests++;
      let settled = false;
      const settle = () => {
        if (settled) return;
        settled = true;
        clearRequestState();
      };

      if (!timeoutTimer) {
        timeoutTimer = setTimeout(() => {
          if (activeRequests > 0) {
            showNetworkToast('timeout');
          }
        }, 5000);
      }

      respond(() => {
        settle();
      });

      succeed(() => {
        resetAllLoadingButtons();
      });

      fail(({ status, content, preventDefault }) => {
        // SIEMPRE limpiar spinner y estado de carga una sola vez ante cualquier error (UX-03)
        settle();

        if (!navigator.onLine || status === 0 || (status === 503 && content === null)) {
          isOffline = true;
          showNetworkToast('offline');
        } else if (status === 419) {
          showCustomToast('Tu sesión expiró. Recarga la página para continuar.', 'warning', 10000);
          window.dispatchEvent(new CustomEvent('sigem:session-expired'));
        } else if (status === 403) {
          showCustomToast('No tienes permisos para realizar esta acción.', 'danger', 6000);
        } else if (status === 429) {
          showCustomToast('Demasiadas solicitudes. Espera un momento e intenta de nuevo.', 'warning', 8000);
        } else if (status >= 500) {
          showCustomToast('Ocurrió un error en el servidor. Intenta de nuevo o contacta al administrador.', 'danger', 8000);
        } else if (status >= 400) {
          showCustomToast(`Error ${status}. Intenta de nuevo o recarga la página.`, 'danger', 6000);
        }

        if (typeof preventDefault === 'function') {
          preventDefault();
        }
      });
    });

    // Asegurar reseteo visual tras morph de commits exitosos
    window.Livewire.hook('commit', ({ succeed }) => {
      succeed(() => {
        resetAllLoadingButtons();
      });
    });
  }

  if (window.Livewire) {
    registerLivewireHooks();
  } else {
    document.addEventListener('livewire:init', registerLivewireHooks);
  }

  window.addEventListener('livewire:navigated', resetAllLoadingButtons);

  window.sigemGetLoadingText = getLoadingText;
  window.sigemShowNetworkToast = showNetworkToast;
  window.sigemShowCustomToast = showCustomToast;
  window.sigemApplyButtonLoading = applyButtonLoading;
  window.sigemResetButtonLoading = resetButtonLoading;
  window.sigemDeduplicateButtonSpinners = deduplicateButtonSpinners;
})();
