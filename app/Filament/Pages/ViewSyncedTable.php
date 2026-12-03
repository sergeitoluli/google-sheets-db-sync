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
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ViewSyncedTable extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'synced-data/{tableName}';

    protected static ?string $title = 'Synced Table';

    protected string $view = 'filament.pages.view-synced-table';

    public string $tableName = '';

    public function mount(string $tableName): void
    {
        if (! $this->isAllowedTable($tableName)) {
            throw new NotFoundHttpException;
        }

        $this->tableName = $tableName;
    }

    public function getHeading(): string|Htmlable
    {
        return $this->tableName;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Rows synced into this destination table, including discovered columns.';
    }

    /**
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            SyncedData::getUrl() => 'Synced Data',
            $this->tableName,
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Back to list')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(SyncedData::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (
                ?string $search,
                ?string $sortColumn,
                ?string $sortDirection,
                int $page,
                int $recordsPerPage,
            ): LengthAwarePaginator {
                return $this->syncedRows(
                    $search,
                    $sortColumn,
                    $sortDirection,
                    $page,
                    $recordsPerPage,
                );
            })
            ->columns($this->tableColumns())
            ->paginated([15, 25, 50])
            ->defaultPaginationPageOption(15)
            ->searchable()
            ->striped();
    }

    /**
     * @return array<TextColumn>
     */
    private function tableColumns(): array
    {
        return collect($this->columnNames())
            ->map(fn (string $column): TextColumn => TextColumn::make($column)
                ->label($column)
                ->placeholder('—')
                ->limit(48)
                ->tooltip(fn (mixed $state): ?string => is_scalar($state) ? (string) $state : null)
                ->toggleable()
                ->sortable())
            ->all();
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function syncedRows(
        ?string $search,
        ?string $sortColumn,
        ?string $sortDirection,
        int $page,
        int $recordsPerPage,
    ): LengthAwarePaginator {
        $columns = $this->columnNames();

        if ($columns === []) {
            return new LengthAwarePaginator([], 0, $recordsPerPage, $page);
        }

        $query = DB::table($this->tableName);
        $term = trim((string) $search);

        if ($term !== '') {
            $searchableColumns = $this->stringColumns($columns);

            if ($searchableColumns !== []) {
                $query->where(function ($builder) use ($searchableColumns, $term): void {
                    foreach ($searchableColumns as $index => $column) {
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $builder->{$method}($column, 'like', '%'.$term.'%');
                    }
                });
            }
        }

        $allowedSort = $sortColumn !== null && in_array($sortColumn, $columns, true)
            ? $sortColumn
            : (in_array('id', $columns, true) ? 'id' : $columns[0]);

        $direction = $sortDirection === 'asc' ? 'asc' : 'desc';

        if ($sortColumn === null && $allowedSort === 'id') {
            $direction = 'desc';
        }

        $query->orderBy($allowedSort, $direction);

        $paginator = $query->paginate(
            perPage: $recordsPerPage,
            columns: ['*'],
            pageName: 'page',
            page: $page,
        );

        $mapped = [];

        foreach (array_values($paginator->items()) as $index => $row) {
            $data = (array) $row;
            $key = array_key_exists('id', $data) && $data['id'] !== null
                ? (string) $data['id']
                : 'row-'.(($page - 1) * $recordsPerPage + $index);

            $mapped[$key] = $data;
        }

        return new LengthAwarePaginator(
            items: $mapped,
            total: $paginator->total(),
            perPage: $recordsPerPage,
            currentPage: $page,
        );
    }

    /**
     * @return list<string>
     */
    private function columnNames(): array
    {
        if ($this->tableName === '' || ! Schema::hasTable($this->tableName)) {
            return [];
        }

        return Schema::getColumnListing($this->tableName);
    }

    private function isAllowedTable(string $table): bool
    {
        if ($table === '' || ! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return false;
        }

        if (! Schema::hasTable($table)) {
            return false;
        }

        return SheetMapping::query()
            ->where('target_table', $table)
            ->exists();
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function stringColumns(array $columns): array
    {
        if ($this->tableName === '' || ! Schema::hasTable($this->tableName)) {
            return [];
        }

        $schemaBuilder = Schema::getConnection()->getSchemaBuilder();
        $stringColumns = [];

        foreach ($columns as $column) {
            $type = strtolower((string) $schemaBuilder->getColumnType($this->tableName, $column));

            if (str_contains($type, 'char')
                || str_contains($type, 'text')
                || str_contains($type, 'string')
                || $type === 'uuid'
            ) {
                $stringColumns[] = $column;
            }
        }

        return $stringColumns !== [] ? $stringColumns : $columns;
    }
}
