<?php

namespace App\Services;

use App\Exceptions\SheetSyncException;
use App\Models\SheetColumnMapping;
use App\Models\SheetMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DynamicSchemaSyncService
{
    private const IDENTIFIER_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]*$/';

    /**
     * @return list<string>
     *
     * @throws SheetSyncException
     */
    public function ensureTableAndColumns(SheetMapping $mapping): array
    {
        $mapping->load('columnMappings');

        $this->assertValidIdentifier($mapping->target_table, 'target_table');

        foreach ($mapping->columnMappings as $columnMapping) {
            $this->assertValidIdentifier($columnMapping->db_column, 'db_column');
        }

        if (! Schema::hasTable($mapping->target_table)) {
            Schema::create($mapping->target_table, function (Blueprint $table): void {
                $table->id();
                $table->timestamps();
            });
        }

        $addedColumns = [];

        foreach ($mapping->columnMappings as $columnMapping) {
            if (Schema::hasColumn($mapping->target_table, $columnMapping->db_column)) {
                continue;
            }

            Schema::table($mapping->target_table, function (Blueprint $table) use ($mapping, $columnMapping): void {
                $this->addNullableColumn($table, $mapping, $columnMapping);
            });

            $addedColumns[] = $columnMapping->db_column;
        }

        return $addedColumns;
    }

    /**
     * @throws SheetSyncException
     */
    private function assertValidIdentifier(string $identifier, string $field): void
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new SheetSyncException(
                "Invalid {$field} identifier [{$identifier}]. Only letters, numbers, and underscores are allowed, and it must not start with a number.",
            );
        }
    }

    private function addNullableColumn(
        Blueprint $table,
        SheetMapping $mapping,
        SheetColumnMapping $columnMapping,
    ): void {
        $column = match ($columnMapping->column_type) {
            'integer' => $table->integer($columnMapping->db_column),
            'decimal' => $table->decimal($columnMapping->db_column, 12, 2),
            'date' => $table->date($columnMapping->db_column),
            'boolean' => $table->boolean($columnMapping->db_column),
            default => $table->string($columnMapping->db_column),
        };

        $column->nullable();

        if ($mapping->unique_by_column !== null
            && $mapping->unique_by_column !== ''
            && $columnMapping->db_column === $mapping->unique_by_column
        ) {
            $column->unique();
        }
    }
}
