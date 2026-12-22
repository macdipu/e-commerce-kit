<?php

// A shop type: starting categories and specifications. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Food & grocery',
    'about' => 'Groceries, snacks and home-made food',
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
        ['name' => 'Nutrition facts', 'kind' => 'table', 'table' => ['columns' => ['Nutrient', 'Per 100 g'], 'rows' => [['Energy (kcal)', ''], ['Protein (g)', ''], ['Fat (g)', ''], ['Carbohydrate (g)', ''], ['Sugar (g)', ''], ['Salt (g)', '']], 'note' => ''], 'filter' => false],
    ],
];
