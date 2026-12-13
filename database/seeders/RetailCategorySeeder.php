<?php

namespace Database\Seeders;

use App\Inventory\CategoryHierarchy;
use App\Models\InventoryRecord;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RetailCategorySeeder extends Seeder
{
    private const DEPARTMENTS = [
        'Food & Cooking Staples' => [
            'Basic Staples' => ['Rice & Grains', 'Cooking Oil & Margarine', 'Sugar, Salt & Flour', 'Eggs'],
            'Instant & Ready-to-Eat' => ['Instant Noodles & Pasta', 'Canned & Jarred Foods', 'Ready-to-Eat Meals'],
            'Condiments & Seasonings' => ['Sauces & Soy Sauce', 'Instant Seasonings & Broth', 'Spices & Dried Herbs'],
            'Breakfast & Bakery' => ['Bread & Pastries', 'Jams & Spreads', 'Cereals & Oats'],
        ],
        'Snacks & Confectionery' => [
            'Savory Snacks' => ['Chips & Puffs', 'Nuts & Seeds', 'Seaweed & Crackers'],
            'Sweet Snacks' => ['Biscuits & Wafers', 'Chocolate & Candy', 'Jelly & Pudding'],
        ],
        'Beverages' => [
            'Ready-to-Drink' => ['Mineral Water', 'Tea & Coffee', 'Soda & Energy Drinks', 'Juices & Flavored Drinks'],
            'Powdered & Brewed Drinks' => ['Ground & Instant Coffee', 'Tea Bags & Powder', 'Chocolate & Malt Drinks'],
            'Dairy & Milk' => ['UHT & Fresh Milk', 'Condensed & Powdered Milk', 'Yogurt & Probiotic Drinks'],
            'Ice & Frozen' => ['Ice Cream', 'Frozen Foods'],
        ],
        'Personal Care & Beauty' => [
            'Bath & Body' => ['Body Wash & Bar Soap', 'Deodorant & Perfume', 'Body Lotion'],
            'Hair Care' => ['Shampoo & Conditioner', 'Hair Styling & Vitamins'],
            'Oral Care' => ['Toothpaste & Toothbrushes', 'Mouthwash'],
            'Facial Care & Cosmetics' => ['Facial Wash & Cleanser', 'Skincare & Sunscreen', 'Basic Makeup & Lip Care'],
            'Feminine & Shaving Care' => ['Sanitary Pads & Pantyliners', 'Razors & Shaving Cream'],
        ],
        'Household & Cleaning' => [
            'Laundry Care' => ['Detergents', 'Fabric Softeners & Fragrance', 'Bleach & Stain Removers'],
            'Home Cleaning' => ['Dishwashing Liquid', 'Floor, Glass & Toilet Cleaners', 'Air Fresheners & Insecticides'],
            'Paper & Disposables' => ['Facial & Toilet Tissue', 'Trash Bags & Aluminum Foil'],
            'Batteries & Electrical' => ['Batteries & Light Bulbs'],
        ],
        'Mom, Baby & Kids' => [
            'Baby Diapers' => ['Tape & Pants Diapers'],
            'Baby Food & Milk' => ['Infant Formula', 'Baby Porridge & Snacks'],
            'Baby Toiletries' => ['Baby Soap, Shampoo & Oil', 'Baby Wipes & Powder'],
        ],
        'Health & Wellness' => [
            'Over-the-Counter Medicine' => ['Pain, Fever & Flu Relief', 'Digestive & Herbal Remedies'],
            'First Aid & Hygiene' => ['Bandages & Antiseptics', 'Masks & Hand Sanitizers'],
            'Vitamins & Supplements' => ['Daily Vitamins & Herbal Drinks'],
        ],
        'Others' => [
            'Pet Care' => ['Cat & Dog Food'],
            'Stationery & Impulse' => ['Pens, Notebooks & Glue'],
        ],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            InventoryRecord::where('kind', 'categories')->orderBy('id')->lockForUpdate()->get(['id']);

            foreach (self::DEPARTMENTS as $departmentName => $categories) {
                $department = $this->category($departmentName);
                foreach ($categories as $categoryName => $subcategories) {
                    $category = $this->category($categoryName, $department);
                    foreach ($subcategories as $subcategoryName) {
                        $this->category($subcategoryName, $category);
                    }
                }
            }
        }, 3);
    }

    private function category(string $name, ?InventoryRecord $parent = null): InventoryRecord
    {
        $matches = InventoryRecord::where('kind', 'categories')->where('name', $name);
        $parentLink = fn ($query) => $query->where('inventory_links.role', CategoryHierarchy::PARENT_ROLE);

        $existing = $parent === null
            ? $matches->whereDoesntHave('targets', $parentLink)->orderBy('id')->first()
            : $matches->whereHas('targets', fn ($query) => $parentLink($query)->whereKey($parent->id))->orderBy('id')->first();

        if ($existing !== null) {
            return $existing;
        }

        $category = InventoryRecord::create(['kind' => 'categories', 'name' => $name, 'details' => []]);
        if ($parent !== null) {
            $category->targets()->attach($parent->id, ['role' => CategoryHierarchy::PARENT_ROLE]);
        }

        return $category;
    }
}
