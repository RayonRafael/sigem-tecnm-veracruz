@if (session('error'))
    <div role="alert" aria-live="assertive" style="margin-bottom: 1rem; padding: 0.75rem 1rem; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 0.875rem; line-height: 1.4; text-align: left;">
        <strong style="display:block; margin-bottom: 2px;">Acceso restringido</strong>
        <span>{{ session('error') }}</span>
    </div>
@elseif (request()->boolean('expired'))
    <div role="alert" aria-live="polite" class="sigem-login-alert sigem-login-alert--warning" style="margin-bottom: 1rem; padding: 0.75rem 1rem; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 0.875rem; line-height: 1.4; text-align: left;">
        <strong style="display:block; margin-bottom: 2px;">Sesión expirada</strong>
        <span>Tu sesión se cerró por inactividad. Inicia sesión nuevamente.</span>
    </div>
@endif
