@props([
    'tipo',
    'id',
])

<div class="sigem-pdf-actions">
    <a href="{{ route('reportes.pdf', ['tipo' => $tipo, 'id' => $id, 'preview' => 1]) }}"
       target="_blank"
       rel="noopener noreferrer"
       class="sigem-btn-pdf-view"
       title="Abrir PDF en nueva pestaña"
       aria-label="Abrir PDF en nueva pestaña">
        <span aria-hidden="true">📄</span>
    </a>
    <a href="{{ route('reportes.pdf', ['tipo' => $tipo, 'id' => $id, 'download' => 1]) }}"
       class="sigem-btn-pdf-download"
       title="Descargar PDF"
       aria-label="Descargar PDF">
        <span aria-hidden="true">⬇</span>
    </a>
</div>
