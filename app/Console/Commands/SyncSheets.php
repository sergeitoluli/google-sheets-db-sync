<?php

namespace App\Console\Commands;

use App\Exceptions\SheetSyncException;
use App\Models\SheetSource;
use App\Services\GoogleSheetsService;
use App\Services\SheetImporterService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('sheets:sync {spreadsheet? : Optional Google Sheets URL or spreadsheet ID}')]
#[Description('Import mapped Google Spreadsheet tabs into their target tables')]
class SyncSheets extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SheetImporterService $importer, GoogleSheetsService $googleSheets): int
    {
        try {
            $sources = $this->resolveSources($googleSheets);
        } catch (SheetSyncException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($sources->isEmpty()) {
            $this->error('No active sheet sources found to sync.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($sources as $source) {
            try {
                $totals = $importer->importSource($source);

                $this->info("Synced [{$source->name}]");
                $this->line("  rows inserted: {$totals['rows_inserted']}");
                $this->line("  rows updated: {$totals['rows_updated']}");
                $this->line("  columns added: {$totals['columns_added']}");
            } catch (SheetSyncException $exception) {
                $failed = true;
                $this->error("Failed [{$source->name}]: {$exception->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return Collection<int, SheetSource>
     *
     * @throws SheetSyncException
     */
    private function resolveSources(GoogleSheetsService $googleSheets)
    {
        $spreadsheet = $this->argument('spreadsheet');

        /** @var Builder<SheetSource> $query */
        $query = SheetSource::query()
            ->where('is_active', true)
            ->with('mappings.columnMappings');

        if (is_string($spreadsheet) && $spreadsheet !== '') {
            $spreadsheetId = $googleSheets->resolveSpreadsheetId($spreadsheet);
            $query->where('spreadsheet_id', $spreadsheetId);
        }

        return $query->get();
    }
}
