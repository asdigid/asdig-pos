<?php

namespace Tests\Feature;

use App\Models\InventoryRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite()->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_catalog_records_link_to_items_and_protect_referenced_data(): void
    {
        $category = $this->add('categories', ['name' => 'Drinks']);
        $manufacturer = $this->add('manufacturers', ['name' => 'Roaster', 'website' => 'https://example.com']);
        $tag = $this->add('tags', ['name' => 'Bestseller']);
        $attribute = $this->add('attributes', ['name' => 'Size', 'value' => 'Large']);
        $modifier = $this->add('modifiers', ['name' => 'Extra shot', 'additional_price' => 5000]);

        $fields = [
            'name' => 'Coffee',
            'code' => 'coffee-01',
            'price' => 35000,
            'stock' => 15,
            'category' => $category->id,
            'manufacturer' => $manufacturer->id,
            'tags' => [$tag->id],
            'attributes' => [$attribute->id],
            'modifiers' => [$modifier->id],
        ];
        $item = $this->add('items', $fields);
        $this->assertSame('COFFEE-01', $item->code);
        $this->assertCount(5, $item->targets);

        $this->post('/admin/inventory/items', [...$fields, 'category' => $tag->id])
            ->assertSessionHasErrors(['category', 'code']);

        $this->get("/admin/inventory/items/{$item->id}/edit")->assertOk()->assertSee('Roaster');
        $this->delete("/admin/inventory/categories/{$category->id}")->assertSessionHasErrors('delete');

        $this->put("/admin/inventory/items/{$item->id}", [...$fields, 'category' => null, 'stock' => 10])
            ->assertRedirect('/admin/inventory/items');
        $this->assertSame(10, (int) $item->refresh()->details['stock']);
        $this->delete("/admin/inventory/categories/{$category->id}")->assertRedirect('/admin/inventory/categories');
        $this->assertModelMissing($category);
    }

    public function test_category_branches_filter_register_products_and_prevent_cycles(): void
    {
        $root = $this->add('categories', ['name' => 'Drinks']);
        $child = $this->add('categories', ['name' => 'Coffee', 'parent_category' => $root->id]);
        $leaf = $this->add('categories', ['name' => 'Iced', 'parent_category' => $child->id]);
        $this->add('categories', ['name' => 'Unrelated department']);
        $item = $this->add('items', [
            'name' => 'Iced coffee', 'code' => 'ICED-1', 'price' => 25000, 'stock' => 10,
            'category' => $leaf->id,
        ]);

        $this->get('/admin/inventory/categories', ['X-Admin-Fragment' => 'inventory-table'])
            ->assertOk()
            ->assertSee('data-category-handle', false)
            ->assertSeeInOrder(['Drinks', 'Coffee', 'Iced'])
            ->assertSee(route('admin.inventory.categories.edit', $leaf));

        $this->get('/admin/inventory/categories?q=Drinks')
            ->assertSeeInOrder(['Department', 'Category', 'Subcategory', 'Drinks', 'Coffee', 'Iced'])
            ->assertDontSee('Unrelated department');
        $this->getJson(route('register.products', ['category' => $root->id, 'mode' => 'retail']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $item->id);

        foreach ([$root, $leaf] as $invalidParent) {
            $this->putJson("/admin/inventory/categories/{$root->id}", [
                'name' => $root->name, 'parent_category' => $invalidParent->id,
            ])->assertUnprocessable()->assertJsonValidationErrors('parent_category');
        }

        $this->delete("/admin/inventory/categories/{$root->id}")->assertSessionHasErrors('delete');
        $this->putJson("/admin/inventory/categories/{$root->id}", [
            'move_category' => true, 'parent_category' => $leaf->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_category');
        $this->putJson("/admin/inventory/categories/{$child->id}", [
            'move_category' => true, 'parent_category' => null,
        ])->assertOk();
        $this->assertDatabaseHas('inventory_links', [
            'owner_id' => $leaf->id, 'target_id' => $child->id, 'role' => 'parent_category',
        ]);
        $this->getJson(route('register.products', ['category' => $root->id]))
            ->assertOk()->assertJsonCount(0);
    }

    public function test_kits_price_rules_and_label_preview_use_saved_catalog_data(): void
    {
        $item = $this->add('items', ['name' => 'Coffee', 'code' => 'CF1', 'price' => 25000, 'stock' => 40]);
        $kit = $this->add('item-kits', [
            'name' => 'Coffee pair', 'code' => 'KIT1', 'price' => 50000,
            'components' => [['item' => $item->id, 'quantity' => 2]],
        ]);
        $this->assertSame(2, (int) $kit->targets->first()->pivot->quantity);

        $this->add('price-rules', ['name' => 'Global offer', 'discount_type' => 'fixed', 'amount' => 1000, 'enabled' => 1]);
        $this->add('price-rules', ['name' => 'Kit offer', 'discount_type' => 'percent', 'amount' => 20, 'enabled' => 1, 'products' => [$kit->id]]);
        $this->add('price-rules', ['name' => 'Future offer', 'discount_type' => 'percent', 'amount' => 50, 'enabled' => 1, 'starts_on' => '2099-01-01']);
        $this->post('/admin/inventory/price-rules', ['name' => 'Invalid offer', 'discount_type' => 'percent', 'amount' => 101])
            ->assertSessionHasErrors('amount');

        $this->get('/admin/inventory/price-check?q=kit1')->assertOk()
            ->assertSee('Rp 40.000')->assertSee('Kit offer')->assertDontSee('Future offer');
        $this->get('/admin/inventory/price-check?q=CF1')->assertOk()
            ->assertSee('Rp 24.000')->assertSee('Global offer');

        $design = $this->add('label-designs', [
            'name' => 'Shelf label', 'width' => 50, 'height' => 30, 'show_code' => 1, 'show_barcode' => 1, 'show_price' => 1,
        ]);
        $this->get("/admin/inventory/label-designs/{$design->id}/print?product={$kit->id}&copies=2")
            ->assertOk()->assertSee('Barcode for KIT1')->assertSee('Rp 40.000');
        $this->delete("/admin/inventory/items/{$item->id}")->assertSessionHasErrors('delete');
        $this->get("/admin/inventory/items/{$kit->id}/edit")->assertNotFound();
    }

    private function add(string $resource, array $fields): InventoryRecord
    {
        $this->post("/admin/inventory/$resource", $fields)->assertRedirect("/admin/inventory/$resource")->assertSessionHasNoErrors();

        return InventoryRecord::where('kind', $resource)->where('name', $fields['name'])->sole();
    }
}
