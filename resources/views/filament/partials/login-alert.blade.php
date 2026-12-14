@if (session('error'))
    <div role="alert" aria-live="assertive" style="margin-bottom: 1rem; padding: 0.75rem 1rem; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 0.875rem; line-height: 1.4; text-align: left;">
        <strong style="display:block; margin-bottom: 2px;">Acceso restringido</strong>
        <span>{{ session('error') }}</span>
    </div>
@endif
