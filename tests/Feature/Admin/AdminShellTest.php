<?php

use App\Domain\Access\Role;
use App\Domain\Reports\Attention;
use App\Support\Export\CsvDownload;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => Cache::flush());

it('shows the new admin shell with the menu, theme switch and alerts', function () {
    $this->actingAs(staff(Role::Admin))->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('class="hs"', false)
        ->assertSee('Switch light or dark theme')
        ->assertSee('Needs your attention')
        ->assertSee('Powered by HelloSquare');
});

it('shows the Support HelloSquare link, and hides it when the address is empty', function () {
    config(['hellosquare.support_url' => 'https://example.com/support/']);
    $this->actingAs(staff(Role::Admin))->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Support HelloSquare')
        ->assertSee('href="https://example.com/support/"', false);

    config(['hellosquare.support_url' => '']);
    $this->actingAs(staff(Role::Admin))->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('Support HelloSquare');
});

it('hides alerts the user has no permission for', function () {
    $moderator = staff(Role::Moderator);
    $keys = array_keys(Attention::for($moderator)->counts());

    expect($keys)->toContain('reviews', 'questions')
        ->not->toContain('pending', 'checkouts', 'risky', 'low_stock');

    $this->actingAs($moderator)->get(route('admin.reviews.index'))
        ->assertOk()
        ->assertDontSee('Incomplete checkouts');
});

it('keeps CSV cells safe from spreadsheet formulas', function () {
    expect(CsvDownload::cell('=HYPERLINK("x")'))->toBe("'=HYPERLINK(\"x\")")
        ->and(CsvDownload::cell('+8801711'))->toBe('+8801711') // plain numbers are safe
        ->and(CsvDownload::cell('+cmd|calc'))->toBe("'+cmd|calc")
        ->and(CsvDownload::cell('-50'))->toBe('-50')
        ->and(CsvDownload::cell('রহিমা'))->toBe('রহিমা')
        ->and(CsvDownload::cell(null))->toBe('')
        ->and(CsvDownload::taka(125050))->toBe('1250.50');
});
