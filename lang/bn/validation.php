<?php

/*
| Bangla validation messages for the rules used on the storefront.
| Anything missing falls back to English (lang/en or Laravel defaults).
*/

return [
    'required' => ':attribute দেওয়া আবশ্যক।',
    'email' => 'সঠিক ইমেইল ঠিকানা দিন।',
    'exists' => 'নির্বাচিত :attribute সঠিক নয়।',
    'integer' => ':attribute একটি সংখ্যা হতে হবে।',
    'boolean' => ':attribute সঠিক নয়।',
    'in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'regex' => ':attribute এর ফরম্যাট সঠিক নয়।',
    'string' => ':attribute সঠিক নয়।',
    'numeric' => ':attribute একটি সংখ্যা হতে হবে।',
    'min' => [
        'string' => ':attribute কমপক্ষে :min অক্ষরের হতে হবে।',
        'numeric' => ':attribute কমপক্ষে :min হতে হবে।',
    ],
    'max' => [
        'string' => ':attribute সর্বোচ্চ :max অক্ষরের হতে পারে।',
        'numeric' => ':attribute সর্বোচ্চ :max হতে পারে।',
        'file' => ':attribute সর্বোচ্চ :max কিলোবাইট হতে পারে।',
    ],
    'image' => ':attribute একটি ছবি হতে হবে।',
    'attributes' => [],
];
