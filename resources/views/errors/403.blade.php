@extends('errors.layout')

@section('title', 'Acceso denegado')
@section('code', '403')
@section('message', 'Acceso denegado')
@section('submessage', 'No tienes permiso para acceder a esta sección.')

@section('action')
    @php
        $user = auth()->user();
        if ($user) {
            $esAdmin = $user->hasRole('Administrador') || $user->tipo_usuario === 'Administrador';
            $destino = $esAdmin ? url('/admin') : url('/servicio-social');
            $etiqueta = 'Ir a mi panel';
        } else {
            $esSS = str_contains((string) request()->fullUrl(), 'servicio-social')
                || str_contains((string) request()->header('referer', ''), 'servicio-social');
            $destino = $esSS ? url('/servicio-social/login') : url('/admin/login');
            $etiqueta = 'Iniciar sesión';
        }
    @endphp
    <a href="{{ $destino }}" class="btn">
        <svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
        {{ $etiqueta }}
    </a>
@endsection
