<?php

namespace App\Filament\Resources\SolicitudResource\Schemas;

use App\Enums\TipoSolicitud;
use App\Filament\Schemas\CatalogoBaseFormSchema;
use App\Models\Area;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Support\SigemUniqueValidator;
use App\Support\SubformSlideOverHelper;
use Closure;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SolicitudFormSchema
{
    public static function getSchema(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('📝 Datos de la solicitud')
                    ->extraAttributes(['class' => 'form-card'])
                    ->schema([
                        Forms\Components\ViewField::make('tipo_movimiento')
                            ->label('¿Qué tipo de solicitud?')
                            ->view('filament.forms.components.tipo-solicitud-cards')
                            ->default(TipoSolicitud::AsignacionPermanente->value)
                            ->live()
                            ->required()
                            ->rules([Rule::in(TipoSolicitud::values())])
                            ->columnSpanFull(),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\DatePicker::make('fecha_solicitud')
                                    ->label('Fecha')
                                    ->default(now())
                                    ->maxDate(now())
                                    ->live()
                                    ->required()
                                    ->helperText('Fecha de registro de la solicitud (no puede ser futura).')
                                    ->prefixIcon('heroicon-m-calendar'),

                                Forms\Components\DatePicker::make('fecha_devolucion_estimada')
                                    ->label('Fecha estimada de devolución')
                                    ->visible(fn (Get $get): bool => TipoSolicitud::normalize((string) ($get('tipo_movimiento') ?? '')) === TipoSolicitud::AsignacionTemporal->value)
                                    ->minDate(fn (Get $get) => $get('fecha_solicitud') ?: now())
                                    ->helperText('Solo para préstamos temporales (se imprime en el Acta de Entrega).')
                                    ->prefixIcon('heroicon-m-calendar-days'),

                                Forms\Components\Select::make('id_receptor')
                                    ->label('Receptor')
                                    ->placeholder('Selecciona quién recibe...')
                                    ->options(fn (): array => Receptor::query()
                                        ->whereNull('deleted_at')
                                        ->orderBy('nombre')
                                        ->get()
                                        ->mapWithKeys(fn (Receptor $r): array => [
                                            $r->id_receptor => $r->nombre_completo ?: $r->nombre,
                                        ])
                                        ->toArray())
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->rules([Rule::exists('receptor', 'id_receptor')->whereNull('deleted_at')])
                                    ->helperText('Persona que recibe el material')
                                    ->createOptionForm([
                                        SubformSlideOverHelper::headerNav(),
                                        Forms\Components\TextInput::make('nombre')
                                            ->label('Nombre(s)')
                                            ->required()
                                            ->maxLength(100)
                                            ->live(onBlur: true)
                                            ->rule(SigemUniqueValidator::reglaReceptorUnico()),
                                        Forms\Components\TextInput::make('apellido_paterno')
                                            ->label('Apellido paterno')
                                            ->required()
                                            ->maxLength(100)
                                            ->live(onBlur: true),
                                        Forms\Components\TextInput::make('apellido_materno')
                                            ->label('Apellido materno')
                                            ->maxLength(100)
                                            ->nullable()
                                            ->live(onBlur: true),
                                        Forms\Components\Select::make('id_area')
                                            ->label('Área')
                                            ->options(fn (): array => Area::query()->whereNull('deleted_at')->orderBy('nombre')->pluck('nombre', 'id_area')->toArray())
                                            ->searchable()
                                            ->preload()
                                            ->required(),
                                    ])
                                    ->createOptionUsing(function (array $data): int {
                                        abort_unless(auth()->user()?->can('create', Receptor::class), 403);

                                        $nombre = trim((string) ($data['nombre'] ?? ''));
                                        $apPaterno = trim((string) ($data['apellido_paterno'] ?? ''));
                                        $apMaterno = filled($data['apellido_materno'] ?? null)
                                            ? trim((string) $data['apellido_materno'])
                                            : null;

                                        $analisis = SigemUniqueValidator::analizarReceptor($nombre, $apPaterno, $apMaterno);
                                        if (($analisis['accion'] ?? '') === SigemUniqueValidator::ACCION_BLOQUEAR) {
                                            throw ValidationException::withMessages([
                                                'nombre' => [$analisis['mensaje'] ?? 'Ya existe un receptor con ese nombre.'],
                                            ]);
                                        }

                                        $rec = Receptor::create([
                                            'nombre' => $nombre,
                                            'apellido_paterno' => $apPaterno,
                                            'apellido_materno' => $apMaterno,
                                            'id_area' => (int) $data['id_area'],
                                        ]);

                                        return $rec->id_receptor;
                                    })
                                    ->createOptionAction(function (Action $action) {
                                        return SubformSlideOverHelper::configureAction(
                                            $action,
                                            '👤 Agregar receptor',
                                            '+ Agregar',
                                            'Receptor creado correctamente'
                                        )->visible(fn (): bool => (bool) auth()->user()?->can('create', Receptor::class));
                                    }),

                                Forms\Components\Select::make('id_producto')
                                    ->label('Material')
                                    ->placeholder('Busca por nombre, marca o tipo...')
                                    ->searchable()
                                    ->live()
                                    ->options(fn (Get $get): array => self::buscarMateriales('', $get))
                                    ->getSearchResultsUsing(fn (string $search, Get $get): array => self::buscarMateriales($search, $get))
                                    ->getOptionLabelUsing(function ($value): ?string {
                                        if (blank($value)) {
                                            return null;
                                        }

                                        $mat = Material::withStockDerivado()->with('marca')->find($value);

                                        return $mat?->nombreFormateado();
                                    })
                                    ->required()
                                    ->rules([
                                        Rule::exists('material', 'id_producto')->whereNull('deleted_at'),
                                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                            if (blank($value)) {
                                                return;
                                            }

                                            $tipo = TipoSolicitud::normalize((string) ($get('tipo_movimiento') ?? TipoSolicitud::AsignacionPermanente->value));
                                            $requiereStock = TipoSolicitud::tryFrom($tipo)?->requiereStock() ?? true;
                                            if (! $requiereStock) {
                                                return;
                                            }

                                            $material = Material::withStockDerivado()->find($value);
                                            $stock = $material?->stock_actual ?? 0;
                                            $cantidad = max(1, (int) ($get('cantidad') ?? 1));

                                            if ($stock < $cantidad) {
                                                $fail("Stock insuficiente: hay {$stock} unidades disponibles, necesitas {$cantidad}.");
                                            }
                                        },
                                    ])
                                    ->helperText(fn (Get $get): string => (TipoSolicitud::tryFrom(TipoSolicitud::normalize((string) ($get('tipo_movimiento') ?? TipoSolicitud::AsignacionPermanente->value)))?->requiereStock() ?? true)
                                        ? 'Solo se muestran materiales con stock disponible para salida o préstamo.'
                                        : 'Busca por nombre, marca o tipo de material.')
                                    ->createOptionForm([
                                        SubformSlideOverHelper::headerNav(),
                                        Forms\Components\TextInput::make('nombre')
                                            ->label('Nombre del material')
                                            ->placeholder('Ej. Bobina cable UTP, Pasta térmica...')
                                            ->required()
                                            ->maxLength(100)
                                            ->live(onBlur: true)
                                            ->rule(SigemUniqueValidator::reglaCatalogoUnico(Material::class, 'un material', 'nombre', false)),
                                        CatalogoBaseFormSchema::alertaSimilitudCatalogo('nombre', Material::class, 'un material', 'nombre', false),
                                        SubformSlideOverHelper::catalogTip('El material estará disponible inmediatamente en el catálogo.'),
                                    ])
                                    ->createOptionUsing(function (array $data): int {
                                        abort_unless(auth()->user()?->can('create', Material::class), 403);

                                        // Nunca restaurar catálogos eliminados de la papelera (LOG-9)
                                        $tipoModel = TipoMaterial::firstOrCreate(
                                            ['nombre' => 'Sin clasificar'],
                                            ['familia' => 'General']
                                        );
                                        $unidadModel = UnidadMedida::firstOrCreate(
                                            ['nombre' => 'Pieza'],
                                            ['abreviatura' => 'pza']
                                        );
                                        $marcaModel = MarcaMaterial::firstOrCreate(
                                            ['nombre' => 'Sin marca']
                                        );

                                        $mat = Material::create([
                                            'nombre' => trim((string) $data['nombre']),
                                            'id_marca' => $marcaModel->id_marca,
                                            'id_tipodematerial' => $tipoModel->id_tipodematerial,
                                            'id_unidad' => $unidadModel->id_unidad,
                                            'stock_minimo' => 0,
                                        ]);

                                        return $mat->id_producto;
                                    })
                                    ->createOptionAction(function (Action $action) {
                                        return SubformSlideOverHelper::configureAction(
                                            $action,
                                            '✏️ Agregar material como nueva opción',
                                            '+ Agregar',
                                            'Material creado correctamente'
                                        )->visible(function (Get $get): bool {
                                            $tipo = TipoSolicitud::normalize((string) ($get('tipo_movimiento') ?? TipoSolicitud::AsignacionPermanente->value));
                                            $requiereStock = TipoSolicitud::tryFrom($tipo)?->requiereStock() ?? true;

                                            // En tipos que exigen stock, crear material nuevo (stock 0) genera un callejón sin salida
                                            return ! $requiereStock && (bool) auth()->user()?->can('create', Material::class);
                                        });
                                    }),

                                Forms\Components\TextInput::make('cantidad')
                                    ->label('Cantidad')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->default(1)
                                    ->live(debounce: 250)
                                    ->required()
                                    ->helperText('Número de unidades solicitadas'),
                            ]),

                        Forms\Components\Placeholder::make('material_preview')
                            ->label('')
                            ->visible(fn (Get $get): bool => filled($get('id_producto')))
                            ->content(function (Get $get) {
                                $idProducto = $get('id_producto');
                                if (blank($idProducto)) {
                                    return '';
                                }

                                $material = Material::withStockDerivado()
                                    ->with(['marca', 'tipo', 'unidad'])
                                    ->find($idProducto);

                                if (! $material) {
                                    return '';
                                }

                                $tipo = TipoSolicitud::normalize((string) ($get('tipo_movimiento') ?? TipoSolicitud::AsignacionPermanente->value));
                                $requiereStock = TipoSolicitud::tryFrom($tipo)?->requiereStock() ?? true;

                                return view('filament.forms.components.material-preview', [
                                    'material' => $material,
                                    'cantidad' => max(1, (int) ($get('cantidad') ?? 1)),
                                    'requiereStock' => $requiereStock,
                                ]);
                            })
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('observaciones')
                            ->label('Observaciones')
                            ->placeholder('Describe brevemente para qué necesitas el material...')
                            ->helperText(fn (): string => auth()->user()?->esAdmin()
                                ? 'Información complementaria para la solicitud.'
                                : 'Esto ayuda al administrador a decidir más rápido.')
                            ->rows(3)
                            ->columnSpanFull(),

                        Forms\Components\Placeholder::make('solicitante_info')
                            ->label('')
                            ->visible(fn (): bool => ! (bool) auth()->user()?->esAdmin())
                            ->content(new HtmlString(
                                '<div style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;font-size:13px;color:#0369a1;">'
                                . '<span>ℹ️</span> <span>Tu registro se enviará al administrador para su revisión</span>'
                                . '</div>'
                            ))
                            ->columnSpanFull(),

                        Forms\Components\Hidden::make('id_usuario')
                            ->dehydrated(false)
                            ->default(fn () => auth()->id()),

                        Forms\Components\Hidden::make('estado')
                            ->dehydrated(false)
                            ->default('Pendiente'),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Consulta de materiales filtrada por contexto (en Asignación Permanente exige stock > 0)
     * con búsqueda por nombre, marca o tipo y tope de 30 opciones.
     *
     * @return array<int, string>
     */
    public static function buscarMateriales(string $search, ?Get $get = null): array
    {
        $tipoRaw = $get ? (string) ($get('tipo_movimiento') ?? TipoSolicitud::AsignacionPermanente->value) : TipoSolicitud::AsignacionPermanente->value;
        $tipo = TipoSolicitud::normalize($tipoRaw);
        $soloConStock = TipoSolicitud::tryFrom($tipo)?->requiereStock() ?? true;

        $query = Material::withStockDerivado()
            ->with(['marca', 'tipo'])
            ->whereNull('material.deleted_at');

        if ($soloConStock) {
            $query->whereRaw(Material::stockDerivadoSql() . ' > 0');
        }

        $termino = trim($search);
        if ($termino !== '') {
            $like = '%' . $termino . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('material.nombre', 'like', $like)
                    ->orWhereHas('marca', fn ($q2) => $q2->where('nombre', 'like', $like))
                    ->orWhereHas('tipo', fn ($q2) => $q2->where('nombre', 'like', $like));
            });
        }

        return $query
            ->orderBy('material.nombre')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (Material $m): array => [$m->id_producto => $m->nombreFormateado()])
            ->toArray();
    }
}
