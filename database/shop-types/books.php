<?php

// A shop type: starting categories, product details and size charts. Format and rules: App\Domain\ShopTypes\ShopTypes.
return [
    'name' => 'Books & stationery',
    'about' => 'Books, school supplies and stationery',
    'modules' => ['size-charts' => false],
    'categories' => [
        ['name' => 'Story Books'],
        ['name' => 'Islamic Books'],
        ['name' => 'School Books'],
        ['name' => 'Children’s Books'],
        ['name' => 'Stationery'],
    ],
    'details' => [
        ['name' => 'Author', 'kind' => 'text', 'filter' => false, 'categories' => ['Story Books', 'Islamic Books', 'School Books', 'Children’s Books']],
        ['name' => 'Publisher', 'kind' => 'text', 'filter' => false, 'categories' => ['Story Books', 'Islamic Books', 'School Books', 'Children’s Books']],
        ['name' => 'Language', 'kind' => 'choice', 'choices' => ['Bangla', 'English', 'Arabic'], 'filter' => true, 'categories' => ['Story Books', 'Islamic Books', 'School Books', 'Children’s Books']],
        ['name' => 'Class', 'kind' => 'choice', 'multiple' => false, 'choices' => ['Class 1–5', 'Class 6–8', 'Class 9–10', 'HSC', 'University'], 'filter' => true, 'categories' => ['School Books']],
        ['name' => 'Pages', 'kind' => 'number', 'filter' => false, 'categories' => ['Story Books', 'Islamic Books', 'School Books', 'Children’s Books']],
    ],
    'size_charts' => [
    ],
];
