<?php

namespace App\Filament\Widgets;

use App\Models\SheetMapping;
use App\Models\SheetSource;
use App\Models\SheetSyncLog;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SheetOverviewStats extends StatsOverviewWidget
{
    protected ?string $heading = 'Sheets overview';

    protected function getStats(): array
    {
        return [
            Stat::make('Active Spreadsheets', (string) SheetSource::query()->where('is_active', true)->count())
                ->description('Sources marked active')
                ->icon('heroicon-o-document-text'),
            Stat::make('Configured Table Mappings', (string) SheetMapping::query()->count())
                ->description('Tab to table mappings')
                ->icon('heroicon-o-arrows-right-left'),
            Stat::make('Total Syncs Logged', (string) SheetSyncLog::query()->count())
                ->description('Import runs recorded')
                ->icon('heroicon-o-clock'),
        ];
    }
}
