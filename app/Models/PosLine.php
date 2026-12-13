<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['inventory_record_id', 'name', 'quantity', 'unit_price'])]
class PosLine extends Model
{
    public $timestamps = false;

    public function inventoryRecord(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(InventoryRecord::class);
    }
}
