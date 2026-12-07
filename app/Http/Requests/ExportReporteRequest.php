<?php

namespace App\Http\Requests;

use App\Services\ConfigPreferenciasService;
use App\Support\SigemReportExporter;
use Illuminate\Foundation\Http\FormRequest;

class ExportReporteRequest extends FormRequest
{
    /** Reportes administrativos restringidos exclusivamente a Administrador. */
    private const REPORTES_SOLO_ADMIN = [
        'historico_actividad_usuario',
        'rentas_gasto_mensual',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! $user->activo) {
            return false;
        }

        $tipo = (string) $this->route('tipo', '');
        if (SigemReportExporter::findReporte($tipo) === null) {
            return false;
        }

        $canonical = SigemReportExporter::$aliasMap[$tipo] ?? $tipo;

        if (! $user->esAdmin()) {
            if (! $user->can('reportes.inventario')) {
                return false;
            }
            if (in_array($canonical, self::REPORTES_SOLO_ADMIN, true)) {
                return false;
            }
            if (! ConfigPreferenciasService::esReporteVisibleParaSS($tipo)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'formato' => ['nullable', 'string', 'max:10'],
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date'],
            'departamento_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'aula' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function tipoCanonico(): string
    {
        $tipo = (string) $this->route('tipo', '');

        return SigemReportExporter::$aliasMap[$tipo] ?? $tipo;
    }

    public function formatoNormalizado(): string
    {
        $formato = strtolower((string) $this->input('formato', 'xlsx'));

        return in_array($formato, ['xlsx', 'csv'], true) ? $formato : 'xlsx';
    }

    /**
     * @return array<string, mixed>
     */
    public function filtros(): array
    {
        return [
            'fecha_desde' => $this->input('fecha_desde'),
            'fecha_hasta' => $this->input('fecha_hasta'),
            'departamento_id' => $this->input('departamento_id'),
            'area_id' => $this->input('area_id'),
            'aula' => $this->input('aula'),
        ];
    }
}
