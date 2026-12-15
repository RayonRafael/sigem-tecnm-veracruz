<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\ConCatalogoResource;
use App\Filament\Schemas\CatalogoBaseFormSchema;
use App\Filament\Schemas\CatalogoBaseTableSchema;
use App\Models\TipoReceptor;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;

class TipoReceptorResource extends Resource
{
    use ConCatalogoResource;

    protected static ?string $model = TipoReceptor::class;

    protected static ?string $recordTitleAttribute = 'nombre';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Tipos de receptor';

    protected static ?string $modelLabel = 'tipo de receptor';

    protected static ?string $pluralModelLabel = 'tipos de receptor';

    protected static ?int $navigationSort = 8;

    public static function getGloballySearchableAttributes(): array
    {
        return ['nombre'];
    }

    protected static function getFormSchema(): array
    {
        return [
            CatalogoBaseFormSchema::section('🪪 Datos del tipo de receptor', 'heroicon-m-identification', [
                CatalogoBaseFormSchema::campoNombre('Nombre del tipo de receptor', 'Ej. Docente, Coordinador, Administrativo', uniqueModel: TipoReceptor::class, uniqueLabel: 'un tipo de receptor'),
                CatalogoBaseFormSchema::alertaSimilitudCatalogo('nombre', TipoReceptor::class, 'un tipo de receptor'),
            ]),
        ];
    }

    protected static function getTableColumns(): array
    {
        return [
            CatalogoBaseTableSchema::columnaTexto('nombre', 'Nombre', individualSearch: true, sortable: true),
            CatalogoBaseTableSchema::columnaFechaCreacion(),
        ];
    }

    protected static function getInfolistSections(): array
    {
        return [
            Section::make('🪪 Datos del tipo de receptor')->schema([
                TextEntry::make('nombre')->label('Nombre del tipo')->icon('heroicon-m-identification'),
                TextEntry::make('receptores_count')->label('Receptores asociados')->state(fn (TipoReceptor $record): string => $record->receptores()->count() . ' registrados')->icon('heroicon-m-users'),
            ])->columns(2),
        ];
    }

    protected static function getSearchPlaceholder(): string
    {
        return 'Buscar por nombre del tipo de receptor...';
    }

    protected static function getEditSuccessMessage(): string
    {
        return 'Tipo de receptor actualizado correctamente';
    }

    protected static function getDeleteBulkSuccessMessage(): string
    {
        return 'Tipo de receptor eliminado';
    }
}
