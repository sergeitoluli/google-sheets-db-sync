<?php

namespace App\Filament\Resources\SheetSources\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SheetSourceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('spreadsheet_id')
                    ->label('Google Spreadsheet URL or ID')
                    ->required()
                    ->helperText('Paste the full Google Sheets URL or spreadsheet ID'),
                Toggle::make('is_active')
                    ->default(true)
                    ->required(),
            ]);
    }
}
