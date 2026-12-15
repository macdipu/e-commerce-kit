<?php

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Http\Middleware\KeepCustomerSignedIn;

it('always remembers a shopper for 400 days and renews it once a day while they visit', function () {
    $customer = Customer::query()->create(['phone' => '01712345678', 'name' => 'Rahima']);
    app(CustomerAccounts::class)->signIn($customer);

    expect($customer->fresh()->getRememberToken())->not->toBeEmpty()
        ->and(config('auth.guards.customer.remember'))->toBe(576000);

    $recaller = auth('customer')->getRecallerName();
    $cookie = collect($this->get('/')->headers->getCookies())->first(fn ($c) => $c->getName() === $recaller);
    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(399)->getTimestamp());

    // Same day again: nothing new to send.
    expect(session(KeepCustomerSignedIn::SESSION_KEY))->toBe(now()->toDateString());
    app('cookie')->flushQueuedCookies();
    $again = $this->withSession([KeepCustomerSignedIn::SESSION_KEY => now()->toDateString()])->get('/');
    expect(collect($again->headers->getCookies())->first(fn ($c) => $c->getName() === $recaller))->toBeNull();
});

it('does not keep staff signed in this way', function () {
    expect(config('auth.guards.web.remember'))->toBeNull()
        ->and(collect($this->get('/')->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_')))->toBeNull();
});
