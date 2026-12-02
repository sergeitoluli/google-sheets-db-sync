<?php

namespace App\Services;

use App\Exceptions\SheetSyncException;
use App\Models\SheetColumnMapping;
use App\Models\SheetMapping;
use App\Models\SheetSource;
use App\Models\SheetSyncLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SheetImporterService
{
    private const CHUNK_SIZE = 500;

    private const RESERVED_COLUMNS = ['id', 'created_at', 'updated_at'];

    public function __construct(
        private GoogleSheetsService $googleSheets,
        private DynamicSchemaSyncService $schemaSync,
    ) {}

    /**
     * @return array{rows_inserted: int, rows_updated: int, columns_added: int}
     *
     * @throws SheetSyncException
     */
    public function importSource(SheetSource $source): array
    {
        $totals = [
            'rows_inserted' => 0,
            'rows_updated' => 0,
            'columns_added' => 0,
        ];

        if (! $source->is_active) {
            return $totals;
        }

        $source->loadMissing('mappings.columnMappings');

        foreach ($source->mappings as $mapping) {
            $result = $this->importMapping($mapping);

            $totals['rows_inserted'] += $result['rows_inserted'];
            $totals['rows_updated'] += $result['rows_updated'];
            $totals['columns_added'] += $result['columns_added'];
        }

        $source->forceFill([
            'last_synced_at' => now(),
        ])->save();

        return $totals;
    }

    /**
     * @return array{rows_inserted: int, rows_updated: int, columns_added: int}
     *
     * @throws SheetSyncException
     */
    public function importMapping(SheetMapping $mapping): array
    {
        $mapping->loadMissing(['columnMappings', 'sheetSource']);

        $source = $mapping->sheetSource;

        if ($source === null) {
            throw new SheetSyncException("Sheet mapping [{$mapping->id}] is missing a sheet source.");
        }

        $rows = $this->googleSheets->fetchTabRows(
            $source->spreadsheet_id,
            $mapping->tab_name,
        );

        if ($rows !== [] && $mapping->auto_discover_columns) {
            $this->discoverNewColumns($mapping, $rows[0]);
        }

        $addedColumns = $this->schemaSync->ensureTableAndColumns($mapping);
        $columnsAdded = count($addedColumns);

        if (count($rows) < 2) {
            $this->recordSyncLog($mapping, $source, 0, 0, $columnsAdded);

            return [
                'rows_inserted' => 0,
                'rows_updated' => 0,
                'columns_added' => $columnsAdded,
            ];
        }

        $headers = array_map(
            fn (mixed $header): string => strtolower(trim((string) $header)),
            $rows[0],
        );

        $headerToDbColumn = [];

        foreach ($mapping->columnMappings as $columnMapping) {
            $normalizedSheetColumn = strtolower(trim($columnMapping->sheet_column));
            $headerToDbColumn[$normalizedSheetColumn] = $columnMapping;
        }

        $payload = [];
        $now = now();

        foreach (array_slice($rows, 1) as $row) {
            $record = $this->mapRow($row, $headers, $headerToDbColumn);

            if ($record === null) {
                continue;
            }

            $record['created_at'] = $now;
            $record['updated_at'] = $now;
            $payload[] = $record;
        }

        $rowsInserted = 0;
        $rowsUpdated = 0;

        foreach (array_chunk($payload, self::CHUNK_SIZE) as $chunk) {
            [$inserted, $updated] = $this->writeChunk($mapping, $chunk);
            $rowsInserted += $inserted;
            $rowsUpdated += $updated;
        }

        $this->recordSyncLog($mapping, $source, $rowsInserted, $rowsUpdated, $columnsAdded);

        return [
            'rows_inserted' => $rowsInserted,
            'rows_updated' => $rowsUpdated,
            'columns_added' => $columnsAdded,
        ];
    }

    /**
     * @param  array<int, mixed>  $rawHeaders
     */
    private function discoverNewColumns(SheetMapping $mapping, array $rawHeaders): void
    {
        $mapping->loadMissing('columnMappings');

        $existingSheetColumns = $mapping->columnMappings
            ->map(fn (SheetColumnMapping $column): string => strtolower(trim($column->sheet_column)))
            ->filter()
            ->all();

        $existingDbColumns = $mapping->columnMappings
            ->pluck('db_column')
            ->all();

        $created = false;

        foreach ($rawHeaders as $header) {
            $trimmedHeader = trim((string) $header);
            $normalizedHeader = strtolower($trimmedHeader);

            if ($normalizedHeader === '' || in_array($normalizedHeader, $existingSheetColumns, true)) {
                continue;
            }

            $sanitized = preg_replace('/[^a-zA-Z0-9_ ]/', '', $trimmedHeader) ?? '';
            $dbColumn = Str::snake($sanitized);

            if ($dbColumn === '' || preg_match('/^\d/', $dbColumn) === 1) {
                $dbColumn = 'col_'.$dbColumn;
            }

            if (in_array($dbColumn, self::RESERVED_COLUMNS, true)
                || in_array($dbColumn, $existingDbColumns, true)
            ) {
                continue;
            }

            SheetColumnMapping::query()->create([
                'sheet_mapping_id' => $mapping->id,
                'sheet_column' => $trimmedHeader,
                'db_column' => $dbColumn,
                'column_type' => 'string',
            ]);

            $existingSheetColumns[] = $normalizedHeader;
            $existingDbColumns[] = $dbColumn;
            $created = true;
        }

        if ($created) {
            $mapping->load('columnMappings');
        }
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  list<string>  $headers
     * @param  array<string, SheetColumnMapping>  $headerToDbColumn
     * @return array<string, mixed>|null
     */
    private function mapRow(array $row, array $headers, array $headerToDbColumn): ?array
    {
        $record = [];
        $hasValue = false;

        foreach ($headers as $index => $header) {
            if (! isset($headerToDbColumn[$header])) {
                continue;
            }

            $columnMapping = $headerToDbColumn[$header];
            $rawValue = $row[$index] ?? null;
            $value = $this->castValue($rawValue, $columnMapping->column_type);

            if ($value !== null && $value !== '') {
                $hasValue = true;
            }

            $record[$columnMapping->db_column] = $value;
        }

        if (! $hasValue || $record === []) {
            return null;
        }

        return $record;
    }

    private function castValue(mixed $value, string $columnType): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return null;
            }
        }

        return match ($columnType) {
            'integer' => (int) $this->normalizeNumericString($value),
            'decimal' => (float) $this->normalizeNumericString($value),
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value,
            'date' => $this->parseDate($value),
            default => (string) $value,
        };
    }

    private function parseDate(mixed $value): ?string
    {
        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizeNumericString(mixed $value): string
    {
        $normalized = preg_replace('/[^0-9.\-]/', '', (string) $value);

        return is_string($normalized) ? $normalized : '';
    }

    /**
     * @param  list<array<string, mixed>>  $chunk
     * @return array{0: int, 1: int}
     */
    private function writeChunk(SheetMapping $mapping, array $chunk): array
    {
        if ($chunk === []) {
            return [0, 0];
        }

        $uniqueBy = $mapping->unique_by_column;

        if ($uniqueBy === null || $uniqueBy === '') {
            DB::table($mapping->target_table)->insert($chunk);

            return [count($chunk), 0];
        }

        $keys = array_values(array_filter(
            array_map(fn (array $row): mixed => $row[$uniqueBy] ?? null, $chunk),
            fn (mixed $key): bool => $key !== null && $key !== '',
        ));

        $uniqueKeyCount = $keys === [] ? 0 : count(array_unique($keys));
        $existingCount = 0;

        if ($keys !== []) {
            $existingCount = DB::table($mapping->target_table)
                ->whereIn($uniqueBy, array_values(array_unique($keys)))
                ->count();
        }

        $updateColumns = array_values(array_filter(
            array_keys($chunk[0]),
            fn (string $column): bool => ! in_array($column, [$uniqueBy, 'created_at'], true),
        ));

        DB::table($mapping->target_table)->upsert($chunk, [$uniqueBy], $updateColumns);

        $inserted = max(0, $uniqueKeyCount - $existingCount);
        $updated = $existingCount;

        return [$inserted, $updated];
    }

    private function recordSyncLog(
        SheetMapping $mapping,
        SheetSource $source,
        int $rowsInserted,
        int $rowsUpdated,
        int $columnsAdded,
    ): void {
        if (! class_exists(SheetSyncLog::class)) {
            return;
        }

        SheetSyncLog::query()->create([
            'sheet_source_id' => $source->id,
            'sheet_mapping_id' => $mapping->id,
            'rows_inserted' => $rowsInserted,
            'rows_updated' => $rowsUpdated,
            'columns_added' => $columnsAdded,
        ]);
    }
}
