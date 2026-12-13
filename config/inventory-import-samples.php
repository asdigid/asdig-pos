<?php

return [
    'categories' => [
        ['name' => 'Sample Pantry'],
        ['name' => 'Sample Drinks', 'parent_category' => 'Sample Pantry'],
        ['name' => 'Sample Tea', 'parent_category' => 'Sample Pantry > Sample Drinks'],
    ],
    'manufacturers' => [['name' => 'Sample Tea Company', 'description' => 'Example manufacturer']],
    'tags' => [['name' => 'Sample Organic']],
    'attributes' => [['name' => 'Sample Size', 'value' => 'Large']],
    'modifiers' => [['name' => 'Sample Extra Ice', 'additional_price' => 0]],
    'items' => [
        ['name' => 'Sample Jasmine Tea', 'code' => '000001001', 'price' => 12000, 'pricing_cost' => 4500,
            'stock' => 0, 'register_mode' => 'both', 'unit' => 'pack', 'category' => 'Sample Pantry > Sample Drinks > Sample Tea',
            'manufacturer' => 'Sample Tea Company', 'tags' => 'Sample Organic', 'attributes' => 'Sample Size=Large'],
        ['name' => 'Sample Ginger Tea', 'code' => '000001002', 'price' => 14000, 'pricing_cost' => 5500,
            'stock' => 0, 'register_mode' => 'retail', 'unit' => 'pack', 'category' => 'Sample Pantry > Sample Drinks > Sample Tea'],
    ],
    'item-kits' => [['name' => 'Sample Tea Duo', 'code' => 'SAMPLE-TEA-DUO', 'price' => 24000,
        'category' => 'Sample Pantry > Sample Drinks > Sample Tea', 'components' => '000001001:1|000001002:1']],
    'price-rules' => [['name' => 'Sample Tea Promotion', 'discount_type' => 'percent', 'amount' => 10,
        'weekdays' => '1|2|3|4|5', 'enabled' => 'no', 'products' => '000001001']],
    'pricing-rules' => [['name' => 'Sample Tea Margin', 'method' => 'margin', 'value' => '25.50', 'priority' => 10,
        'enabled' => 'no', 'products' => '000001001|000001002']],
    'price-tiers' => [['name' => 'Sample Wholesale', 'discount_percent' => '12.50', 'enabled' => 'no']],
    'label-designs' => [['name' => 'Sample Shelf Label', 'width' => 50, 'height' => 30,
        'show_code' => 'yes', 'show_barcode' => 'yes', 'show_price' => 'yes']],
];
