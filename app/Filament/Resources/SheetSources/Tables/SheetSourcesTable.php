<?php

namespace App\Filament\Resources\SheetSources\Tables;

use App\Exceptions\SheetSyncException;
use App\Models\SheetSource;
use App\Services\SheetImporterService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SheetSourcesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('spreadsheet_id')
                    ->copyable()
                    ->searchable(),
                IconColumn::make('is_active')
                    ->boolean(),
                TextColumn::make('last_synced_at')
                    ->dateTime()
                    ->since()
                    ->placeholder('Never')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                self::syncNowAction(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function syncNowAction(): Action
    {
        return Action::make('syncNow')
            ->label('Sync Now')
            ->icon('heroicon-o-arrow-path')
            ->requiresConfirmation()
            ->action(function (SheetSource $record, SheetImporterService $importer): void {
                try {
                    $totals = $importer->importSource($record);

                    Notification::make()
                        ->title("Synced [{$record->name}]")
                        ->body("Inserted: {$totals['rows_inserted']}, Updated: {$totals['rows_updated']}, Columns added: {$totals['columns_added']}")
                        ->success()
                        ->send();
                } catch (SheetSyncException $exception) {
                    Notification::make()
                        ->title('Sync failed')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
