<?php

namespace App\Filament\Resources;

use App\Enums\RoleEnum;
use App\Filament\Resources\UserResource\Pages;
use App\Filament\Schemas\CatalogoBaseTableSchema;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\Tabs;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $model = User::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?int $navigationSort = 1;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'apellido_paterno', 'apellido_materno', 'email', 'num_control'];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Wizard::make([
                    Forms\Components\Wizard\Step::make('Datos personales y acceso')
                        ->icon('heroicon-m-user-circle')
                        ->schema([
                            Forms\Components\TextInput::make('name')
                                ->label('Nombre(s)')
                                ->placeholder('Ej. Juan Carlos')
                                ->required()
                                ->prefixIcon('heroicon-m-user')
                                ->maxLength(255),
                            Forms\Components\TextInput::make('apellido_paterno')
                                ->label('Apellido paterno')
                                ->placeholder('Ej. Pérez')
                                ->prefixIcon('heroicon-m-user')
                                ->maxLength(100),
                            Forms\Components\TextInput::make('apellido_materno')
                                ->label('Apellido materno')
                                ->placeholder('Ej. López')
                                ->prefixIcon('heroicon-m-user')
                                ->maxLength(100),
                            Forms\Components\TextInput::make('email')
                                ->label('Correo electrónico')
                                ->placeholder('Ej. usuario@tecnm.edu.mx')
                                ->email()
                                ->unique(ignoreRecord: true)
                                ->required()
                                ->prefixIcon('heroicon-m-envelope')
                                ->maxLength(255),
                            Forms\Components\TextInput::make('password')
                                ->label('Contraseña')
                                ->placeholder('••••••••')
                                ->password()
                                ->rule(Password::min(8)->letters()->numbers())
                                ->prefixIcon('heroicon-m-key')
                                ->required(fn (string $operation): bool => $operation === 'create')
                                ->dehydrated(fn (?string $state): bool => filled($state))
                                ->maxLength(255)
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Forms\Components\Wizard\Step::make('Datos institucionales y rol')
                        ->icon('heroicon-m-academic-cap')
                        ->schema([
                            Forms\Components\TextInput::make('num_control')
                                ->label('Número de control')
                                ->placeholder('Ej. 21020123')
                                ->prefixIcon('heroicon-m-identification')
                                ->maxLength(10)
                                ->unique(ignoreRecord: true)
                                ->nullable(),
                            Forms\Components\TextInput::make('carrera')
                                ->label('Carrera / área')
                                ->placeholder('Ej. Ingeniería en Sistemas Computacionales')
                                ->prefixIcon('heroicon-m-academic-cap')
                                ->maxLength(100),
                            Forms\Components\TextInput::make('RFC')
                                ->label('Rfc (opcional)')
                                ->placeholder('Ej. PELJ900101XXX')
                                ->prefixIcon('heroicon-m-identification')
                                ->maxLength(13)
                                ->unique(ignoreRecord: true)
                                ->nullable(),
                            Forms\Components\Select::make('roles')
                                ->placeholder('Selecciona...')
                                ->label('Rol (Spatie)')
                                ->relationship('roles', 'name')
                                ->preload()
                                ->prefixIcon('heroicon-m-key')
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(function (Forms\Set $set, ?string $state) {
                                    $set('tipo_usuario', static::mapRoleToTipoUsuario($state));
                                }),
                            Forms\Components\Hidden::make('tipo_usuario')
                                ->default('Pendiente')
                                ->dehydrated(false),
                            Forms\Components\ToggleButtons::make('activo')
                                ->label('Usuario activo')
                                ->boolean(trueLabel: 'Sí', falseLabel: 'No')
                                ->inline()
                                ->default(true)
                                ->disabled(fn (?User $record): bool => auth()->id() === $record?->id)
                                ->helperText(fn (?User $record): ?string => auth()->id() === $record?->id ? 'No puedes desactivar tu propia cuenta.' : null)
                                ->required()
                                ->columnSpanFull(),
                        ])
                        ->columns(2),
                ])->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CatalogoBaseTableSchema::columnaNumeracion(),
                Tables\Columns\TextColumn::make('name')->wrap(false)->grow(false)->label('Nombre')
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->extraCellAttributes(['class' => 'sigem-cell-primary sigem-cell-truncate'])
                    ->searchable(isIndividual: true)
                    ->sortable(),
                Tables\Columns\TextColumn::make('email')->wrap(false)->grow(false)->toggleable(isToggledHiddenByDefault: true)->label('Correo electrónico')
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->extraCellAttributes(['class' => 'sigem-cell-truncate'])
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('num_control')->wrap(false)->grow(false)
                    ->label('No. control')
                    ->extraCellAttributes(['class' => 'sigem-cell-id'])
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tipo_usuario')->wrap(false)->grow(false)
                    ->label('Tipo')
                    ->html()
                    ->sortable()
                    ->formatStateUsing(function (?string $state): string {
                        $label = $state ?? 'Pendiente';
                        $cls = match ($label) {
                            RoleEnum::ADMIN->value => 'sigem-badge-pill--red sigem-badge-rol--admin',
                            RoleEnum::SERVICIO_TIPO->value, RoleEnum::SERVICIO_SOCIAL->value => 'sigem-badge-pill--blue sigem-badge-rol--ss',
                            default => 'sigem-badge-pill--gray sigem-badge-rol--inactivo',
                        };

                        return '<span class="sigem-badge sigem-badge-pill ' . $cls . '">' . e($label) . '</span>';
                    }),
                Tables\Columns\TextColumn::make('activo')->wrap(false)->grow(false)
                    ->label('Estado')
                    ->html()
                    ->sortable()
                    ->formatStateUsing(function ($state): string {
                        $label = $state ? 'Activo' : 'Inactivo';
                        $cls = $state ? 'sigem-badge-pill--green sigem-badge-rol--activo' : 'sigem-badge-pill--gray sigem-badge-rol--inactivo';

                        return '<span class="sigem-badge sigem-badge-pill ' . $cls . '">' . e($label) . '</span>';
                    }),
                Tables\Columns\TextColumn::make('created_at')->wrap(false)->grow(false)->toggleable(isToggledHiddenByDefault: true)->label('Fecha de creación')
                    ->dateTime('d/m/Y')
                    ->extraCellAttributes(['class' => 'sigem-cell-date'])
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->searchPlaceholder('Buscar por nombre, correo o número de control...')
            ->filters([
                Tables\Filters\SelectFilter::make('tipo_usuario')
                    ->label('Tipo de usuario')
                    ->options([
                        RoleEnum::ADMIN->value => RoleEnum::ADMIN->value,
                        RoleEnum::SERVICIO_TIPO->value => RoleEnum::SERVICIO_SOCIAL->value,
                        'Pendiente' => 'Pendiente',
                    ]),
            ])
            ->emptyStateHeading('No hay usuarios')
            ->emptyStateDescription('Los usuarios aparecerán cuando se registren')
            ->emptyStateIcon('heroicon-o-users')
            ->recordUrl(null)
            ->recordAction(null)
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->iconButton()
                    ->tooltip('Ver detalle')
                    ->extraAttributes(['title' => 'Ver detalle'])
                    ->slideOver()
                    ->modalHeading(fn (?User $record) => $record?->name ?? 'Detalle de usuario')
                    ->modalDescription(fn (?User $record) => new \Illuminate\Support\HtmlString(
                        e($record?->email ?? '—') . ' · ' . e($record?->getRoleNames()->first() ?? $record?->tipo_usuario ?? 'Sin rol')
                    ))
                    ->modalCancelActionLabel('Cerrar')
                    ->extraModalFooterActions([
                        Tables\Actions\Action::make('desde_detalle_editar')
                            ->label('Editar')
                            ->color('warning')
                            ->icon('heroicon-m-pencil-square')
                            ->alpineClickHandler(fn (?User $record) => "\$wire.replaceMountedTableAction('edit', '{$record?->getKey()}')"),
                        Tables\Actions\Action::make('desde_detalle_eliminar')
                            ->label('Eliminar')
                            ->color('danger')
                            ->icon('heroicon-m-trash')
                            ->hidden(fn (?User $record): bool => ! $record || $record->email === 'admin@tecnm.edu.mx' || auth()->id() === $record->id)
                            ->alpineClickHandler(fn (?User $record) => "\$wire.replaceMountedTableAction('delete', '{$record?->getKey()}')"),
                    ]),
                Tables\Actions\EditAction::make()
                    ->iconButton()
                    ->tooltip('Editar')
                    ->extraAttributes(['title' => 'Editar'])
                    ->slideOver()
                    ->modalHeading(fn (?User $record) => 'Editar: ' . ($record?->name ?? 'usuario'))
                    ->modalDescription(fn (?User $record) => new \Illuminate\Support\HtmlString(
                        e($record?->email ?? '—') . ' · ' . e($record?->getRoleNames()->first() ?? 'Sin rol')
                    ))
                    ->mutateFormDataUsing(function (array $data, ?User $record = null): array {
                        if ($record && $record->email === 'admin@tecnm.edu.mx') {
                            $desactivando = array_key_exists('activo', $data) && ! (bool) $data['activo'];
                            $cambiandoRol = isset($data['roles'])
                                && self::mapRoleToTipoUsuario($data['roles']) !== RoleEnum::ADMIN->value;

                            abort_if($desactivando || $cambiandoRol, 403, 'No se puede desactivar ni cambiar el rol del administrador principal.');
                        }

                        if (isset($data['roles'])) {
                            $data['tipo_usuario'] = self::mapRoleToTipoUsuario($data['roles']);
                        }

                        return $data;
                    })
                    ->successNotificationTitle('Usuario actualizado correctamente'),
                Tables\Actions\Action::make('desactivar')
                    ->label('Desactivar')
                    ->icon('heroicon-o-no-symbol')
                    ->color('warning')
                    ->tooltip('Desactivar usuario')
                    ->iconButton()
                    ->requiresConfirmation()
                    ->modalHeading('Desactivar usuario')
                    ->modalDescription('El usuario no podrá iniciar sesión pero se conserva su historial.')
                    ->modalSubmitActionLabel('Sí, desactivar')
                    ->action(function (User $record): void {
                        if ($record->esSuperAdmin() || (int) $record->id === (int) auth()->id()) {
                            abort(403, 'No se puede desactivar este usuario.');
                        }
                        $record->update(['activo' => false]);
                        \Filament\Notifications\Notification::make()
                            ->title('Usuario desactivado')
                            ->body("El acceso de {$record->name} fue desactivado conservando su historial.")
                            ->success()
                            ->send();
                    })
                    ->visible(fn (User $record): bool => (bool) $record->activo && ! $record->esSuperAdmin() && (int) auth()->id() !== (int) $record->id),
                \App\Services\SafeDeleteService::configurarDeleteAction(
                    Tables\Actions\DeleteAction::make()->requiresConfirmation()->successNotificationTitle('Usuario eliminado')
                        ->modalHeading('Eliminar usuario')
                        ->modalSubmitActionLabel('Sí, eliminar')
                        ->icon('heroicon-m-trash')
                        ->color('danger')
                        ->tooltip('Eliminar')
                        ->iconButton()
                        ->hidden(fn (User $record): bool => $record->esSuperAdmin() || auth()->id() === $record->id)
                ),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    \App\Services\SafeDeleteService::configurarDeleteBulkAction(
                        Tables\Actions\DeleteBulkAction::make(),
                        false
                    ),
                ]),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Tabs::make('Detalle')
                    ->tabs([
                        Tabs\Tab::make('Perfil')
                            ->icon('heroicon-m-user')
                            ->schema([
                                Section::make('Datos personales')
                                    ->schema([
                                        TextEntry::make('name')
                                            ->label('Nombre')
                                            ->icon('heroicon-m-user')
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('email')
                                            ->label('Correo')
                                            ->icon('heroicon-m-envelope')
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('apellido_paterno')
                                            ->label('Apellido paterno')
                                            ->icon('heroicon-m-user')
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('apellido_materno')
                                            ->label('Apellido materno')
                                            ->icon('heroicon-m-user')
                                            ->placeholder('Por capturar'),
                                    ])
                                    ->columns(2),
                            ]),

                        Tabs\Tab::make('Institucional y Roles')
                            ->icon('heroicon-m-shield-check')
                            ->schema([
                                Section::make('Datos institucionales')
                                    ->schema([
                                        TextEntry::make('num_control')
                                            ->label('Número de control')
                                            ->icon('heroicon-m-identification')
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('carrera')
                                            ->label('Carrera')
                                            ->icon('heroicon-m-academic-cap')
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('RFC')
                                            ->label('RFC')
                                            ->fontFamily('mono')
                                            ->icon('heroicon-m-identification')
                                            ->placeholder('Por capturar'),
                                    ])
                                    ->columns(2),

                                Section::make('Rol y permisos')
                                    ->schema([
                                        TextEntry::make('roles.name')
                                            ->label('Rol')
                                            ->badge()
                                            ->formatStateUsing(fn (?string $state): string => $state ? '● ' . $state : 'Por capturar')
                                            ->color(fn (?string $state): string => match ($state) {
                                                'Administrador', 'Admin' => 'warning',
                                                'Servicio Social', 'Servicio' => 'info',
                                                default => 'gray',
                                            })
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('tipo_usuario')
                                            ->label('Tipo de usuario')
                                            ->badge()
                                            ->formatStateUsing(fn (?string $state): string => $state ? '● ' . $state : 'Por capturar')
                                            ->color(fn (?string $state): string => match ($state) {
                                                RoleEnum::ADMIN->value => 'success',
                                                RoleEnum::SERVICIO_TIPO->value => 'warning',
                                                default => 'gray',
                                            })
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('activo')
                                            ->label('Estado')
                                            ->badge()
                                            ->formatStateUsing(fn ($state): string => $state ? '● Activo' : '● Inactivo')
                                            ->color(fn ($state): string => $state ? 'success' : 'danger')
                                            ->placeholder('Por capturar'),
                                        TextEntry::make('created_at')
                                            ->label('Registro')
                                            ->dateTime('d/m/Y H:i')
                                            ->icon('heroicon-m-calendar')
                                            ->placeholder('Por capturar'),
                                    ])
                                    ->columns(2),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    public static function mapRoleToTipoUsuario(string|array|null $roleNameOrId): string
    {
        if (is_array($roleNameOrId)) {
            $roleNameOrId = reset($roleNameOrId) ?: null;
        }

        if (! $roleNameOrId) {
            return 'Pendiente';
        }

        $roleName = is_numeric($roleNameOrId)
            ? Role::find($roleNameOrId)?->name
            : $roleNameOrId;

        return match ($roleName) {
            'Administrador', 'Admin' => RoleEnum::ADMIN->value,
            'Servicio Social', 'Servicio' => RoleEnum::SERVICIO_TIPO->value,
            default => 'Pendiente',
        };
    }
}
