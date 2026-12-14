@php
    /** @var \App\Models\Material $material */
    $stock = (int) $material->stock_actual;
    $stockMin = (int) ($material->stock_minimo ?? 0);
    $cantidadSolicitada = max(1, (int) ($cantidad ?? 1));
    $exigeStock = (bool) ($requiereStock ?? true);
    $excedeStock = $exigeStock && $cantidadSolicitada > $stock;
    $badgeBg = ($stock <= 0 || $excedeStock) ? '#fef2f2' : ($stock <= $stockMin ? '#fffbeb' : '#f0fdf4');
    $badgeColor = ($stock <= 0 || $excedeStock) ? '#b91c1c' : ($stock <= $stockMin ? '#b45309' : '#15803d');
    $badgeBorder = ($stock <= 0 || $excedeStock) ? '#fecaca' : ($stock <= $stockMin ? '#fde68a' : '#bbf7d0');
@endphp

<div class="sigem-preview-card" style="background:#f8fafc;border:1px solid {{ $excedeStock ? '#fca5a5' : '#e2e8f0' }};border-radius:8px;padding:12px 14px;margin-top:4px;">
    <div class="sigem-preview-title" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;font-weight:600;font-size:0.93rem;color:#0f172a;margin-bottom:6px;">
        <span>📦 {{ $material->nombre }}</span>
        <span class="sigem-preview-badge" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:0.75rem;font-weight:600;background:{{ $badgeBg }};color:{{ $badgeColor }};border:1px solid {{ $badgeBorder }};">
            Disponible: {{ $stock }} {{ $material->unidad?->nombre ?? 'uds.' }}
        </span>
    </div>
    <div class="sigem-preview-detail" style="display:flex;flex-wrap:wrap;gap:6px 14px;font-size:0.83rem;color:#475569;">
        <span><b>Marca:</b> {{ $material->marca?->nombre ?? 'Sin marca' }}</span>
        <span><b>Tipo:</b> {{ $material->tipo?->nombre ?? 'Sin tipo' }}</span>
        <span><b>Unidad:</b> {{ $material->unidad?->nombre ?? 'Pieza' }}</span>
        <span><b>Stock mínimo:</b> {{ $stockMin }}</span>
    </div>
    @if($excedeStock)
        <div role="alert" style="margin-top:8px;padding:8px 10px;border-radius:6px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:0.84rem;font-weight:600;">
            ⚠️ La cantidad solicitada ({{ $cantidadSolicitada }}) excede el stock disponible ({{ $stock }}).
        </div>
    @endif
</div>
