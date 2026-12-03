<?php

namespace App\Filament\Resources\SheetSources;

use App\Filament\Resources\SheetSources\Pages\CreateSheetSource;
use App\Filament\Resources\SheetSources\Pages\EditSheetSource;
use App\Filament\Resources\SheetSources\Pages\ListSheetSources;
use App\Filament\Resources\SheetSources\RelationManagers\MappingsRelationManager;
use App\Filament\Resources\SheetSources\Schemas\SheetSourceForm;
use App\Filament\Resources\SheetSources\Tables\SheetSourcesTable;
use App\Models\SheetSource;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SheetSourceResource extends Resource
{
    protected static ?string $model = SheetSource::class;

    protected static ?string $navigationLabel = 'My Sheets';

    protected static ?string $modelLabel = 'Sheet';

    protected static ?string $pluralModelLabel = 'My Sheets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return SheetSourceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SheetSourcesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            MappingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSheetSources::route('/'),
            'create' => CreateSheetSource::route('/create'),
            'edit' => EditSheetSource::route('/{record}/edit'),
        ];
    }
}
