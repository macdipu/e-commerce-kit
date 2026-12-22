<?php

// A shop type: starting categories, product details and size charts. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Food & grocery',
    'about' => 'Groceries, snacks and home-made food',
    'modules' => ['size-charts' => false],
    'categories' => [
        ['name' => 'Oil & Ghee'],
        ['name' => 'Honey'],
        ['name' => 'Rice & Dal'],
        ['name' => 'Spices'],
        ['name' => 'Dates & Nuts'],
        ['name' => 'Snacks'],
        ['name' => 'Tea & Coffee'],
    ],
    'details' => [
        ['name' => 'Origin', 'kind' => 'text', 'filter' => false],
        ['name' => 'Organic', 'kind' => 'yesno', 'filter' => true],
        ['name' => 'Best before', 'kind' => 'text', 'filter' => false],
        ['name' => 'Storage advice', 'kind' => 'text', 'filter' => false],
    ],
    'size_charts' => [
    ],
];
