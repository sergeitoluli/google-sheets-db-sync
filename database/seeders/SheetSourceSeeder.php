<?php

namespace Database\Seeders;

use App\Models\SheetColumnMapping;
use App\Models\SheetMapping;
use App\Models\SheetSource;
use Illuminate\Database\Seeder;

class SheetSourceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $source = SheetSource::query()->updateOrCreate(
            ['spreadsheet_id' => '1IpyD99c5mO7gifEnIQe-g7aHS3mV2mGSVEmhXbbWYmE'],
            [
                'name' => 'Sales Spreadsheet',
                'is_active' => true,
            ],
        );

        $mapping = SheetMapping::query()->updateOrCreate(
            [
                'sheet_source_id' => $source->id,
                'tab_name' => 'Sales',
                'target_table' => 'sales',
            ],
            [
                'unique_by_column' => 'name',
            ],
        );

        $columns = [
            ['sheet_column' => 'Date', 'db_column' => 'date', 'column_type' => 'date'],
            ['sheet_column' => 'Name', 'db_column' => 'name', 'column_type' => 'string'],
            ['sheet_column' => 'Product Price', 'db_column' => 'product_price', 'column_type' => 'decimal'],
            ['sheet_column' => 'Amount', 'db_column' => 'amount', 'column_type' => 'integer'],
        ];

        foreach ($columns as $column) {
            SheetColumnMapping::query()->updateOrCreate(
                [
                    'sheet_mapping_id' => $mapping->id,
                    'sheet_column' => $column['sheet_column'],
                ],
                [
                    'db_column' => $column['db_column'],
                    'column_type' => $column['column_type'],
                ],
            );
        }
    }
}
