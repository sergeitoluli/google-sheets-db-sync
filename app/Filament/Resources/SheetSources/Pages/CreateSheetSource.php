<?php

namespace App\Filament\Resources\SheetSources\Pages;

use App\Exceptions\SheetSyncException;
use App\Filament\Resources\SheetSources\SheetSourceResource;
use App\Services\GoogleSheetsService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;

class CreateSheetSource extends CreateRecord
{
    protected static string $resource = SheetSourceResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->normalizeSpreadsheetId($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeSpreadsheetId(array $data): array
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
