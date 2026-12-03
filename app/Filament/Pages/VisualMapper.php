<?php

namespace App\Filament\Pages;

use App\Exceptions\SheetSyncException;
use App\Models\SheetColumnMapping;
use App\Models\SheetMapping;
use App\Models\SheetSource;
use App\Services\GoogleSheetsService;
use App\Services\SheetImporterService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;

class VisualMapper extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $navigationLabel = 'Visual Mapper';

    protected static ?string $title = 'Visual Mapper';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.visual-mapper';

    public function getHeading(): string|Htmlable
    {
        return 'Visual Mapper';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Preview Google Sheet headers and map them to database columns before syncing.';
    }

    public ?int $sheetSourceId = null;

    public string $tabName = '';

    public string $targetTable = '';

    public ?string $uniqueByColumn = null;

    public bool $autoDiscoverColumns = true;

    /** @var list<string> */
    public array $availableTabs = [];

    public bool $loadingTabs = false;

    /** @var list<string> */
    public array $headers = [];

    /** @var list<list<mixed>> */
    public array $sampleRows = [];

    /**
     * @var list<array{sheet_column: string, db_column: string, column_type: string, include: bool}>
     */
    public array $columnConfigs = [];

    public ?string $error = null;

    /**
     * @return Collection<int, SheetSource>
     */
    #[Computed]
    public function sheetSources(): Collection
    {
        return SheetSource::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function updatedSheetSourceId(mixed $value): void
    {
        $this->sheetSourceId = filled($value) ? (int) $value : null;
        $this->tabName = '';
        $this->availableTabs = [];
        $this->headers = [];
        $this->sampleRows = [];
        $this->columnConfigs = [];
        $this->error = null;

        if ($this->sheetSourceId === null) {
            return;
        }

        $this->loadAvailableTabs();
    }

    public function loadAvailableTabs(?GoogleSheetsService $googleSheets = null): void
    {
        $source = $this->resolveSelectedSource();

        if ($source === null) {
            $this->availableTabs = [];

            return;
        }

        $this->loadingTabs = true;
        $this->error = null;

        try {
            $tabs = ($googleSheets ?? app(GoogleSheetsService::class))
                ->fetchTabNames($source->spreadsheet_id);

            $this->availableTabs = $tabs;
            $this->tabName = $tabs[0] ?? '';
        } catch (SheetSyncException $exception) {
            $this->availableTabs = [];
            $this->tabName = '';
            $this->error = $exception->getMessage();
        } finally {
            $this->loadingTabs = false;
        }
    }

    public function loadLivePreview(GoogleSheetsService $googleSheets): void
    {
        $this->error = null;
        $this->headers = [];
        $this->sampleRows = [];
        $this->columnConfigs = [];

        $source = $this->resolveSelectedSource();

        if ($source === null) {
            $this->error = 'Select an active sheet source first.';

            return;
        }

        if (trim($this->tabName) === '') {
            $this->error = 'Select a tab first.';

            return;
        }

        try {
            $rows = $googleSheets->fetchTabRows($source->spreadsheet_id, $this->tabName);
        } catch (SheetSyncException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        if ($rows === []) {
            $this->error = 'No rows returned for this tab.';

            return;
        }

        $rawHeaders = $rows[0];
        $this->headers = array_map(
            fn (mixed $header): string => trim((string) $header),
            $rawHeaders,
        );
        $this->sampleRows = array_values(array_slice($rows, 1, 5));
        $this->columnConfigs = [];

        foreach ($this->headers as $header) {
            if ($header === '') {
                continue;
            }

            $this->columnConfigs[] = [
                'sheet_column' => $header,
                'db_column' => $this->suggestDbColumn($header),
                'column_type' => 'string',
                'include' => true,
            ];
        }
    }

    public function saveMappingAndSync(SheetImporterService $importer): void
    {
        $this->error = null;

        $source = $this->resolveSelectedSource();

        if ($source === null) {
            $this->error = 'Select an active sheet source first.';

            return;
        }

        if (trim($this->tabName) === '' || trim($this->targetTable) === '') {
            $this->error = 'Tab name and target table are required.';

            return;
        }

        $included = array_values(array_filter(
            $this->columnConfigs,
            fn (array $config): bool => $this->isIncluded($config)
                && trim((string) ($config['sheet_column'] ?? '')) !== ''
                && trim((string) ($config['db_column'] ?? '')) !== '',
        ));

        if ($included === []) {
            $this->error = 'Include at least one column mapping.';

            return;
        }

        $mapping = SheetMapping::query()->updateOrCreate(
            [
                'sheet_source_id' => $source->id,
                'tab_name' => trim($this->tabName),
            ],
            [
                'target_table' => trim($this->targetTable),
                'unique_by_column' => filled($this->uniqueByColumn) ? trim($this->uniqueByColumn) : null,
                'auto_discover_columns' => $this->autoDiscoverColumns,
            ],
        );

        $mapping->columnMappings()->delete();

        foreach ($included as $config) {
            SheetColumnMapping::query()->create([
                'sheet_mapping_id' => $mapping->id,
                'sheet_column' => trim((string) $config['sheet_column']),
                'db_column' => trim((string) $config['db_column']),
                'column_type' => (string) ($config['column_type'] ?? 'string'),
            ]);
        }

        $mapping->load(['columnMappings', 'sheetSource']);

        try {
            $totals = $importer->importMapping($mapping);

            Notification::make()
                ->title('Mapping saved and synced')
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
    }

    public function columnStatus(array $config): string
    {
        if (! $this->isIncluded($config)) {
            return 'Ignored';
        }

        $dbColumn = trim((string) ($config['db_column'] ?? ''));
        $table = trim($this->targetTable);

        if ($table === '' || $dbColumn === '') {
            return 'New DB Column';
        }

        if (Schema::hasTable($table) && Schema::hasColumn($table, $dbColumn)) {
            return 'Mapped';
        }

        return 'New DB Column';
    }

    private function resolveSelectedSource(): ?SheetSource
    {
        if ($this->sheetSourceId === null) {
            return null;
        }

        return SheetSource::query()
            ->where('is_active', true)
            ->find($this->sheetSourceId);
    }

    /**
     * @param  array{include?: mixed}  $config
     */
    private function isIncluded(array $config): bool
    {
        return filter_var($config['include'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    private function suggestDbColumn(string $header): string
    {
        $sanitized = preg_replace('/[^a-zA-Z0-9_ ]/', '', $header) ?? '';
        $dbColumn = Str::snake($sanitized);

        if ($dbColumn === '' || preg_match('/^\d/', $dbColumn) === 1) {
            $dbColumn = 'col_'.$dbColumn;
        }

        return $dbColumn;
    }
}
