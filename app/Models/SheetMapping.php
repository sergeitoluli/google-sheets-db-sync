<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SheetMapping extends Model
{
    protected $fillable = [
        'sheet_source_id',
        'tab_name',
        'target_table',
        'unique_by_column',
        'auto_discover_columns',
    ];

    protected function casts(): array
    {
        return [
            'auto_discover_columns' => 'boolean',
        ];
    }

    public function sheetSource(): BelongsTo
    {
        return $this->belongsTo(SheetSource::class);
    }

    public function columnMappings(): HasMany
    {
        return $this->hasMany(SheetColumnMapping::class);
    }
}
