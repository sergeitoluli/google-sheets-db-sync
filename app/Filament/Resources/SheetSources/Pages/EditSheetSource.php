<?php

namespace App\Filament\Resources\SheetSources\Pages;

use App\Exceptions\SheetSyncException;
use App\Filament\Resources\SheetSources\SheetSourceResource;
use App\Filament\Resources\SheetSources\Tables\SheetSourcesTable;
use App\Services\GoogleSheetsService;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;

class EditSheetSource extends EditRecord
{
    protected static string $resource = SheetSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SheetSourcesTable::syncNowAction(),
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! isset($data['spreadsheet_id']) || ! is_string($data['spreadsheet_id'])) {
            return $data;
        }

        try {
            $data['spreadsheet_id'] = app(GoogleSheetsService::class)
                ->resolveSpreadsheetId($data['spreadsheet_id']);
        } catch (SheetSyncException $exception) {
            Notification::make()
                ->title('Invalid spreadsheet')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }

        return $data;
    }
}
