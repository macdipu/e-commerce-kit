<?php

/*
| Every text a shopper can see has a Bangla version. Admin screens are in English.
*/

it('I18N-001 has a Bangla text for everything the shop shows', function () {
    $bangla = json_decode((string) file_get_contents(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);
    $missing = [];

    foreach ([app_path(), resource_path('views')] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (! str_ends_with($path, '.php') || preg_match('~/admin/~i', $path)) {
                continue;
            }
            preg_match_all('/(?:__|trans_choice|@lang)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/', (string) file_get_contents($path), $found, PREG_SET_ORDER);
            foreach ($found as $match) {
                $text = str_replace(["\\'", '\\"', '\\\\'], ["'", '"', '\\'], $match[2] ?? $match[1]);
                $isKey = preg_match('/^[a-z_]+\.[a-z_.]+$/', $text) || preg_match('/[\x{0980}-\x{09FF}]/u', $text);
                if (! $isKey && ! isset($bangla[$text])) {
                    $missing[] = basename($path).': '.$text;
                }
            }
        }
    }

    expect(array_unique($missing))->toBe([]);
});

it('I18N-002 keeps the :placeholders of every text in its Bangla version', function () {
    $wrong = [];
    foreach (json_decode((string) file_get_contents(lang_path('bn.json')), true) as $english => $bangla) {
        preg_match_all('/:[a-z_]+/', $english, $needed);
        foreach ($needed[0] as $placeholder) {
            if (! str_contains($bangla, $placeholder)) {
                $wrong[] = $english;
            }
        }
    }

    expect($wrong)->toBe([]);
});
