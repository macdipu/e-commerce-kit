<?php

// A shop type: starting categories and specifications. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Clothing & shoes',
    'about' => 'Clothes, shoes and accessories in sizes and colours',
    'categories' => [
        ['name' => 'Men', 'children' => ['T-shirts', 'Shirts', 'Panjabi', 'Pants']],
        ['name' => 'Women', 'children' => ['Saree', 'Salwar Kameez', 'Kurti', 'Tops']],
        ['name' => 'Kids', 'children' => ['Boys', 'Girls']],
        ['name' => 'Shoes'],
        ['name' => 'Bags & Accessories'],
    ],
    'details' => [
        ['name' => 'Fabric', 'kind' => 'choice', 'choices' => ['Cotton', 'Linen', 'Silk', 'Denim', 'Polyester', 'Khadi', 'Georgette', 'Mixed'], 'filter' => true, 'categories' => ['Men', 'Women', 'Kids']],
        ['name' => 'Fit', 'kind' => 'choice', 'multiple' => false, 'choices' => ['Slim', 'Regular', 'Loose'], 'filter' => true, 'categories' => ['Men', 'Women']],
        ['name' => 'Occasion', 'kind' => 'choice', 'choices' => ['Everyday', 'Office', 'Party', 'Eid', 'Wedding'], 'filter' => true, 'categories' => ['Men', 'Women', 'Kids']],
        ['name' => 'Washing', 'kind' => 'text', 'filter' => false, 'categories' => ['Men', 'Women', 'Kids']],
        ['name' => 'Men’s sizes', 'kind' => 'table', 'table' => ['columns' => ['Size', 'Chest (inch)', 'Length (inch)'], 'rows' => [['S', '', ''], ['M', '', ''], ['L', '', ''], ['XL', '', ''], ['XXL', '', '']], 'note' => ''], 'near_sizes' => true, 'filter' => false, 'categories' => ['Men']],
        ['name' => 'Women’s sizes', 'kind' => 'table', 'table' => ['columns' => ['Size', 'Bust (inch)', 'Waist (inch)', 'Length (inch)'], 'rows' => [['S', '', '', ''], ['M', '', '', ''], ['L', '', '', ''], ['XL', '', '', '']], 'note' => ''], 'near_sizes' => true, 'filter' => false, 'categories' => ['Women']],
        ['name' => 'Children’s sizes', 'kind' => 'table', 'table' => ['columns' => ['Age', 'Chest (inch)', 'Length (inch)'], 'rows' => [['2–3 years', '', ''], ['4–5 years', '', ''], ['6–7 years', '', ''], ['8–9 years', '', '']], 'note' => ''], 'near_sizes' => true, 'filter' => false, 'categories' => ['Kids']],
        ['name' => 'Shoe sizes', 'kind' => 'table', 'table' => ['columns' => ['Size (EU)', 'Foot length (cm)'], 'rows' => [['36', ''], ['37', ''], ['38', ''], ['39', ''], ['40', ''], ['41', ''], ['42', ''], ['43', ''], ['44', ''], ['45', '']], 'note' => ''], 'near_sizes' => true, 'filter' => false, 'categories' => ['Shoes']],
    ],
];
