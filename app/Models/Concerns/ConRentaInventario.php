<?php

namespace App\Models\Concerns;

use App\Support\SigemReportExporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

trait ConRentaInventario
{
    /**
     * Fecha fin de renta: toma especificaciones['renta_fecha_fin'], respaldo en fecha_fin_renta,
     * o calcula automáticamente fecha_registro + 3 años cuando tipo_propiedad = 'Rentado'.
     */
    public function getRentaFechaFinAttribute(): ?Carbon
    {
        if ($this->tipo_propiedad !== 'Rentado') {
            return null;
        }

        if (! empty($this->especificaciones['renta_fecha_fin'])) {
            return Carbon::parse($this->especificaciones['renta_fecha_fin'])->startOfDay();
        }

        if ($this->fecha_fin_renta) {
            return Carbon::parse($this->fecha_fin_renta)->startOfDay();
        }

        if ($this->fecha_registro) {
            return Carbon::parse($this->fecha_registro)->startOfDay()->addYears(3);
        }

        return null;
    }

    /**
     * Estado semafórico de la renta: 'Vencida' (🔴), 'Por vencer' (🟡 0-6 meses), 'Vigente' (🟢 > 6 meses).
     */
    public function getRentaEstadoAttribute(): ?string
    {
        if ($this->tipo_propiedad !== 'Rentado') {
            return null;
        }

        $fin = $this->renta_fecha_fin;
        if (! $fin) {
            return null;
        }

        $hoy = Carbon::now()->startOfDay();

        if ($fin->lt($hoy)) {
            return 'Vencida';
        }

        if ($fin->lte($hoy->copy()->addMonths(6))) {
            return 'Por vencer';
        }

        return 'Vigente';
    }

    /**
     * Días restantes (positivo) o días transcurridos desde vencimiento (negativo).
     */
    public function getRentaDiasRestantesAttribute(): ?int
    {
        if ($this->tipo_propiedad !== 'Rentado') {
            return null;
        }

        $fin = $this->renta_fecha_fin;

        return $fin ? (int) Carbon::now()->startOfDay()->diffInDays($fin->copy()->startOfDay(), false) : null;
    }

    /**
     * Resumen consolidado de equipos rentados para Dashboard y alertas (SQL directo + cacheado O(1), PK-13).
     *
     * @return array{total: int, vigentes: int, por_vencer: int, vencidas: int, sin_fecha: int}
     */
    public static function resumenRentas(): array
    {
        $ver = SigemReportExporter::cacheVersion();
        $hoy = Carbon::now()->startOfDay();
        $hoyStr = $hoy->toDateString();
        $limiteStr = $hoy->copy()->addMonths(6)->toDateString();

        return Cache::remember("sigem_resumen_rentas_v{$ver}_{$hoyStr}", SigemReportExporter::CACHE_TTL_SECONDS, function () use ($hoyStr, $limiteStr): array {
            $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
            $fechaFinExpr = $driver === 'sqlite'
                ? "COALESCE(
                    NULLIF(NULLIF(json_extract(especificaciones, '$.renta_fecha_fin'), 'null'), ''),
                    date(fecha_fin_renta),
                    CASE WHEN fecha_registro IS NOT NULL THEN date(fecha_registro, '+3 years') ELSE NULL END
                )"
                : "COALESCE(
                    STR_TO_DATE(SUBSTRING(NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(especificaciones, '$.renta_fecha_fin')), 'null'), ''), 1, 10), '%Y-%m-%d'),
                    DATE(fecha_fin_renta),
                    CASE WHEN fecha_registro IS NOT NULL THEN DATE_ADD(DATE(fecha_registro), INTERVAL 3 YEAR) ELSE NULL END
                )";

            $agg = static::toBase()
                ->whereNull('deleted_at')
                ->where('tipo_propiedad', 'Rentado')
                ->whereNotIn('estado', [
                    \App\Enums\EstadoInventario::DadoDeBaja->value,
                    \App\Enums\EstadoInventario::DevueltoAProveedor->value,
                ])
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN ({$fechaFinExpr}) IS NOT NULL AND ({$fechaFinExpr}) < ? THEN 1 ELSE 0 END) as vencidas,
                    SUM(CASE WHEN ({$fechaFinExpr}) IS NOT NULL AND ({$fechaFinExpr}) >= ? AND ({$fechaFinExpr}) <= ? THEN 1 ELSE 0 END) as por_vencer,
                    SUM(CASE WHEN ({$fechaFinExpr}) IS NOT NULL AND ({$fechaFinExpr}) > ? THEN 1 ELSE 0 END) as vigentes,
                    SUM(CASE WHEN ({$fechaFinExpr}) IS NULL THEN 1 ELSE 0 END) as sin_fecha
                ", [$hoyStr, $hoyStr, $limiteStr, $limiteStr])
                ->first();

            return [
                'total' => (int) ($agg->total ?? 0),
                'vigentes' => (int) ($agg->vigentes ?? 0),
                'por_vencer' => (int) ($agg->por_vencer ?? 0),
                'vencidas' => (int) ($agg->vencidas ?? 0),
                'sin_fecha' => (int) ($agg->sin_fecha ?? 0),
            ];
        });
    }
}
