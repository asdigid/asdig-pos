<?php

return [
    'timezone' => 'Asia/Jakarta',

    'resources' => [
        'items' => [
            'singular' => 'item',
            'sellable' => true,
            'fields' => [
                'pricing_cost' => ['Unit cost including fees (IDR)', 'number', 'sometimes|nullable|integer|min:0|max:999999999'],
                'register_mode' => ['Register visibility', 'select', 'sometimes|required|in:both,retail,cafe', ['both' => 'Both', 'retail' => 'Retail', 'cafe' => 'Café']],
                'tax_rate' => ['Tax rate (%). Blank inherits the category, 0 is tax-free.', 'number', 'nullable|numeric|decimal:0,2|min:0|max:100'],
                'stock' => ['Unassigned stock', 'number', 'required|integer|min:0|max:999999999'],
                'unit' => ['Unit of measure', 'text', 'nullable|string|max:32'],
                'description' => ['Description', 'textarea', 'nullable|string|max:2000'],
            ],
            'links' => [
                'category' => ['Category', ['categories'], 'single'],
                'manufacturer' => ['Manufacturer', ['manufacturers'], 'single'],
                'tags' => ['Tags', ['tags'], 'multiple'],
                'attributes' => ['Attributes', ['attributes'], 'multiple'],
                'modifiers' => ['Modifiers', ['modifiers'], 'multiple'],
            ],
        ],
        'item-kits' => [
            'singular' => 'item kit',
            'sellable' => true,
            'fields' => [
                'register_mode' => ['Register visibility', 'select', 'sometimes|required|in:both,retail,cafe', ['both' => 'Both', 'retail' => 'Retail', 'cafe' => 'Café']],
                'description' => ['Description', 'textarea', 'nullable|string|max:2000'],
                'tax_rate' => ['Tax rate (%). Blank inherits the category, 0 is tax-free.', 'number', 'nullable|numeric|decimal:0,2|min:0|max:100'],
            ],
            'links' => [
                'category' => ['Category', ['categories'], 'single'],
                'components' => ['Kit components', ['items'], 'quantity'],
            ],
        ],
        'categories' => [
            'singular' => 'category',
            'links' => ['parent_category' => ['Parent category', ['categories'], 'single']],
            'fields' => [
                'description' => ['Description', 'textarea', 'nullable|string|max:2000'],
                'tax_rate' => ['Tax rate (%)', 'number', 'nullable|numeric|decimal:0,2|min:0|max:100'],
            ],
        ],
        'manufacturers' => [
            'singular' => 'manufacturer',
            'fields' => [
                'website' => ['Website', 'url', 'nullable|url:http,https|max:255'],
                'description' => ['Notes', 'textarea', 'nullable|string|max:2000'],
            ],
        ],
        'modifiers' => [
            'singular' => 'modifier',
            'fields' => [
                'additional_price' => ['Additional price (IDR)', 'number', 'required|integer|min:0|max:999999999'],
            ],
        ],
        'tags' => [
            'singular' => 'tag',
            'fields' => [],
        ],
        'attributes' => [
            'singular' => 'attribute',
            'fields' => ['value' => ['Value', 'text', 'required|string|max:150']],
        ],
        'price-rules' => [
            'singular' => 'discount rule',
            'fields' => [
                'description' => ['Description', 'textarea', 'nullable|string|max:2000'],
                'weekdays' => ['Applies on days', 'weekdays', 'nullable|array|max:7'],
                'discount_type' => ['Discount type', 'select', 'required|in:fixed,percent', ['fixed' => 'Fixed amount (IDR)', 'percent' => 'Percentage']],
                'amount' => ['Discount value', 'number', 'required|integer|min:1|max:999999999'],
                'starts_on' => ['Start date', 'date', 'nullable|date_format:Y-m-d'],
                'ends_on' => ['End date', 'date', 'nullable|date_format:Y-m-d'],
                'enabled' => ['Enabled', 'checkbox', 'required|boolean'],
            ],
            'weekdays' => [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'],
            'links' => [
                'products' => ['Products and kits (leave both selectors empty for all)', ['items', 'item-kits'], 'multiple'],
                'categories' => ['Categories (includes descendants)', ['categories'], 'multiple'],
            ],
        ],
        'pricing-rules' => [
            'singular' => 'pricing rule',
            'fields' => [
                'method' => ['Pricing method', 'select', 'required|in:margin,fixed_profit', ['margin' => 'Target margin (%)', 'fixed_profit' => 'Fixed profit per unit (IDR)']],
                'value' => ['Margin (%) or profit (IDR)', 'number', 'required|numeric|decimal:0,2|min:0|max:999999999'],
                'priority' => ['Priority (highest wins)', 'number', 'required|integer|min:0|max:9999'],
                'enabled' => ['Enabled', 'checkbox', 'required|boolean'],
            ],
            'links' => [
                'products' => ['Items', ['items'], 'multiple'],
                'categories' => ['Categories (includes descendants)', ['categories'], 'multiple'],
            ],
        ],
        'price-tiers' => [
            'singular' => 'price tier',
            'fields' => [
                'discount_percent' => ['Discount (%)', 'number', 'required|numeric|decimal:0,2|gt:0|max:100'],
                'enabled' => ['Enabled', 'checkbox', 'required|boolean'],
            ],
        ],
        'label-designs' => [
            'singular' => 'label design',
            'fields' => [
                'width' => ['Width (mm)', 'number', 'required|integer|min:25|max:210'],
                'height' => ['Height (mm)', 'number', 'required|integer|min:15|max:297'],
                'show_code' => ['Show SKU or barcode number', 'checkbox', 'required|boolean'],
                'show_barcode' => ['Print a scannable Code 39 barcode', 'checkbox', 'required|boolean'],
                'show_price' => ['Show current price', 'checkbox', 'required|boolean'],
            ],
        ],
    ],
];
