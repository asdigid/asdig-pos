<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['kind', 'name', 'code', 'price', 'details'])]
class InventoryRecord extends Model
{
    protected function casts(): array
    {
        return ['details' => 'array', 'price' => 'integer'];
    }

    public function targets(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'inventory_links', 'owner_id', 'target_id')
            ->withPivot('role', 'quantity');
    }

    public function categoryProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'inventory_links', 'target_id', 'owner_id')
            ->wherePivot('role', 'category');
    }
}
