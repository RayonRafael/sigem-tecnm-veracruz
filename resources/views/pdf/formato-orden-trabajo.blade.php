@extends('pdf.layouts.formato-base')

@section('titulo', 'Solicitud-Orden de Trabajo de Mantenimientos y/o Servicios')

@section('estilos')
        @page {
            margin: 12mm 14mm;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #000000;
            line-height: 1.3;
        }

        .iso-header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        .iso-header-table td {
            border: 1px solid #000000;
            padding: 4px 7px;
            vertical-align: middle;
        }

        .header-title {
            text-align: center;
            font-size: 10.5px;
            font-weight: bold;
            line-height: 1.25;
        }

        .header-ref {
            text-align: center;
            font-size: 8.5px;
            font-weight: bold;
            line-height: 1.25;
        }

        .header-iso-meta {
            font-size: 8.5px;
            text-align: center;
            line-height: 1.35;
        }

        .header-logo-cell {
            text-align: center;
            vertical-align: middle;
            padding: 5px;
        }

        .header-logo-cell img {
            width: 48px;
            height: auto;
            display: block;
            margin: 0 auto 3px auto;
        }

        .header-inst {
            font-size: 8.5px;
            font-weight: bold;
            line-height: 1.15;
        }

        .top-meta-wrapper {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .top-meta-wrapper > tbody > tr > td {
            border: none;
            padding: 0;
            vertical-align: top;
        }

        .folio-box {
            font-size: 10px;
            font-weight: bold;
            margin-bottom: 4px;
        }

        .checkbox-table {
            width: 100%;
            border-collapse: collapse;
        }

        .checkbox-table td {
            border: 1px solid #000000;
            padding: 2px 7px;
            font-size: 9px;
        }

        .checkbox-table td.mark-cell {
            width: 24px;
            text-align: center;
            font-weight: bold;
            padding: 2px 4px;
        }

        .field-box {
            border: 1px solid #000000;
            padding: 6px 9px;
            margin-bottom: 8px;
            font-size: 9.5px;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .field-label {
            font-weight: bold;
        }

        .equipo-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
            font-size: 9px;
        }

        .equipo-table th {
            border: 1px solid #000000;
            background-color: #e5e7eb;
            padding: 4px 6px;
            text-align: left;
            font-weight: bold;
        }

        .equipo-table td {
            border: 1px solid #000000;
            padding: 4px 6px;
            vertical-align: top;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .desc-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .desc-table th,
        .desc-table td {
            border: 1px solid #000000;
            padding: 7px 9px;
            text-align: left;
        }

        .desc-table th {
            font-weight: bold;
            font-size: 9.5px;
            background-color: #f3f4f6;
        }

        .desc-body {
            min-height: 120px;
            vertical-align: top;
            font-size: 9.5px;
            line-height: 1.4;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .firmas-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            margin-bottom: 6px;
        }

        .firmas-table td {
            border: 1px solid #000000;
            width: 33.33%;
            text-align: center;
            vertical-align: bottom;
            padding: 6px 8px;
            font-size: 8.5px;
        }

        .firma-espacio {
            min-height: 48px;
        }

        .firma-nombre {
            font-weight: bold;
            font-size: 9px;
            margin-bottom: 2px;
        }

        .footer-note {
            font-size: 9px;
            margin-top: 4px;
        }
@endsection

@section('encabezado')
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 5px;">
        <tr>
            <td style="width: 60%; text-align: left; vertical-align: middle; border: none; padding: 0;">
                @if(!empty($logoEducacion))
                    <img src="{{ $logoEducacion }}" alt="Educación · TecNM" style="height: 36px;">
                @endif
            </td>
            <td style="width: 40%; text-align: right; vertical-align: middle; border: none; padding: 0;">
                @if(!empty($logoBandera))
                    <img src="{{ $logoBandera }}" alt="Bandera" style="height: 32px;">
                @endif
            </td>
        </tr>
    </table>

    <!-- Encabezado oficial con referencia ISO 9001 / ISO 14001 + Logo ITV -->
    <table class="iso-header-table">
        <tr>
            <td style="width: 54%;">
                <div class="header-title">
                    Solicitud-Orden de Trabajo de Mantenimientos<br>
                    y/o Servicios
                </div>
            </td>
            <td style="width: 21%;" class="header-iso-meta">
                <strong>Código:</strong> {{ config('sigem.formatos.orden_trabajo.codigo', 'F-CC-04') }}<br>
                <strong>Folio:</strong> {{ $folio ?? '—' }}
            </td>
            <td class="header-logo-cell" style="width: 25%;" rowspan="2">
                @if(!empty($logoItv))
                    <img src="{{ $logoItv }}" alt="{{ $config['institucion']['nombre'] }}">
                @endif
                <div class="header-inst">{{ $config['institucion']['nombre'] }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="header-ref">
                    Docto No Controlado Hace Referencia a la norma {{ $config['normas']['iso_9001'] }}:<br>
                    {{ $config['normas']['referencia_9001'] }}<br>
                    Referencia a la Norma {{ $config['normas']['iso_14001'] }} {{ $config['normas']['referencia_14001'] }}
                </div>
            </td>
            <td class="header-iso-meta">
                <strong>Revisión:</strong> {{ config('sigem.formatos.orden_trabajo.revision', '01') }}<br>
                <strong>Estado:</strong> {{ $estado ?? '—' }}
            </td>
        </tr>
    </table>

    <table class="top-meta-wrapper">
        <tr>
            <td style="width: 56%; padding-right: 10px;">
                <div class="folio-box">FOLIO: {{ $folio ?? '—' }}</div>
                <div style="font-size: 9px; line-height: 1.45;">
                    <strong>Tipo de mantenimiento:</strong> {{ $tipoMantenimiento ?? '—' }}<br>
                    <strong>Tipo de servicio:</strong> {{ $tipoServicio ?? '—' }}<br>
                    <strong>Fecha inicio:</strong> {{ $fechaInicio ?? '—' }} &nbsp;|&nbsp; <strong>Fecha fin:</strong> {{ $fechaFin ?? '—' }}
                </div>
            </td>
            <td style="width: 44%;">
                <table class="checkbox-table">
                    <tr>
                        <td>{{ $config['recursos_materiales']['nombre'] }}</td>
                        <td class="mark-cell">&nbsp;</td>
                    </tr>
                    <tr>
                        <td>Mantenimiento de Equipo</td>
                        <td class="mark-cell">&nbsp;</td>
                    </tr>
                    <tr>
                        <td>{{ $config['centro_computo']['nombre'] }}</td>
                        <td class="mark-cell">X</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
@endsection

@section('contenido')
    <!-- Área Solicitante y Solicitante -->
    <div class="field-box">
        <span class="field-label">Área Solicitante:</span> {{ $departamento }}
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <span class="field-label">Solicitante:</span> {{ $solicitante }}
    </div>

    <!-- Fecha y Hora de Elaboración -->
    <div class="field-box">
        <span class="field-label">Fecha de Elaboración:</span> {{ $fecha }}
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <span class="field-label">Hora:</span> {{ $hora ?? '—' }}
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <span class="field-label">Área:</span> {{ $area ?? '—' }}
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <span class="field-label">Receptor:</span> {{ $receptor ?? '—' }}
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <span class="field-label">Tipo de Propiedad:</span> {{ $tipoPropiedad ?? 'Propio' }}
    </div>

    <!-- Datos del Equipo (PDF-03) -->
    <table class="equipo-table">
        <thead>
            <tr>
                <th style="width: 16%;">Código</th>
                <th style="width: 30%;">Equipo</th>
                <th style="width: 16%;">Marca</th>
                <th style="width: 18%;">Modelo</th>
                <th style="width: 20%;">No. Serie</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $equipo['codigo'] ?? '—' }}</td>
                <td>{{ $equipo['nombre'] ?? '—' }}</td>
                <td>{{ $equipo['marca'] ?? '—' }}</td>
                <td>{{ $equipo['modelo'] ?? '—' }}</td>
                <td>{{ $equipo['num_serie'] ?? 'S/N' }}</td>
            </tr>
        </tbody>
    </table>

    <!-- Técnico asignado (maneja num_control_tecnico null para Admin) -->
    <div class="field-box">
        <span class="field-label">Técnico asignado:</span> {{ $nombreTecnico ?? '—' }}
        @if(!empty($numControlTecnico))
            &nbsp;&nbsp;|&nbsp;&nbsp;
            <span class="field-label">No. Control:</span> {{ $numControlTecnico }}
        @endif
    </div>

    <!-- Descripción del servicio solicitado o falla a reparar -->
    <table class="desc-table">
        <tr>
            <th>Descripción del servicio solicitado o falla a reparar:</th>
        </tr>
        <tr>
            <td class="desc-body">{!! nl2br(e($descripcion_falla)) !!}</td>
        </tr>
    </table>

    <!-- Bloque de 3 firmas (Solicitante, Técnico, Vo.Bo. Admin) -->
    <table class="firmas-table">
        <tr>
            <td>
                <div class="firma-espacio"></div>
                <div class="firma-nombre">{{ $solicitante }}</div>
                <div>Nombre y Firma Solicitante</div>
            </td>
            <td>
                <div class="firma-espacio"></div>
                <div class="firma-nombre">{{ $nombreTecnico ?? '—' }}</div>
                <div>Nombre y Firma Técnico</div>
            </td>
            <td>
                <div class="firma-espacio"></div>
                <div class="firma-nombre">{{ $jefeCentroComputo ?? '' }}</div>
                <div>Vo.Bo. Jefe Centro de Cómputo</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        C.c.p. Área Solicitante.
    </div>
@endsection

@section('footer')
    <table class="footer-table" style="width: 100%; border-collapse: collapse; border-top: 1px solid #d1d5db; margin-top: 10px; padding-top: 5px;">
        <tr>
            <td style="width: 26%; text-align: left; vertical-align: middle;">
                @if(!empty($logoMargaritaMaza))
                    <img src="{{ $logoMargaritaMaza }}" alt="2026 Margarita Maza" style="height: 30px;">
                @endif
            </td>
            <td style="width: 48%; text-align: center; vertical-align: middle; font-size: 7.5pt; color: #4b5563; line-height: 1.3;">
                {{ $config['institucion']['direccion'] ?? '' }}<br>
                Tel. {{ $config['institucion']['telefono'] ?? '' }} &middot;
                e-mail: {{ $config['institucion']['email'] ?? '' }} &middot;
                {{ $config['institucion']['web'] ?? '' }}
            </td>
            <td style="width: 26%; text-align: right; vertical-align: middle;">
                @if(!empty($logoCertificaciones))
                    <img src="{{ $logoCertificaciones }}" alt="Certificaciones" style="height: 22px;">
                @elseif(!empty($logoItv))
                    <img src="{{ $logoItv }}" alt="ITV" style="height: 22px;">
                @endif
            </td>
        </tr>
    </table>
@endsection
