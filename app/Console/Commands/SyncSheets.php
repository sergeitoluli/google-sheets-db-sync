<?php

namespace App\Console\Commands;

use App\Services\GoogleSheetsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sync:sheets {spreadsheet : Google Sheets URL or spreadsheet ID}')]
#[Description('Fetch rows from a selected Google Spreadsheet tab')]
class SyncSheets extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(GoogleSheetsService $service): int
    {
        $spreadsheetId = $service->resolveSpreadsheetId(
            (string) $this->argument('spreadsheet'),
        );

        $tabNames = $service->fetchTabNames($spreadsheetId);

        if ($tabNames === []) {
            $this->error('No tabs found in this spreadsheet.');

            return self::FAILURE;
        }

        $this->info("Spreadsheet ID: {$spreadsheetId}");

        $tabName = $this->choice('Which tab should we sync?', $tabNames);

        $rows = $service->fetchTabRows($spreadsheetId, $tabName);

        $this->info("Selected tab: {$tabName}");
        $this->info('Rows fetched: '.count($rows));

        if ($rows !== []) {
            $this->table(
                range(1, count($rows[0])),
                array_slice($rows, 0, 5),
            );
        }

        return self::SUCCESS;
    }
}
