<?php

namespace App\Filament\Resources\SheetSources\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MappingsRelationManager extends RelationManager
{
    protected static string $relationship = 'mappings';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('tab_name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('target_table')
                    ->required()
                    ->maxLength(255),
                TextInput::make('unique_by_column')
                    ->maxLength(255),
                Toggle::make('auto_discover_columns')
                    ->default(true),
                Repeater::make('columnMappings')
                    ->columnSpanFull()
                    ->relationship()
                    ->schema([
                        TextInput::make('sheet_column')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true),
                        TextInput::make('db_column')
                            ->required()
                            ->maxLength(255),
                        Select::make('column_type')
                            ->options([
                                'string' => 'string',
                                'integer' => 'integer',
                                'decimal' => 'decimal',
                                'date' => 'date',
                                'boolean' => 'boolean',
                            ])
                            ->default('string')
                            ->required(),
                    ])
                    ->columns(3)
                    ->defaultItems(0)
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => filled($state['sheet_column'] ?? null)
                        ? (string) $state['sheet_column']
                        : null),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('tab_name')
            ->columns([
                TextColumn::make('tab_name')
                    ->searchable(),
                TextColumn::make('target_table')
                    ->searchable(),
                TextColumn::make('unique_by_column')
                    ->placeholder('—'),
                IconColumn::make('auto_discover_columns')
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
