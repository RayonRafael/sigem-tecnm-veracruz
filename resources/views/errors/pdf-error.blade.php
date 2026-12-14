@extends('errors.layout')

@section('title', $titulo ?? 'No se pudo generar el documento')
@section('code', (string) ($codigo ?? 422))
@section('message', $titulo ?? 'No se pudo generar el documento')
@section('submessage', $mensaje ?? 'Ocurrió un problema al generar el archivo PDF.')

@section('action')
    <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
        <button type="button" onclick="window.close(); if (!window.closed) history.back();" class="btn">
            Volver / Cerrar
        </button>
    </div>
@endsection
