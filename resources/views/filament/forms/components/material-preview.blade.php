@php
    /** @var \App\Models\Material $material */
    $stock = $material->stock_actual;
    $stockMin = (int) ($material->stock_minimo ?? 0);
    $badgeBg = $stock <= 0 ? '#fef2f2' : ($stock <= $stockMin ? '#fffbeb' : '#f0fdf4');
    $badgeColor = $stock <= 0 ? '#b91c1c' : ($stock <= $stockMin ? '#b45309' : '#15803d');
    $badgeBorder = $stock <= 0 ? '#fecaca' : ($stock <= $stockMin ? '#fde68a' : '#bbf7d0');
@endphp

<div class="sigem-preview-card" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin-top:4px;">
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
</div>
