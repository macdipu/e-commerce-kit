<?php

use App\Domain\Support\Money;
use App\Domain\Support\Phone;

it('converts taka input to poisha without floats', function (string|int $input, int $expected) {
    expect(Money::toPoisha($input))->toBe($expected);
})->with([
    ['1250', 125000],
    ['1,250.50', 125050],
    ['0.1', 10],
    ['৳ 99', 9900],
    ['১২৫০', 125000],
    [15, 1500],
]);

it('rejects invalid amounts', function () {
    Money::toPoisha('12.345');
})->throws(InvalidArgumentException::class);

it('formats money in Bangladeshi grouping', function () {
    expect(Money::format(125000000, '৳'))->toBe('৳12,50,000')
        ->and(Money::format(12500000, '৳'))->toBe('৳1,25,000')
        ->and(Money::format(-1234567890, '৳'))->toBe('-৳1,23,45,678.90')
        ->and(Money::group(100000))->toBe('1,00,000')
        ->and(Money::group(99999))->toBe('99,999')
        ->and(Money::group(-125000))->toBe('-1,25,000')
        ->and(Money::format(125050, '৳'))->toBe('৳1,250.50')
        ->and(Money::format(99900, '৳'))->toBe('৳999')
        ->and(Money::toInput(125050))->toBe('1250.50')
        ->and(Money::toInput(125000))->toBe('1250')
        ->and(Money::discountPercent(90000, 100000))->toBe(10)
        ->and(Money::discountPercent(100000, 90000))->toBe(0);
});

it('normalises local and international phone numbers', function (string $input, ?string $expected) {
    expect(Phone::normalize($input))->toBe($expected);
})->with([
    ['01712345678', '01712345678'],
    ['+880 1712-345678', '01712345678'],
    ['8801712345678', '01712345678'],
    ['1712345678', '01712345678'],
    ['০১৭১২৩৪৫৬৭৮', '01712345678'],
    ['+1 (415) 555-2671', '14155552671'],
    ['+44 20 7946 0958', '442079460958'],
    ['01212345678', null],   // invalid operator prefix
    ['0171234567', null],    // too short
    ['abc', null],
    ['12', null],
    ['880171234567', null],              // Bangladesh with a digit missing
    ['house 16, road 4, 1230', null],    // an address is not a number
]);

it('masks phone numbers', function () {
    expect(Phone::mask('01712345678'))->toBe('017•••••678')
        ->and(Phone::toE164Digits('01712345678'))->toBe('8801712345678');
});

it('finds mobile numbers inside pasted text', function (string $text, array $expected) {
    expect(Phone::extractAll($text))->toBe($expected);
})->with([
    'address with postcode' => ['name: sample customer
add: sample road, dhaka, house 12. 1207
01 71234-5670', ['01712345670']],
    'country code' => ['+880 1712-345678', ['01712345678']],
    'country code and zero' => ['+88 01712 345678', ['01712345678']],
    'two numbers' => ['call 8801812345678 or 01912 345 678', ['01812345678', '01912345678']],
    'bangla digits' => ['০১৭১২৩৪৫৬৭৮', ['01712345678']],
    'brackets' => ['phone: (017) 1234-5678', ['01712345678']],
    'no leading zero' => ['amount 2500 tk, 1712345678', ['01712345678']],
    'repeated once' => ['01712345678 / 01712-345678', ['01712345678']],
    'nothing' => ['house 16, road 4, 1230', []],
    'dates and amounts' => ['ordered 2026-12-24, paid 1250.50', []],
    'international' => ['call +1 (415) 555-2671 today', ['14155552671']],
]);
