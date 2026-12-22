<?php

// A shop type: starting categories, product details and size charts. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Clothing & shoes',
    'about' => 'Clothes, shoes and accessories in sizes and colours',
    'modules' => ['size-charts' => true],
    'categories' => [
        ['name' => 'Men', 'children' => ['T-shirts', 'Shirts', 'Panjabi', 'Pants'], 'size_chart' => 'Men’s clothes'],
        ['name' => 'Women', 'children' => ['Saree', 'Salwar Kameez', 'Kurti', 'Tops'], 'size_chart' => 'Women’s clothes'],
        ['name' => 'Kids', 'children' => ['Boys', 'Girls'], 'size_chart' => 'Children’s clothes'],
        ['name' => 'Shoes', 'size_chart' => 'Shoes'],
        ['name' => 'Bags & Accessories'],
    ],
    'details' => [
        ['name' => 'Fabric', 'kind' => 'choice', 'choices' => ['Cotton', 'Linen', 'Silk', 'Denim', 'Polyester', 'Khadi', 'Georgette', 'Mixed'], 'filter' => true, 'categories' => ['Men', 'Women', 'Kids']],
        ['name' => 'Fit', 'kind' => 'choice', 'multiple' => false, 'choices' => ['Slim', 'Regular', 'Loose'], 'filter' => true, 'categories' => ['Men', 'Women']],
        ['name' => 'Occasion', 'kind' => 'choice', 'choices' => ['Everyday', 'Office', 'Party', 'Eid', 'Wedding'], 'filter' => true, 'categories' => ['Men', 'Women', 'Kids']],
        ['name' => 'Washing', 'kind' => 'text', 'filter' => false, 'categories' => ['Men', 'Women', 'Kids']],
    ],
    'size_charts' => [
        ['name' => 'Men’s clothes', 'columns' => ['Size', 'Chest (inch)', 'Length (inch)'], 'rows' => [['S', '', ''], ['M', '', ''], ['L', '', ''], ['XL', '', ''], ['XXL', '', '']], 'note' => ''],
        ['name' => 'Women’s clothes', 'columns' => ['Size', 'Bust (inch)', 'Waist (inch)', 'Length (inch)'], 'rows' => [['S', '', '', ''], ['M', '', '', ''], ['L', '', '', ''], ['XL', '', '', '']], 'note' => ''],
        ['name' => 'Children’s clothes', 'columns' => ['Age', 'Chest (inch)', 'Length (inch)'], 'rows' => [['2–3 years', '', ''], ['4–5 years', '', ''], ['6–7 years', '', ''], ['8–9 years', '', '']], 'note' => ''],
        ['name' => 'Shoes', 'columns' => ['Size (EU)', 'Foot length (cm)'], 'rows' => [['36', ''], ['37', ''], ['38', ''], ['39', ''], ['40', ''], ['41', ''], ['42', ''], ['43', ''], ['44', ''], ['45', '']], 'note' => ''],
    ],
];
