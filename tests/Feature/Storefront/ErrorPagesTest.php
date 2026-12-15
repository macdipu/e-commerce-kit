<?php

use App\Domain\Content\Models\Banner;
use Illuminate\Support\Facades\Route;

/*
 * When something goes wrong the visitor gets a short, friendly page (never code or
 * error details), and one broken home-page section does not take the home page down.
 */

it('shows a friendly page for a link that does not exist', function () {
    $this->get('/this-page-is-not-here-123')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('Go to the home page');
});

it('hides error details behind a friendly page when a page breaks', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/__broken-for-test', fn () => throw new RuntimeException('secret database detail'));

    $this->get('/__broken-for-test')
        ->assertStatus(500)
        ->assertSee('Something went wrong')
        ->assertDontSee('secret database detail');
});

it('still opens the home page when one section fails', function () {
    // A banner query that blows up must not take the whole home page down.
    Banner::addGlobalScope('broken', fn ($q) => $q->whereRaw('no_such_column = 1'));

    try {
        $this->get('/')->assertOk();
    } finally {
        Banner::clearBootedModels(); // drops the broken scope again for the next tests
    }
});
