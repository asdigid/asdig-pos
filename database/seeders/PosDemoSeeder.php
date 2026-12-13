<?php

namespace Database\Seeders;

use App\Models\InventoryRecord;
use App\Operations\StoreSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PosDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $retail = [
                'Instant Food' => [
                    ['Indomie Mi Goreng 80 g', 2700],
                    ['Indomie Soto Mie 70 g', 3100],
                    ['Mie Sedaap Korean Spicy Chicken 87 g', 3500],
                    ['Pop Mie Ayam 75 g', 6500],
                ],
                'Packaged Drinks' => [
                    ['Aqua Mineral Water 600 ml', 3500],
                    ['Aqua Mineral Water 1.5 L', 6200],
                    ['Le Minerale 600 ml', 3300],
                    ['Teh Pucuk Harum 350 ml', 3500],
                    ['Pocari Sweat 500 ml', 7700],
                ],
                'Dairy' => [
                    ['Bear Brand Sterilized Milk 189 ml', 9300],
                    ['Ultra Milk Chocolate 250 ml', 7500],
                    ['Indomilk Full Cream UHT 1 L', 20500],
                ],
                'Snacks and Biscuits' => [
                    ['Roma Malkist Crackers 105 g', 8500],
                    ['Oreo Vanilla 119.6 g', 10500],
                    ['Chitato Sapi Panggang 68 g', 13500],
                    ['Beng-Beng Wafer 20 g', 2500],
                ],
                'Pantry Staples' => [
                    ['Gulaku White Sugar 1 kg', 18500],
                    ['Bimoli Cooking Oil Refill 2 L', 42600],
                    ['Segitiga Biru Flour 1 kg', 15000],
                    ['Kecap Bango Sweet Soy Sauce 275 ml', 18900],
                ],
                'Household' => [
                    ['Sunlight Lime Dishwash Refill 650 ml', 15500],
                    ['So Klin Liquid Detergent 750 ml', 17000],
                    ['Paseo Facial Tissue 250 sheets', 19500],
                ],
                'Personal Care' => [
                    ['Lifebuoy Body Wash Refill 350 g', 15900],
                    ['Pepsodent White Toothpaste 190 g', 16200],
                ],
            ];

            $cafe = [
                'Rice and Noodles' => [
                    ['Nasi Goreng Telur', 28000, 'Wok-fried rice with a sunny-side-up egg.', 0],
                    ['Mie Goreng Jawa', 26000, 'Sweet soy noodles with vegetables and fried shallots.', 1],
                    ['Ayam Geprek Sambal Bawang', 32000, 'Crispy smashed chicken, garlic sambal, and steamed rice.', 2],
                ],
                'Indonesian Mains' => [
                    ['Sate Ayam Madura', 36000, 'Grilled chicken skewers with peanut sauce and lontong.', 3],
                    ['Soto Ayam Lamongan', 29000, 'Turmeric chicken broth with vermicelli and boiled egg.', 4],
                    ['Nasi Rendang Sapi', 46000, 'Slow-cooked beef rendang with steamed rice.', 5],
                    ['Gado-Gado Jakarta', 27000, 'Vegetables, tofu, and egg with peanut dressing.', 6],
                ],
                'Café Drinks' => [
                    ['Es Teh Manis', 8000, 'Iced Indonesian sweet tea.', 7],
                    ['Es Kopi Susu Gula Aren', 23000, 'Iced milk coffee sweetened with palm sugar.', 8],
                ],
            ];

            $this->seedCatalog('retail', $retail);
            $this->seedCatalog('cafe', $cafe);

            $settings = DB::table('pos_settings')->where('key', 'store-config');
            $current = $settings->lockForUpdate()->value('value');
            $store = $current ? json_decode($current, true, flags: JSON_THROW_ON_ERROR) : [];
            if (StoreSettings::cafeTables($store['cafe_tables'] ?? null) === []) {
                $store['cafe_tables'] = implode("\n", range(1, 6));
                DB::table('pos_settings')->upsert(
                    [['key' => 'store-config', 'value' => json_encode($store, JSON_THROW_ON_ERROR)]],
                    ['key'], ['value'],
                );
            }
        }, 5);
    }

    private function seedCatalog(string $mode, array $groups): void
    {
        $count = 0;

        foreach ($groups as $group => $products) {
            $category = InventoryRecord::firstOrCreate(
                ['kind' => 'categories', 'name' => $group],
                ['details' => []],
            );

            foreach ($products as $product) {
                [$name, $price] = $product;
                $code = sprintf('DEMO-%s-%03d', strtoupper($mode), ++$count);
                $item = InventoryRecord::firstOrCreate(['code' => $code], [
                    'kind' => 'items', 'name' => $name, 'price' => $price,
                    'details' => array_filter([
                        'stock' => $mode === 'retail' ? 12 + ($count * 7) % 60 : 30,
                        'unit' => $mode === 'retail' ? 'pc' : 'serving',
                        'description' => $product[2] ?? '',
                        'register_mode' => $mode,
                        'menu_photo' => $product[3] ?? null,
                    ], fn ($value) => $value !== null),
                ]);

                if ($item->wasRecentlyCreated) {
                    $item->targets()->attach($category, ['role' => 'category']);
                }
            }
        }
    }
}
