<?php

namespace App\Filament\Pages;

use App\Models\SheetMapping;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SyncedData extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?string $navigationLabel = 'Synced Data';

    protected static ?string $title = 'Synced Data';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.synced-data';

    public function getHeading(): string|Htmlable
    {
        return 'Synced Data';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Imported destination tables from your sheet mappings.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search): Collection => $this->syncedTableRecords($search))
            ->columns([
                TextColumn::make('name')
                    ->label('Table'),
                TextColumn::make('count')
                    ->label('Rows')
                    ->numeric()
                    ->alignEnd(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (array $record): string => ViewSyncedTable::getUrl([
                        'tableName' => $record['name'],
                    ])),
            ])
            ->paginated(false)
            ->searchable();
    }

    /**
     * @return Collection<string, array{name: string, count: int}>
     */
    private function syncedTableRecords(?string $search): Collection
    {
        $tables = SheetMapping::query()
            ->select('target_table')
            ->distinct()
            ->orderBy('target_table')
            ->pluck('target_table')
            ->filter(fn (mixed $table): bool => is_string($table) && $table !== '' && Schema::hasTable($table))
            ->values();

        return $tables
            ->mapWithKeys(fn (string $table): array => [
                $table => [
                    'name' => $table,
                    'count' => (int) DB::table($table)->count(),
                ],
            ])
            ->when(
                filled($search),
                fn (Collection $data): Collection => $data->filter(
                    fn (array $record): bool => str_contains(
                        Str::lower($record['name']),
                        Str::lower((string) $search),
                    ),
                ),
            );
    }
}
