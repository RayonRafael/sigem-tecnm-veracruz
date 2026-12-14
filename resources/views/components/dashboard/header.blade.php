@props([
    'panel' => 'admin',
    'saludo' => '',
    'nombreCorto' => '',
])

@if($panel === 'admin')
    <div class="sigem-hero sigem-dash-hero">
        <div>
            <h1 id="sigem-hero-hi">👋 <span x-text="getGreeting()">{{ $saludo }}</span>, {{ $nombreCorto }}</h1>
            <p>Supervisa las solicitudes de material y autorizaciones de mantenimiento del Centro de Cómputo.</p>
        </div>
    </div>
@else
    <div class="sigem-hero sigem-dash-hero" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 id="sigem-hero-hi">👋 <span x-text="getGreeting()">{{ $saludo }}</span>, {{ $nombreCorto ?: 'Alumno' }}</h1>
            <p>Gestiona tus solicitudes de material, reportes de mantenimiento y consulta el inventario del instituto.</p>
        </div>
        <div class="sigem-hero-actions" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <a href="{{ url('/servicio-social/solicituds?abrir=create') }}" class="sigem-btn sigem-btn--primary sigem-btn--md">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                <span>Crear solicitud</span>
            </a>
            <a href="{{ url('/servicio-social/mantenimientos?abrir=create') }}" class="sigem-btn sigem-btn--neutral sigem-btn--md">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M14.5 10a4.5 4.5 0 0 0 4.284-5.882c-.105-.324-.51-.391-.752-.15L15.34 6.66a.454.454 0 0 1-.493.11 3.01 3.01 0 0 1-1.618-1.616.455.455 0 0 1 .11-.494l2.694-2.692c.24-.241.174-.647-.15-.752a4.5 4.5 0 0 0-5.873 4.575c.055.873-.128 1.808-.8 2.368l-7.23 6.024a2.724 2.724 0 1 0 3.837 3.837l6.024-7.23c.56-.672 1.495-.855 2.368-.8.096.007.193.01.291.01ZM5 16a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z" clip-rule="evenodd" />
                </svg>
                <span>Reportar mantenimiento</span>
            </a>
        </div>
    </div>
@endif
