@php
    /** @var \App\Models\Inventario $inventario */
    $estado = (string) ($inventario->estado ?? 'Disponible');
    $badgeBg = match ($estado) {
        'Disponible' => '#f0fdf4',
        'Asignado' => '#eff6ff',
        'Dañado' => '#fef2f2',
        default => '#fffbeb',
    };
    $badgeColor = match ($estado) {
        'Disponible' => '#15803d',
        'Asignado' => '#1d4ed8',
        'Dañado' => '#b91c1c',
        default => '#b45309',
    };
    $badgeBorder = match ($estado) {
        'Disponible' => '#bbf7d0',
        'Asignado' => '#bfdbfe',
        'Dañado' => '#fecaca',
        default => '#fde68a',
    };
@endphp

<div class="sigem-preview-card" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin-top:4px;">
    <div class="sigem-preview-title" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;font-weight:600;font-size:0.93rem;color:#0f172a;margin-bottom:6px;">
        <span>💻 {{ $inventario->codigo ?: ($inventario->num_serie ?: 'Sin código') }} — {{ $inventario->material?->nombre ?? ($inventario->subtipo ?: 'Equipo') }}</span>
        <span class="sigem-preview-badge" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:0.75rem;font-weight:600;background:{{ $badgeBg }};color:{{ $badgeColor }};border:1px solid {{ $badgeBorder }};">
            {{ $estado }}
        </span>
    </div>
    <div class="sigem-preview-detail" style="display:flex;flex-wrap:wrap;gap:6px 14px;font-size:0.83rem;color:#475569;">
        <span><b>Marca:</b> {{ $inventario->material?->marca?->nombre ?? '—' }}</span>
        <span><b>Modelo:</b> {{ $inventario->modelo ?: ($inventario->material?->modelo ?: '—') }}</span>
        <span><b>Serie:</b> {{ $inventario->num_serie ?: '—' }}</span>
        <span><b>Área:</b> {{ $inventario->area?->nombre ?? 'Sin área' }}</span>
        @if ($inventario->salon?->nombre || $inventario->aula)
            <span><b>Salón:</b> {{ $inventario->salon?->nombre ?? $inventario->aula }}</span>
        @endif
    </div>
</div>
