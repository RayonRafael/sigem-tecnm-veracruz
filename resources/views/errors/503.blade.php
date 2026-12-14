@extends('errors.layout')

@section('title', 'Servicio en mantenimiento')
@section('code', '503')
@section('message', 'Servicio en mantenimiento')
@section('submessage', 'SIGEM se encuentra en mantenimiento programado. Intenta nuevamente en unos minutos.')

@section('action')
    <button type="button" onclick="window.location.reload()" class="btn">
        Reintentar
    </button>
@endsection
