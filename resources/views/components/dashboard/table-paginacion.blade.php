@props([
    'inventariosPaginados' => null,
])

@if($inventariosPaginados instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="sigem-table-footer">
        <div style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--sig-muted);">
            <label for="sigem-dash-per-page">Mostrar</label>
            <select id="sigem-dash-per-page" wire:model.live="perPage" class="fi-table-individual-search-select" aria-label="Registros por página" style="width: auto; padding: 3px 8px; font-size: 13px;">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
            @if($inventariosPaginados->total() > 0)
                <span aria-live="polite">por página · Mostrando {{ $inventariosPaginados->firstItem() }} a {{ $inventariosPaginados->lastItem() }} de {{ $inventariosPaginados->total() }} registros</span>
            @else
                <span aria-live="polite">por página · 0 registros</span>
            @endif
        </div>

        @if($inventariosPaginados->hasPages())
            <div style="display: flex; align-items: center; gap: 4px;">
                @if($inventariosPaginados->onFirstPage())
                    <button type="button" disabled class="sigem-pagination-btn">← Anterior</button>
                @else
                    <button type="button" wire:click="previousPage" class="sigem-pagination-btn">← Anterior</button>
                @endif

                <span style="padding: 5px 10px; font-size: 13px; font-weight: 600; color: var(--sig-text);">
                    Página {{ $inventariosPaginados->currentPage() }} de {{ $inventariosPaginados->lastPage() }}
                </span>

                @if($inventariosPaginados->hasMorePages())
                    <button type="button" wire:click="nextPage" class="sigem-pagination-btn">Siguiente →</button>
                @else
                    <button type="button" disabled class="sigem-pagination-btn">Siguiente →</button>
                @endif
            </div>
        @endif
    </div>
@endif
