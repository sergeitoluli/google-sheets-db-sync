<?php

namespace App\Filament\Resources\SheetSources\Pages;

use App\Filament\Resources\SheetSources\SheetSourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSheetSources extends ListRecords
{
    protected static string $resource = SheetSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
