<?php

// A shop type: starting categories, product details and size charts. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Toys',
    'about' => 'Toys and games for babies and children',
    'modules' => ['size-charts' => false],
    'categories' => [
        ['name' => 'Baby Toys'],
        ['name' => 'Cars & Vehicles'],
        ['name' => 'Dolls & Soft Toys'],
        ['name' => 'Building Blocks'],
        ['name' => 'Learning Toys', 'children' => ['Puzzles', 'Books & Drawing']],
        ['name' => 'Board Games'],
        ['name' => 'Outdoor & Sports'],
    ],
    'details' => [
        ['name' => 'Age', 'kind' => 'choice', 'choices' => ['0–2 years', '3–5 years', '6–8 years', '9–12 years', '13 years and up'], 'filter' => true],
        ['name' => 'Material', 'kind' => 'choice', 'choices' => ['Plastic', 'Wood', 'Fabric', 'Metal', 'Paper'], 'filter' => true],
        ['name' => 'Needs batteries', 'kind' => 'yesno', 'filter' => false],
        ['name' => 'Contains small parts', 'kind' => 'yesno', 'filter' => false],
        ['name' => 'Players', 'kind' => 'text', 'filter' => false, 'categories' => ['Board Games']],
    ],
    'size_charts' => [
    ],
];
