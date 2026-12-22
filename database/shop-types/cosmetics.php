<?php

// A shop type: starting categories, product details and size charts. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Cosmetics',
    'about' => 'Make-up, skin care, hair care and perfume',
    'modules' => ['size-charts' => false],
    'categories' => [
        ['name' => 'Skin Care'],
        ['name' => 'Make-up', 'children' => ['Face', 'Eyes', 'Lips']],
        ['name' => 'Hair Care'],
        ['name' => 'Perfume'],
        ['name' => 'Bath & Body'],
    ],
    'details' => [
        ['name' => 'Skin type', 'kind' => 'choice', 'choices' => ['All skin types', 'Oily', 'Dry', 'Combination', 'Sensitive'], 'filter' => true, 'categories' => ['Skin Care', 'Make-up']],
        ['name' => 'Hair type', 'kind' => 'choice', 'choices' => ['All hair types', 'Oily', 'Dry', 'Damaged', 'Curly'], 'filter' => true, 'categories' => ['Hair Care']],
        ['name' => 'For', 'kind' => 'choice', 'choices' => ['Women', 'Men', 'Everyone'], 'filter' => true, 'categories' => ['Perfume', 'Skin Care', 'Hair Care']],
        ['name' => 'Volume', 'kind' => 'number', 'unit' => 'ml', 'filter' => true],
        ['name' => 'Ingredients', 'kind' => 'text', 'filter' => false],
        ['name' => 'Made in', 'kind' => 'text', 'filter' => false],
    ],
    'size_charts' => [
    ],
];
