<?php

// A shop type: starting categories, product details and size charts. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Electronics',
    'about' => 'Phones, computers, gadgets and home appliances',
    'modules' => ['size-charts' => false],
    'categories' => [
        ['name' => 'Phones'],
        ['name' => 'Phone Accessories', 'children' => ['Chargers & Cables', 'Covers & Protectors']],
        ['name' => 'Computers'],
        ['name' => 'Headphones & Speakers'],
        ['name' => 'Watches'],
        ['name' => 'Home Appliances'],
    ],
    'details' => [
        ['name' => 'RAM', 'kind' => 'number', 'unit' => 'GB', 'filter' => true, 'categories' => ['Phones', 'Computers']],
        ['name' => 'Storage', 'kind' => 'number', 'unit' => 'GB', 'filter' => true, 'categories' => ['Phones', 'Computers']],
        ['name' => 'Screen size', 'kind' => 'number', 'unit' => 'inch', 'filter' => true, 'categories' => ['Phones', 'Computers']],
        ['name' => 'Battery', 'kind' => 'number', 'unit' => 'mAh', 'filter' => true, 'categories' => ['Phones']],
        ['name' => 'Connection', 'kind' => 'choice', 'choices' => ['Wired', 'Bluetooth', 'Wi-Fi'], 'filter' => true, 'categories' => ['Headphones & Speakers', 'Watches']],
        ['name' => 'Power', 'kind' => 'number', 'unit' => 'W', 'filter' => true, 'categories' => ['Home Appliances']],
        ['name' => 'Condition', 'kind' => 'choice', 'multiple' => false, 'choices' => ['New', 'Used'], 'filter' => true],
        ['name' => 'Warranty', 'kind' => 'choice', 'multiple' => false, 'choices' => ['No warranty', '7 days', '6 months', '1 year', '2 years'], 'filter' => true],
    ],
    'size_charts' => [
    ],
];
