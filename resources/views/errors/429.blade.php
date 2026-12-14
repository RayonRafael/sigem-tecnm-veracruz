@extends('errors.layout')

@section('title', 'Demasiadas solicitudes')
@section('code', '429')
@section('message', 'Demasiadas solicitudes')
@section('submessage', 'Has realizado demasiadas peticiones en poco tiempo. Espera un minuto antes de intentar nuevamente.')

@section('action')
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn">
        Reintentar
    </a>
@endsection
