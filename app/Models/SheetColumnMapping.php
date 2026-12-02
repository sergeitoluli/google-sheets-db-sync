<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SheetColumnMapping extends Model
{
    protected $fillable = [
        'sheet_mapping_id',
        'sheet_column',
        'db_column',
        'column_type',
    ];

    public function sheetMapping(): BelongsTo
    {
        return $this->belongsTo(SheetMapping::class);
    }
}
