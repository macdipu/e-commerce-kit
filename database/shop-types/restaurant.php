<?php

// A shop type: starting categories and specifications. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Restaurant & fast food',
    'about' => 'Restaurants, cloud kitchens, cafés and bakeries',
    'modules' => ['restaurant' => true, 'pickup' => true, 'slots' => true, 'riders' => true],
    'categories' => [
        ['name' => 'Rice & Biryani'],
        ['name' => 'Curries'],
        ['name' => 'Kebab & Grill'],
        ['name' => 'Burgers & Sandwiches'],
        ['name' => 'Pizza & Pasta'],
        ['name' => 'Starters & Snacks'],
        ['name' => 'Desserts'],
        ['name' => 'Drinks'],
    ],
    'details' => [
        ['name' => 'Serves', 'kind' => 'choice', 'choices' => ['1 person', '2 people', '3–4 people', '5 people or more'], 'filter' => true],
        ['name' => 'Spicy', 'kind' => 'choice', 'choices' => ['Not spicy', 'Medium', 'Hot'], 'filter' => true],
        ['name' => 'Vegetarian', 'kind' => 'yesno', 'filter' => true],
        ['name' => 'Contains', 'kind' => 'choice', 'choices' => ['Milk', 'Egg', 'Nuts', 'Wheat', 'Fish', 'Soy'], 'multiple' => true, 'filter' => false],
    ],
];
