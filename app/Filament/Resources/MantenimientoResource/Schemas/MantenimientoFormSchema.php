<?php

namespace App\Filament\Resources\MantenimientoResource\Schemas;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoRegistroInventario;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Illuminate\Validation\Rule;

class MantenimientoFormSchema
{
    /**
     * Estados de inventario que NO pueden recibir mantenimiento.
     *
     * @var list<string>
     */
    public const ESTADOS_BLOQUEADOS_MANTENIMIENTO = [
        EstadoInventario::DadoDeBaja->value,
        EstadoInventario::SolicitudDeBaja->value,
        EstadoInventario::DevueltoAProveedor->value,
        EstadoInventario::EnMantenimiento->value,
    ];

    public static function getSchema(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('🔧 Datos del mantenimiento')
                    ->extraAttributes(['class' => 'form-card'])
                    ->schema([
                        Forms\Components\Select::make('id_inventario')
                            ->label('¿Qué equipo necesita servicio?')
                            ->placeholder('Busca por código, serie, material o área...')
                            ->searchable()
                            ->live()
                            ->options(fn (?Mantenimiento $record): array => self::buscarEquiposElegibles('', $record))
                            ->getSearchResultsUsing(fn (string $search, ?Mantenimiento $record): array => self::buscarEquiposElegibles($search, $record))
                            ->getOptionLabelUsing(function ($value): ?string {
                                if (blank($value)) {
                                    return null;
                                }

                                return Inventario::with(['material', 'area'])
                                    ->find($value)
                                    ?->selectorFormateado();
                            })
                            ->disabled(fn (?Mantenimiento $record): bool => $record !== null
                                && $record->estado !== EstadoMantenimiento::PendienteRevisionAdmin->value)
                            ->dehydrated(fn (?Mantenimiento $record): bool => $record === null
                                || $record->estado === EstadoMantenimiento::PendienteRevisionAdmin->value)
                            ->required()
                            ->rules([
                                Rule::exists('inventario', 'id_inventario')->whereNull('deleted_at'),
                                fn (?Mantenimiento $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                    if (blank($value)) {
                                        return;
                                    }

                                    $inv = Inventario::whereNull('deleted_at')->find($value);
                                    if (! $inv) {
                                        $fail('El equipo no existe.');

                                        return;
                                    }

                                    if ($inv->estado_registro !== EstadoRegistroInventario::Aprobado->value || ! $inv->aprobado) {
                                        $fail('No se puede reportar mantenimiento de un equipo que no ha sido aprobado.');

                                        return;
                                    }

                                    if (in_array($inv->estado, [
                                        EstadoInventario::DadoDeBaja->value,
                                        EstadoInventario::SolicitudDeBaja->value,
                                        EstadoInventario::DevueltoAProveedor->value,
                                    ], true)) {
                                        $fail("El equipo está en estado \"{$inv->estado}\" y no puede recibir mantenimiento.");

                                        return;
                                    }

                                    if ($record === null && $inv->estado === EstadoInventario::EnMantenimiento->value) {
                                        $fail('El equipo ya se encuentra en mantenimiento.');

                                        return;
                                    }

                                    $queryActivos = $inv->mantenimientos()
                                        ->whereIn('estado', EstadoMantenimiento::activos());

                                    if ($record !== null) {
                                        $queryActivos->where('id_mantenimiento', '!=', $record->id_mantenimiento);
                                    }

                                    $mantActivos = $queryActivos->count();
                                    if ($mantActivos > 0) {
                                        $fail("El equipo ya tiene {$mantActivos} mantenimiento(s) activo(s). Espera a que se resuelvan.");
                                    }
                                },
                            ])
                            ->helperText('Solo se muestran equipos aprobados y disponibles sin mantenimiento activo.')
                            ->columnSpanFull(),

                        Forms\Components\Placeholder::make('equipo_preview')
                            ->label('')
                            ->visible(fn (Get $get): bool => filled($get('id_inventario')))
                            ->content(function (Get $get) {
                                $idInv = $get('id_inventario');
                                if (blank($idInv)) {
                                    return '';
                                }

                                $inv = Inventario::with(['material.marca', 'area', 'salon'])->find($idInv);
                                if (! $inv) {
                                    return '';
                                }

                                return view('filament.forms.components.equipo-preview', [
                                    'inventario' => $inv,
                                ]);
                            })
                            ->columnSpanFull(),

                        Forms\Components\Placeholder::make('aviso_bloqueo')
                            ->label('')
                            ->visible(fn (Get $get, ?Mantenimiento $record): bool => $record === null && filled($get('id_inventario')))
                            ->content(new \Illuminate\Support\HtmlString(
                                '<div role="note" style="display:flex;align-items:flex-start;gap:8px;padding:10px 14px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;font-size:13px;color:#92400e;">'
                                . '<span>⚠️</span> <span>Al enviar este reporte, el equipo quedará bloqueado en estado <strong>"En Mantenimiento"</strong> hasta que se complete o cancele el servicio.</span>'
                                . '</div>'
                            ))
                            ->columnSpanFull(),

                        Forms\Components\ViewField::make('tipo_mantenimiento')
                            ->label('Tipo de servicio')
                            ->view('filament.forms.components.tipo-mantenimiento-cards')
                            ->default('Correctivo')
                            ->live()
                            ->required()
                            ->columnSpanFull(),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('nombre_tecnico')
                                    ->label('Nombre del técnico')
                                    ->placeholder('Ej. Juan Pérez')
                                    ->default(fn () => auth()->user() ? trim(auth()->user()->name . ' ' . (auth()->user()->apellido_paterno ?? '')) : '')
                                    ->maxLength(150)
                                    ->required(),

                                Forms\Components\TextInput::make('num_control_tecnico')
                                    ->label('No. de control del técnico')
                                    ->placeholder('Ej. 20240001')
                                    ->default(fn () => auth()->user()?->num_control ?? '')
                                    ->maxLength(10)
                                    ->regex('/^[A-Za-z0-9\-]+$/')
                                    ->required(fn (): bool => (bool) auth()->user()?->hasRole('Servicio Social'))
                                    ->helperText(fn (): string => auth()->user()?->hasRole('Servicio Social')
                                        ? 'Obligatorio para prestadores de Servicio Social'
                                        : 'Opcional para personal técnico'),
                            ]),

                        Forms\Components\Textarea::make('descripcion_falla')
                            ->label(fn (Get $get): string => ($get('tipo_mantenimiento') ?? 'Correctivo') === 'Preventivo'
                                ? 'Actividades preventivas a realizar'
                                : 'Describe la falla')
                            ->placeholder(fn (Get $get): string => ($get('tipo_mantenimiento') ?? 'Correctivo') === 'Preventivo'
                                ? 'Ej. Limpieza general, cambio de pasta térmica, revisión de conexiones...'
                                : 'Ej. El equipo no enciende. Se escucha un ruido extraño al arrancar...')
                            ->helperText(fn (Get $get): string => ($get('tipo_mantenimiento') ?? 'Correctivo') === 'Preventivo'
                                ? 'Describe las actividades de mantenimiento preventivo (mínimo 10 caracteres).'
                                : (auth()->user()?->esAdmin()
                                    ? 'Describe la falla detectada con detalle (mínimo 10 caracteres).'
                                    : 'Entre más detalle des, más rápido se autoriza el servicio (mínimo 10 caracteres).'))
                            ->required()
                            ->minLength(10)
                            ->rows(3)
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('descripcion_trabajo')
                            ->label('Trabajo realizado / Hallazgo')
                            ->placeholder('Ej. Se reinstaló el sistema operativo y se aplicó limpieza interna...')
                            ->helperText('Se registra como hallazgo en la Lista de Verificación de Mantenimiento.')
                            ->rows(3)
                            ->visible(fn (?Mantenimiento $record): bool => $record !== null)
                            ->columnSpanFull(),

                        Forms\Components\Hidden::make('id_usuario_solicita')
                            ->dehydrated(false)
                            ->default(fn () => auth()->id()),

                        Forms\Components\Hidden::make('tipo_servicio')
                            ->dehydrated(false)
                            ->default(fn (): string => auth()->user()?->hasRole('Servicio Social')
                                ? 'Servicio Social'
                                : 'Personal Técnico'),

                        Forms\Components\Hidden::make('estado')
                            ->dehydrated(false)
                            ->default(EstadoMantenimiento::PendienteRevisionAdmin->value),

                        Forms\Components\Hidden::make('fecha_solicitud')
                            ->dehydrated(false)
                            ->default(now()),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Busca equipos elegibles para mantenimiento (excluyendo dados de baja, devueltos,
     * en mantenimiento, no aprobados y los que ya tienen un reporte activo).
     *
     * @return array<int, string>
     */
    public static function buscarEquiposElegibles(string $search = '', ?Mantenimiento $record = null): array
    {
        $query = Inventario::query()
            ->with(['material', 'area'])
            ->whereNull('deleted_at')
            ->where(function ($q) use ($record): void {
                $q->where(function ($elegible) use ($record): void {
                    $elegible->where('aprobado', true)
                        ->where('estado_registro', EstadoRegistroInventario::Aprobado->value)
                        ->whereNotIn('estado', self::ESTADOS_BLOQUEADOS_MANTENIMIENTO)
                        ->whereDoesntHave('mantenimientos', function ($qm) use ($record): void {
                            $qm->whereIn('estado', EstadoMantenimiento::activos());
                            if ($record !== null) {
                                $qm->where('id_mantenimiento', '!=', $record->id_mantenimiento);
                            }
                        });
                });

                if ($record !== null && $record->id_inventario) {
                    $q->orWhere('id_inventario', $record->id_inventario);
                }
            });

        $termino = trim($search);
        if ($termino !== '') {
            $like = '%' . $termino . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('codigo', 'like', $like)
                    ->orWhere('num_serie', 'like', $like)
                    ->orWhere('modelo', 'like', $like)
                    ->orWhereHas('material', fn ($q2) => $q2->where('nombre', 'like', $like))
                    ->orWhereHas('area', fn ($q2) => $q2->where('nombre', 'like', $like));
            });
        }

        return $query
            ->orderBy('codigo')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (Inventario $inv): array => [$inv->id_inventario => $inv->selectorFormateado()])
            ->toArray();
    }

    public static function getCompletarFormSchema(): array
    {
        return [
            Forms\Components\Textarea::make('descripcion_trabajo')
                ->label('Trabajo realizado / Hallazgo')
                ->placeholder('Describe las acciones efectuadas o el hallazgo encontrado (opcional)...')
                ->default(fn (?Mantenimiento $record): ?string => $record?->descripcion_trabajo)
                ->rows(3),
        ];
    }
}
