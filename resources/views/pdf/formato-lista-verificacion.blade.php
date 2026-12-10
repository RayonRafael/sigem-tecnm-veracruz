@extends('pdf.layouts.formato-base')

@section('titulo', 'Mantenimiento - Lista de Verificación')

@section('estilos')
        @page {
            margin: 12mm 12mm;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #000000;
            line-height: 1.3;
        }

        .lv-header-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #000000;
            margin-bottom: 10px;
        }

        .lv-header-table td {
            border: none;
            padding: 6px 10px;
            vertical-align: middle;
        }

        .lv-logo-cell {
            width: 18%;
            text-align: left;
        }

        .lv-logo-cell img {
            width: 78px;
            height: auto;
            display: block;
        }

        .lv-titles-cell {
            width: 64%;
            text-align: center;
        }

        .lv-spacer-cell {
            width: 18%;
            text-align: right;
            font-size: 9px;
            font-weight: bold;
        }

        .header-institucion {
            font-size: 12.5px;
            font-weight: bold;
            letter-spacing: 0.2px;
            margin-bottom: 3px;
        }

        .header-depto {
            font-size: 10.5px;
            font-weight: bold;
            margin-bottom: 3px;
        }

        .header-titulo {
            font-size: 10.5px;
            font-weight: bold;
        }

        .tabla-responsables {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .tabla-responsables td {
            border: 1px solid #000000;
            padding: 6px 9px;
            width: 50%;
            vertical-align: top;
            font-size: 9.5px;
        }

        .equipo-resumen {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
            font-size: 9px;
        }

        .equipo-resumen th {
            border: 1px solid #000000;
            background-color: #e5e7eb;
            padding: 4px 6px;
            text-align: left;
            font-weight: bold;
        }

        .equipo-resumen td {
            border: 1px solid #000000;
            padding: 4px 6px;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .fecha-line {
            text-align: right;
            margin-bottom: 6px;
            font-weight: bold;
            font-size: 9.5px;
        }

        .tabla-verificacion {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 10px;
        }

        .tabla-verificacion th {
            border: 1px solid #000000;
            padding: 5px 8px;
            font-size: 10px;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
        }

        .tabla-verificacion tbody td {
            border: 1px solid #000000;
            padding: 8px;
            min-height: 220px;
            vertical-align: top;
            font-size: 9.5px;
            line-height: 1.4;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .col-espacio {
            width: 28%;
            text-align: left;
        }

        .col-hallazgo {
            width: 56%;
            text-align: left;
        }

        .col-atendido {
            width: 16%;
        }

        .col-si {
            width: 8%;
            text-align: center !important;
            font-weight: bold;
        }

        .col-no {
            width: 8%;
            text-align: center !important;
            font-weight: bold;
        }

        .titulo-firmas {
            margin-top: 6px;
            margin-bottom: 4px;
            font-size: 10px;
            font-weight: bold;
        }

        .tabla-firmas {
            width: 100%;
            border-collapse: collapse;
        }

        .tabla-firmas td {
            border: 1px solid #000000;
            padding: 6px 9px;
            width: 50%;
            height: 52px;
            vertical-align: bottom;
            font-size: 9.5px;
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

    <!-- Encabezado oficial: Logo ITV a la izquierda y títulos centrados -->
    <table class="lv-header-table">
        <tr>
            <td class="lv-logo-cell">
                @if(!empty($logoItv))
                    <img src="{{ $logoItv }}" alt="{{ $config['institucion']['nombre'] ?? 'Instituto Tecnológico de Veracruz' }}">
                @endif
            </td>
            <td class="lv-titles-cell">
                <div class="header-institucion">{{ mb_strtoupper($config['institucion']['nombre'] ?? 'INSTITUTO TECNOLÓGICO DE VERACRUZ', 'UTF-8') }}</div>
                <div class="header-depto">MANTENIMIENTO</div>
                <div class="header-titulo">LISTA DE VERIFICACIÓN</div>
            </td>
            <td class="lv-spacer-cell">FOLIO: {{ $folio ?? '—' }}</td>
        </tr>
    </table>

    <!-- Tabla de responsables (Subdirección unificada) -->
    <table class="tabla-responsables">
        <tr>
            <td><strong>{{ $config['centro_computo']['nombre'] ?? 'Centro de Cómputo' }}</strong></td>
            <td>{{ $jefeCentroComputo }}</td>
        </tr>
        <tr>
            <td><strong>{{ $subdireccion }}</strong></td>
            <td>{{ $responsable ?? $jefeSubdireccion }}</td>
        </tr>
    </table>

    <!-- Datos del equipo verificado (PDF-04) -->
    <table class="equipo-resumen">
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

    <!-- Fecha y Hora -->
    <div class="fecha-line">FOLIO: {{ $folio ?? '—' }} &nbsp;&nbsp;|&nbsp;&nbsp; Fecha: {{ $fecha }} &nbsp;&nbsp;|&nbsp;&nbsp; Hora: {{ $hora ?? '—' }}</div>
@endsection

@section('contenido')
    <!-- Tabla principal de verificación -->
    <table class="tabla-verificacion">
        <thead>
            <tr>
                <th class="col-espacio" rowspan="2">Espacio Revisado</th>
                <th class="col-hallazgo" rowspan="2">Hallazgo</th>
                <th class="col-atendido" colspan="2">Atendido</th>
            </tr>
            <tr>
                <th class="col-si">SÍ</th>
                <th class="col-no">NO</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="col-espacio">
                    <strong>{{ $espacioRevisado }}</strong>
                    <div style="font-size: 8.5px; color: #374151; margin-top: 6px; line-height: 1.4;">
                        <strong>Depto:</strong> {{ $departamento ?? '—' }}<br>
                        <strong>Receptor:</strong> {{ $receptor ?? '—' }}<br>
                        <strong>Propiedad:</strong> {{ $tipoPropiedad ?? 'Propio' }}<br>
                        <strong>Tipo Mantto:</strong> {{ $tipoMantenimiento ?? '—' }}
                    </div>
                </td>
                <td class="col-hallazgo">{!! nl2br(e($hallazgo)) !!}</td>
                <td class="col-si">{{ $atendidoSi ? 'X' : '' }}</td>
                <td class="col-no">{{ $atendidoSi ? '' : 'X' }}</td>
            </tr>
        </tbody>
    </table>

    <!-- Título Firmas -->
    <div class="titulo-firmas">Validación y Firmas</div>

    <!-- Tabla de firmas con espacio suficiente (>=48px) -->
    <table class="tabla-firmas">
        <tr>
            <td>{{ ($config['centro_computo']['nombre'] ?? 'Centro de Cómputo') . ' Realizó' }}</td>
            <td>{{ $nombreTecnico }}@if(!empty($numControlTecnico)) (No. Control: {{ $numControlTecnico }})@endif</td>
        </tr>
        <tr>
            <td>Vo.Bo. Recibió</td>
            <td>&nbsp;</td>
        </tr>
    </table>
@endsection

@section('footer')
    <table class="footer-table" style="width: 100%; border-collapse: collapse; border-top: 1px solid #d1d5db; margin-top: 12px; padding-top: 6px;">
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
