<?php

use App\Domain\Content\ReadableColour;

it('puts readable text on any button colour', function (string $colour, string $text) {
    expect(ReadableColour::on($colour))->toBe($text)
        ->and(ReadableColour::contrast($colour, $text))->toBeGreaterThanOrEqual(3);
})->with([
    'orange' => ['#f2852a', ReadableColour::INK],
    'yellow' => ['#ffe600', ReadableColour::INK],
    'white' => ['#ffffff', ReadableColour::INK],
    'teal' => ['#0d5652', '#ffffff'],
    'black' => ['#000000', '#ffffff'],
]);

it('darkens a light colour until it can be read as text, and leaves a dark one alone', function () {
    foreach (['#f2852a', '#ffe600', '#ffffff', '#00ff00'] as $light) {
        expect(ReadableColour::contrast(ReadableColour::asText($light), '#ffffff'))->toBeGreaterThanOrEqual(4.5);
    }
    expect(ReadableColour::asText('#0d5652'))->toBe('#0d5652');
});
