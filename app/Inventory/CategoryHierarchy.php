<?php

namespace App\Inventory;

use App\Models\InventoryRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CategoryHierarchy
{
    public const PARENT_ROLE = 'parent_category';

    private Collection $parents;

    public function __construct(private Collection $names)
    {
        $this->parents = DB::table('inventory_links')->where('role', self::PARENT_ROLE)
            ->pluck('target_id', 'owner_id');
    }

    public static function load(bool $lock = false): self
    {
        $categories = InventoryRecord::where('kind', 'categories')->orderBy('id');

        return new self(($lock ? $categories->lockForUpdate() : $categories)->pluck('name', 'id'));
    }

    /** @return list<int> */
    public function lineage(int $id): array
    {
        $seen = [];
        while ($this->names->has($id) && ! isset($seen[$id])) {
            $seen[$id] = true;
            $id = (int) $this->parents->get($id);
        }

        return array_keys($seen);
    }

    /** @return list<string> */
    public function segments(int $id): array
    {
        return array_map(
            fn ($ancestor) => $this->names->get($ancestor),
            array_reverse($this->lineage($id)),
        );
    }

    public function allSegments(): Collection
    {
        return $this->names->map(fn ($name, $id) => $this->segments($id));
    }

    public function paths(): Collection
    {
        return $this->allSegments()->map(fn (array $segments) => implode(' › ', $segments));
    }

    public function parentIds(): Collection
    {
        return $this->parents->flip();
    }

    /** @return list<int> */
    public function subtree(int $id): array
    {
        $children = [];
        foreach ($this->parents as $child => $parent) {
            $children[$parent][] = (int) $child;
        }

        $pending = [$id];
        $seen = [];
        while ($pending !== []) {
            $next = array_pop($pending);
            if (! isset($seen[$next])) {
                $seen[$next] = true;
                foreach ($children[$next] ?? [] as $child) {
                    $pending[] = $child;
                }
            }
        }

        return array_keys($seen);
    }
}
