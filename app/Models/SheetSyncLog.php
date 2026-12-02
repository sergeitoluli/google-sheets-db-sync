<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SheetSyncLog extends Model
{
    protected $fillable = [
        'sheet_source_id',
        'sheet_mapping_id',
        'rows_inserted',
        'rows_updated',
        'columns_added',
    ];

    protected function casts(): array
    {
        return [
            'rows_inserted' => 'integer',
            'rows_updated' => 'integer',
            'columns_added' => 'integer',
        ];
    }

    public function sheetSource(): BelongsTo
    {
        return $this->belongsTo(SheetSource::class);
    }

    public function sheetMapping(): BelongsTo
    {
        return $this->belongsTo(SheetMapping::class);
    }
}
