@if (auth()->check())
@php
    $serverLifetime = max(5, (int) ($lifetime ?? config('session.lifetime', 30)));
    // Con buffer servidor de 35 min en producción, el timeout de inactividad UI es 30 min (aviso a los 28 min).
    $idleTimeoutMin = $serverLifetime === 35 ? 30 : $serverLifetime;
    $loginUrl = str_contains(request()->path(), 'servicio-social')
        ? url('/servicio-social/login')
        : url('/admin/login');
@endphp
<meta name="sigem-session-lifetime" content="{{ $idleTimeoutMin }}">
<meta name="sigem-keepalive-url" content="{{ $keepAliveUrl }}">
<meta name="sigem-login-url" content="{{ $loginUrl }}">
<script src="{{ asset('js/sigem-session.js') }}?v={{ file_exists(public_path('js/sigem-session.js')) ? filemtime(public_path('js/sigem-session.js')) : 1 }}" defer></script>
@endif
