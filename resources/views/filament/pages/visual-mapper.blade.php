<x-filament-panels::page>
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-8">
        @if ($error)
            <div
                class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200"
                role="alert"
            >
                <x-filament::icon
                    icon="heroicon-o-exclamation-triangle"
                    class="mt-0.5 h-5 w-5 shrink-0 text-red-600 dark:text-red-300"
                />
                <p>{{ $error }}</p>
            </div>
        @endif

        {{-- Setup --}}
        <section class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="border-b border-gray-100 px-6 py-5 dark:border-white/10">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold tracking-tight text-gray-950 dark:text-white">
                            Sync setup
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Choose a source sheet, destination table, and load a live preview of headers.
                        </p>
                    </div>
                    <label class="inline-flex cursor-pointer items-center gap-2.5 rounded-full bg-gray-50 px-3 py-1.5 text-sm text-gray-700 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-200 dark:ring-white/10">
                        <input
                            type="checkbox"
                            wire:model="autoDiscoverColumns"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-transparent"
                        />
                        Auto-discover columns
                    </label>
                </div>
            </div>

            <div class="grid gap-5 p-6 sm:grid-cols-2 xl:grid-cols-4">
                <label class="flex flex-col gap-1.5 text-sm sm:col-span-2 xl:col-span-1">
                    <span class="font-medium text-gray-700 dark:text-gray-200">Sheet source</span>
                    <select
                        wire:model.live="sheetSourceId"
                        class="h-10 w-full rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 transition focus:bg-white focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:focus:bg-white/10"
                    >
                        <option value="">Select a source…</option>
                        @foreach ($this->sheetSources as $source)
                            <option value="{{ $source->id }}">{{ $source->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="flex flex-col gap-1.5 text-sm">
                    <span class="font-medium text-gray-700 dark:text-gray-200">Tab name</span>
                    <select
                        wire:model="tabName"
                        wire:loading.attr="disabled"
                        wire:target="sheetSourceId"
                        @disabled($sheetSourceId === null || ($availableTabs === [] && ! $loadingTabs))
                        class="h-10 w-full rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 transition focus:bg-white focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:focus:bg-white/10"
                    >
                        @if ($loadingTabs)
                            <option value="">Loading tabs…</option>
                        @elseif ($sheetSourceId === null)
                            <option value="">Select a source first…</option>
                        @elseif ($availableTabs === [])
                            <option value="">No tabs found</option>
                        @else
                            <option value="">Select a tab…</option>
                            @foreach ($availableTabs as $tab)
                                <option value="{{ $tab }}">{{ $tab }}</option>
                            @endforeach
                        @endif
                    </select>
                </label>

                <label class="flex flex-col gap-1.5 text-sm">
                    <span class="font-medium text-gray-700 dark:text-gray-200">Target table</span>
                    <input
                        type="text"
                        wire:model.live="targetTable"
                        placeholder="e.g. sales"
                        class="h-10 w-full rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 transition focus:bg-white focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:focus:bg-white/10"
                    />
                </label>

                <label class="flex flex-col gap-1.5 text-sm">
                    <span class="font-medium text-gray-700 dark:text-gray-200">
                        Unique by column
                        <span class="font-normal text-gray-400">(optional)</span>
                    </span>
                    <input
                        type="text"
                        wire:model="uniqueByColumn"
                        placeholder="e.g. name"
                        class="h-10 w-full rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 transition focus:bg-white focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:focus:bg-white/10"
                    />
                </label>
            </div>

            <div class="flex flex-col gap-3 border-t border-gray-100 bg-gray-50/70 px-6 py-4 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/[0.02]">
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    @if ($headers === [])
                        Load a preview to configure column mappings.
                    @else
                        {{ count($columnConfigs) }} headers detected · {{ count($sampleRows) }} sample rows
                    @endif
                </p>

                <div class="flex flex-wrap gap-2">
                    <x-filament::button
                        wire:click="loadLivePreview"
                        wire:loading.attr="disabled"
                        wire:target="loadLivePreview"
                        color="gray"
                        icon="heroicon-o-eye"
                    >
                        <span wire:loading.remove wire:target="loadLivePreview">Load Live Preview</span>
                        <span wire:loading wire:target="loadLivePreview">Loading…</span>
                    </x-filament::button>

                    <x-filament::button
                        wire:click="saveMappingAndSync"
                        wire:loading.attr="disabled"
                        wire:target="saveMappingAndSync"
                        color="primary"
                        icon="heroicon-o-arrow-path"
                        :disabled="$headers === []"
                    >
                        <span wire:loading.remove wire:target="saveMappingAndSync">Save Mapping &amp; Sync Now</span>
                        <span wire:loading wire:target="saveMappingAndSync">Syncing…</span>
                    </x-filament::button>
                </div>
            </div>
        </section>

        @if ($headers === [])
            <section class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-gray-300 bg-white/60 px-6 py-16 text-center dark:border-white/15 dark:bg-gray-900/40">
                <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300">
                    <x-filament::icon icon="heroicon-o-table-cells" class="h-6 w-6" />
                </div>
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">No preview yet</h3>
                <p class="mt-2 max-w-md text-sm text-gray-500 dark:text-gray-400">
                    Select an active sheet source and tab, then load a live preview to map spreadsheet columns to your database.
                </p>
            </section>
        @else
            {{-- Preview --}}
            <section class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-6 py-5 dark:border-white/10">
                    <div>
                        <h2 class="text-base font-semibold tracking-tight text-gray-950 dark:text-white">
                            Live preview
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            First rows from <span class="font-medium text-gray-700 dark:text-gray-200">{{ $tabName }}</span>
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 bg-gray-50/80 dark:border-white/10 dark:bg-white/[0.03]">
                                @foreach ($headers as $header)
                                    <th class="whitespace-nowrap px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ $header !== '' ? $header : '—' }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @forelse ($sampleRows as $row)
                                <tr class="transition hover:bg-gray-50/80 dark:hover:bg-white/[0.03]">
                                    @foreach ($headers as $index => $header)
                                        <td class="whitespace-nowrap px-4 py-3 text-gray-700 dark:text-gray-300">
                                            {{ $row[$index] ?? '' }}
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ max(count($headers), 1) }}" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                                        Headers loaded, but this tab has no sample data rows.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Mapping matrix --}}
            <section class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="border-b border-gray-100 px-6 py-5 dark:border-white/10">
                    <h2 class="text-base font-semibold tracking-tight text-gray-950 dark:text-white">
                        Column mapping
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Include columns to sync, set database names and types, then save.
                    </p>
                </div>

                <div class="hidden overflow-x-auto md:block">
                    <table class="min-w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 bg-gray-50/80 dark:border-white/10 dark:bg-white/[0.03]">
                                <th class="w-16 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Include</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Sheet column</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Sample</th>
                                <th class="min-w-48 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">DB column</th>
                                <th class="min-w-36 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Type</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($columnConfigs as $index => $config)
                                @php
                                    $status = $this->columnStatus($config);
                                    $included = $status !== 'Ignored';
                                    $badgeClasses = match ($status) {
                                        'Mapped' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/15 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/20',
                                        'Ignored' => 'bg-gray-100 text-gray-600 ring-gray-500/10 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10',
                                        default => 'bg-amber-50 text-amber-800 ring-amber-600/15 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/20',
                                    };
                                    $headerIndex = array_search($config['sheet_column'], $headers, true);
                                    $sampleValue = $headerIndex === false ? '' : ($sampleRows[0][$headerIndex] ?? '');
                                @endphp

                                <tr @class([
                                    'transition',
                                    'bg-white hover:bg-gray-50/70 dark:bg-transparent dark:hover:bg-white/[0.02]' => $included,
                                    'bg-gray-50/60 opacity-60 dark:bg-white/[0.015]' => ! $included,
                                ])>
                                    <td class="px-4 py-3 align-middle">
                                        <input
                                            type="checkbox"
                                            wire:model.live="columnConfigs.{{ $index }}.include"
                                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-transparent"
                                        />
                                    </td>
                                    <td class="px-4 py-3 align-middle">
                                        <div class="font-medium text-gray-950 dark:text-white">{{ $config['sheet_column'] }}</div>
                                    </td>
                                    <td class="max-w-[12rem] truncate px-4 py-3 align-middle text-gray-500 dark:text-gray-400" title="{{ $sampleValue }}">
                                        {{ $sampleValue !== '' ? $sampleValue : '—' }}
                                    </td>
                                    <td class="px-4 py-3 align-middle">
                                        <input
                                            type="text"
                                            wire:model.live="columnConfigs.{{ $index }}.db_column"
                                            @disabled(! $included)
                                            class="h-9 w-full rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 transition focus:bg-white focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:focus:bg-white/10"
                                        />
                                    </td>
                                    <td class="px-4 py-3 align-middle">
                                        <select
                                            wire:model="columnConfigs.{{ $index }}.column_type"
                                            @disabled(! $included)
                                            class="h-9 w-full rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-950 ring-1 ring-gray-950/10 transition focus:bg-white focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:focus:bg-white/10"
                                        >
                                            <option value="string">string</option>
                                            <option value="integer">integer</option>
                                            <option value="decimal">decimal</option>
                                            <option value="date">date</option>
                                            <option value="boolean">boolean</option>
                                        </select>
                                    </td>
                                    <td class="px-4 py-3 align-middle">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset {{ $badgeClasses }}">
                                            {{ $status }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile stacked layout --}}
                <div class="space-y-3 p-4 md:hidden">
                    @foreach ($columnConfigs as $index => $config)
                        @php
                            $status = $this->columnStatus($config);
                            $included = $status !== 'Ignored';
                            $badgeClasses = match ($status) {
                                'Mapped' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/15 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/20',
                                'Ignored' => 'bg-gray-100 text-gray-600 ring-gray-500/10 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10',
                                default => 'bg-amber-50 text-amber-800 ring-amber-600/15 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/20',
                            };
                            $headerIndex = array_search($config['sheet_column'], $headers, true);
                            $sampleValue = $headerIndex === false ? '' : ($sampleRows[0][$headerIndex] ?? '');
                        @endphp

                        <div @class([
                            'rounded-xl border p-4',
                            'border-gray-200 bg-white dark:border-white/10 dark:bg-white/[0.02]' => $included,
                            'border-gray-100 bg-gray-50 opacity-70 dark:border-white/5 dark:bg-white/[0.01]' => ! $included,
                        ])>
                            <div class="mb-3 flex items-start justify-between gap-3">
                                <div>
                                    <div class="font-medium text-gray-950 dark:text-white">{{ $config['sheet_column'] }}</div>
                                    <div class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Sample: {{ $sampleValue !== '' ? $sampleValue : '—' }}</div>
                                </div>
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset {{ $badgeClasses }}">
                                    {{ $status }}
                                </span>
                            </div>

                            <label class="mb-3 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                                <input
                                    type="checkbox"
                                    wire:model.live="columnConfigs.{{ $index }}.include"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-transparent"
                                />
                                Include in sync
                            </label>

                            <div class="grid gap-3">
                                <label class="flex flex-col gap-1.5 text-sm">
                                    <span class="font-medium text-gray-700 dark:text-gray-200">DB column</span>
                                    <input
                                        type="text"
                                        wire:model.live="columnConfigs.{{ $index }}.db_column"
                                        @disabled(! $included)
                                        class="h-9 w-full rounded-lg border-0 bg-white px-3 text-sm ring-1 ring-gray-950/10 disabled:opacity-50 dark:bg-white/5 dark:ring-white/10"
                                    />
                                </label>
                                <label class="flex flex-col gap-1.5 text-sm">
                                    <span class="font-medium text-gray-700 dark:text-gray-200">Type</span>
                                    <select
                                        wire:model="columnConfigs.{{ $index }}.column_type"
                                        @disabled(! $included)
                                        class="h-9 w-full rounded-lg border-0 bg-white px-3 text-sm ring-1 ring-gray-950/10 disabled:opacity-50 dark:bg-white/5 dark:ring-white/10"
                                    >
                                        <option value="string">string</option>
                                        <option value="integer">integer</option>
                                        <option value="decimal">decimal</option>
                                        <option value="date">date</option>
                                        <option value="boolean">boolean</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
