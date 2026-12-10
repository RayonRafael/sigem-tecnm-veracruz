@extends('pdf.layouts.formato-base')

@section('titulo', 'Entrega de Equipo / Bien')

@section('estilos')
        @page {
            margin: 11mm 14mm;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #000000;
            line-height: 1.3;
        }

        .formato-encabezado {
            margin-bottom: 8px;
        }

        .header-logos {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .header-logos td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .logo-izq {
            width: 58%;
            text-align: left;
        }

        .logo-educacion {
            height: 44px;
            width: auto;
            vertical-align: middle;
        }

        .logo-sep {
            height: 38px;
            width: auto;
            vertical-align: middle;
        }

        .logo-divider {
            display: inline-block;
            border-left: 1px solid #9ca3af;
            height: 30px;
            margin: 0 10px;
            vertical-align: middle;
        }

        .logo-tecnm {
            height: 36px;
            width: auto;
            vertical-align: middle;
        }

        .logo-der {
            width: 42%;
            text-align: right;
        }

        .logo-bandera {
            height: 40px;
            width: auto;
        }

        .logo-itv {
            height: 50px;
            width: auto;
        }

        .header-inst-block {
            text-align: right;
            margin-bottom: 8px;
            line-height: 1.3;
        }

        .header-institucion {
            font-size: 10.5px;
            font-weight: bold;
        }

        .header-subdireccion,
        .header-centro {
            font-size: 9.5px;
        }

        .folio-fecha-row {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .folio-fecha-row td {
            border: none;
            padding: 0;
            font-size: 10px;
        }

        .folio-badge {
            font-weight: bold;
            font-size: 10.5px;
            color: #111827;
        }

        .lugar-fecha {
            text-align: right;
            font-size: 10px;
        }

        .field-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 7px;
        }

        .field-table td {
            border: 1.5px solid #000000;
            padding: 5px 9px;
            vertical-align: top;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .field-box-sm td {
            min-height: 34px;
        }

        .field-box-md td {
            min-height: 44px;
        }

        .field-label {
            font-size: 9.5px;
            font-weight: bold;
            color: #111827;
            margin-bottom: 2px;
        }

        .field-value {
            font-size: 10px;
            font-weight: normal;
            color: #000000;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .fecha-hora-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .fecha-hora-table td {
            border: 1.5px solid #000000;
            padding: 6px 9px;
            font-size: 9.5px;
        }

        .underline-val {
            display: inline-block;
            border-bottom: 1px solid #000000;
            padding: 0 16px 1px 12px;
            margin-left: 4px;
            margin-right: 14px;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
            font-size: 9px;
        }

        .items-table th {
            border: 1.5px solid #000000;
            background-color: #e5e7eb;
            padding: 5px 6px;
            text-align: left;
            font-weight: bold;
        }

        .items-table td {
            border: 1px solid #000000;
            padding: 5px 6px;
            vertical-align: top;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .firmas-container {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }

        .firmas-container td {
            border: none;
            width: 33.33%;
            text-align: center;
            vertical-align: bottom;
            padding: 0 10px;
        }

        .firma-espacio {
            min-height: 48px;
        }

        .firma-nombre {
            font-size: 9.5px;
            font-weight: bold;
            margin-bottom: 3px;
        }

        .firma-line {
            border-top: 1px solid #000000;
            padding-top: 4px;
            font-size: 9px;
        }

        .formato-footer {
            margin-top: 18px;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
            border-top: 1px solid #d1d5db;
            padding-top: 6px;
        }

        .footer-table td {
            border: none;
            padding-top: 6px;
            vertical-align: middle;
        }

        .footer-left {
            width: 26%;
            text-align: left;
        }

        .footer-left img {
            height: 34px;
            max-width: 100%;
        }

        .footer-info {
            width: 46%;
            text-align: center;
            font-size: 7.5pt;
            color: #374151;
            line-height: 1.35;
        }

        .footer-seals {
            width: 28%;
            text-align: right;
        }

        .footer-seals img {
            height: 24px;
            width: auto;
            margin-left: 4px;
            vertical-align: middle;
        }
@endsection

@section('encabezado')
    <table class="header-logos">
        <tr>
            <td class="logo-izq">
                @if(!empty($logoEducacion))
                    <img class="logo-educacion" src="{{ $logoEducacion }}" alt="Educación · TecNM">
                @else
                    @if(!empty($logoSep))
                        <img class="logo-sep" src="{{ $logoSep }}" alt="SEP">
                    @endif
                    @if(!empty($logoSep) && !empty($logoTecnm))
                        <span class="logo-divider"></span>
                    @endif
                    @if(!empty($logoTecnm))
                        <img class="logo-tecnm" src="{{ $logoTecnm }}" alt="TecNM">
                    @endif
                @endif
            </td>
            <td class="logo-der">
                @if(!empty($logoBandera))
                    <img class="logo-bandera" src="{{ $logoBandera }}" alt="Bandera">
                @elseif(!empty($logoItv))
                    <img class="logo-itv" src="{{ $logoItv }}" alt="ITV">
                @endif
            </td>
        </tr>
    </table>

    <div class="header-inst-block">
        <div class="header-institucion">{{ $config['institucion']['nombre'] ?? 'Instituto Tecnológico de Veracruz' }}</div>
        <div class="header-subdireccion">{{ $config['subdireccion']['nombre'] ?? 'Subdirección de Servicios Administrativos' }}</div>
        <div class="header-centro">{{ $config['centro_computo']['nombre'] ?? 'Centro de Cómputo' }}</div>
    </div>

    <table class="folio-fecha-row">
        <tr>
            <td class="folio-badge">FOLIO: {{ $folio ?? '—' }}</td>
            <td class="lugar-fecha">{{ $config['institucion']['ciudad'] ?? 'H. Veracruz, Ver.' }}, {{ $fechaEntrega ?? $fecha }}</td>
        </tr>
    </table>
@endsection

@section('contenido')
    <!-- Unidad Orgánica (Departamento / Área) y Receptor -->
    <table class="field-table field-box-sm">
        <tr>
            <td style="width: 55%;">
                <div class="field-label">Unidad Orgánica:</div>
                <div class="field-value">{{ $unidadOrganica }}</div>
            </td>
            <td style="width: 45%;">
                <div class="field-label">Receptor:</div>
                <div class="field-value">{{ $receptorNombre ?? $nombreRecepcion }}</div>
            </td>
        </tr>
    </table>

    <!-- Fecha, Hora, Tipo de asignación y Propiedad -->
    <table class="fecha-hora-table">
        <tr>
            <td>
                <strong>Fecha de entrega:</strong> <span class="underline-val">{{ $fechaEntrega ?? $fecha }}</span>
                <strong>Hora:</strong> <span class="underline-val">{{ $hora }}</span>
                <strong>Tipo de asignación:</strong> {{ $tipoSolicitud ?? '—' }}
                @if(!empty($fechaDevolucionEstimada))
                    &nbsp;|&nbsp; <strong>Devolución estimada:</strong> {{ $fechaDevolucionEstimada }}
                @endif
            </td>
        </tr>
        <tr>
            <td>
                <strong>Departamento:</strong> {{ $deptoDestino ?? $departamento ?? '—' }} &nbsp;|&nbsp;
                <strong>Área:</strong> {{ $areaDestino ?? $area ?? '—' }} &nbsp;|&nbsp;
                <strong>Tipo de Propiedad:</strong> {{ $tipoPropiedad ?? 'Propio' }}
            </td>
        </tr>
    </table>

    <!-- Detalle de bienes / equipos entregados (con cantidad real) -->
    @if(!empty($items))
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 9%; text-align: center;">Cant.</th>
                    <th style="width: 31%;">Descripción / Bien</th>
                    <th style="width: 14%;">Marca</th>
                    <th style="width: 16%;">Modelo</th>
                    <th style="width: 16%;">No. Serie</th>
                    <th style="width: 14%;">Código</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td style="text-align: center; font-weight: bold;">{{ $item['cantidad'] }}</td>
                        <td>{{ $item['nombre'] }}</td>
                        <td>{{ $item['marca'] }}</td>
                        <td>{{ $item['modelo'] }}</td>
                        <td>{{ $item['num_serie'] }}</td>
                        <td>{{ $item['codigo'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <table class="field-table field-box-sm">
            <tr>
                <td>
                    <div class="field-label">Bien que se entrega:</div>
                    <div class="field-value">{{ $bienEntrega }}</div>
                </td>
            </tr>
        </table>
        <table class="field-table field-box-sm">
            <tr>
                <td>
                    <div class="field-label">Marca/modelo/Serie:</div>
                    <div class="field-value">{{ $marcaModeloSerie }}</div>
                </td>
            </tr>
        </table>
    @endif

    <!-- Descripción adicional del Equipo/Bien -->
    @if(!empty($descripcion) && $descripcion !== '—')
        <table class="field-table field-box-sm">
            <tr>
                <td>
                    <div class="field-label">Especificaciones / Descripción del Bien:</div>
                    <div class="field-value">{!! nl2br(e($descripcion)) !!}</div>
                </td>
            </tr>
        </table>
    @endif

    <!-- Observaciones -->
    <table class="field-table field-box-md">
        <tr>
            <td>
                <div class="field-label">Observaciones:</div>
                <div class="field-value">{!! nl2br(e($observaciones)) !!}</div>
            </td>
        </tr>
    </table>

    <!-- Firmas: Entrega, Recepción y Vo.Bo. -->
    <table class="firmas-container">
        <tr>
            <td>
                <div class="firma-espacio"></div>
                <div class="firma-nombre">{{ $nombreEntrega }}</div>
                <div class="firma-line">Nombre y firma de quien hace la entrega</div>
            </td>
            <td>
                <div class="firma-espacio"></div>
                <div class="firma-nombre">{{ $nombreRecepcion }}</div>
                <div class="firma-line">Nombre y firma de quien hace la recepción</div>
            </td>
            <td>
                <div class="firma-espacio"></div>
                <div class="firma-nombre">{{ $jefeCentroComputo ?? '' }}</div>
                <div class="firma-line">Vo.Bo. Centro de Cómputo</div>
            </td>
        </tr>
    </table>
@endsection

@section('footer')
    <table class="footer-table">
        <tr>
            <td class="footer-left">
                @if(!empty($logoMargaritaMaza))
                    <img src="{{ $logoMargaritaMaza }}" alt="2026 Margarita Maza">
                @endif
            </td>
            <td class="footer-info">
                {{ $config['institucion']['direccion'] ?? '' }}<br>
                Tel. {{ $config['institucion']['telefono'] ?? '' }} &middot;
                e-mail: {{ $config['institucion']['email'] ?? '' }} &middot;
                {{ $config['institucion']['web'] ?? '' }}
            </td>
            <td class="footer-seals">
                @if(!empty($logoCertificaciones))
                    <img src="{{ $logoCertificaciones }}" alt="Certificaciones">
                @else
                    @if(!empty($logoItv))
                        <img src="{{ $logoItv }}" alt="ITV">
                    @endif
                    @if(!empty($logoIso14001))
                        <img src="{{ $logoIso14001 }}" alt="ISO 14001">
                    @endif
                    @if(!empty($logoIso9001))
                        <img src="{{ $logoIso9001 }}" alt="ISO 9001">
                    @endif
                @endif
            </td>
        </tr>
    </table>
@endsection
